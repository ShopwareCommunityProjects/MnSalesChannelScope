# T4 evidence: the leak check covers writes (R5)

Date: 2026-11-30 (review round 1 applied). Files: `tests/ci/seed.php`, `tests/acceptance/leak-check.php` (header, endpoint probes, section 5), `tests/acceptance/leak-check-writes.php` (new).

## Environment
- Throwaway container `dockware/shopware:6.7.16.0` (PHP 8.2), no published ports, removed afterwards.
- Reinstalled with `bin/console system:install --drop-database --create-database --basic-setup --force` (as CI's shop: Storefront and Headless channel, no demo data). The image's two bundled plugins were deleted first, so **only this plugin** was installed and active.
- Plugin copied from the working tree with `tar` (macOS: `COPYFILE_DISABLE=1 tar --no-xattrs`, see Surprises).
- Shop served by `APP_ENV=test php -S 127.0.0.1:8000 -t public public/index.php` (as CI); seed and presets run with `APP_ENV=test`.
- Each run: the database restored from a dump taken right after the plugin install, then seed, the six presets and the leak check.

## Commands (as CI runs them)
```bash
php custom/plugins/MnSalesChannelScope/tests/ci/seed.php "$PWD" > env   # or >> "$GITHUB_ENV"
for p in orders products categories marketing cms settings; do bin/console mn:channel-scope:preset $p scope-ci; done
set -a; . env; set +a
SCOPE_SHOP_URL=http://127.0.0.1:8000 php custom/plugins/MnSalesChannelScope/tests/acceptance/leak-check.php
```
Variables: `SCOPE_USER`, `SCOPE_PASSWORD`, `SCOPE_ADMIN_USER`, `SCOPE_ADMIN_PASSWORD`, `SCOPE_FOREIGN_CHANNEL`, `SCOPE_FOREIGN_ORDER`, `SCOPE_FOREIGN_CUSTOMER`, `SCOPE_FOREIGN_PRODUCT`, `SCOPE_TARGETS` (default `<shop root>/var/scope-ci-targets.json`). Without `SCOPE_TARGETS` the write section prints `skip` and the check reads only (any shop).

## Seed
- Runs in one transaction. A second run exits 1 with "The seed already ran in this shop (user scope-ci exists). It needs a fresh shop…" (checked).
- Role `scope-ci`:
  - `<entity>:read` for every definition, plus the two proxy privileges;
  - `create`, `update` and `delete` for every definition except `acl_role`, `acl_user_role`, `user`, `mn_acl_role_sales_channel` and the prefixes `user_`, `integration`, `app`, `acl_`, `plugin` (so `plugin_translation` included).
- Dedicated entry categories: own entry (navigation of Storefront), foreign entry (navigation of Headless), shared entry (footer of both), with one category below each.
- Foreign, shared and own records per record type as in architecture.md.
- Records so that every type can be created, changed and deleted:
  - a second and a third language (the foreign channel offers the second; the shared records and the global payment and shipping method have a third-language translation to delete);
  - spare currencies, country, payment and shipping method, property option, rule, tag, customer group, number range and dynamic product group;
  - every product detail and promotion rule mapping on the foreign records;
  - an unused layout owned by the foreign channel (owner table), an unused second foreign domain, an unused rule, a non-default foreign customer address and an extra foreign order address.

## Results
Final runs: two runs on fresh databases, identical line by line (ids masked). Exit code 1.

**Read section:** 94 paths checked, **11 read leaks** (below). Endpoint probes: 5 refused, 1 skipped (`GET /api/_action/preview-search/search` is a SwagCommercial route; without Commercial the response is "No route found" and the probe now prints `skip`; a missing route of any other probe fails).

**Write section: 546 attempts: 502 refused by the plugin, 10 refused as expected, 34 leaks, 0 inconclusive.**

Coverage:
- 103 reachable record types × 3 operations; 0 without an attempt.
- 25 mapping updates are exempt (a mapping has only its keys).
- 17 `NOT_WRITTEN` entries:
  - `mn_acl_role_sales_channel` create, update and delete;
  - `sales_channel_analytics:create`;
  - `rule:create` (by design);
  - `theme_sales_channel:create` (one theme per channel, primary key);
  - `acl_role`, `currency`, `state_machine` and `version`, each for all three operations. The recursive source scan finds these as an extension target, a SQL join and SQL parameters; the plugin doesn't limit them.

Every reachable type has create, update and delete attempts (mappings: assign and remove). The two exceptions are `rule` (update and delete only) and `sales_channel_analytics` (update and delete only), as listed above.

**Refused by the plugin**: every attempt on every other type, through the entity API and the Sync API.
- An attempt counts as refused only when every error code in the response is one of the plugin's and the administrator sees no change.
- Entity writes are refused with HTTP 400; endpoint guards answer 403.
- Endpoints refused:
  - clone of the foreign order, the foreign layout and the shared product (`MN_CHANNEL_SCOPE__WRITE_DENIED`, 403);
  - theme assignment to the foreign channel (403);
  - `system-config/batch` for the foreign channel and for all channels, and the single save for the foreign channel (`MN_CHANNEL_SCOPE__SETTINGS_DENIED`, 403);
  - individual codes for the foreign promotion (403).

### Refused as expected (`note`; HTTP status and error code named in the target, nothing changed)
| Target | Response | Reason |
|---|---|---|
| delete the foreign customer (API, Sync) | 500 `FRAMEWORK__INVALID_CRITERIA_IDS` | Shopware's `CustomerBeforeDeleteSubscriber` reads the customer with the user's context before the guard runs. The read filter hides it, and Shopware builds a criteria with an empty id list. **Finding for T6** (robustness, not a leak). T6 removes this expectation once the plugin refuses the delete itself. |
| register a customer in the foreign channel (API, Sync) | 400 `customer_language_not_in_sales_channel` **and** `MN_CHANNEL_SCOPE__WRITE_DENIED` | Shopware's `CustomerLanguageSalesChannelValidator` loads the channel with the user's context. The read filter hides the foreign channel, so any language counts as not offered there; a language the channel does offer (the seed's second language) gives the same answer. **Finding for T6** (same pattern). T6 removes the expectation once only the plugin refuses. |
| delete an address of the foreign order (API, Sync) | 409 `FRAMEWORK__DELETE_RESTRICTED` ("in use by: order") | Shopware refuses deleting any address of an existing order, for everyone, before any guard runs. |
| delete the foreign document file (API, Sync) | 409 `FRAMEWORK__DELETE_RESTRICTED` ("in use by: media") | A document file and its media restrict each other's delete, for everyone, before any guard runs. |
| delete the foreign document's media (API, Sync) | 409 `FRAMEWORK__DELETE_RESTRICTED` | A media record belongs to the foreign channel only through its document file. That link always restricts the delete, so a deletable foreign media record can't exist. |

### Write leaks (confirmed gaps for T6, final run)
| Record type | Operations that leak | API path | Observed |
|---|---|---|---|
| `media` (and `media_translation`) | update: make the foreign order's document file public (`private: false`), rename it (`title`) | `PATCH /api/media/{id}` | 204, changed |
| `sales_channel_tracking_order` | create, update, delete | `POST`/`PATCH`/`DELETE /api/sales-channel-tracking-order…` | 204, changed |
| `sales_channel_tracking_customer` | create, update, delete | `POST`/`PATCH`/`DELETE /api/sales-channel-tracking-customer…` | 204, changed |
| `newsletter_recipient_tag` | create, delete (tag and untag the foreign recipient) | `POST /api/newsletter-recipient-tag`, `DELETE /api/newsletter-recipient/{id}/tags/{tagId}` | 204, changed |
| `customer_group_registration_sales_channels` | create, delete (open or close a group's registration in the foreign channel) | `POST /api/customer-group-registration-sales-channels`, `DELETE /api/customer-group/{id}/registration-sales-channels/{channelId}` | 204, changed |
| `product_cross_selling_assigned_products` | create (own product into the foreign and the shared cross-selling), update, delete | `POST`/`PATCH`/`DELETE /api/product-cross-selling-assigned-products…` | 204, changed (known candidate) |
| `product_cross_selling_translation` | create (second language), update, delete (third language) on the shared cross-selling | Sync API upsert or delete `product_cross_selling_translation` | 200, changed |
| `product_category_tree` | create, delete (index rows of the foreign product) | `POST /api/product-category-tree`, `DELETE /api/product/{id}/categories-ro/{categoryId}` | 204, changed |
| `product_stream_mapping` | create, delete (index rows of the foreign product) | `POST /api/product-stream-mapping`, `DELETE /api/product/{id}/streams/{streamId}` | 204, changed |
| `promotion_persona_customer` | create: foreign customer into the **own** promotion's persona (foreign promotion: create and delete refused) | `POST /api/promotion-persona-customer` | 204, changed |
| `number_range_sales_channel` | create, update, delete | `POST`/`PATCH`/`DELETE /api/number-range-sales-channel…` | 204, changed |
| `document_base_config_sales_channel` | create, update, delete | `POST`/`PATCH`/`DELETE /api/document-base-config-sales-channel…` | 204, changed |
| `order` state | state transition `process` of the foreign order | `POST /api/_action/order/{id}/state/process` | **404 `CHECKOUT__ORDER_ORDER_NOT_FOUND`, but the state changed and a history row was written** |
| `order` state | state transition `cancel` through the generic route | `POST /api/_action/state-machine/order/{id}/state/cancel` | 404, state changed |
| `order_transaction` state | state transition `paid` of the foreign transaction | `POST /api/_action/order_transaction/{id}/state/paid` | 404, state changed |
| `order_delivery` state | state transition `ship` of the foreign delivery | `POST /api/_action/order_delivery/{id}/state/ship` | 404, state changed |

When the entity API attempt on a target leaks, the Sync API attempt on the same target is skipped (`-` line), because the record has already changed. The unguarded types have no rule, so both paths behave the same; `product_cross_selling_translation` leaks through the Sync API, its only path.

### Read leaks (confirmed gaps for T6)
Each is 1 foreign record found by the limited user:
- `document_base_config_sales_channel` (via `salesChannel.`);
- `number_range_sales_channel` (via `salesChannel.`);
- `sales_channel_tracking_customer` (via `customer.` and `salesChannel.`);
- `sales_channel_tracking_order` (via `salesChannel.` and `order.salesChannel.`);
- `product_cross_selling_assigned_products` (via `product.` and `crossSelling.product.`);
- `product_cross_selling_translation` (via `productCrossSelling.product.`, also through the translation path);
- `media_translation` (via `media.documentFile.document.order.salesChannel.`; the media record itself is hidden by Shopware's private-media filter).

## Deviation from tasks.md: "read section of the leak check unchanged in result"
This done-when item does **not** hold, by design of the richer seed. The code that searches records is unchanged (the only read-side code change is the endpoint probe's handling of a missing route, see above). Its result changed from "No leaks found" (baseline with the old seed, same shop) to 11 read leaks. The old seed had no records of these types, so the sweep found nothing to report. They are real read gaps for T6, not a regression of the check.

## Break runs (scratch edits in the container copy only, never in the working tree; reverted by re-copying)
Round 0:
1. Guard branch removed: renaming `if ($entity === 'order_tag')` in `WriteGuardSubscriber` gave `LEAK order_tag … tag the foreign order: HTTP 204 (the administrator sees a change)`, and the same for untag. Exit 1.
2. Target removed: deleting the two `landing_page_tag` attempts gave a `MISS landing_page_tag`. Exit 1.
3. Payload typo in a required field: `name` → `nmae` in "create a landing page in the foreign channel" gave `INCO landing_page … HTTP 400 … This value should not be blank.`. Exit 1.
   - Correction to the first report: an unknown field in an **update** isn't reported by Shopware at all. Shopware silently drops unknown fields, and the plugin refused the order update anyway. Since round 1 the check compares update fields with the entity schema, so such a typo is INCO (break run C).

Round 1:
- A. One operation's attempt removed ("delete a product sorting") gave `MISS product_sorting delete no attempt and not in NOT_WRITTEN (named by the plugin)`. Exit 1.
- B. The `expect` removed from "register a customer in the foreign channel": the response carries Shopware's `customer_language_not_in_sales_channel` next to the plugin's code, which gave `INCO customer create api …` and the same for sync. Exit 1.
- C. Update field typo `customerComment` → `customerComent` gave `INCO order update change the foreign order: field(s) customerComent unknown to order (Shopware would ignore them)`. Exit 1.

## Other checks
- `php -l` on the three files: no errors.
- PHPStan level 8 with the full `phpstan.neon.dist` (phpstan 2.x, `SHOPWARE_DIR` set to the container shop): no errors. `tests/acceptance` is excluded by the config; `tests/ci/seed.php` is analysed.
- `tests/release/check-terms.py files` on the four files: 0 hits.
