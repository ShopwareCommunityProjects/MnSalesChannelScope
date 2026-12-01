# Public API review before 1.0.0 (FEAT-0001, T7)

Reviewed 2026-11-30 at `909ab72` (T1 committed; T2, T3, T4, T5 in progress in the same tree, none of their files touched). Scope: every item of `docs/compatibility.md` and `docs/extending.md#public-api` (as of 0.12.2), the administration service (`src/Resources/app/administration/src/service/public-api.js` and the modules it re-exports), the three Admin API routes and their response fields (`src/Controller/ChannelScopeController.php`), `acl_role.mnSalesChannels`, the preset file format, the error codes and their HTTP status, the service aliases in `src/Resources/config/services.php`, and every PHP class in `src/` (51 classes and interfaces, part B).

Review questions per item (architecture.md, *R9, R14*):

1. **Stable:** can it be kept stable for a whole major version?
2. **Too much:** is a constructor, method, constant or field promised (or left ambiguous) that should be internal?
3. **Interfaces:** may an interface need new methods, and how is that promised?
4. **Still true:** are the statements still true (package name, CI, range, support)?
5. **Matches code:** does the promise match the code?

Verdicts (as in the sibling plugins' reviews): **keep** (no change), **clarify** (wording only, nothing narrowed or widened that was relied on), **narrow** (a promise or an ambiguous public member becomes explicitly internal; doc and docblock only), **widen** (something already relied on or documented elsewhere becomes explicitly promised; doc and docblock only), **change code** (changes code or behaviour an extension or an API client could observe; waits for the owner, Open question 4).

## Result

- **No `change code` item.** Nothing in `src/` changed apart from class and member docblocks; no PHP signature, route, field, error code, service id or administration file changed. Open question 4 has nothing to decide (part *Change code* lists what was considered and why it isn't proposed).
- **Markers:** every class carries either `Public API: stable within a major version (docs/compatibility.md).` (11) or `@internal` (40; 9 before the review). Public: `Tags`, `Rule\ReadRule`, `Rule\WriteRule`, `Rule\WriteScope`, `Rule\SalesChannelColumnRule`, `Rule\ChannelColumnLookup`, `Preset\PresetDirectory`, `Scope\SettingsDomains`, `Scope\ChannelScope`, `Scope\RoleChannelLoader`, `Exception\ChannelScopeException`.
- **Narrow (doc and docblock only):**
  - Constructors of the services the container builds are internal; `ChannelScope`'s constructor and `reset()` carry `@internal` (only `salesChannelIds()` and `isRestricted()` are public; decorate `RoleChannelLoader`, not `ChannelScope`).
  - `SettingsDomains::shopware()` is `@internal`: Shopware's own domains are a built-in guard setting and must be allowed to become stricter in any version.
  - The storage interfaces aliased in `services.php` (`CategoryTreeSource`, `CmsUsageSource`, `PromotionSource`, `ScopeLookup`) and `ChannelTotals` are `@internal`: they exist so unit tests can use static doubles; their aliases are for the plugin's own wiring.
  - `ParentChannelRule` and `OrderDescendantRule` are `@internal` (built-in rules; `ParentChannelRule`'s docblock showed an `acme.*` registration example, now the plugin's own registration). `ParentChannelRule` can be made public in a 1.x minor if an extension needs it (widening is never a break; narrowing after 1.0.0 would be).
  - `AclRoleExtension` (and its `FIELD` constant) and `AclRoleSalesChannelDefinition` are `@internal`: the association name `acl_role.mnSalesChannels` is the contract.
  - The plugin's own rule service ids (`mn_channel_scope.rule.*`) and the texts of exception messages and their parameters are not promised.
- **Widen (doc and docblock only):**
  - `ChannelScope::isRestricted()` (a one-line wrapper of `salesChannelIds() !== null`, used by the guards; cheap to keep).
  - The constructors of `SalesChannelColumnRule`, `PresetDirectory`, `SettingsDomains` (extensions build them in their service configuration; argument order and names, since PHP config uses positional and XML/PHP named arguments) and `WriteScope` (tests of a `WriteRule` build one), with the rule "new arguments only optional and trailing".
  - HTTP status of a `ChannelScopeException` and its three factory methods: `403` for refused requests; a refusal inside a write (entity or Sync API) is reported in Shopware's write error, HTTP `400` (corrected in T9: refused entity writes always answered 400).
  - Route names and response fields of the three routes, including the `/presets` fields and its `acl_role:read` requirement (the administration service relies on them).
  - The built-in preset names (`orders`, `products`, `categories`, `marketing`, `cms`, `settings`) and the console command `mn:channel-scope:preset <preset> <role>` (README and CI use them); what the presets grant stays outside the promise.
- **Clarify:** binding promise (replaces "semver from 1.0, 0.x may break", ADR-0007 → ADR-0009); deprecation rule; "guards may become stricter in any version" kept and spelled out (part C, question 6); who counts as limited only changes in a major version; no new methods on public interfaces in minor versions; support period (R14), 0.x unsupported, best effort; package name `mnaczenski/sales-channel-scope`; supported range and CI wording per the convention; the administration answers as unrestricted when its requests fail (UI only); `extending.md`'s refusal advice (use `routeDenied` for endpoints, not `writeDenied`).
- **Changelog:** `CHANGELOG.md` `## 1.0.0` names the review and every item above.
- **ADRs:** ADR-0009 (binding promise, 12-month 1.x support) supersedes ADR-0007.

## Change code

None proposed. Considered and **not** proposed (each would change code or observable behaviour without a PRD need; kept and documented instead):

| Considered | Why not |
|---|---|
| Make `ChannelScope`, `ChannelScopeException` and the controller `final` | Would break anyone who subclassed them in 0.x; the docs now say subclassing isn't covered, which gives the same freedom without a code change. |
| Add `position` (and `expandedPrivileges`) to `GET …/presets` | The list is already ordered; adding a field is allowed in any minor version later, so there is no reason to do it before the freeze. |
| Require a privilege for `GET …/me` and `…/cms-page/{id}` | They only tell the current user about their own limit and about layouts they can already see; the administration calls them for every user, so an ACL would break the screens of users without that privilege. |
| Let `load()`/`loadCmsPage()` fail closed in the administration | The administration is UX only (ADR-0006); failing closed would lock users out of screens on a network error while the server still enforces everything. |
| Rename the route names or error codes to a common prefix | They are consistent already (`api.action.mn-channel-scope.*`, `MN_CHANNEL_SCOPE__*`); renaming is a break for no gain. |
| Move `SettingsDomains::shopware()` into `ConfigRules` | Would remove a public static method that extensions might call; marking it `@internal` gives the same freedom. |

## A. docs/compatibility.md and docs/extending.md, item by item

### Policy

| Item (0.12.2 wording) | Verdict | Reason |
|---|---|---|
| "semver for its public API from 1.0 on. Until then (0.x), minor versions may change the public API" | clarify | Q4: replaced by *The promise*: binding from 1.0.0, deprecation in a minor first, 0.x unsupported, 1.x 12 months after 2.0.0, best effort for support and fixes, MIT/no warranty (R9, R14, ADR-0009). |
| Package identity (not stated) | clarify | `mnaczenski/sales-channel-scope` (T1); plugin `MnSalesChannelScope`, namespace `Mn\SalesChannelScope` unchanged. |
| "Stable for extensions (changes are noted in the changelog)" (extending.md) | clarify | Points to compatibility.md as the binding list; extending.md's table now lists the same items. |
| Class markers (none; 9 classes `@internal`) | clarify | Every class marked (part B); compatibility.md: "Everything marked `Public API: stable…` (except members marked `@internal`), plus the contracts below". |

### PHP

| Item | Used by | Verdict | Reason |
|---|---|---|---|
| `Tags` and its four constants | extending.md examples, `services.php` | keep | Constant names and values (`mn_channel_scope.read_rule`, `.write_rule`, `.preset_directory`, `.settings_domains`) promised. |
| `Rule\ReadRule` | extending.md example | keep + clarify | Q3: an added method breaks every implementer. Rule: no new methods in minor versions; a new capability gets a new, optional interface. Contract stated: ids are lowercase hex (`ChannelScope` lowercases), filters AND-combined, called for searches, aggregations and loaded to-many associations; rule order not promised. |
| `Rule\WriteRule` | extending.md example, `StateHistoryGuardSubscriber` | keep + clarify | Same interface rule. Contract: commands in storage format, the first reason refuses the whole write with `WRITE_DENIED` (`WriteRuleSubscriber`). |
| `Rule\WriteScope` | every write rule | keep + widen | Q2: its constructor was ambiguous ("construction" named in architecture.md). Widened for tests of rules, with the optional-trailing rule; all six methods promised (`isOwn()` accepts hex or 16 bytes, as the code does). |
| `Rule\SalesChannelColumnRule` | extending.md, newsletter recipients and wishlists | keep + widen | Constructor options (`field`, `column`, `allowAllChannels`) were documented in extending.md but not in compatibility.md; now promised with order and names. What it allows may become stricter (it is a guard). |
| `Rule\ChannelColumnLookup` | `SalesChannelColumnRule` argument | keep + clarify | Q3: implemented by extensions only as test doubles; same interface rule. The service id is the alias to `DbalChannelColumnLookup` (internal). The implementation validates table, column and key names before building SQL (checked). |
| `Preset\PresetDirectory` | extending.md | keep | Constructor and `path`. |
| `Scope\SettingsDomains` | extending.md | keep + narrow | Constructor and its three lists promised; `shopware()` narrowed (see *Result*). |
| `Scope\ChannelScope::salesChannelIds()` | extending.md (plain SQL) | keep + narrow + widen | Q2: only this method was named; the class has a public constructor, `isRestricted()` and `reset()`. Constructor and `reset()` internal; `isRestricted()` widened. Semantics of `null` (who is unrestricted) stated; changing who counts as limited is a major change (ADR-0002, ADR-0009). |
| `Scope\RoleChannelLoader` | extending.md (decorate) | keep + clarify | Had no class docblock; now has one with the marker and the interface rule. Return shape: role id => list of hex ids, empty list = unrestricted role; no roles = unrestricted (`ChannelScope`). Results are cached per user and request (`kernel.reset`). |
| `Exception\ChannelScopeException` and its codes | extending.md, every guard | keep + widen | Codes and constants were promised; factory methods and the HTTP status (403 for refused requests, 400 inside Shopware's write error for refused entity writes) now too; messages and parameters not. Had no class docblock. |

### Service tags

| Item | Verdict | Reason |
|---|---|---|
| `mn_channel_scope.read_rule` / `.write_rule` | keep + clarify | Extension rules run in addition to the built-in ones and can only narrow. The built-in `ScopeRules` has priority 100; priority doesn't matter for AND-combined filters, so it isn't promised. |
| `mn_channel_scope.preset_directory` | keep | Priority semantics (higher wins, the plugin's own 100) promised, as before. |
| `mn_channel_scope.settings_domains` | keep + clarify | All tagged sets plus Shopware's apply together; hidden wins over readable (`ConfigRules`). |

### Administration (`Shopware.Service('mnChannelScope')`)

| Method | Verdict | Reason |
|---|---|---|
| `load()` | keep + clarify | Result `{ restricted, salesChannelIds, categoryEntryPoints: { own, foreign } }`, cached per login; on a failed request it resolves as unrestricted (UI only, ADR-0006). |
| `loadCmsPage(id)` | keep + clarify | `{ restricted, editable, salesChannelIds }`; same failure behaviour. |
| `loadPresets()` | keep | Fields as the `/presets` route; `[]` on failure. |
| `registerReadOnlyGuard(isReadOnly, privileges)` | keep | Wraps `acl.can()` (a Shopware internal, listed under *Known risks*); returns the remover. |
| `canEditCategory(scope, category)`, `foreignChannelIds(scope, product, parent)` | keep | Pure helpers mirroring `CategoryTrees` and the product rule; stable inputs and outputs. |
| `addSettingsRoutePrefix()`, `settingsRoutePrefixes()`, `isSettingsRoute()`, `isAllowedSettingsRoute()` | keep + clarify | The default prefixes are a built-in guard setting (may become stricter); the functions are promised. |
| new methods on the frozen service object | clarify | Allowed in minor versions (adding a method breaks no caller). |

The administration sources weren't changed (their build hash is recorded by T5).

### Admin API routes

| Item | Verdict | Reason |
|---|---|---|
| `GET /api/_action/mn-channel-scope/me` | keep + widen | Route name `api.action.mn-channel-scope.me`; fields `restricted`, `salesChannelIds`, `categoryEntryPoints.own/foreign`. No ACL (see *Change code*). |
| `GET /api/_action/mn-channel-scope/cms-page/{pageId}` | keep + widen | Route name; fields `restricted`, `editable`, `salesChannelIds` (empty when the layout isn't visible). |
| `GET /api/_action/mn-channel-scope/presets` | keep + widen | Route name, `acl_role:read`, ordering (position, then name), fields `name`, `label`, `description`, `roles`, `additionalPrivileges`. |
| "their response fields" | clarify | New fields may be added in minors; none removed or renamed within a major. |

### Data and tools

| Item | Verdict | Reason |
|---|---|---|
| `acl_role.mnSalesChannels` | keep + clarify | Only unrestricted users change it (`WriteGuardSubscriber`); a role without channels is unrestricted. The PHP classes behind it are internal. |
| Preset file format | keep + clarify | Keys and rules as in presets.md (name = file name, `[a-z0-9_-]`, `en-GB` label required, `position` default 1000); new optional keys allowed in minors, no new required key within a major. |
| Built-in preset names (not listed) | widen | README and CI apply them by name; contents follow Shopware and can change any time. |
| `mn:channel-scope:preset <preset> <role>` (not listed) | widen | Documented in README and used by CI; role name or id; only adds privileges. |
| Database tables | keep | Not public (unchanged). |

### What is not, Versions, range, CI, known risks

| Item | Verdict | Reason |
|---|---|---|
| "The built-in guards, lookups and `ScopeRules` … can become stricter in any version" | keep + clarify | Now lists every built-in kind (part C, question 6). |
| "Administration component overrides and their markup" | keep | Snippet keys and CSS classes added. |
| Versions (not stated) | clarify | Patch 1.0.x (fixes, incl. stricter guards), minor 1.x, major 2.0 with deprecation first; support period. |
| Supported range `~6.7.14` | clarify | PHP 8.2 or newer added (composer.json). |
| CI ("Every push and pull request", "lowest and highest", "6.7.14.0, 6.7.16.0 and trunk") | clarify | Q4: outdated. Now the convention wording ("CI runs on 6.7.14.0 and the newest released 6.7, resolved on every run; trunk as an early warning") and the jobs as architecture.md fixes them for T5 (static, integration with the integration suite and the write-aware leak check, override check, JS on Node, presets, builds, skip check, tag check). T9 checks the wording against the built workflow. |
| Known risks table | keep | Still true; unchanged. |

## B. Classes

Cross-check: `find src -name '*.php' -not -path '*/Resources/*'` → 51 files; after the review every file has exactly one class-level marker (`grep -rl "Public API: stable" src` → 11, `grep -rlE '^ \* @internal' src` → 40). Every class named in compatibility.md or extending.md exists in `src/` (grep of the backticked names, 27 found, none missing), and every class with the public marker is listed in compatibility.md.

| Class | Before | After | Note |
|---|---|---|---|
| `Tags` | — | public | |
| `Rule\ReadRule`, `Rule\WriteRule`, `Rule\ChannelColumnLookup` | — | public | interface rule in the docblock |
| `Rule\WriteScope`, `Rule\SalesChannelColumnRule` | — | public | constructor rule in the docblock |
| `Preset\PresetDirectory`, `Scope\SettingsDomains` | — | public | `shopware()` `@internal` |
| `Scope\ChannelScope` | — | public | constructor, `reset()` `@internal` |
| `Scope\RoleChannelLoader`, `Exception\ChannelScopeException` | — (no docblock) | public | docblock added |
| `Category\CategoryTrees`, `Cms\CmsPages`, `Scope\ConfigRules`, `Scope\ScopeRules` | — | internal | built-in logic |
| `Category\CategoryTreeSource`, `Cms\CmsUsageSource`, `Promotion\PromotionSource`, `Write\ScopeLookup`, `Totals\ChannelTotals` | — | internal | storage interfaces |
| `Category\DbalCategoryTreeSource`, `Cms\DbalCmsUsageSource`, `Promotion\DbalPromotionSource`, `Rule\DbalChannelColumnLookup`, `Scope\DbalRoleChannelLoader`, `Totals\DbalChannelTotals`, `Write\DbalScopeLookup`, two migrations | internal | internal | unchanged |
| `Rule\OrderDescendantRule`, `Rule\ParentChannelRule` | — | internal | built-in rules |
| 13 subscribers in `Subscriber\` | — | internal | guards and filters |
| `Command\ApplyPresetCommand`, `Controller\ChannelScopeController` | — | internal | command name and routes are public |
| `Entity\AclRoleSalesChannelDefinition`, `Extension\AclRoleExtension` | — | internal | association name is public |
| `Dashboard\ScopedOrderAmountService` | — | internal | docblock no longer calls the plugin a POC |
| `MnSalesChannelScope` | — (no docblock) | internal | technical name stays |

`@internal` on classes and members only reaches PHPStan's internal-usage rule outside the root namespace `Mn`; PHPStan level 8 reports no errors (see *Verification*).

## C. Review questions from architecture.md

1. **Can each item stay stable for a major?** Yes for every item kept public. The risk sits in Shopware, not in the API: the interfaces take Shopware's `Filter`, `WriteCommand` and `Context`; if Shopware changes those types in 6.8, that is a Shopware major and a new plugin major anyway (6.8 is out of scope, PRD).
2. **`ChannelScope` beyond `salesChannelIds()`:** constructor and `reset()` internal, `isRestricted()` public.
3. **`WriteScope` construction:** public for tests, optional trailing arguments only.
4. **`SalesChannelColumnRule` constructor options:** public (documented since 0.11.0), order and names fixed.
5. **`ChannelColumnLookup` implementations:** allowed (test doubles); no method added in a minor. **`ReadRule`, `WriteRule`, `RoleChannelLoader`:** no new methods in a minor; a new capability gets a new, optional interface (e.g. a `ReadRule` that also wants the context would be a second interface checked with `instanceof`).
6. **Storage interfaces aliased in `services.php`:** internal (`CategoryTreeSource`, `CmsUsageSource`, `PromotionSource`, `ScopeLookup`, plus `ChannelTotals`). An extension that decorates them relies on internals.
7. **Does "guards may become stricter in any version" cover every built-in?** Yes, stated explicitly: `ScopeRules`, `WriteGuardSubscriber` and the other guard subscribers, `OrderDescendantRule`, `ParentChannelRule`, the plugin's own `SalesChannelColumnRule` registrations, `SettingsDomains::shopware()`, the built-in presets' contents, the administration's default settings pages, and the behaviour of the public `SalesChannelColumnRule` itself. Not covered (so a major change): who counts as limited (ADR-0002) and the contracts of the public interfaces. A stricter guard can refuse something an extension's limited users did before; that is accepted and named in the changelog as a fix.

## Verification

- Throwaway `php:8.2-cli` container (`t7-api-review`, removed), plugin tree copied without the in-progress files of T2/T3, `composer install` with the highest dependencies (`shopware/core` 6.7.16.2, PHPUnit 11.5.58, PHPStan 2.3.7): unit suite with `zend.assertions=1` 132 tests, 1 skipped (Commercial review summary), OK; PHPStan level 8 no errors. With T3's in-progress `tests/Integration/IntegrationTestCase.php` included, PHPStan reports one `missingType.generics` error in that file (T3's, reported to the orchestrator).
- The lowest-dependency leg (6.7.14) wasn't run here: only docblocks changed, which T5's lowest leg covers.

## D. Handoffs

- **T8 (README):** versioning: "From 1.0.0 on, the public API listed in docs/compatibility.md only changes incompatibly in a major version, deprecated in a minor version before; what the built-in guards allow may become stricter in any version when a gap is found." Support period: "1.x receives bug and security fixes for 12 months after 2.0.0 is released, best effort; 0.x receives no fixes." Support: "best effort, no guaranteed response time". Extending: link docs/extending.md and name compatibility.md as the binding list; 1.0.0 is the first version on Packagist (0.x tags carry the old package name).
- **T9:** `docs/architecture.md` code map (line ~245) calls `ParentChannelRule` part of "the extension point" (now `@internal`); `docs/system/` module docs that describe the public API (9 `@internal` classes, "no class carries a public marker") and CLAUDE.md's convention line ("9 classes `@internal`") now read 40 internal, 11 public; CI wording in compatibility.md against the built workflow; the CHANGELOG lines on CI, leak check and integration tests against what T3/T4/T5 actually built; the tag sentence in the changelog against the owner's publish steps.
- **T6:** `MnSalesChannelScope.php` and `WriteGuardSubscriber.php` got class docblocks only; a fix there keeps the `@internal` line. A new tagged rule class needs a marker (`@internal` for built-in rules).
