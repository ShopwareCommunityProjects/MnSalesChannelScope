# Compatibility policy

Sales Channel Scope (Composer package `mnaczenski/sales-channel-scope`, plugin `MnSalesChannelScope`, PHP namespace `Mn\SalesChannelScope`) follows [semantic versioning](https://semver.org) for its **public API**.

Sales Channel Scope is a foundation to build on, not a project-ready solution: projects verify it for their own setup and limit their own entities, presets and settings pages through the extension points below.

## The promise

- **From 1.0.0 on, the public API below only changes incompatibly in a new major version.** Patch and minor versions never remove or incompatibly change anything listed here (see [Versions](#versions)).
- **Deprecation first:** anything a major version removes or changes incompatibly is first marked `@deprecated` (for things that aren't PHP: named as deprecated in this file) in a minor version released before that major version, with the replacement named in the docblock and the changelog.
- **Guards may become stricter in any version.** What the built-in rules and guards allow a limited user (see [What is not](#what-is-not)) can be narrowed in any version, also in a patch version, when a gap is found. A stricter rule is a fix, not a break, and is named in the changelog. Who counts as limited (every role of the user has sales channels; [architecture](architecture.md#who-is-limited)) only changes in a major version.
- **Support period:** 1.x receives bug and security fixes for 12 months after 2.0.0 is released, on a best-effort basis (no guarantee that a problem is fixed, nor when). 0.x receives no fixes (it never had a binding promise); update to 1.x.
- **Everything not listed here is internal** and may change in any version, also in a patch version.
- **Support and fixes** (answers to questions, bug reports, bug and security fixes) are best effort, without a guaranteed response time or fix; this applies to support and fixes only, not to the API promise above. This is not a warranty; the licence is MIT. How to report a vulnerability: [SECURITY.md](../SECURITY.md).

The public API was reviewed once before 1.0.0; every change from that review is named in the changelog (1.0.0).

## What is public API

Everything marked `Public API: stable within a major version` in its docblock (except members marked `@internal`), plus the contracts below. How to use them: [extending](extending.md).

### PHP

Namespace `Mn\SalesChannelScope`. For services the container builds, the **constructor is internal**: get them from the container (the service id is the class name) and call them; mocking them in tests is fine, subclassing them isn't covered. Classes you construct yourself in your service configuration (`SalesChannelColumnRule`, `PresetDirectory`, `SettingsDomains`) and `WriteScope` (for tests of your write rules) have public constructors; new constructor arguments are only added as optional trailing ones, and the existing ones keep their order and names.

- **Interfaces** (implement them; no method is added to them in a minor version: a new capability gets a new, optional interface):
  - `Rule\ReadRule` (tag `mn_channel_scope.read_rule`): `readFilter(string $entity, array $salesChannelIds): ?Filter`. Called for every search and aggregation of a limited user and every to-many association loaded with it, with the user's sales channel ids (lowercase hex); all rules' filters apply together (AND). The order in which rules are asked is not promised.
  - `Rule\WriteRule` (tag `mn_channel_scope.write_rule`): `deny(WriteCommand $command, WriteScope $scope): ?string`. Called for each command of a limited user's write (entity API, Sync API, versioned and nested writes) before it is executed, in storage format (column names, ids as bytes); a returned reason refuses the whole write with `MN_CHANNEL_SCOPE__WRITE_DENIED`. For a delete command the rule is called twice: first before Shopware's own delete listeners run (`EntityDeleteEvent`, priority 1000) with a `WriteScope` that holds only the write's delete commands, then with the whole write like every other command. A refusal in either call refuses the write: stricter, never looser.
  - `Scope\RoleChannelLoader`: `load(string $userId): array` (role id => list of sales channel ids in hex; an empty list means the role is unrestricted). Change where channels come from by decorating the service id `Mn\SalesChannelScope\Scope\RoleChannelLoader`.
  - `Rule\ChannelColumnLookup`: `channelOf(string $table, string $column, array $primaryKey): ?string`. Inject the service id `Mn\SalesChannelScope\Rule\ChannelColumnLookup` into `SalesChannelColumnRule`.
- **Rule building blocks:**
  - `Rule\WriteScope`: its constructor, `salesChannelIds()`, `isOwn()` (hex or bytes), `ownsAll()`, `commands()`, `insertOf()`, `context()`.
  - `Rule\SalesChannelColumnRule`: its constructor (`entity`, `lookup`, `field` = `salesChannelId`, `column` = `sales_channel_id`, `allowAllChannels` = `false`) and the behaviour described in [extending](extending.md#an-entity-with-a-sales-channel-column): records of the user's channels are visible and changeable, records can't move to another channel, records without a channel are hidden (or, with `allowAllChannels`, visible and read-only). It may become stricter like every guard.
- **Configuration classes:**
  - `Preset\PresetDirectory`: constructor and `path`.
  - `Scope\SettingsDomains`: constructor and `editable`, `readable`, `hidden` (a domain matches the key itself and every key below it). `SettingsDomains::shopware()` is internal: Shopware's own domains are part of the built-in guard.
- **Services:**
  - `Scope\ChannelScope`: `salesChannelIds(Context $context): ?array` (the user's sales channel ids in lowercase hex, `null` for unrestricted: admins, integrations, anything outside the Admin API, system-scope work, users without roles or with a role without channels) and `isRestricted(Context $context): bool`. Constructor and `reset()` are internal; decorate `RoleChannelLoader` instead of `ChannelScope`.
- **Errors:** `Exception\ChannelScopeException`, its factory methods `writeDenied($entity, $reason)`, `settingsDenied($reason)`, `routeDenied($route, $reason)`, the constants and error codes `MN_CHANNEL_SCOPE__WRITE_DENIED`, `MN_CHANNEL_SCOPE__SETTINGS_DENIED`, `MN_CHANNEL_SCOPE__ROUTE_DENIED`, and the HTTP status of a refusal: `403` when a guard refuses a request (routes, settings, endpoints around the data layer); a refused entity or Sync API write is reported inside Shopware's write error, HTTP `400`, with `MN_CHANNEL_SCOPE__WRITE_DENIED` in its `errors`.
- **Constants:** `Tags::READ_RULE`, `Tags::WRITE_RULE`, `Tags::PRESET_DIRECTORY`, `Tags::SETTINGS_DOMAINS` and their values.

### Service tags

- `mn_channel_scope.read_rule`, `mn_channel_scope.write_rule`: rules of other plugins run in addition to the built-in ones; they can only narrow what a limited user reads or writes.
- `mn_channel_scope.preset_directory`: a preset whose name already exists in a directory with a higher tag priority is ignored; the plugin's own directory has priority 100.
- `mn_channel_scope.settings_domains`: domains of all tagged services and Shopware's own apply together; a hidden domain stays hidden even inside a readable one.

### Administration

`Shopware.Service('mnChannelScope')` and its methods with their arguments and results, as listed in [extending](extending.md#administration): `load()`, `loadCmsPage(id)`, `loadPresets()`, `registerReadOnlyGuard(isReadOnly, privileges)`, `canEditCategory(scope, category)`, `foreignChannelIds(scope, product, parent)`, `addSettingsRoutePrefix(prefix)`, `settingsRoutePrefixes()`, `isSettingsRoute(route)`, `isAllowedSettingsRoute(route)`. New fields may be added to the results in minor versions. The administration only helps the user: when a request fails, `load()` and `loadCmsPage()` answer as for an unrestricted user, and the server still enforces every rule. Which settings pages are open to limited users by default (`settingsRoutePrefixes()`) belongs to the built-in guards.

### Admin API

Routes (Admin API, scope `api`), their names and their response fields. New fields may be added in minor versions; fields aren't removed or renamed within a major version.

| Route name | Method and path | Response |
|---|---|---|
| `api.action.mn-channel-scope.me` | `GET /api/_action/mn-channel-scope/me` | `restricted`, `salesChannelIds`, `categoryEntryPoints` (`own`, `foreign`: category ids) |
| `api.action.mn-channel-scope.cms-page` | `GET /api/_action/mn-channel-scope/cms-page/{pageId}` | `restricted`, `editable`, `salesChannelIds` (empty when the layout isn't visible to the user) |
| `api.action.mn-channel-scope.presets` | `GET /api/_action/mn-channel-scope/presets` (needs `acl_role:read`) | list of presets ordered by position, then name: `name`, `label`, `description`, `roles`, `additionalPrivileges` |

### Data and tools

- The role association `acl_role.mnSalesChannels` (the sales channels a role is limited to; only unrestricted users change it). A role without sales channels is unrestricted.
- The preset file format ([presets](presets.md#preset-files)): the keys `name`, `position`, `label`, `description`, `roles`, `additionalPrivileges`, `expandedPrivileges` and their rules. New optional keys may be added in minor versions; no new key becomes required within a major version.
- The names of the built-in presets (`orders`, `products`, `categories`, `marketing`, `cms`, `settings`). What they grant follows Shopware's role definitions and can change in any version (see [presets](presets.md#keeping-presets-up-to-date)).
- The console command `mn:channel-scope:preset <preset> <role>` (role name or id; adds privileges, never removes any).

## What is not

- **The built-in rules and guards** and what they allow: `ScopeRules`, `WriteGuardSubscriber` and the other guard subscribers, `OrderDescendantRule`, `ParentChannelRule`, the rules the plugin registers itself (service ids `mn_channel_scope.rule.*`), Shopware's settings domains (`SettingsDomains::shopware()`), the contents of the built-in presets and the default settings pages of the administration. They can become stricter in any version when a gap is found (see [The promise](#the-promise)).
- Classes marked `@internal`: the storage interfaces and their implementations (`CategoryTreeSource`, `CmsUsageSource`, `PromotionSource`, `ScopeLookup`, `ChannelTotals`, the `Dbal*` classes; their service aliases exist for the plugin's own wiring only), `CategoryTrees`, `CmsPages`, `ConfigRules`, `PermissionPresets`, the subscribers, the controller and command classes (their routes and command name are public, see above), the entity definition and extension classes (the association name is public), `ScopedOrderAmountService`, the migrations and the plugin class (its technical name `MnSalesChannelScope` stays).
- The constructors of the services listed above, and members marked `@internal`.
- Administration component overrides, their markup, CSS classes and snippet keys.
- Database tables (`mn_acl_role_sales_channel`, `mn_cms_page_sales_channel`): use the role association and the API.
- The texts of exception messages and their parameters.

## Versions

- **Patch (1.0.x):** bug fixes, including stricter guards.
- **Minor (1.x):** new features and new extension points. Nothing public is removed or changed incompatibly; guards may become stricter.
- **Major (2.0):** may remove or change public API. Anything removed or changed incompatibly is first marked `@deprecated` in an earlier minor version, with the replacement named in the docblock and the changelog.
- **Support period:** after 2.0.0 is released, 1.x receives bug and security fixes for 12 months, on a best-effort basis (no guarantee that a problem is fixed, nor when). 0.x is not supported.

## Supported Shopware versions

Shopware 6.7.14 and newer 6.7 releases (`composer.json`: `~6.7.14`), PHP 8.2 or newer. Raising the minimum Shopware version is announced in the changelog.

## How compatibility is checked

Every push to `main`, every pull request and every version tag runs `.github/workflows/tests.yml`. CI runs on 6.7.14.0 and the newest released 6.7, resolved on every run; trunk as an early warning. The job names show the version tested.

- **PHPStan (level 8) and the unit tests:** 6.7.14.0 with the lowest dependencies on PHP 8.2, the newest 6.7 with the highest dependencies on PHP 8.3 and 8.4.
- **An installed shop** on both versions (and `trunk`, allowed to fail) with only this plugin active: the integration tests (the ownership of categories, layouts, landing pages and promotions against a real database, each with an allowed and a refused case) and the leak check (`tests/acceptance/leak-check.php`): a limited user tries to read, and to create, change, delete and assign across channels, records of another sales channel and shared records of every record type they can reach; any success fails the job.
- **The administration internals the plugin overrides** (`tests/ci/admin-overrides.json`: 14 components, their methods, computed properties and Twig blocks) are checked against each of these versions. A renamed method or block would make an override silently do nothing; the check fails instead.
- **The administration services** with Node's test runner, the preset files, and the committed administration build against its sources.
- **A run without data can't look green:** a check fails the job when tests were skipped that should have run.

SwagCommercial isn't installed in CI; it is checked by hand before a release.

## Known risks

The plugin builds on Shopware internals where no extension point exists. These are the places to check after a Shopware update:

| Where | Depends on | If it changes |
|---|---|---|
| Read-only records in the administration | `acl.can()` of Shopware's `acl` service is wrapped while a shared record is open | fields stop disabling themselves; the server still refuses the change |
| Sales channel switch | the switch's select block is replaced (no *All Sales Channels* option for limited users) | the option reappears; the server still refuses settings for all channels |
| Settings pages, SEO templates | `sw-system-config.readAll`, `sw-seo-url-template-card.fetchSeoUrlTemplates` load inherited values first | fields can render empty for limited users; caught by the override check if renamed |
| Admin search | `sw-search-bar.adminEsEnable` | limited users would call the OpenSearch route and be refused |
| Settings, clone, theme, customer login, promotion codes | route names (`api.action.core.save.system-config.batch`, `api.clone`, `api.action.theme.assign`, `api.proxy.generate-imitate-customer-token`, …) and the validation event `framework.validation.impersonation.generate-token` | a renamed route is no longer guarded; check the route guards after every Shopware update |
| Dashboard | `OrderAmountService` is decorated | the turnover chart shows all channels |
| Presets | the administration's role definitions | a module needs a privilege the preset lacks; re-run `bin/expand-preset.js` |

Every new Shopware version should also be checked for new endpoints that read or write without the data layer; see [architecture](architecture.md#paths-around-the-data-layer).
