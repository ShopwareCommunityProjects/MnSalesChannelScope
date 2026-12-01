# Architecture

How the plugin limits admin users to sales channels: who is limited, how each entity belongs to a sales channel, and where each rule is enforced.

- [Who is limited](#who-is-limited)
- [How each entity belongs to a sales channel](#how-each-entity-belongs-to-a-sales-channel)
- [Where the rules are enforced](#where-the-rules-are-enforced)
- [Channel scope](#channel-scope)
- [Read filter](#read-filter)
- [Write guard](#write-guard)
- [Paths around the data layer](#paths-around-the-data-layer)
- [Shopping Experiences](#shopping-experiences)
- [Promotions](#promotions)
- [Configuration values](#configuration-values)
- [Totals and dashboard](#totals-and-dashboard)
- [Administration](#administration)
- [Limitations](#limitations)
- [Code map](#code-map)

## Who is limited

A user is limited when **every** role they have is limited to sales channels. Their channels are the union of their roles' channels.

| User or caller | Limited? | Why |
|---|---|---|
| Admin user (`admin = true`) | no | admins can do everything, as in Shopware |
| User whose roles all have sales channels | **yes**, to the union of those channels | |
| User with at least one role without sales channels | no | a role without channels means "all channels", as before the plugin |
| Integration (API key) | no | not covered yet |
| Storefront, Store API, CLI | no | not an admin user |
| Work in the system scope (indexing, scheduled tasks, flows, internal reads) | no | runs on behalf of Shopware, not of a user |

Nothing changes for existing setups: until a role gets sales channels, the plugin does nothing.

## How each entity belongs to a sales channel

The principle: **with a scope, you only see what is connected to your sales channels.** Only orders belong to exactly one sales channel. Most other records are shared or linked indirectly, so the rules distinguish **seeing** a record from **changing** it: a record also connected to other channels is read-only, because a change would affect those channels too.

| Entity | Link to the sales channel | Sees it | Changes it |
|---|---|---|---|
| Orders | `order.salesChannelId`, exactly one | its channel is the user's | the same, and it can't move to another channel |
| Order details (line items, deliveries, transactions, addresses, order customer, documents) | through their order | as their order | as their order |
| Their details (delivery positions, downloads, payment captures, refunds and refund positions, document files) | through the order detail they belong to | as their order | as their order |
| Files of order documents (their media records, with translations, tags and thumbnails) | through `document_file` or the document's file columns | as their order | as their order; a document can't take another channel's document file |
| Referral tracking of orders and customers | `salesChannelId` and the tracked order or customer | both are the user's | the same |
| State transitions (order, delivery and payment status history; the transition routes) | the record they point to, by id only | of the user's orders | transitions only of the user's orders, deliveries, payments, captures and refunds; history entries new ones only, never changed |
| Customers | `salesChannelId` (registered in), optional `boundSalesChannelId` | registered in, bound to **or ordered in** one of the user's channels | registered in or bound to one of the user's channels |
| Customer addresses, password recovery links | through their customer | as their customer | as their customer |
| Wishlists and their products | `salesChannelId` of the wishlist | its channel is the user's | the same |
| Sales channels | the channel itself | the user's channels | update only; never create or delete |
| What a sales channel offers (countries, currencies, languages, payment and shipping methods, translations, theme assignment, the customer groups that register there), analytics, product comparison, files, number ranges and document settings per channel | `sales_channel_id`, or the channel that uses it (analytics) | of the user's channels (document settings: also those for all channels, read-only) | of the user's channels |
| Products | `product_visibility`; variants use their parent's | sold in one of the user's channels | sold only in the user's channels; the user's own visibilities can always change |
| Product details (prices, media, visibilities, configurator, cross-selling with its assigned products and translations, downloads, search keywords, translations, category tree and dynamic product group entries) | through their product (cross-selling parts through the cross-selling's product) | as their product | as their product; assigned products must be products the user sees |
| Product reviews, review summaries (Commercial) | `salesChannelId` | its channel is the user's | the same |
| Categories | none; channels point to entry categories (navigation, footer, service) | in a tree of one of the user's channels, plus the ancestors of their entries | belongs to the user's channels only |
| Shopping Experiences | none; derived from what uses the layout | used in one of the user's channels, created by them and unused, or locked | used only within the user's channels |
| Landing pages | `landing_page_sales_channel` | shown in one of the user's channels | shown only in the user's channels |
| Promotions | `promotion_sales_channel` | assigned to one of the user's channels | assigned only to the user's channels; persona customers must be customers the user sees |
| Newsletter recipients and their tags | `salesChannelId` | its channel is the user's | the same |
| Configuration values, SEO URLs and templates, domains | `salesChannelId`, or none for all channels | of the user's channels, and those for all channels | of the user's channels only |
| Themes, their translations, files and child themes | `theme_sales_channel` | all | only when used by the user's channels only |
| Rules, currencies, payment and shipping methods, product sortings | none; they apply to all channels | all | rules: only new ones (with their conditions and tags); currencies (with translations and country roundings), payment and shipping methods (with translations, prices and tags), product sortings (with translations): never |

Customers are the subtle case. A customer registered in channel B who also ordered in channel A is visible to the team of channel A, because they handle that customer's orders in A. Only the team of channel B may change the customer, because the account belongs to channel B.

## Where the rules are enforced

A plugin can't change the ACL itself, but every admin screen, the Admin API and the Sync API go through the data layer:

```mermaid
flowchart LR
    U[Admin user<br/>limited role] --> API[Admin API<br/>AdminApiSource]
    subgraph Plugin
        S[ChannelScope<br/>role → sales channels]
        R[Read rules<br/>EntitySearchedEvent<br/>BeforeEntityAggregationEvent]
        W[Write guards and rules<br/>PreWriteValidationEvent]
        G[Route guards<br/>kernel.controller]
        D[Decorators<br/>raw SQL services]
    end
    API -->|search, read| R
    API -->|insert, update, delete| W
    API -->|special endpoints| G
    API -->|dashboard| D
    R & W & G & D -.asks.-> S
    R & W & G & D --> DB[(Database)]
```

- **Read filter:** filtering in the data layer instead of the UI means a hidden record is also hidden from search, the API and every screen.
- **Write guard:** checks every insert, update and delete before it is written, against the stored record (who it belongs to now) and the payload (who it would belong to afterwards).
- **Route guards and decorators:** a few endpoints bypass the data layer (plain SQL, system scope, raw existence checks). Each needs its own guard; see [paths around the data layer](#paths-around-the-data-layer).

## Channel scope

`ChannelScope::salesChannelIds(Context)` answers one question for every other part: which sales channels may this caller see? It returns a list of ids (hex), or `null` for unrestricted. Roles are loaded through `RoleChannelLoader` (`DbalRoleChannelLoader`, table `mn_acl_role_sales_channel`) once per user and request.

The table maps ACL roles to sales channels. `AclRoleExtension` adds it to the role as the many-to-many association `acl_role.mnSalesChannels`, so the role page loads and saves it with the role.

## Read filter

`ReadFilterSubscriber` listens to `EntitySearchedEvent` and `BeforeEntityAggregationEvent`, which Shopware dispatches for every repository search, id search and aggregation. For a limited user it asks every **read rule** (services tagged `mn_channel_scope.read_rule`, see [extending](extending.md#read-and-write-rules)) for a filter and adds all of them (AND).

The built-in rules are in `ScopeRules`:

| Entity | Filter |
|---|---|
| `sales_channel` | `id IN (user's channels)` |
| `order` | `salesChannelId IN (…)` |
| order details | `order.salesChannelId IN (…)` |
| their details (`OrderDescendantRule`) | through the order detail, e.g. `orderDelivery.order.salesChannelId IN (…)`; refund positions through `orderLineItem.order.` |
| `state_machine_history` (`StateHistoryGuardSubscriber`) | of the `referencedId`s a search asks for, only those of orders, deliveries and transactions of the user's channels; nothing without them |
| `customer` | `salesChannelId IN (…) OR boundSalesChannelId IN (…) OR orderCustomers.order.salesChannelId IN (…)` |
| `customer_address`, `customer_recovery` | the customer rule through `customer.` |
| `customer_wishlist`, `customer_wishlist_product` | `salesChannelId IN (…)`, products through `wishlist.` (`SalesChannelColumnRule`, `ParentChannelRule`) |
| `sales_channel_tracking_order`, `sales_channel_tracking_customer` | `salesChannelId IN (…)` and the order or customer rule through `order.` / `customer.` |
| `media`, `media_translation`, `media_tag`, `media_thumbnail` of order documents (`OrderDocumentMediaRule`) | media that is a document file: through the document's order; other media unchanged |
| `product` | `visibilities.salesChannelId IN (…) OR parent.visibilities.salesChannelId IN (…)` |
| product details | the product rule through `product.` |
| `product_cross_selling_assigned_products`, `product_cross_selling_translation` | the product rule through `crossSelling.product.` / `productCrossSelling.product.` |
| `product_review`, `product_review_summary`, `main_category` | `salesChannelId IN (…)` |
| `category` | entry categories and their ancestors, or `path` contains an entry category (`CategoryTrees`) |
| `cms_page`, `cms_section`, `cms_block`, `cms_slot` | the visible layouts (`CmsPages`), through `pageId`, `section.pageId`, `block.section.pageId` |
| `landing_page` | `salesChannels.id IN (…)` |
| `promotion` and its parts | `salesChannels.salesChannelId IN (…)`, parts through `promotion.` |
| what a sales channel offers (incl. `customer_group_registration_sales_channels`) | `salesChannelId IN (…)` |
| configuration values, SEO URLs and templates, domains, product comparison, files, number ranges and document settings per channel | `salesChannelId IN (…) OR salesChannelId IS NULL`; configuration values also limited to readable domains |

Newsletter recipients and referral tracking use the generic `SalesChannelColumnRule`, the same class other plugins use for their entities; newsletter recipient tags and the tracked order or customer use the internal `ParentChannelRule`.

Associations need extra care: Shopware loads to-many associations (a customer's addresses, an order's line items) without a search event of their own. The subscriber walks the criteria's associations and adds the rules to every to-many association, at any depth. Many-to-one and one-to-one associations are joins and can't take a filter; their entity is filtered whenever it is searched directly.

## Write guard

`PreWriteValidationEvent` carries every command of a write (also Sync API batches, nested writes and versioned writes). The built-in guards check the plugin's own entities; **write rules** (services tagged `mn_channel_scope.write_rule`) are the extension point for other entities.

| Guard | Covers |
|---|---|
| `WriteGuardSubscriber` | orders, customers, sales channels and what they offer, number ranges and document settings per channel, the role mapping, products with cross-selling parts and index entries, reviews, categories, landing pages, configuration values, themes with their translations, files and child themes, rules, currencies, payment and shipping methods, product sortings, persona customers of promotions |
| `CmsGuardSubscriber` | layouts, their sections, blocks, slots and translations; layouts assigned to categories, products, landing pages |
| `PromotionGuardSubscriber` | promotions and everything that belongs to them |
| `WriteRuleSubscriber` | every tagged write rule: order details' details, files of order documents, wishlists, state transition history, newsletter recipients and their tags, referral tracking, other plugins' entities |
| `DeleteGuardSubscriber` | runs the four guards above on the delete commands of a write before Shopware's own delete listeners (`EntityDeleteEvent`, priority 1000); the tagged write rules check deletes again with the whole write |

The guards run on `PreWriteValidationEvent`; `WriteGuardSubscriber` with priority 1000, before Shopware's own write listeners, so its refusal comes first; every other listener and rule still runs (no propagation is stopped). Deletes are checked earlier: some of Shopware's delete listeners read the records through the user's filtered view and failed with misleading errors, so `DeleteGuardSubscriber` runs every guard on the delete commands before them. In that check a tagged write rule sees a `WriteScope` with the write's delete commands only; the rules check every delete again with the whole write in `PreWriteValidationEvent`. The built-in guards mark the delete commands they allowed one by one (`CheckedDeletes`) and don't check them again; a retried write is checked from scratch.

Records inserted in the same write (an order with its line items, a promotion with its sales channel assignment) are checked against each other, so creating them together works. Stored values are read with plain SQL lookups (`DbalScopeLookup`, `DbalCmsUsageSource`, `DbalPromotionSource`, `DbalChannelColumnLookup`).

A refusal is reported as Shopware's write error (HTTP 400; route guards answer HTTP 403):

```json
{ "code": "MN_CHANNEL_SCOPE__WRITE_DENIED", "detail": "Your role may not change this order: the order belongs to another sales channel" }
```

## Paths around the data layer

Some core endpoints check or change records without the events the read filter and write guard hook into. Each one needs its own guard:

| Endpoint | Gap | Guard |
|---|---|---|
| *Log in as customer* (`POST /api/_proxy/generate-imitate-customer-token`) | validates customer and channel with a raw existence check | `ImitateCustomerGuardSubscriber`: own channel, customer registered in or bound to it |
| Settings (`/api/_action/system-config`, `/batch`) | reads and writes configuration values with plain SQL | `SystemConfigGuardSubscriber`, see [configuration values](#configuration-values) |
| Clone (`POST /api/_action/clone/{entity}/{id}`) | reads the source without search events, writes the copy in the system scope | `CloneGuardSubscriber`: the source must be visible; products only when sold in the user's channels only; copies of layouts belong to the user's channels |
| Promotion codes (`/api/_action/promotion/codes/replace-individual`, `add-individual`) | replacing deletes the old codes with plain SQL first | `PromotionGuardSubscriber`: own promotions only |
| Theme assignment and configuration (`/api/_action/theme/...`) | the assignment writes the pending theme with plain SQL and may switch asynchronously; configuration routes check no privilege | `ThemeGuardSubscriber` |
| Dashboard turnover | plain SQL | `ScopedOrderAmountService` |
| Product stream preview (`POST /api/_admin/product-stream-preview/{salesChannelId}`), sales channel files such as robots.txt (`/api/_action/sales-channel-file/{fileFamily}/{salesChannelId}`, list, detail, preview), Advanced Search preview (Commercial, `GET /api/_action/preview-search/search?salesChannelId=`) | work in a storefront context of the given channel, outside the read filter: products, files and search results of any channel | `ChannelParameterGuardSubscriber`: own channels only |
| Switch the customer of an admin order cart (`PATCH /api/_proxy/switch-customer`) | loads the customer in the storefront context: the cart showed another channel's customer with their addresses | `ChannelParameterGuardSubscriber`: own channel, and a customer the user can see |
| State transition history (`/api/search/state-machine-history`) | points to orders, deliveries and transactions by id, without an association a filter could follow; carries the user and an internal comment | `StateHistoryGuardSubscriber`, see [read filter](#read-filter) |
| State transitions (`/api/_action/order/{id}/state/{transition}`, the transaction and delivery routes, the generic `/api/_action/state-machine/{entity}/{id}/state/{transition}`), processing a refund (`/api/_action/order_transaction_capture_refund/{id}`) | Shopware checks the record and then changes the state in the system scope: another channel's state changed (and a history entry was written) although the answer was "not found"; the refund route reads with plain SQL and calls the payment handler | `StateTransitionGuardSubscriber`: orders, deliveries, transactions, captures and refunds of the user's orders only (`MN_CHANNEL_SCOPE__WRITE_DENIED`, 403); entities the plugin doesn't limit pass the generic route |
| Admin search (`POST /api/_admin/search`), Store API proxy, admin order creation | none needed: they read through the repositories | – |
| Import/Export | the presets don't grant it; export jobs run with the user's context, so the read filter applies (not tested end to end) | – |
| Global search with OpenSearch (`POST /api/_admin/es-search`, `SHOPWARE_ADMIN_ES_ENABLED`) | asks the index for the best matches of all channels and filters them afterwards: a limited user's own matches can be crowded out, and the hit counts include other channels | `AdminSearchGuardSubscriber` refuses limited users (`MN_CHANNEL_SCOPE__ROUTE_DENIED`); their search bar uses the database search (`sw-search-bar`) |
| List searches through OpenSearch (feature flag `ENABLE_OPENSEARCH_FOR_ADMIN_API`) | none expected: the read filter is added before Shopware chooses the index; filters on fields the index doesn't hold fall back to MySQL (not tested with the flag on) | – |

## Shopping Experiences

A layout has no sales channel of its own. `CmsPages` derives its channels from what uses it (`DbalCmsUsageSource`, one set of queries per request):

- categories: the channels whose trees hold the category;
- products and variants: their visibilities;
- landing pages: their sales channels;
- default layout settings (`core.cms.default_*`): all channels, or the one they are set for;
- owners: a layout created by a limited user belongs to that user's channels (`mn_cms_page_sales_channel`, recorded in the same transaction). This keeps a new, still unused layout, and a copy of a shared layout, with its team.

Visible: Shopware's locked layouts and layouts with one of the user's channels. Editable: not locked and only the user's channels. In the editor, a shared layout behaves like a locked one.

## Promotions

A promotion belongs to the channels it is assigned to (`promotion_sales_channel`). Shared promotions are read-only; everything that belongs to a promotion (discounts with prices and rules, set groups, individual codes, conditions, persona customers, translations) follows it. A new promotion needs an assignment to one of the user's channels in the same write. Shopware's form for a new promotion has no sales channels, so the administration assigns the user's channels when they save.

Shopware's promotion editor role also allows changing rules, payment and shipping methods (for the rule builder in the promotion conditions). Those apply to all channels: limited users may create new rules with their conditions, but not change existing rules, payment or shipping methods. Currencies apply to all channels too and are refused the same way, whatever privileges the role holds.

## Configuration values

Configuration values (`system_config`) exist per sales channel and for all channels. `ConfigRules` decides from `SettingsDomains` (Shopware's own and those other plugins register):

- **readable:** Shopware's settings (`core.*`) and the storefront's theme bookkeeping, of the user's channels and for all channels (the administration shows those as inherited values), except credentials and installation-wide domains (mailer, store and license, apps, services, updates, usage data, webhooks);
- **editable:** the pages of the *Sales channel settings* preset (basic information, cart, login and registration, newsletter, sitemap), only for the user's own channels.

The settings API reads and writes with plain SQL, so `SystemConfigGuardSubscriber` checks those routes (refusals: HTTP 403, `MN_CHANNEL_SCOPE__SETTINGS_DENIED`); the read filter and write guard apply the same rules to the entity API. A read of a broad domain (`core`) returns every key below it, so the guard also filters the response: keys of hidden domains are removed before they reach the user.

## Totals and dashboard

Shopware stores some totals across all sales channels: on the customer `orderCount`, `orderTotalAmount`, `lastOrderDate` and `reviewCount`, on the product `ratingAverage` and `sales`. For a limited user, `ChannelTotalsSubscriber` replaces them when customers or products are loaded with totals counted in the user's channels (`DbalChannelTotals`, same rules as Shopware). Filtering and sorting by these fields still use the stored totals.

The dashboard's turnover chart comes from `OrderAmountService`, which queries with plain SQL; `ScopedOrderAmountService` decorates it and limits the query for limited users.

## Administration

The administration extensions only help the user; every rule is enforced on the server.

| Component | What it does for limited users |
|---|---|
| `sw-users-permissions-role-detail`, `-role-view-general` | role page: the role's sales channels and the permission presets card |
| `sw-product-detail` | shared products: read-only hint, every field disabled; new products start with the user's channels |
| `sw-category-detail`, `sw-category-view` | shared categories: read-only hint, every field disabled |
| `sw-cms-detail` | shared layouts look like locked ones |
| `sw-promotion-v2-detail` | new promotions get the user's channels |
| `sw-admin-menu`, `sw-settings-index` | *Settings* only with the settings preset, and only the preset's pages; other settings pages redirect to the dashboard |
| `sw-search-bar` | with admin OpenSearch: the database search instead of the search index (Shopware's shorter typing delay for OpenSearch stays) |
| `sw-sales-channel-switch`, `sw-system-config`, `sw-seo-url-template-card`, `sw-settings-seo` | no *All Sales Channels* option; inherited values and default templates load first; settings that only exist for all channels are hidden |

"Every field disabled" works through Shopware's own `acl` service: while a shared record is open, `acl.can()` answers *no* for the module's editor, creator and deleter roles (`registerReadOnlyGuard`), so Shopware's fields disable themselves as for a view-only user.

The screens get the scope from `GET /api/_action/mn-channel-scope/me` (`{ restricted, salesChannelIds, categoryEntryPoints }`) and `GET /api/_action/mn-channel-scope/cms-page/{id}`. Other plugins use the same through `Shopware.Service('mnChannelScope')`, see [extending](extending.md#administration).

## Limitations

The README's [known limitations](../README.md#known-limitations) summarise this list.

| Gap | Effect | Possible fix |
|---|---|---|
| Unrestricted by default ([who is limited](#who-is-limited)) | a user with one role without sales channels, an administrator and every caller outside the Admin API see and change everything; deactivating or uninstalling the plugin lifts every limit at once (roles keep their privileges, see [data and privacy](data-and-privacy.md#deactivating)) | by design; changing who counts as limited is a major version ([compatibility](compatibility.md#the-promise)) |
| Integrations (API keys) | never limited | a channel setting for integrations |
| Commercial features (B2B, Return Management, Subscriptions, Multi-Warehouse) | their entities are not limited | read and write rules per entity |
| Flow Builder, mail sending and previews, document generation, Import/Export (when granted) | not tested end to end; the leak check doesn't probe them | probes in the leak check |
| Rules created by limited users | can't be changed afterwards (rules have no sales channel) | owners like layouts |
| Commercial's Shopping Experience extensions (scroll navigation, quick view, block rules) | not checked | follow their layout |
| Layout list actions (delete, set as default) on shared layouts | offered; refused on save | hide them in the list |
| Category tree actions, product bulk edit, variant generator, list inline edit | not marked read-only; refused on save | mark them in the UI |
| Category child counts | an expand arrow for categories whose children are all hidden | count visible children |
| A limited user given role management (`acl_role:create`, `acl_user_role:create`; no preset grants it) | can create a role without sales channels, assign it to themselves and become unrestricted | refuse role and role-assignment writes for limited users |
| A role whose last sales channel is deleted | becomes unrestricted (the mapping rows go with the channel, and a role without channels means "all channels"). Shopware refuses to delete channels with orders, so this concerns channels without orders, e.g. before go-live | remove or adjust such roles before deleting the channel |
| The generic state transition route (`/api/_action/state-machine/{entity}/{id}/state/…`) for entities the plugin doesn't limit (Commercial's, other plugins') | passes; only orders, deliveries, payments, captures and refunds are checked | a check per entity, or refuse unknown entities |
| Records with an id to another record but no association (like state transitions) | not found by the [leak check](testing.md#leak-check)'s sweep; each needs its own guard | review new core entities per release |
| Settings pages beyond the preset (listing, documents, number ranges, plugin configuration) | only for unrestricted users | open them one by one where they are per channel |
| Filtering and sorting by customer or product totals | uses Shopware's totals across all channels | a per-channel totals table |
| Many-to-one joins | a joined record is shown where another record references it (a review's customer) | accept the label; the record itself stays hidden |
| Other plain SQL endpoints (statistics, reports) | may show figures of all channels | decorate them one by one |
| Performance | the customer rule adds joins per customer search | cache or denormalise if needed |
| Administration components, the preset command `mn:channel-scope:preset`, `bin/expand-preset.js` | not covered by automated tests (the override check only makes sure the Shopware internals the components build on still exist) | component tests |
| Layouts used through products and through the default layout settings (`core.cms.default_*`) | their SQL in `DbalCmsUsageSource` runs in no integration test (unit tests and the leak check only); categories, landing pages and owners are integration-tested | integration tests for both |
| SwagCommercial | its features aren't limited; compatibility is checked by hand before a release, not in CI | Commercial in CI |
| Shopware versions | CI tests 6.7.14.0 and the newest released 6.7; the releases in between aren't tested one by one | |

## Code map

```
src/
  Scope/       ChannelScope, RoleChannelLoader (who is limited), ScopeRules (built-in read rules),
               ConfigRules, SettingsDomains (configuration values)
  Rule/        ReadRule, WriteRule, WriteScope, SalesChannelColumnRule, ChannelColumnLookup: the extension point;
               internal: ParentChannelRule (records that follow a parent), OrderDescendantRule (delivery positions,
               captures, refunds, …), OrderDocumentMediaRule (files of order documents)
  Subscriber/  read filter, write guards (WriteGuard, Cms, Promotion, WriteRule; DeleteGuard runs them before
               Shopware's delete listeners), route guards (incl. StateTransitionGuard), totals
  Category/    CategoryTrees: which categories belong to which channels
  Cms/         CmsPages: which channels a layout belongs to
  Promotion/   PromotionSource: stored promotion facts
  Write/       ScopeLookup: stored channels of records that change; CheckedDeletes: deletes already allowed
  Totals/, Dashboard/                per-channel totals and turnover
  Preset/, Command/                  permission presets
  Controller/                        endpoints for the administration
  Entity/, Extension/, Migration/    role and layout mappings
  Resources/config/presets/          preset files
  Resources/app/administration/      administration extensions and services
bin/expand-preset.js                 regenerates a preset's expanded privileges
tests/Unit/, tests/js/               unit tests (no database needed)
tests/Integration/                   ownership decisions against a real shop
tests/acceptance/                    leak check against a running shop (reads; writes in leak-check-writes.php)
tests/ci/                            CI: test data (seed), override, build and skip checks, version resolver
tests/release/                       release tools (term scanner, rewrite verifier)
```
