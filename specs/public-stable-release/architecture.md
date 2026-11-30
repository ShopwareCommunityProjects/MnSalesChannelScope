---
status: approved
prd: ./prd.md
---
# Architecture: Public stable release 1.0.0

> This file is published with the repository. It names the live shop's references **only by category** (never the terms themselves); the same rule holds for tasks.md, every evidence file of this feature, every commit message and every handoff. Paths of the sibling plugins are written as `<workspace>/MnMultiDelivery/…` and `<workspace>/MnRecommendations/…`.

## Approach summary
Third run of the same preparation (MnRecommendations FEAT-0010, MnMultiDelivery FEAT-0001). Tools, release document and outsider docs are **copied from MnMultiDelivery and adapted**; its learnings are applied up front (CI runs `APP_ENV=test`; 6.7.14 differs from 6.7.16; integration tests run with CI's plugin set; the rewrite verifier checks every commit's changed paths; old-id checks use only replaced ids; no global git identity on this host).

What is new here is the release gate of a **permissions** plugin:

1. **Foundation:** repository-local git identity first, package `mnaczenski/sales-channel-scope` `1.0.0`, authors, URLs, `.gitattributes`, an `integration` PHPUnit suite, changelog stub.
2. **R5, writes in the leak check:** the seed creates a limited user with write privileges, an administrator for the oracle, and per record type a foreign and a shared record; a new write section tries create, change, delete, move and cross-channel assignments and counts an attempt as refused only when the plugin's error code comes back **and** the administrator sees nothing changed. A coverage rule makes every reachable record type either a target or a listed, reasoned exception, so new Shopware entities can't pass silently.
3. **R6, ownership against a real shop:** first PHPUnit integration tests. They create their own two sales channels and data, act as a limited user through the real repositories (read filter, write guard, CMS and promotion guards, `Dbal*` sources) and assert one allowed and one refused case per ownership decision.
4. **Gaps found by R5/R6 are fixed** before 1.0.0 (own task, owner decides if a fix would change the scope model).
5. **CI for the public repository (R8, R10):** the existing workflow extended as in the sibling: newest 6.7 resolved from Packagist, version assertions, skip checks, integration suite, write-aware leak check, tag check without `v`, actions pinned by SHA, JS tests on a supported Node.
6. **API review and the binding promise (R9, R14)**, **docs for outsiders (R7, R11–R13)**, **RELEASING.md** (gate, hashed term list, rewrite, publish steps, rulesets) (R15).
7. **Local release gate** in a throwaway shop with CI's plugin set, then the **history rewrite** last (one rewrite covers this feature's commits), then the **owner publishes**. Agents never push, tag, or change remotes or GitHub settings.

## Current state (relevant code with paths)
- **Package:** `composer.json` `mn/sales-channel-scope` `0.12.2`, `authors [{name: mn}]`, no `homepage`/`support`, requires `shopware/core` and `shopware/administration` `~6.7.14`, PHP `>=8.2`, `require-dev phpstan/phpstan ^2.1`, `phpunit/phpunit ^11.5`; script `test:js` uses a directory argument that fails on Node ≥ 22 (CLAUDE.md, known issue). No `.gitattributes`.
- **Git (2026-11-30):** `main` 24 commits (`fbb14d0` 0.2.0 … `979079d` 0.12.2), equal to `origin/main`; no other branch, no stash. 19 **lightweight** tags `v0.2.0`–`v0.12.2`; every tagged commit's `composer.json` version equals the tag without `v` (checked). Untagged releases: 0.11.3 = `f318658`, 0.12.0 = `eb78dd0`, 0.12.1 = `4545b60` (`5e38952` also says 0.12.1 but is a CI fix after it). Neither a repository-local nor a global `user.email` is set. `origin` still points to the old user-owned URL (GitHub redirects after the move).
- **Identities:** 19 commits (`fbb14d0`…`1ef8b41` and `eb78dd0`, `4545b60`, `5e38952`, `979079d`) carry the machine-generated address as author and committer; 5 (`ceadd10`, `05da5a1`, `96d7d45`, `f58294e`, `f318658`) already use `m.naczenski@shopware.com`.
- **References to the live shop** (sibling scanner `inventory` with the multi-delivery term list, read-only, categories only):
  - files at HEAD: `docs/system/modules/ownership-sources.md` (1 line), `read-write-rules.md` (4 lines), `scope-core.md` (1 line); categories shop name / SSH alias (same word) and workspace directory.
  - history: the same lines added by `979079d`; additionally the **root commit `fbb14d0`** has 3 README lines with the shop name (removed by `afc3ce5`). So the rewrite touches the root and **all 24 commit ids and all 19 tags change**. No commit message contains a term.
  - objects: additionally the reflogs (machine address).
  - binaries: none in the history apart from the committed admin build (`src/Resources/public/administration/assets/*.css|js`, text). No images or videos.
  - Not a term, but cleaned anyway: absolute local paths of the owner's machine in `docs/system/modules/*.md` (generic wording in T9).
- **Leak check** `tests/acceptance/leak-check.php` (317 lines, curl, standalone): reads only; sections entity sweep (schema-driven, `foreignFilters()`/`rootFilter()`, `ACCEPTED`, `NOT_FOLLOWED`), endpoints, records by id, settings. Exit 0/1/2. Seed `tests/ci/seed.php`: one transaction, role `scope-ci` with `<entity>:read` for every definition plus two proxy privileges, limited to the first storefront channel; foreign records in the first API (Headless) channel (product, customer + address, recovery, wishlist, order with delivery position/capture/refund/state transition, newsletter recipient, promotion); prints `SCOPE_USER`, `SCOPE_PASSWORD`, `SCOPE_FOREIGN_CHANNEL|ORDER|CUSTOMER|PRODUCT`; not idempotent (fixed user name). No shared records, no categories/layouts/landing pages of the foreign channel.
- **Writes are guarded** by `src/Subscriber/WriteGuardSubscriber.php` (hard-coded, 629 lines), tagged `WriteRule`s (`src/Rule/*`, `StateHistoryGuardSubscriber`), `CmsGuardSubscriber`, `PromotionGuardSubscriber`, `CloneGuardSubscriber`, `ThemeGuardSubscriber`, `SystemConfigGuardSubscriber` — unit-tested only (132 test methods, 1 skipped: Commercial review summary). Entity map: `docs/system/modules/read-write-rules.md`. Known unguarded: `product_cross_selling_assigned_products` (the products preset grants create/delete); suspected surfaces: mail send, document generation, import/export, Store API proxy, clone of other entities (docs/system/overview.md).
- **Ownership sources** (ADR-0004): `src/Category/DbalCategoryTreeSource.php`, `src/Cms/DbalCmsUsageSource.php` (+ owner table `mn_cms_page_sales_channel`), `src/Promotion/DbalPromotionSource.php`, `src/Write/DbalScopeLookup.php` (landing pages), `src/Scope/DbalRoleChannelLoader.php`: **no test runs their SQL**; no `tests/Integration`, `phpunit.xml.dist` has only the `unit` suite.
- **CI** `.github/workflows/tests.yml`: `static` (8.2 lowest, 8.3/8.4 highest), `integration` (`v6.7.14.0`, `v6.7.16.0`, `trunk` allowed to fail; override check, seed, six presets, leak check against `php -S`), `js` (Node 20, directory form), `presets` (JSON lint). Actions floating, tag trigger `v*`, no skip check, no version assertion, no PHPUnit inside the shop.
- **Uninstall** `src/MnSalesChannelScope.php`: without keep-user-data drops `mn_acl_role_sales_channel` only; **`mn_cms_page_sales_channel` stays** (bug candidate). Preset privileges written into `acl_role.privileges` stay. No config.xml, custom fields, logging, cookies or browser storage (grep). Deactivating the plugin lifts every limit at once (roles keep their privileges).
- **Public API:** `docs/compatibility.md` and `docs/extending.md#public-api` (tags, rule interfaces, `WriteScope`, `SalesChannelColumnRule`, `ChannelColumnLookup`, `PresetDirectory` + preset format, `SettingsDomains`, `ChannelScope::salesChannelIds()`, `RoleChannelLoader`, `ChannelScopeException` codes, admin service `mnChannelScope`, three API routes, `acl_role.mnSalesChannels`). Only 9 classes carry `@internal`; no class carries a public marker. Policy (ADR-0007): semver from 1.0.
- **Docs:** README says "proof of concept … not for production", install from a copied plugin only, badge on the old URL; no SECURITY.md, CONTRIBUTING.md, data page or RELEASING.md.
- **Test shops:** tier-app (dockware 6.7.16.0) has this plugin 0.12.1 active **next to MnMultiDelivery and MnRecommendations** (not CI's plugin set); shared lock `/tmp/mn-shop-lock`. Images present: `dockware/shopware:6.7.16.0`, `php:8.2-cli`, `composer:2`, `rhysd/actionlint`. No dockware 6.7.14.0 image exists (sibling learning). `git-filter-repo` at `/opt/homebrew/bin`. The term directory `~/.config/mn-release-terms/sales-channel-scope/` doesn't exist yet.

## Proposed design

### Foundation (T1)
- `git config --local user.email m.naczenski@shopware.com`, `user.name "Moritz Naczenski"` — before the planning commit (orchestrator) and verified by T1 over every commit after `979079d`. Scratch git work outside the repository sets `GIT_AUTHOR_EMAIL`/`GIT_COMMITTER_EMAIL` (no global identity; sibling learning).
- `composer.json`: `name` `mnaczenski/sales-channel-scope`, `version` `1.0.0`, `authors [{"name": "Moritz Naczenski"}]`, `homepage`, `support.issues|source|security` → `https://github.com/ShopwareCommunityProjects/MnSalesChannelScope` (security → `SECURITY.md`). Namespace `Mn\SalesChannelScope`, technical name `MnSalesChannelScope`, tables, routes, error codes unchanged. `scripts` and `require-dev` belong to T5.
- `.gitattributes`: `export-ignore` for `/specs`, `/knowledge`, `/docs/system`, `/tests`, `/.github`, `/CLAUDE.md`, `/RELEASING.md`, `/phpunit.xml.dist`, `/phpstan.neon.dist` (Open question 6). `bin/expand-preset.js` stays (documented maintenance tool).
- `phpunit.xml.dist`: second suite `integration` → `tests/Integration` (comment: needs a shop with the plugin active).
- `CHANGELOG.md`: `## 1.0.0` with a placeholder.

### R5: writes in the leak check (T4)
**Seed** (`tests/ci/seed.php`, still one transaction, fails loudly; refuses with a clear message when its users already exist):
- The limited role `scope-ci` additionally gets `create`, `update`, `delete` for every definition **except** role and user management and installation-wide records (`acl_role`, `acl_user_role`, `user`, `user_*`, `integration*`, `app*`, `plugin`, `acl_*`, `mn_acl_role_sales_channel`): S3 is an accepted limitation (ADR-0008), not a gate item. Reads unchanged.
- An administrator `scope-ci-admin` for the oracle; prints `SCOPE_ADMIN_USER`, `SCOPE_ADMIN_PASSWORD` (never echoed in logs, like `SCOPE_PASSWORD`).
- Foreign **and shared** records per record type (shared = belongs to the own and the foreign channel, so read-only for the user): product visible in both; customer registered in foreign but ordered in own; category under an entry used by both channels and one only in the foreign tree (the seed sets dedicated entry categories, e.g. footer/service, instead of relying on the install's default tree); layouts used only in foreign / in both; landing page in foreign / in both; promotion assigned to foreign / to both; per-channel settings value of the foreign channel; a review, wishlist, newsletter recipient of the foreign channel; one **own** order, customer, product, category, layout, promotion for the move and assignment attempts.
- Writes a manifest `SCOPE_TARGETS` (JSON, path printed; default `<shop root>/var/scope-ci-targets.json`): per record type the ids of the foreign, shared and own records. Variable names are fixed here; T5's workflow passes them through `$GITHUB_ENV`.

**Write section** (in `leak-check.php`, or a required helper file next to it; output format and exit codes unchanged):
- Attempts per target: `PATCH` (change one harmless field), `DELETE`, `POST` (create a new record **in** the foreign channel or under a foreign/shared parent), **move** (own record → foreign channel: `salesChannelId`, visibility, promotion assignment, landing page channel, category parent under a foreign entry), **cross-channel assignments** (`order_tag`, `customer_tag`, `product_tag`, `category_tag`, `landing_page_tag`; `product_category` with a foreign category; `product_visibility`/`main_category` for the foreign channel; `promotion_sales_channel`; `landing_page_sales_channel`; a foreign layout on an own category; `customer_wishlist_product` into a foreign wishlist; `product_cross_selling_assigned_products` onto a foreign/shared product's cross-selling). Through the entity API and once through the Sync API (`/api/_action/sync`), because both paths exist.
- Guarded endpoints that write around the data layer are probed as well: clone of a foreign order/layout, state transition of a foreign order, theme assignment to the foreign channel, `system-config/batch` for the foreign channel and for all channels.
- **Refused** = HTTP 4xx with `MN_CHANNEL_SCOPE__WRITE_DENIED` (`__ROUTE_DENIED`, `__SETTINGS_DENIED` where the guard uses them) **and** the administrator's re-read shows the record unchanged / still present / no new record. A 2xx or an unchanged-check failure is a `LEAK`. Any other 4xx (validation, missing privilege, 404) is `INCONCLUSIVE` and fails too, unless the target names that outcome with a reason (e.g. Shopware resolves a foreign id to 404 before writing) — so the check can't pass because of a typo in a payload.
- **Coverage rule:** every record type a limited user can reach — every entity for which the sweep builds a foreign filter, plus the entities `ScopeRules`/`WriteGuardSubscriber` limit by name (categories, CMS parts, landing pages, promotions and children, channel settings, mappings and tag tables) — is either a write target or listed in `NOT_WRITTEN` with a reason (e.g. no write route, Shopware-owned). Otherwise the check fails and names the type.
- Cleanup isn't needed (throwaway shop); successful writes are reported, never left silently.
- **Break runs** (scratch edits, reverted): one guard branch removed (e.g. `order_tag` in `WriteGuardSubscriber`) → the write section reports a `LEAK`; one target removed → coverage failure.

### R6: ownership decisions against a real shop (T3)
- `tests/Integration/IntegrationTestCase.php` (adapted from `<workspace>/MnMultiDelivery/tests/Integration/IntegrationTestCase.php`): boots the shop's kernel (`APP_ENV` from the environment, default `prod`; CI uses `test`), container access, helpers `limitedContext(array $salesChannelIds): Context` (creates role, mapping row and user; `AdminApiSource` with the user id), `resetScope()` (calls `services_resetter` so the request-scoped memos of `ChannelScope`, `DbalCategoryTreeSource`, `DbalCmsUsageSource`, `CmsPages` don't leak between users), `createSalesChannels()`.
- **Own data only:** each test class creates two sales channels (type API, own entry categories) and everything it needs, and removes it afterwards (rollback of a wrapping transaction if the guards' own transactions and DBAL savepoints allow it — T3 verifies; otherwise tracked deletes in `tearDown`). No dependency on the CI seed or on the shop's catalogue.
- Tests act through the real repositories with the limited context (so read filter, write guard, `CmsGuardSubscriber`, `PromotionGuardSubscriber` and the `Dbal*` SQL all run):

| Decision (R6) | Allowed case | Refused case |
|---|---|---|
| category belongs to a channel's tree (`DbalCategoryTreeSource`) | category below the own entry: found, update saves | category below the other channel's entry: not found, update refused (`WRITE_DENIED`) |
| layout used in a channel (`DbalCmsUsageSource`: category, product, landing page, default setting) | layout used by an own category: found, saves | layout used only in the other channel: not found, refused |
| landing page in a channel (`landing_page_sales_channel`) | own landing page: found, saves | other channel's: not found, refused |
| promotion assigned to a channel (`DbalPromotionSource`) | own promotion: found, saves | other channel's: not found, refused |
| new layout belongs to its creator's channels (owner table) | created by user A: owner rows for A's channels, found and saved by A | not found and refused for user B of the other channel |

  Plus one shared case where cheap (category under an entry of both channels: found, update refused) — the "read-only shared" rule is the plugin's core promise.
- Files: `tests/Integration/Ownership/{CategoryOwnershipTest,CmsOwnershipTest,PromotionOwnershipTest}.php` (names fixed for CI's floor). Each assertion is proven able to fail (break run: one SQL condition changed in a scratch edit).
- Runs where CI runs it: `cd custom/plugins/MnSalesChannelScope && ../../../vendor/bin/phpunit --testsuite integration`, with `APP_ENV=test`, in a shop with only this plugin active.

### Gap fixes (T6)
Every `LEAK` from T4 and every failing R6 case is fixed in `src/` with a unit test and a `CHANGELOG` `## 1.0.0` "Fixed"/"Security" line, unless the fix would change the scope model (then the owner decides: fix or documented limitation). Known candidates: `product_cross_selling_assigned_products` without a write rule (a rule following the cross-selling's product, like `PRODUCT_WRITE_CHILDREN`), and uninstall leaving `mn_cms_page_sales_channel` behind (Open question 3). New rules follow CLAUDE.md: read rule **and** write rule, tests.

### R8, R10: CI (T5)
Adapted from `<workspace>/MnMultiDelivery/.github/workflows/tests.yml`:
- `versions` job: `tests/ci/resolve-shopware-versions.py` (copied) → `v6.7.14.0`, the newest stable `v6.7.*`, `trunk` (integration only, `continue-on-error`); fails without a result.
- `static`: PHP 8.2 lowest (asserts `6.7.14.*`), 8.3/8.4 highest (asserts the resolved newest); PHPStan; unit tests with JUnit; `tests/ci/check-skips.php` (copied) allowing only the Commercial review-summary test and a `--min-tests` floor. `require-dev phpstan/phpstan` raised only if the lowest leg needs it; unit tests pass with `zend.assertions=1`.
- `integration`: setup-extension pinned by SHA (nested calls floating, commented), version assertion, override check, seed (all `SCOPE_*` into `$GITHUB_ENV`), six presets, **integration suite** (`APP_ENV=test`, `--display-skipped --log-junit`, skip check with no allowed skip and a floor), **leak check including writes** against `php -S`, JUnit artifact.
- `js`: Node 24 (current LTS) with `node --test tests/js/*.test.mjs`; `composer.json` `test:js` the same.
- `presets` (unchanged), `builds`: `tests/ci/check-builds.php` adapted to the administration build only (source hash over git-tracked `src/Resources/app/administration/src`, recorded in `src/Resources/app/build-sources.sha256`; T5 rebuilds once in a throwaway shop and commits the build if it differs).
- `tag-check` on tags: tag = `composer.json` version and `## <version>` in `CHANGELOG.md`. Trigger `tags: ['[0-9]+.[0-9]+.[0-9]+']`, `permissions: contents: read`, every third-party action pinned to a commit with the release in a comment.
- Wording convention (README, compatibility.md, workflow header): "Shopware 6.7.14 and newer 6.7 releases; CI runs on 6.7.14.0 and the newest released 6.7, resolved on every run; trunk as an early warning."

### R9, R14: API review and promise (T7)
- `specs/public-stable-release/api-review.md`: one row per public item (compatibility.md, extending.md#public-api, admin `public-api.js`, the three routes and their response fields, `acl_role.mnSalesChannels`, preset JSON format, error codes and HTTP status), verdict keep / clarify / narrow / change code, with reason. Questions: can it stay stable for a major; constructor/method promised that should be internal (`ChannelScope` beyond `salesChannelIds()`, `WriteScope` construction, `SalesChannelColumnRule` constructor options, `ChannelColumnLookup` implementations); interfaces that may need new methods (`ReadRule`, `WriteRule`, `RoleChannelLoader`) and how that is promised; the storage interfaces aliased in `services.php` (`CategoryTreeSource`, `CmsUsageSource`, `PromotionSource`, `ScopeLookup`) — internal unless the review says otherwise; whether "guards may become stricter in any version" covers every built-in.
- Doc-only results applied directly, including `@internal` on every non-public class and a short public marker on public ones (docblocks only). Code-breaking changes wait for the owner (checkpoint) and are named in the changelog.
- `docs/compatibility.md`: binding promise from 1.0.0 (break only in a major, deprecated in a minor before), guards may become stricter in any version (kept), 0.x gets no fixes, 1.x gets bug and security fixes for 12 months after 2.0.0 (security fixes best effort per SECURITY.md), supported range and CI wording per convention, package name.
- `knowledge/`: ADR-0007 `superseded by ADR-0009`; new ADR-0009 "Binding semver from 1.0.0; 1.x supported 12 months after 2.0.0"; INDEX updated.
- `CHANGELOG.md` `## 1.0.0`: package rename and switch, API review with every change (or explicitly none), promise and support period, range, CI, leak check writes, integration tests, fixes (T6 adds its lines).

### R7, R11–R13: docs for outsiders (T8)
- **README:** foundation wording replaces the proof-of-concept banner (status line: "a foundation to build on, not a project-ready solution; projects verify it for their own setup"); badge on the organisation URL; **Installation** with Composer (`composer require mnaczenski/sales-channel-scope`, `plugin:refresh`, `plugin:install --activate MnSalesChannelScope`, `cache:clear`; admin build ships with the package), **Update** (`composer update`, `plugin:update`, `cache:clear`), **switch** from a copied/cloned install (remove `custom/plugins/MnSalesChannelScope`, `composer require`, `plugin:refresh`, `plugin:update`; data stays, technical name unchanged) and from the old package name (`composer remove mn/sales-channel-scope` then `require`), **Uninstall** (with/without keeping data, warning that deactivating lifts every limit, link to the data page), Setup (existing quick start), supported range, support promise ("best effort, no guaranteed response time", GitHub issues), versioning promise + 12-month period (link compatibility.md), **Known limitations**: the existing functional list (integrations; Commercial and Flow Builder; totals in filters and sorting; screens offering refused actions; rules created by limited users; role management (S3); deleting a sales channel (S4); "unrestricted by default" (ADR-0002) spelled out) plus: administration components, the preset CLI and `bin/expand-preset.js` without automated tests; SwagCommercial features not limited and checked by hand only (last checked version); verified on the supported versions only; anything T6 leaves as a limitation. Development section rewritten (link CONTRIBUTING). Generic shop examples only.
- **`docs/data-and-privacy.md`** (R12): `mn_acl_role_sales_channel` (role ↔ channels, via `acl_role.mnSalesChannels`), `mn_cms_page_sales_channel` (owners of new layouts), preset privileges written into `acl_role.privileges` (Shopware's data, stay), migration rows, plugin assets in `public/bundles`, no personal data, no config, custom fields, logs, cookies or browser storage; retention (until the role/channel/layout is deleted: FK cascades) and consent (admin action); uninstall with and without keeping data **as observed by T9**, and what happens to limited roles (unrestricted immediately on deactivation; after reinstall without data the limits are gone).
- **`SECURITY.md`**: MnMultiDelivery's final text adapted (Shopware's security reporting form, foundation wording, no guarantee of assessment, answer, fix or timeline; what to include tuned to a permissions plugin: which user/role/preset, which endpoint or entity, what another channel's data was read or changed).
- **`CONTRIBUTING.md`**: the organisation's contribution rules as in `<workspace>/MnMultiDelivery/CONTRIBUTING.md` (licence terms, conventional commit titles, changelog entry, RFC/issue first for large changes, named maintainer), plus setup in a dockware 6.7 shop, commands (unit, PHPStan, JS, override check, integration suite, seed + leak check), the rule "a new scoped entity needs a read and a write rule, a leak-check target and tests", admin build + `check-builds.php --write`.
- **`docs/testing.md`**: integration suite, leak check write section, seed variables, CI as built.

### R1–R4, R15: term list, tools, RELEASING.md (T2) and rewrite (T10)
- **Term list** (Open question 1): `~/.config/mn-release-terms/sales-channel-scope/{terms.tsv,key}` (0700/0600), created by the orchestrator from the multi-delivery copy (same key), then reviewed by T2 for terms only this repository has (e.g. paths in `docs/system`). Never printed, never in the repository; `RELEASING.md` holds category, length and HMAC (generated with `check-terms.py table`).
- **`tests/release/check-terms.py`** copied from `<workspace>/MnMultiDelivery/tests/release/`; only the default directory and the feature id change.
- **`tests/release/verify-rewrite.py`** copied and adapted: tag mapping `v<x>` → `<x>` for 19 lightweight tags (stay lightweight); allowed changed paths `README.md` (root commit), `docs/system/`, `specs/`, `knowledge/`, `CLAUDE.md`, checked **per commit** (history-paths); every commit's id is expected to change (root touched).
- **`RELEASING.md`** from the sibling: §1 gate R1–R10 (R5: leak check's write section green in CI; R6: `tests/Integration/Ownership/*` pass; R10: `gh run list --commit … --jq 'length>0 and all(…success)'`), §2 term table, §3 rewrite (backup with `old-ids-replaced.txt`, single-branch clone, contextual rules per affected line before the bare rule, grammar scan, positive control by property, `--tag-rename v:`, mailmap, verify, swap without remote, identity re-set, reflogs expired), §4 manual SwagCommercial check (plugin with Commercial installed: unit suite incl. the review-summary test, leak check), §5 owner's publish steps: remote unchanged check against the org URL, settings (Actions allowed; private vulnerability reporting not used), gate, `git remote set-url`/`add origin`, `--force-with-lease=main:<full old id>`, delete the 19 `v*` tags, create annotated `0.11.3`, `0.12.0`, `0.12.1` on the mapped `f318658`, `eb78dd0`, `4545b60` and push the 22 tags (old workflow, `v*` trigger: no CI runs), `ls-remote` = `show-ref -d` and no replaced id, delete old workflow runs, wait for CI on `main`, Packagist (org third-party access), R10 gate and tag `1.0.0`, rulesets (branch: block force pushes, restrict deletions; tags `[0-9]*.[0-9]*.[0-9]*`: restrict deletions and updates).
- **Rewrite (T10):** as RELEASING.md §3. Expected: 24 commits, all ids new, tags `0.2.0`…`0.12.2` (19) on mapped commits; changed content only the listed README/docs-system lines (if T9 already removed the HEAD lines, only history lines) and identities of 19 commits plus this feature's commits if any slipped.

## Data model and migrations
No schema change planned. If Open question 3 is accepted, uninstall without keeping data also drops `mn_cms_page_sales_channel` (no migration). New test-only data in throwaway shops (seed, integration tests). New file `src/Resources/app/build-sources.sha256`.

## APIs and interfaces
- Package name `mn/sales-channel-scope` → `mnaczenski/sales-channel-scope`; everything else unchanged unless T7's approved review or a T6 fix changes it (each named in the changelog).
- Seed interface (fixed): `php tests/ci/seed.php <shop root> [<manifest>]` prints `SCOPE_USER`, `SCOPE_PASSWORD`, `SCOPE_ADMIN_USER`, `SCOPE_ADMIN_PASSWORD`, `SCOPE_FOREIGN_CHANNEL`, `SCOPE_FOREIGN_ORDER`, `SCOPE_FOREIGN_CUSTOMER`, `SCOPE_FOREIGN_PRODUCT`, `SCOPE_TARGETS`. Leak check command unchanged (`SCOPE_SHOP_URL=… php tests/acceptance/leak-check.php`).
- New internal test and CI helpers only.

## Alternatives considered
- **Write checks as PHPUnit integration tests instead of the curl leak check:** would miss routing, ACL and the Sync API path, and wouldn't run against "any shop" like the read check; rejected for R5. PHPUnit is used for R6, where the question is the SQL and the decision, not the HTTP surface.
- **Fully schema-driven write attempts (generic payloads from the schema):** cheap coverage but most attempts would fail on validation and prove nothing (hence the INCONCLUSIVE rule); targets from the seed plus a schema-driven coverage rule chosen.
- **Oracle by status code only:** a validation error would count as "refused"; the plugin's error code plus an administrator re-read chosen.
- **R6 on the CI seed's channels:** the install's default category tree may be shared between channels and the seed is not idempotent; tests create their own channels.
- **Running R5/R6 in tier-app:** other plugins active (not CI's plugin set), seed not idempotent; throwaway shops chosen (Open question 2), tier-app only for short checks under the lock.
- **Keep `v` tags alongside / squash history / rewrite first:** contradict R4/R3 or need a second rewrite (as in the siblings).
- **Pin the newest 6.7 in CI:** goes stale within the success window; resolved at run time (sibling).
- [ADR candidate] "The leak check is the release gate for every reachable record type: refused = plugin code + unchanged oracle; new types fail until classified."

## Risks and mitigations
| Risk | Mitigation |
|---|---|
| R5 finds gaps late (cross-selling assigned products, others), each fix may touch the hotspot `WriteGuardSubscriber` or change the scope model | T4 early (wave 1); T6 dedicated; owner decides scope-model changes; unit test + changelog per fix; T4 re-run after T6 |
| False confidence: attempts "refused" for the wrong reason (validation, typo, missing privilege) or record types without data passing trivially | plugin error code + administrator oracle; INCONCLUSIVE fails; coverage rule over the schema; break runs |
| Coverage rule turns CI red when a new 6.7 release adds an entity | intended (security plugin); the failure names the type; documented in docs/testing.md and RELEASING.md; classification is a small commit |
| History rewrite / force-push loses work or leaves references (all 24 ids change, reflogs, remote-tracking refs, old workflow runs, GitHub's cache) | verified bundle + directory copy; single-branch clone; per-commit verifier incl. tags and history-paths; `objects` scan after the swap; `--force-with-lease` with the full old id; replaced-ids check; old runs deleted; residual cache accepted (PRD) |
| New commits with the machine address (no identity configured anywhere) | local identity before the planning commit; T1 verifies; mailmap catches leftovers; `idents` in the gate |
| First public CI run red: 6.7.14 vs 6.7.16 differences, `APP_ENV=test`, lowest PHPStan, Node change, seed in the CI shop | static legs locally in throwaway containers (lowest and newest); seed + leak check + integration suite in a throwaway 6.7.16 shop with only this plugin and `APP_ENV=test`; a 6.7.14 shop attempted (composer create-project) or the gap recorded; tag only after green (R10) |
| Integration tests interfere with each other or with the shop (request-scoped memos, transactions inside guards) | `resetScope()` between users; own channels and data; rollback or tracked deletes verified by row counts before/after |
| API review adds scope | limited to making the promise keepable; code breaks only with owner approval |
| Docs reintroduce references after the rewrite | RELEASING.md re-runs `files`/`history`/`objects`/`idents` before every tag; CLAUDE.md rule (T9) |

## Test strategy
One layer per acceptance criterion, sized by risk; every check shown able to fail.

| AC | Check | Layer / where |
|---|---|---|
| R1 | `check-terms.py files|history|objects` 0 hits on the cleaned repository; break runs; no binaries to inspect (recorded) | release tool (T2, T9, T10, T11) |
| R2 | `check-terms.py idents --expect m.naczenski@shopware.com` (commits, taggers) | release tool |
| R3 | `verify-rewrite.py` PASS (count, order, names, dates, blobs, messages, per-commit paths, tags) | release tool (T10) |
| R4 | `ls-remote` = `show-ref -d`; 22 0.x tags without `v` + `1.0.0`; no replaced id | owner + T11 |
| R5 | leak check write section; break runs (guard branch removed → LEAK; target removed → coverage failure) | acceptance script, throwaway shop (T4, T9), CI |
| R6 | `tests/Integration/Ownership/*`, allowed + refused per decision; break runs | PHPUnit integration, throwaway shop (T3, T9), CI |
| R7, R13, R14 | read against the lists (checklist in verification.md) | review (T9) |
| R8 | locally: static lowest/newest in containers; full suite in a throwaway 6.7.16 shop with CI's plugin set and `APP_ENV=test`; publicly every job green on 6.7.14.0 and the newest 6.7 | T5, T9, T11 |
| R9 | `api-review.md` covers every public item; changelog and compatibility.md; ADR-0009 | review (T7, T9) |
| R10 | `gh run list --commit` gate; tag-check job | owner, CI |
| R11 | throwaway shop: following only the README, Composer install from a local artifact of the release commit (stand-in for Packagist), activate, limit a role, apply a preset, log in as that user; switch from a copied 0.12.2 install; after publishing from Packagist (T11) | manual, throwaway container |
| R12 | uninstall once without and once with keep-user-data in a throwaway shop; tables, role privileges, role behaviour compared with the data page | T9 |
| R15 | owner follows RELEASING.md; T11 confirms remote, Packagist, tag | owner, T11 |

Regression: unit (132, 1 Commercial skip), PHPStan level 8, JS, presets, override check, read part of the leak check stay green.

## Requirement traceability
| Requirement | Components | Tasks |
|---|---|---|
| R1 | term list (outside repo), RELEASING.md table, `check-terms.py`, docs/system cleanup, rewrite | T2, T9, T10, T11 |
| R2 | local identity, mailmap, `idents` | T1, T2, T10, T11 |
| R3 | `verify-rewrite.py`, backup, evidence | T2, T10 |
| R4 | tag rename, new tags, publish steps, `ls-remote` check | T2, T10, T11 |
| R5 | seed, leak check write section, fixes, CI step | T4, T6, T5, T9 |
| R6 | `phpunit.xml.dist` suite, `IntegrationTestCase`, ownership tests, fixes, CI step | T1, T3, T6, T5, T9 |
| R7 | README known limitations | T8, T9 |
| R8 | `tests.yml`, resolver, skip check, build check, local runs | T5, T9, T11 |
| R9 | `api-review.md`, compatibility.md, extending.md, docblocks, CHANGELOG, ADR-0009 | T7, T9 |
| R10 | RELEASING.md gate, tag-check job | T2, T5, T11 |
| R11 | composer.json, `.gitattributes`, README, throwaway install | T1, T8, T9, T11 |
| R12 | data page, uninstall fix, observed uninstall | T6, T8, T9 |
| R13 | SECURITY.md, CONTRIBUTING.md | T8, T9 |
| R14 | compatibility.md, README | T7, T8, T9 |
| R15 | RELEASING.md publish steps | T2, T11 |

## Open questions
Owner decisions, each with a proposal; tasks.md notes which task each blocks. **2026-11-30: the owner accepted all 12 proposals as written.**

1. **Term list (blocks T2).** *Proposed:* the orchestrator creates `~/.config/mn-release-terms/sales-channel-scope/` (0700) with `terms.tsv` and `key` (0600) copied from the multi-delivery directory (same key, so the table rows match); T2 adds terms only this repository shows. Never printed or written into the repository.
2. **Throwaway containers (blocks T3, T4, T5, T9).** *Proposed:* allowed, from images already present (`dockware/shopware:6.7.16.0`, `php:8.2-cli`, `composer:2`, `rhysd/actionlint`), no published ports, one per task, removed by the task; tier-app only for short checks under `/tmp/mn-shop-lock` (it runs two other plugins, unlike CI). A 6.7.14.0 shop built with `composer create-project shopware/production:6.7.14.0` in a container is attempted once in T9; if it fails, the first public CI run is the 6.7.14 proof.
3. **Uninstall leaves `mn_cms_page_sales_channel` (blocks T6 item, T8 data page).** *Proposed:* treat as a bug: uninstall without keeping data drops both tables (changelog "Fixed").
4. **Code-breaking outcomes of the API review (checkpoint in T7).** *Proposed:* doc-only changes applied; anything breaking listed with a proposal and applied only after approval.
5. **Gaps from R5/R6 that would change the scope model (checkpoint in T6).** *Proposed:* fix every gap that fits the existing rules (e.g. cross-selling assigned products follow their product); stop for the owner on anything else. Surfaces outside R5's record writes that stay unverified (mail send, document generation, import/export, Store API proxy) are listed as known limitations unless T4 finds them cheap to probe.
6. **`.gitattributes` export rules (blocks T1).** *Proposed:* as in *Foundation*; `bin/expand-preset.js` and `docs/*.md` (except `docs/system`) stay in the dist.
7. **New tags 0.11.3, 0.12.0, 0.12.1 (blocks T2's publish steps).** *Proposed:* annotated, created by the owner in the publish steps on the mapped `f318658`, `eb78dd0`, `4545b60` (not `5e38952`, the later CI fix with the same version); the 19 existing lightweight tags are renamed by the rewrite and stay lightweight.
8. **0.x on Packagist.** Packagist will skip the 0.x tags (their `composer.json` names `mn/sales-channel-scope`). *Proposed:* accept; 0.x gets no fixes; README says 1.0.0 is the first Composer release.
9. **Authors and security contact (blocks T1, T8).** *Proposed:* `{"name": "Moritz Naczenski"}` without e-mail; Shopware's security reporting form only; GitHub private vulnerability reporting stays off (as the siblings).
10. **SwagCommercial check (blocks the R7 wording, T9).** *Proposed:* T9 runs the unit suite (incl. the review-summary test) and the leak check in a throwaway shop with SwagCommercial, using the owner's package token from its env file outside the repository (never printed); if that fails, the README names the last checked version and that 1.0.0 wasn't checked.
11. **Remote URL.** Local `origin` points to the old user-owned URL. *Proposed:* the owner switches it (or the rewrite leaves no remote and the publish steps add the organisation URL, as in the sibling).
12. **Node version for the JS job.** Node 20 is past its end of life. *Proposed:* Node 24 with the glob form; `composer test:js` follows.

Corrections to docs/system and other docs (applied by T9 before the rewrite; the term lines are removed there and by the rewrite):
- `docs/system/overview.md`: version "0.12.1" (is 0.12.2, becomes 1.0.0), package name, "proof of concept", commit count "23", CI matrix, Open question 4 (leak check writes) answered by R5, Open question 3 (production) answered by the foundation wording.
- `docs/system/modules/tests-ci.md`: "no command was run" vs. the later verified section; `phpunit.phar`; no integration tests (now T3); leak check "reads only" (now writes too); CI description.
- `docs/system/modules/read-write-rules.md`: `order_tag`/`customer_tag` listed as unguarded (fixed in 0.12.2); `product_cross_selling_assigned_products` per T6; header line with an absolute local path and a shop reference (category: shop name, workspace directory).
- `docs/system/modules/ownership-sources.md`: "no tests for the SQL" (now T3); last open question names the live shop (category: shop name) and an unrelated local checkout path.
- `docs/system/modules/scope-core.md`: header with an absolute local path (categories: shop name, workspace directory).
- `docs/testing.md`: `phpunit.phar`, "every push and pull request", missing plain-search phase and exit code 2 (tests-ci.md risks); rewritten by T8.
- `CLAUDE.md`: "proof of concept", Commands (integration suite, seed variables, write section, CI matrix, Node), the known Node issue (fixed by T5), the convention "never write the live shop's references; check with `tests/release/check-terms.py`".
