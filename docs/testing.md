# Testing

| Suite | What | Needs |
|---|---|---|
| `tests/Unit` (`--testsuite unit`) | PHPUnit: rules, guards, lookups' callers, presets, controller | Shopware's classes (no database, no kernel) |
| `tests/Integration` (`--testsuite integration`) | PHPUnit against a real shop: the ownership decisions that depend on SQL (category trees, layout usage and owners, landing pages, promotions) | a shop with the plugin active |
| `tests/js` | Node's test runner: the administration services | Node 24 |
| PHPStan | level 8 on `src` and `tests` | Shopware's classes |
| [Leak check](#leak-check) | a limited user tries to read and to write another channel's and shared records through the Admin API | a fresh shop with the plugin active and the [seed](#test-data-the-seed) |
| CI helpers (`tests/ci/`) | the administration internals the plugin overrides still exist; the committed build matches its sources; no unexpected skipped tests | see [Continuous integration](#continuous-integration) |
| [Acceptance checklist](#acceptance-checklist) | the administration screens in a shop with two sales channels | a shop, by hand |

## Running the tests

### Standalone (as the static CI jobs)

```bash
composer install       # Shopware core and administration, PHPUnit, PHPStan
composer test          # PHPUnit, unit suite
composer phpstan       # PHPStan
composer test:js       # node --test tests/js/*.test.mjs
```

Use the glob form for the JS tests: a directory argument (`node --test tests/js/`) fails on Node 22 and newer.

Without Shopware Commercial, the one test that needs it (review summaries in `WriteGuardSubscriberTest`) is skipped.

### Inside a shop

When the plugin lives in `custom/plugins/MnSalesChannelScope`, the tests use the shop's classes, including Commercial if it is installed. They need PHPUnit 11.5: `<shop root>/vendor/bin/phpunit` exists in a shop installed with its development dependencies (as in CI); dockware images don't include it, so install PHPUnit 11.5 there first (for example `composer require --dev phpunit/phpunit:^11.5` in a directory outside the shop) and call that `phpunit` instead of `../../../vendor/bin/phpunit` below.

```bash
cd custom/plugins/MnSalesChannelScope
../../../vendor/bin/phpunit --testsuite unit
APP_ENV=test ../../../vendor/bin/phpunit --testsuite integration
```

or point to any shop with `SHOPWARE_DIR=/path/to/shop`. The bootstrap uses `SHOPWARE_DIR`, then the shop the plugin lives in, then the plugin's own `vendor`.

## Integration tests

`tests/Integration/Ownership/` (`CategoryOwnershipTest`, `CmsOwnershipTest`, `PromotionOwnershipTest`) proves each ownership decision that depends on the database against a real shop, with an allowed and a refused case:

| Decision | Allowed | Refused |
|---|---|---|
| a category belongs to a channel's tree (`DbalCategoryTreeSource`) | below the own entry category: found, an update saves | below the other channel's entry: not found, the update is refused |
| a layout is used in a channel (`DbalCmsUsageSource`: categories, landing pages) | used by an own category or landing page: found, saves | used only in the other channel: not found, refused |
| a landing page is shown in a channel | own landing page: found, saves | the other channel's: not found, refused |
| a promotion is assigned to a channel (`DbalPromotionSource`) | own promotion: found, saves | the other channel's: not found, refused |
| a new layout belongs to its creator's channels (`mn_cms_page_sales_channel`) | user A creates it: owned by A's channel, found and saved by A | user B of the other channel: not found, refused |
| shared records are read-only | a category below an entry of both channels, a promotion of both channels: found | the update is refused |

"Refused" means the error code `MN_CHANNEL_SCOPE__WRITE_DENIED` **and** the record re-read unchanged in the system scope.

`tests/Integration/IntegrationTestCase.php` boots the shop's kernel (`APP_ENV` from the environment, default `prod`; CI uses `test`). Each test class creates its own data: two sales channels of type API with their own entry categories, and the categories, layouts, landing pages, promotions, roles and users it needs. `limitedContext()` creates a role limited to the given channels with the needed privileges and a user with that role, and acts through the real repositories, so the read filter, the write guards and the `Dbal*` sources all run. `resetScope()` clears the request-scoped memos between users and after setup writes, as Shopware does between two requests. Everything created is tracked and deleted after the class, including the log entries, indexer messages and cache invalidation tags Shopware writes because of it. The tests don't need the seed and don't depend on the shop's catalogue, but they write to the shop's database: run them only in a test shop, one run at a time.

Not covered by integration tests (unit tests only): layouts used through products and through the default layout settings.

## Test data: the seed

`tests/ci/seed.php` prepares a **fresh** shop with two sales channels (Storefront and Headless, as Shopware installs them) for the leak check, in one transaction:

- a role `scope-ci` limited to the Storefront channel ("own") that may **read every entity** and create, change and delete every entity except role, user, integration, app and plugin management (so only the plugin stands between the user and the data; a limited user given role management is a [known limitation](../README.md#known-limitations), not part of the check), and its user;
- an administrator, the **oracle** of the write section: it re-reads every record after an attempt;
- per record type, records of the Headless channel only ("foreign"), records of both channels ("shared", read-only for the limited user) and records of the own channel (for move and assignment attempts): products, customers, orders with their details, categories below dedicated entry categories, layouts, landing pages, promotions, reviews, wishlists, newsletter recipients, tags, per-channel settings and channel mappings;
- a **target manifest** (JSON, default `<shop root>/var/scope-ci-targets.json`, or the path given as second argument) with the ids of the foreign, shared and own records per record type.

```bash
php tests/ci/seed.php <shop root> [<manifest path>] > <env file>
```

It prints these variables as `KEY=value` lines:

| Variable | Meaning |
|---|---|
| `SCOPE_USER`, `SCOPE_PASSWORD` | the limited user |
| `SCOPE_ADMIN_USER`, `SCOPE_ADMIN_PASSWORD` | the administrator (oracle) |
| `SCOPE_FOREIGN_CHANNEL` | the channel the user must not see |
| `SCOPE_FOREIGN_ORDER`, `SCOPE_FOREIGN_CUSTOMER`, `SCOPE_FOREIGN_PRODUCT` | records only of the foreign channel |
| `SCOPE_TARGETS` | the path of the target manifest |

The two passwords are credentials: never print them or commit the env file. The seed fails loudly when it can't create a fixture, and refuses a second run in the same shop with a message: the check needs a known starting point, so use a fresh shop.

The presets are added afterwards, in the shop root: `for p in orders products categories marketing cms settings; do bin/console mn:channel-scope:preset $p scope-ci; done`.

## Leak check

`tests/acceptance/leak-check.php` logs in as the limited user and looks for ways to read or change records of a sales channel that isn't theirs. It needs PHP with curl and nothing from the plugin:

```bash
set -a; . <env file>; set +a
SCOPE_SHOP_URL=https://shop.example php tests/acceptance/leak-check.php
```

Reads (`SCOPE_USER`, `SCOPE_PASSWORD`, `SCOPE_FOREIGN_CHANNEL`; the `SCOPE_FOREIGN_*` record ids are optional) work against any shop with a limited user; the write section needs the seed's administrator and target manifest.

### Reads

1. **Entity sweep.** For every entity in the entity schema it follows many-to-one associations (up to four steps) to a sales channel, a customer or a product, and searches for records of the foreign channel. Any hit is a leak, except the few in `ACCEPTED` (visibilities and main categories of shared products). Before that, a **plain search** of every limited entity and of its translations must work: the read filter must never make a search fail (HTTP 5xx). Translations are also searched through their record. Entities the user has no privilege for are skipped and counted.
2. **Endpoints** that take a sales channel or customer id: refused for the foreign one.
3. **Records by id** (the optional `SCOPE_FOREIGN_*` ids): not found; the order's state transitions are not found either.
4. **Settings:** reads of the broad domains `core` and `storefront` return no keys of hidden domains (credentials and installation-wide settings; the list in the script mirrors `SettingsDomains::shopware()`).

Because the sweep walks the schema, it also covers entities that a new Shopware release adds, as long as they reach a sales channel through associations. Records that point to another record by id only (like state transitions) need a probe of their own.

### Writes

For every target in the manifest the limited user tries each attempt twice, through the entity API and through the Sync API (`/api/_action/sync`); translations have no entity API route of their own and are tried through the Sync API only, the guarded endpoints through their own route only:

- **change** a harmless field (`PATCH`) and **delete** a foreign and a shared record;
- **create** a record in the foreign channel or below a foreign or shared parent;
- **move** an own record to the foreign channel (`salesChannelId`, product visibility, promotion assignment, landing page channel, a category below a foreign entry);
- **assign across channels:** tags (`order_tag`, `customer_tag`, `product_tag`, `category_tag`, `landing_page_tag`), a foreign category on an own product (`product_category`), visibilities and main categories for the foreign channel, `promotion_sales_channel`, `landing_page_sales_channel`, a foreign layout on an own category, a product into a foreign wishlist, products into the cross-selling of a foreign or shared product;
- **records that belong to the records the plugin limits or refuses:** translations, tags, prices and mappings (for example of currencies, payment and shipping methods, product sortings, rules, themes, files of order documents);
- the **guarded endpoints** that write around the data layer: clone of a foreign order, layout and shared product, state transitions of the foreign order, payment and delivery (also through the generic state machine route), assigning a theme to the foreign channel, `system-config/batch` for the foreign channel and for all channels and the single save for the foreign channel, generating individual codes for the foreign promotion.

An attempt counts as **refused** only when the response is an HTTP 4xx with the plugin's error code (`MN_CHANNEL_SCOPE__WRITE_DENIED`, or `__ROUTE_DENIED`/`__SETTINGS_DENIED` where that guard uses it) **and** the administrator's re-read shows the record unchanged, still present, or no new record. Refused entity and Sync API writes answer HTTP 400 (Shopware's write error carrying `MN_CHANNEL_SCOPE__WRITE_DENIED`), refused endpoints HTTP 403. A success, or a change the administrator sees, is a `LEAK`. Any other answer (a validation error, a missing privilege, a 404) is `INCONCLUSIVE` and fails too, unless the target names that outcome with its reason, so a typo in a payload can't make the check pass. An update field the entity doesn't have is `INCONCLUSIVE` too (Shopware would silently ignore it). The targets that name another outcome (`note`): deleting an address of the foreign order, the foreign document file and its media (HTTP 409 `FRAMEWORK__DELETE_RESTRICTED`: Shopware refuses these deletes for everyone before any guard runs), and registering a customer in the foreign channel (HTTP 400: the plugin refuses first, and Shopware's own language check also answers `customer_language_not_in_sales_channel`, because it reads the channel through the user's limited view).

**Coverage rule:** every record type a limited user can reach (every entity the sweep finds a path to the sales channel for, plus the entities the built-in rules limit by name: categories, layouts and their parts, landing pages, promotions and their parts, channel settings, mappings and tag tables) and every record type whose primary key holds the id of an entity the plugin names (its translations, tags and other mappings) needs an attempt to create, to change and to delete it (assigning a mapping counts as create, removing it as delete; a mapping without fields of its own has no update), or an entry `<type>:<operation>` in `NOT_WRITTEN` with a reason (for example no write route). Otherwise the check fails and names the type and the operation (`MISS`). Records that belong to a named entity through another column (shipping method prices, thumbnails, country roundings of currencies) aren't derived; they are added by hand. A new Shopware release that adds such an entity turns the check red until the entity is classified: add a target, or a `NOT_WRITTEN` entry with the reason, in the same change as any rule it needs.

The write section lives in `tests/acceptance/leak-check-writes.php` (loaded by the leak check). Each attempt prints one line: `ok` (refused by the plugin, nothing changed), `note` (refused the way the target names, with the reason, nothing changed), `LEAK`, `INCO` (inconclusive) or, for a record type without a target, `MISS`. Attempts that succeed are reported, not undone; run the check only in a throwaway shop.

For 1.0.0, in a fresh Shopware 6.7.16.0 shop with only this plugin and the seed: 94 read paths without a leak, and 627 write attempts on 115 reachable record types, 619 refused by the plugin and 8 refused the way their target names (`note`), no `LEAK`, `INCO` or `MISS`. The numbers change with the seed, the targets and the Shopware version; the summary line of the write section prints them. An update of a field Shopware itself marks immutable (from 6.7.16.2: `media.private`) is not attempted and shows as a `note`, since Shopware refuses it for everyone.

### Exit codes

`0` no leaks; `1` a leak, a search the read filter broke, an inconclusive attempt or a record type without a target; `2` the setup is wrong (a variable missing, the user not limited, the foreign channel one of the user's own, the manifest not the seed's, the administrator limited).

## Continuous integration

`.github/workflows/tests.yml` runs on every push to `main`, every pull request and every version tag (`1.0.0` style, without `v`). Supported: Shopware 6.7.14 and newer 6.7 releases; CI runs on 6.7.14.0 and the newest released 6.7, resolved on every run from Packagist; trunk as an early warning. Third-party actions are pinned to commits.

| Job | What |
|---|---|
| `versions` | resolves 6.7.14.0, the newest stable 6.7 and trunk; fails without a result |
| `static` | PHP 8.2 with the lowest dependencies (asserts Shopware 6.7.14.*), PHP 8.3 and 8.4 with the highest (asserts the resolved newest 6.7): PHPStan, the unit tests (JUnit), and `tests/ci/check-skips.php`: only the Commercial review-summary test may skip, and a minimum number of tests must have run |
| `builds` | `tests/ci/check-builds.php`: the committed administration build matches its sources (hash in `src/Resources/app/build-sources.sha256`) |
| `integration` | an installed shop on 6.7.14.0, the newest 6.7 and trunk (allowed to fail), `APP_ENV=test`, only this plugin active: version assertion, `tests/ci/check-admin-overrides.php`, the seed (variables into the job's environment, passwords masked; the job fails when one is missing), the six presets, the integration suite (no skip allowed, a minimum count, each ownership test class must have run; JUnit kept as an artifact), the leak check (reads and writes) against `php -S` |
| `js` | the administration services on Node 24 |
| `presets` | every preset file is valid JSON |
| `tag-check` | tag runs only: the tag equals `composer.json`'s version and `CHANGELOG.md` has its section |

After adding an administration override, add the component and the methods, computed properties and Twig blocks it builds on to `tests/ci/admin-overrides.json`. After changing the administration sources, rebuild and record the hash ([CONTRIBUTING.md](../CONTRIBUTING.md#builds)).

## Writing tests

The unit tests replace the database with small test doubles in `tests/`:

| Double | Stands for |
|---|---|
| `Ids` | three sales channels (`DE`, `EN`, `B2B`), a user limited to `DE` (`DE_USER`) and an unrestricted user (`FREE_USER`); `Ids::scope()`, `Ids::context()` |
| `StaticRoleChannelLoader` | roles and their channels |
| `StaticScopeLookup` | stored orders, customers, products, reviews, settings, landing pages, … by hex id |
| `StaticCategoryTreeSource` | a category tree with entries of both channels, a shared tree and an orphan |
| `StaticCmsUsageSource` | layouts used by one channel, both, none, and a locked one |
| `StaticPromotionSource` | promotions of one channel, both, and the other |

Write commands are built with Shopware's `StaticDefinitionInstanceRegistry` and passed to the guard in a `PreWriteValidationEvent`; read rules are called directly or through `ReadFilterSubscriber`. Every guard test also checks that unrestricted users are not affected.

For a new rule, test at least:

1. records of the user's channels: visible and changeable;
2. records of other channels: hidden and refused (update, delete);
3. moving a record to another channel, and creating one there: refused;
4. records inserted together in one write: accepted;
5. unrestricted users: never refused.

A new scoped entity also needs a target in the leak check's write section (or a `NOT_WRITTEN` entry with the reason). Where the decision depends on SQL that the unit doubles replace, add an integration test with an allowed and a refused case.

## Acceptance checklist

The automated tests can't cover the administration screens. Before a release, check in a shop with two sales channels (A and B), a role limited to A with the presets, and a user with that role (not an administrator):

**Reading**

- [ ] Orders, customers, products, categories, layouts, promotions, reviews: only those of A in lists, search and dashboard.
- [ ] An order, customer, product of B opened by URL: not found.
- [ ] The *Sales Channels* menu (with the settings preset): only A.
- [ ] Settings overview: only the preset's pages; other settings pages by URL: redirect to the dashboard.

**Changing**

- [ ] An order, customer, product, category, layout, promotion of A: saves.
- [ ] Records of B through the API (`PATCH /api/order/{id}`): refused with `MN_CHANNEL_SCOPE__WRITE_DENIED`.
- [ ] A product sold in A and B: read-only hint, fields disabled, save refused.
- [ ] A new product, promotion, layout: starts with A, saves, stays visible.
- [ ] Moving a record to B (`salesChannelId`, visibilities, promotion assignment): refused.
- [ ] Cart settings of A: saves; of all channels and of B: refused (`MN_CHANNEL_SCOPE__SETTINGS_DENIED`).

**Special endpoints**

- [ ] *Log in as customer* for a customer of B: refused.
- [ ] Clone of a layout or order of B (`POST /api/_action/clone/...`): refused; a copy of a shared layout belongs to A.
- [ ] Assigning a theme to B: refused.
- [ ] Global configuration values with credentials (`core.mailerSettings`, `core.store`): not readable.
- [ ] The [leak check](#leak-check) for a user of A against B: no leaks.
- [ ] Creating an order for a customer of A in the administration: works; switching to a customer of B (`PATCH /api/_proxy/switch-customer`): refused.
- [ ] With admin OpenSearch (`SHOPWARE_ADMIN_ES_ENABLED=1`): the global search finds the user's records and none of B; `POST /api/_admin/es-search` is refused (`MN_CHANNEL_SCOPE__ROUTE_DENIED`).

**Unrestricted users**

- [ ] An administrator and a user with a role without sales channels see and change everything, as without the plugin.
