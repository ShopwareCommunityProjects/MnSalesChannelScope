# T6 evidence: gaps from R5/R6 fixed, uninstall cleanup (R5, R6, R12)

Date: 2026-11-30. Input: T4's leak check (13 write gaps, 2 wrong refusals, 7 read leaks; `evidence/t4-leak-writes.md`), T3 (no ownership gap; `evidence/t3-ownership.md`), owner answer to Open question 3 (uninstall drops both tables) and the rule of Open question 5 (fix what fits the existing rules, stop on anything that changes the scope model).

## Fixes

Every fix follows a record that was already limited (its channel, order, customer or product; shared = read-only). None changes who is limited or adds a new kind of ownership, so none was stopped for the owner. Currency writes are unchanged (open owner question).

| # | Gap (T4) | Fix | Read rule | Write rule | Unit test |
|---|---|---|---|---|---|
| 1 | `media` of the foreign order's document file: update `private`, `title`; `media_translation` readable | files of order documents follow the order (through `document_file`, `document.document_media_file_id`, `document.document_a11y_media_file_id`); a document or document file can't take another channel's document file | new `Rule/OrderDocumentMediaRule` (`media`, `media_translation`) | same class (`media` update/delete, `media_translation`, `document_file.media_id`, the two `document` columns); lookup `ScopeLookup::mediaOrderChannels()` | `tests/Unit/Rule/OrderDocumentMediaRuleTest.php` |
| 2 | `sales_channel_tracking_order` C/U/D, readable | follows its (referring) channel and its order | `SalesChannelColumnRule` + `ParentChannelRule` (order), configured in `services.php` | same services | `tests/Unit/Rule/ConfiguredRulesTest.php` (loads `services.php`) |
| 3 | `sales_channel_tracking_customer` C/U/D, readable | follows its channel and its customer (registered in) | `SalesChannelColumnRule` + `ParentChannelRule` (customer) | same | `ConfiguredRulesTest` |
| 4 | `newsletter_recipient_tag` create/delete | follows its recipient | `ParentChannelRule` (newsletter recipient) | same | `ConfiguredRulesTest` |
| 5 | `customer_group_registration_sales_channels` create/delete | what a channel offers | `ScopeRules::CHANNEL_MAPPINGS` | `WriteGuardSubscriber` (channel mappings) | `ReadFilterSubscriberTest::testNumberRangesDocumentSettingsAndRegistrationsOfOtherChannelsAreHidden`, `WriteGuardSubscriberTest::testCustomerGroupRegistrationOnlyInTheUsersChannels` |
| 6 | `product_cross_selling_assigned_products` C/U/D, readable | follows the cross-selling's product (also a cross-selling inserted in the same write); the assigned product must be one the user sees | `ScopeRules::CROSS_SELLING_CHILDREN` (`crossSelling.product.`) | `WriteGuardSubscriber::CROSS_SELLING_CHILDREN` | `WriteGuardSubscriberTest::testCrossSellingAssignmentsFollowTheCrossSellingsProduct`, `ReadFilterSubscriberTest::testCrossSellingAssignmentsAndTranslationsGoThroughTheCrossSellingsProduct` |
| 7 | `product_cross_selling_translation` C/U/D (Sync), readable | as 6 | `productCrossSelling.product.` | as 6 | `WriteGuardSubscriberTest::testCrossSellingTranslationsFollowTheCrossSellingsProduct`, read test as 6 |
| 8 | `product_category_tree` create/delete | follows its product; only categories the user sees (as `product_category`) | none: mapping table without a search route (as `product_category`) | `WriteGuardSubscriber::PRODUCT_WRITE_CHILDREN` | `WriteGuardSubscriberTest::testProductIndexRowsFollowTheirProduct` |
| 9 | `product_stream_mapping` create/delete | follows its product | none (mapping table) | `PRODUCT_WRITE_CHILDREN` | same |
| 10 | `promotion_persona_customer`: foreign customer into the own promotion | persona customers must be customers the user sees (registered in, bound to or ordered in their channels); the promotion stays `PromotionGuardSubscriber`'s | (promotion children, unchanged) | `WriteGuardSubscriber`; lookup `ScopeLookup::customerOrderChannels()` | `WriteGuardSubscriberTest::testPersonaCustomersMustBeCustomersTheUserSees` |
| 11 | `number_range_sales_channel` C/U/D, readable | channel setting | `ScopeRules::CHANNEL_SETTINGS` | `WriteGuardSubscriber` (channel settings) | `WriteGuardSubscriberTest::testNumberRangesAndDocumentSettingsFollowTheirChannel`, read test as 5 |
| 12 | `document_base_config_sales_channel` C/U/D, readable | channel setting (rows without a channel apply to all: visible, only unrestricted users change them) | `CHANNEL_SETTINGS` | channel settings | same as 11 |
| 13 | state transitions of the foreign order, transaction, delivery and the generic route: 404 but the state changed and a history row was written | route guard before the controller: order, transaction, delivery, capture and refund ids must belong to the user's orders; other entities of the generic route are not limited by the plugin and pass. Also guards processing a refund (`api.action.order.order_transaction_capture_refund`: plain SQL lookup, calls the payment handler; not probed by T4, found while reading the controller) | (history: `StateHistoryGuardSubscriber`, unchanged) | new `Subscriber/StateTransitionGuardSubscriber` (`MN_CHANNEL_SCOPE__WRITE_DENIED`, 403) | `tests/Unit/Subscriber/StateTransitionGuardSubscriberTest.php` |
| 14 | DELETE foreign customer → 500 `FRAMEWORK__INVALID_CRITERIA_IDS` (Shopware's `CustomerBeforeDeleteSubscriber` reads through the filtered context) | new `@internal` `Subscriber/DeleteGuardSubscriber` listens to `EntityDeleteEvent` (priority 1000, before Shopware's delete listeners), runs every built-in guard (`WriteGuardSubscriber`, `CmsGuardSubscriber`, `PromotionGuardSubscriber`, the tagged rules through `WriteRuleSubscriber`) on the delete commands and throws the write exception with their refusals; allowed deletes are marked per write context (`Write/CheckedDeletes`, a WeakMap) and the guards skip them in `PreWriteValidationEvent` (review round 1, items 4 and 5) | – | `DeleteGuardSubscriber` | `tests/Unit/Subscriber/DeleteGuardSubscriberTest.php`, `WriteGuardSubscriberTest::testDeletesAllowedBeforeShopwaresDeleteListenersAreNotCheckedAgain` |
| 15 | register a customer in the foreign channel → 400 `customer_language_not_in_sales_channel` next to the plugin's code | `WriteGuardSubscriber` runs on `PreWriteValidationEvent` with priority 1000, so its refusal comes first. Review round 1 (orchestrator decision, option b): no `stopPropagation()`; every listener and tagged rule still runs, so Shopware's validator still adds its error and the leak check's expectation is restored ("Shopware's validator also answers") | – | `WriteGuardSubscriber::onPreWrite()` | `WriteGuardSubscriberTest::testTheGuardRefusesBeforeShopwaresListeners` |
| U | uninstall without keeping data left `mn_cms_page_sales_channel` (OQ 3) | `MnSalesChannelScope::TABLES`, both dropped | – | – | `tests/Unit/MnSalesChannelScopeTest.php` (both dropped; keeping data drops nothing) |

`tests/Static*.php`: `StaticScopeLookup` gained `customerOrders` and `mediaOrders` (trailing arguments). `ReadFilterSubscriberTest::testEveryGuardedProductDetailIsAlsoFiltered` lists the two new mapping tables with the existing ones and also covers the cross-selling children.

## Leak check changes (T4's files)
- `tests/acceptance/leak-check-writes.php`: the two `expect` entries (14, 15) removed; three Sync API attempts for `media_translation` added (`$translation` helper: change, second language, delete the third-language translation). The new rule names `media_translation`, so the coverage rule requires them (first run: 3 × `MISS media_translation`).
- `tests/ci/seed.php`: the foreign document file gets a title and a third-language translation (the delete target of the attempt above), like the other translated records.

## Verification (round 0, superseded by review round 1 below)

Environment per shop: throwaway `dockware/shopware:6.7.16.0` (PHP 8.2.35), no published ports; the image's two bundled plugins deleted, `system:install --drop-database --create-database --basic-setup --force`, only this plugin installed and active (working tree copied with `COPYFILE_DISABLE=1 tar --no-xattrs`); database dump right after the plugin install, restored before each run; `APP_ENV=test` for seed, presets, integration suite and `php -S 127.0.0.1:8000 -t public public/index.php`. PHPUnit 11.5.58 and PHPStan 2.1 installed into a scratch directory in the container (the image has none). Run order as CI: seed, the six presets, integration suite, leak check.

| Run | Integration suite | Leak check |
|---|---|---|
| shop A (final code) | OK, 13 tests, 75 assertions | exit 0, "No leaks found": reads 94 paths, 0 read leaks; endpoint probes 5 refused, 1 skipped (Commercial route); records by id and settings ok; writes 576 attempts, 570 refused by the plugin, 6 refused as expected, 0 LEAK, 0 INCO, 0 MISS |
| shop B (fresh container, final code) | OK, 13 tests, 75 assertions | identical counts, exit 0 |

The 6 expected refusals are T4's unchanged 409 `FRAMEWORK__DELETE_RESTRICTED` notes (address of an order, document file, document's media; API and Sync). The two removed expectations now count as refused by the plugin (`customer create`/`delete`, HTTP 400, only `MN_CHANNEL_SCOPE__WRITE_DENIED`). State transitions answer 403 `MN_CHANNEL_SCOPE__WRITE_DENIED`; in shop B the foreign order, transaction and delivery stayed `open` and the foreign order's records have 1 history row (the seed's) after the run.

Allowed actions of the limited user on own records after the run (shop A): own order state transition 200; cross-selling with an assigned product in one write 204; second-language cross-selling translation (Sync) 200; own customer as persona of the own promotion 204; customer group registration in the own channel 204; registering a customer in the own channel 204 and deleting it 204; media and media translation searches 200.

Unit suite (`zend.assertions=1`): 154 tests, 1354 assertions, 1 skipped (Commercial review summary), in shop A (6.7.16.0), in `php:8.2-cli` with `composer update --prefer-lowest` (`shopware/core` v6.7.14.0, PHPUnit 11.5.50) and with highest dependencies (`shopware/core` v6.7.16.2).

PHPStan level 8, full `phpstan.neon.dist`: no errors with the shop's dependencies (6.7.16.0), lowest (`shopware/core` v6.7.14.0, `phpstan/phpstan` 2.1.0) and highest (v6.7.16.2, 2.3.7). The document settings definition moved from `Checkout\Document` (6.7.14) to `Checkout\DocumentV2` (6.7.16); the test resolves it at run time, with one PHPStan ignore that only applies on 6.7.16 and newer.

Uninstall, observed in shop A after the leak check (both tables with rows: 1 role mapping, 2 layout owners):
- `plugin:uninstall --keep-user-data`: both tables and rows stay; role `scope-ci` unchanged (996 privileges). Reinstall: rows still there.
- `plugin:uninstall` (without keeping data): both tables dropped; the role and its privileges stay (Shopware's data). Reinstall: both tables recreated, empty.

## Break runs, round 0 (scratch edits in the lowest-deps container copy, restored after each)

Each turned the unit suite red (1 or 2 failures): `product_stream_mapping` removed from the product children; `stopPropagation()` removed; the `EntityDeleteEvent` subscription removed; the write guard's priority set to -1; the persona customer check disabled; the cross-selling check disabled; `number_range_sales_channel` removed from the channel settings; `customer_group_registration_sales_channels` removed from the channel mappings; the generic transition route removed; refunds not followed to their capture; document files unchecked; uninstall without `mn_cms_page_sales_channel`; the newsletter tag rule removed from `services.php`; the tracking order link removed from `services.php`.

## Review round 1 (CHANGES_REQUESTED, items 1–6)

1. **`media_tag`** (`POST /api/media-tag` with the foreign document's file answered 204): `OrderDocumentMediaRule::MEDIA_CHILDREN` (`media_translation`, `media_tag`, keyed by `media_id`). **Coverage rule derived:** `leak-check-writes.php` `belongingEntities()` counts every entity whose primary key holds the id of an entity the plugin names (mappings, translations, keyed index rows; not the entities in `NAMED_NOT_LIMITED`) as reachable ("belongs to …"). Its first run surfaced six more types, each a gap of the same rule, all fixed and given attempts:
   - `product_sorting_translation` (sortings apply to all channels: refused like `product_sorting`);
   - `rule_tag` (only for a rule inserted in the same write, like `rule_condition`);
   - `shipping_method_tag` (global record: `GLOBAL_RECORDS`);
   - `theme_translation`, `theme_media`, `theme_child` (follow the theme, both themes for `theme_child`: `WriteGuardSubscriber::THEME_CHILDREN`).
   Children by a non-key foreign key were checked by hand (schema: required foreign keys to the named global records, media and documents): `shipping_method_price` (global record: refused, attempts added) and `media_thumbnail` (follows its document file, read and write; update and delete attempted; create is `NOT_WRITTEN`: width and height are write-protected, system scope only, so no API user can create a thumbnail; the first attempt answered `FRAMEWORK__WRITE_CONSTRAINT_VIOLATION` for that reason). The others are references, not parts (orders → shipping/payment method, product prices → rule, product media/downloads → media, `mail_template_media`, `app_*` (no privilege in the seed)). Seed: the foreign document file gets a tag and a thumbnail; the spare rule and the global shipping method a tag; the product sorting a third-language translation; the foreign theme a third-language translation, a file and a child theme; manifest `more`: `mediaThumbnail`, `shippingMethodPrice`, `themeMedia`, `foreignChildTheme`.
2. **No `stopPropagation()`** (orchestrator decision b): removed; priority 1000 kept. The registration expectation is back in `leak-check-writes.php`: `[400, 'customer_language_not_in_sales_channel', "Shopware's validator also answers: …; the plugin refuses first"]`. Test: `testTheGuardRefusesBeforeShopwaresListeners` (Shopware's listener still runs and sees the refusal already added). CHANGELOG "Fixed" adjusted.
3. **`DbalScopeLookup::mediaOrderChannels()`** is a UNION of three branches. EXPLAIN in shop A (6.7.16.0, MySQL of the image), for the foreign document file:

   | id | select_type | table | type | key | rows |
   |---|---|---|---|---|---|
   | 1 | PRIMARY | d (document) | ref | `fk.document.document_media_file_id` | 1 |
   | 1 | PRIMARY | o (order) | eq_ref | PRIMARY | 1 |
   | 2 | UNION | d | ref | `fk.document.document_a11y_media_file_id` | 1 |
   | 2 | UNION | o | eq_ref | PRIMARY | 1 |
   | 3 | UNION | f (document_file) | const | `uniq.document_file.media_id` | 1 |
   | 3 | UNION | d | const | PRIMARY | 1 |
   | 3 | UNION | o | const | PRIMARY | 1 |
   | 4 | UNION RESULT | <union1,2,3> | ALL | – | – (Using temporary) |

   No branch scans `document`; each starts from a foreign-key or unique index.
4. **Deletes checked once:** see row 14; `CheckedDeletes` marks the write context after the early check allowed its deletes, and all four guards skip `DeleteCommand`s of a marked context.
5. **Every guard before Shopware's delete listeners:** fixed rather than documented (row 14). A layout the limited user created can still be deleted (shop A: create 204, delete 204). Note for extension authors: in this early check a tagged rule's `WriteScope` holds the delete commands of the write only (no inserts of the same write).
6. Handoffs below.

### Verification, review round 1 (final code)

| Run | Integration suite | Leak check |
|---|---|---|
| shop A (fresh container, CI-like) | OK, 13 tests, 75 assertions | exit 0, "No leaks found": 94 read paths, 0 read leaks; endpoint probes 5 refused, 1 skipped (Commercial route); 612 attempts, 604 refused by the plugin, 8 refused as expected, 0 LEAK, 0 INCO, 0 MISS; 113 reachable record types (NOT_WRITTEN 18, mappings without an update 30) |
| shop B (fresh container, CI-like) | OK, 13 tests, 75 assertions | identical counts, exit 0 |

The 8 expected refusals: T4's six 409 notes and the registration (API, Sync: HTTP 400, `MN_CHANNEL_SCOPE__WRITE_DENIED` and `customer_language_not_in_sales_channel`). Deleting the foreign customer: HTTP 400, only the plugin's code. Allowed actions on own records (shop A): as in round 0 (all 200/204) plus deleting an own layout 204.

Unit (`zend.assertions=1`): 161 tests, 1403 assertions, 1 skipped (Commercial review summary): shop A (6.7.16.0), `php:8.2-cli` lowest (`shopware/core` v6.7.14.0) and highest (v6.7.16.2). PHPStan level 8, full config: no errors in shop A, lowest (2.1.0) and highest (2.3.7).

Break runs, round 1:
- unit (lowest container copy): `media_tag` removed from the media rule → `OrderDocumentMediaRuleTest::testTagsAndThumbnailsOfDocumentFilesFollowTheOrder` fails; thumbnails unchecked → same test fails; guard checks marked deletes again → `testDeletesAllowedBeforeShopwaresDeleteListenersAreNotCheckedAgain` fails; allowed deletes not marked → `DeleteGuardSubscriberTest::testAllowedDeletesReachShopwareAndAreMarkedAsChecked` fails; delete check runs no guard → `testDeletesRefusedByAnyGuardStopBeforeShopwaresDeleteListeners` fails.
- leak check (shop B container copy, restored): rule without `media_tag` → `LEAK media_tag create api` and `delete api` (HTTP 204), exit 1; check without the `media_tag` attempts → `MISS media_tag create/delete`, exit 1. The derivation itself showed in this round's first run: `MISS … (belongs to product_sorting|rule|shipping_method|theme, named by the plugin)` for the six types listed under item 1, before they were fixed.

## Notes for later tasks
- Behaviour visible to extensions: the built-in write guard runs at priority 1000 on `PreWriteValidationEvent` (its refusal comes first; every listener and tagged rule still runs). Deletes of limited users are checked before Shopware's delete listeners by every built-in guard and every tagged write rule; a tagged rule sees, in that check, a `WriteScope` with the write's delete commands only.
- **T9, `docs/data-and-privacy.md` line 5** still says the uninstall hasn't been observed. Observed in this task (shop A, round 0): with `--keep-user-data` both tables and their rows stay and the role keeps its privileges, and a reinstall finds the rows; without keeping data both tables (`mn_acl_role_sales_channel`, `mn_cms_page_sales_channel`) are dropped, the role and its privileges stay (Shopware's data, now unrestricted), and a reinstall recreates both tables empty. T9 still owns the final observation on the release content.
- **T8/T9, stated limitation:** the generic state-machine route (`/api/_action/state-machine/{entity}/{id}/state/{transition}`) passes for entities the plugin doesn't limit (Commercial's, other plugins'); only orders, deliveries, payments, captures and refunds are checked.
- Docs (T9): `docs/architecture.md` rule tables and code map need the new rules (media of order documents with translations, tags and thumbnails; cross-selling children; the two channel settings; the channel mapping; tracking; newsletter recipient tags; persona customers; theme translations, files and child themes; tags and prices of shipping methods; rule tags; sorting translations; `StateTransitionGuardSubscriber` in "Paths around the data layer"; `DeleteGuardSubscriber` and the priority); its Limitations row "Product cross-selling assigned products: not checked" is fixed; the "order state transitions … none needed" row is wrong (they ran in the system scope). `docs/testing.md`/README: the coverage rule now also derives mappings and translations of named entities; 612 attempts; the registration expectation stays (Shopware's validator also answers); the customer delete expectation is gone. CI floor: unit 161 tests.
- Not limited, unchanged: currency writes (open owner question).
