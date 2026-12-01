# T9 evidence: local release gate, currency refusal, delete hardening, docs

Date: 2026-12-01. Input: T1–T8 committed (HEAD `7665d1b`), the owner decisions of 2026-12-01 in the PRD decision log (currencies refused like payment and shipping methods; the write-rule delete contract documented), the T9 handoffs of T3, T4, T5, T6 and T8. No term of the term list appears in this file; references are named by category only.

## Scope extension (plan deviation approved by the orchestrator)

| Change | Files | Test |
|---|---|---|
| Currencies, their translations and country roundings (`currency`, `currency_translation`, `currency_country_rounding`, names checked in the 6.7.16.0 schema) refused for limited users: `WriteGuardSubscriber::GLOBAL_RECORDS`; its docblock now says "records that apply to all sales channels … whatever privileges their roles hold" (it named only the promotion editor role). Presets unchanged (they grant `currency:read` only). | `src/Subscriber/WriteGuardSubscriber.php` | `WriteGuardSubscriberTest::testCurrenciesApplyToAllChannels` (insert, update, delete of all three refused; unrestricted users pass; `sales_channel_currency` of the own channel still allowed, of the other refused) |
| `CheckedDeletes` marks the allowed `DeleteCommand` objects (WeakMap keyed by command), not the write context; `isAllowed(WriteCommand)` replaces `areAllowed(WriteContext)`. The four guards skip exactly the marked commands. Shopware passes the same command objects to `EntityDeleteEvent` and `PreWriteValidationEvent` (`EntityWriteGateway::executeCommands()`, 6.7.16.0, read in the container). | `src/Write/CheckedDeletes.php`, `src/Subscriber/{DeleteGuard,WriteGuard,CmsGuard,PromotionGuard,WriteRule}Subscriber.php` (unused `DeleteCommand` imports removed in three) | `WriteGuardSubscriberTest::testDeletesAllowedBeforeShopwaresDeleteListenersAreNotCheckedAgain` (a marked delete is skipped, an update and **another delete in the same write context** are still refused); `DeleteGuardSubscriberTest` (the allowed command is marked, another command of the same write context isn't, refused deletes aren't marked) |
| Leak check: `currency` moved out of `NAMED_NOT_LIMITED`; attempts: change, create, delete a currency (spare currency), rename/add/delete translations (Sync API; derived coverage requires `currency_translation`), change, add, delete a country rounding (added by hand: its key is `id`, not derived). Seed: a third-language translation of the default currency and a country rounding of it for the spare country (same rounding as the currency, changes no price); manifest `more.currencyCountryRounding`. | `tests/acceptance/leak-check-writes.php`, `tests/ci/seed.php` (T4's files; needed because the coverage rule couples a named entity to seed data, as in T6) | leak check runs below |
| Delete contract documented: `docs/compatibility.md` (WriteRule bullet), `docs/extending.md` ("Your own write rule"), `CHANGELOG.md` 1.0.0 (Fixed, the delete bullet) | docs | – |

First run of the new attempts: `INCO currency_translation create sync … This value should not be blank.` (a translation needs `shortName` too); payload fixed.

### Break runs (scratch edits in the container copy, restored and compared afterwards)

| # | Edit | Result |
|---|---|---|
| U1 | `currency_country_rounding` removed from `GLOBAL_RECORDS` | unit: `testCurrenciesApplyToAllChannels` fails |
| U2 | `CheckedDeletes::isAllowed()` returns true for every delete once anything is marked (the old per-context behaviour) | unit: `DeleteGuardSubscriberTest::testAllowedDeletesReachShopwareAndAreMarkedAsChecked` and `WriteGuardSubscriberTest::testDeletesAllowedBeforeShopwaresDeleteListenersAreNotCheckedAgain` fail |
| U3 | `DeleteGuardSubscriber` doesn't mark | unit: `testAllowedDeletesReachShopwareAndAreMarkedAsChecked` fails |
| L1 | only `currency` removed from `GLOBAL_RECORDS` | leak check still exit 0: every currency write through the API also carries a `currency_translation` command (insert, update and cascade delete), refused by its own entry. The `currency` entry itself is proven by the unit test. |
| L2 | all three currency entries removed | leak check exit 1: 9 `LEAK` lines (currency create/update/delete, translation update/create/delete, rounding create/update/delete; Sync attempts skipped after the API attempt leaked) |
| L3 | the three translation attempts removed | leak check exit 1: `MISS currency_translation create/update/delete (named by the plugin)` |

## Shops and runs

All throwaway containers, no published ports, removed at the end: `dockware/shopware:6.7.16.0`, the image's two bundled plugins deleted, `system:install --drop-database --create-database --basic-setup --force`, only this plugin installed (work tree copied with `COPYFILE_DISABLE=1 tar --no-xattrs`), `APP_ENV=test` for seed, presets, integration suite and `php -S`; database dump after the plugin install, restored before each CI-order run (seed, six presets, integration suite default and `--order-by=random`, skip check, leak check). PHPUnit 11.5 (and PHPStan 2.1) installed into a scratch directory in each container.

| Shop | Unit | Integration | Leak check |
|---|---|---|---|
| A, 6.7.16.0 (development runs, break runs, uninstall) | 162 tests, 1435 assertions, 1 skipped (Commercial review summary); PHPStan level 8 no errors | 13 tests, 75 assertions, default and random order (seeds 1796110612, 1796110502), skip check `--min-tests 13` exit 0 | exit 0, "No leaks found": 94 read paths (21 not searchable), 0 read leaks; endpoint probes 5 refused, 1 skipped (Commercial route); 627 attempts, 619 refused by the plugin, 8 refused as expected, 0 LEAK/INCO/MISS; 115 reachable record types (NOT_WRITTEN 15, mappings without an update 30) |
| 6.7.14.0 (see below) | 162 tests, 1 skipped | 13 tests, 75 assertions, default and random (seed 1796111835), skip check exit 0 | exit 0, identical counts (94 paths; 627 / 619 / 8; 115 types); 164 entities without a sales channel (6.7.16.0: 158) |
| SwagCommercial 7.16.0 on 6.7.16.0 (see below) | 162 tests, 1440 assertions, **no skip** (review-summary test runs and passes) | 13 tests, 75 assertions, default and random, skip check exit 0 | exit 1 (Commercial's record types, see below) |
| B, 6.7.16.0, fresh, final content (after every doc edit) | 162 tests, 1435 assertions, 1 skipped; skip check `--min-tests 162` exit 0; PHPStan no errors; override check 14/0; JS 11 pass; 6 presets valid; build check ok | 13 tests, 75 assertions, default and random (seed 1796112357), skip check exit 0 | exit 0, "No leaks found": 94 read paths, 0 read leaks; 627 attempts, 619 / 8 / 0 LEAK / 0 INCO / 0 MISS; 115 types |

Static legs in `php:8.2-cli` (work tree's git-tracked files): lowest (`shopware/core` v6.7.14.0, `phpstan/phpstan` 2.1.0, PHPUnit 11.5.50) and highest (v6.7.16.2, 2.3.7, 11.5.58): PHPStan level 8 no errors, unit 162 tests, 1435 assertions, 1 skipped, `check-skips.php --min-tests 162 --allow <review-summary test>` exit 0, `zend.assertions=1`.

Other checks in shop A: override check 14 components, 0 problems; `check-builds.php` "builds recorded for these sources, outputs present" (hash `ce7b5fae…`, 30 files); JS 11 tests pass (Node 24.22.2 of the image, glob form); 6 preset files valid JSON; `actionlint` (network none) on the workflow with the new floors: exit 0.

## 6.7.14.0 shop (Open question 2)

No dockware 6.7.14.0 image exists. Built from `dockware/shopware:6.7.16.0`: `composer require --no-scripts --update-with-all-dependencies shopware/core:6.7.14.0 shopware/administration:6.7.14.0 shopware/storefront:6.7.14.0 shopware/elasticsearch:6.7.14.0` (exit 0, `shopware/core v6.7.14.0`). The first `system:install` failed: the 6.7.16.0 project template's recipe file `config/packages/mcp.yaml` doesn't fit 6.7.14.0's configuration schema (`InvalidConfigurationException` at path `mcp`). With that file moved away the install passed, `bin/console --version` "Shopware 6.7.14.0". Results in the table above: everything green. The first public CI run remains the proof on a 6.7.14.0 project created by `setup-extension`.

## SwagCommercial (Open question 10)

Throwaway `dockware/shopware:6.7.16.0`; the package token from the env file outside the repository through `docker run --env-file` only; inside, `COMPOSER_AUTH` built from the environment by a script (never on a command line, never printed, no `auth.json`), unset after the require; container removed afterwards. `composer require store.shopware.com/swagcommercial` resolved **7.16.0** (requires `shopware/core >=6.7.16.0 <6.8`); no `major: true` flag left in its YAML; installed and activated next to this plugin.

| Check | Result |
|---|---|
| Unit suite, `zend.assertions=1` | 162 tests, 1440 assertions, 0 skipped; skip check `--min-tests 162` without `--allow` exit 0 |
| Review-summary test alone | OK (1 test, 5 assertions) |
| Integration suite, default and random | 13 tests, 75 assertions each |
| Leak check, write attempts on Shopware's record types | identical to the plain shop: 627 attempts, 619 refused by the plugin, 8 as expected, 0 LEAK/INCO |
| Leak check, coverage | 188 reachable record types; 73 without targets (`MISS`, 204 lines): Commercial's own record types (B2B components, quotes, returns, subscriptions, bundles, warehouses, custom prices, Advanced Search, SSO, delayed flow actions, review translations) and `product_review_summary` / `_translation` (limited by the plugin; no seed record, so no write attempt: covered by the unit test only) |
| Leak check, reads | 228 paths; `advanced_search_config` (1) and `advanced_search_config_field` (59) of the other channel readable (Commercial feature, not limited); two searches answered 500/400 **for the administrator too** (`bundle_item_variant_exclusion` through `variant.`: SQL error 1054; `product_review_translation` through `productReview.…`: `FRAMEWORK__UNMAPPED_FIELD`), so Commercial's, not the plugin's |
| Endpoint probe Advanced Search preview | HTTP 500 "License expired" (the throwaway shop has no license, Commercial's license check answers before the plugin's route guard): not verifiable without a license |
| Exit code | 1 (208 failure lines) |

README *Known limitations* now names the checked versions and this result. RELEASING.md §4 step 2 expects "No leaks found, exit 0" with Commercial; that can't hold while Commercial's record types are unclassified (handed back, see *Open items*).

## README walkthrough (R11)

Release stand-in: the work tree committed into a scratch repository (identity set by environment), `git archive --format=zip` (honours `.gitattributes`: no `tests/`, `specs/`, `docs/system/`, `CLAUDE.md`, `RELEASING.md`), offered through a Composer `artifact` repository (`composer config repositories.release-stand-in artifact <dir>`; the only step not in the README).

Fresh 6.7.16.0 shop, default environment (dev), README steps only:

| Step (README) | Result |
|---|---|
| `composer require mnaczenski/sales-channel-scope` | "Using version ^1.0", locks 1.0.0; package in `vendor/mnaczenski/sales-channel-scope` (no `tests/`), nothing in `custom/plugins` |
| `plugin:refresh`, `plugin:install --activate MnSalesChannelScope`, `cache:clear` | installed and active, 1.0.0, composer name `mnaczenski/sales-channel-scope`; 4 files in `public/bundles/mnsaleschannelscope` (no `assets:install` needed) |
| Setup: role with sales channel *Storefront* (Admin API as the role page saves it: `acl-role` with `mnSalesChannels`; role and user writes need Shopware's `user-verified` token scope, which the administration gets by asking for the password), presets via the README's CLI form `mn:channel-scope:preset orders "Team Storefront"` and `products` (108, then 148 privileges added), non-admin user with that role | 204 each |
| Log in as that user | `/me` restricted, 1 channel; sales channels: Storefront only; products: only the one sold in Storefront (the Headless one hidden); order search 200 |

Not clicked through the administration UI (the API calls are what the role page sends); the administration build was checked by `check-builds.php` and loaded from `public/bundles`.

**Switch from a copied 0.12.2 install** (shop A, fresh database, default environment): `git archive v0.12.2` extracted into `custom/plugins/MnSalesChannelScope`, installed and activated (composer name `mn/sales-channel-scope`), role limited to Storefront with two presets and a user: user limited (Storefront only). Then the README's switch steps: delete `custom/plugins/MnSalesChannelScope`, `composer require mnaczenski/sales-channel-scope`, `plugin:refresh`, `plugin:update MnSalesChannelScope`, `cache:clear`: plugin 1.0.0 from Composer, `mn_acl_role_sales_channel` still 1 row, the user still sees only Storefront and its product.

## Uninstall (R12)

Shop A after a full CI-order run (role `scope-ci`: 996 privileges, 1 role mapping row, 1 layout owner row), `APP_ENV=test`, observed after each step: tables and rows, the role's privileges, what the limited user finds (the foreign order by id, sales channels) and `/me`.

| Step | Tables | Role privileges | Limited user |
|---|---|---|---|
| before | both, 1 + 1 rows | 996 | foreign order 0, channels 1, `/me` restricted |
| `plugin:uninstall --keep-user-data` | both stay, 1 + 1 rows; migration rows stay (2) | 996 | foreign order 1, channels 2, `/me` 404 (unrestricted) |
| `plugin:install --activate` | 1 + 1 rows | 996 | limited again |
| `plugin:deactivate` / `plugin:activate` | unchanged | 996 | unrestricted / limited again |
| `plugin:uninstall` (without keeping data) | both dropped; migration rows 0 | 996 | unrestricted |
| `plugin:install --activate` | both recreated, 0 + 0 rows; migration rows 2 | 996 | stays unrestricted (`/me` restricted false) |

**Administration files:** `public/bundles/mnsaleschannelscope` stayed after uninstall (with and without keeping data, default environment): Shopware 6.7.16.0's uninstall calls `removeAssetsOfBundle($pluginBaseClassString)`, with the plugin's base class string rather than the bundle name, the likely reason (not traced further). The data page said Shopware deletes them; corrected. In `APP_ENV=test` the asset filesystem has no root (`shopware.filesystem.asset.config` root `null`), so activation there doesn't write to `public/` at all: asset observations need the default environment.

## Term scanner

`python3 -I tests/release/check-terms.py files`: work tree 0 hits (the six lines of `docs/system` rewritten generically, the absolute local paths replaced); HEAD still has the 15 hits in the same 6 lines (3 files) until the orchestrator commits. Lines were viewed only with every term masked by its category (helper script in the scratch directory, reading the term list without printing it).

Inventory for T10 (`inventory`, categories and locations only):

```
SUMMARY	files	files scanned 440	hits 15	(HEAD only; work tree 0)
SUMMARY	history	commits scanned 34	hits 97
SUMMARY	history	commit-domain	hits 38	commits 19
SUMMARY	history	commit-host	hits 38	commits 19
SUMMARY	history	shop-name	hits 9	commits 2
SUMMARY	history	ssh-alias	hits 9	commits 2
SUMMARY	history	workspace-dir	hits 3	commits 1
SUMMARY	objects	objects scanned 1105	hits 220
SUMMARY	objects	commit-domain	hits 99	locations 23
SUMMARY	objects	commit-host	hits 100	locations 23
SUMMARY	objects	shop-name	hits 9	locations 4
SUMMARY	objects	ssh-alias	hits 9	locations 4
SUMMARY	objects	workspace-dir	hits 3	locations 2
```

History content hits (all others are author/committer identities of the 19 known commits): `fbb14d0` `README.md` lines 211, 213, 217 (shop-name/ssh-alias); `979079d` `docs/system/modules/ownership-sources.md` 101, `read-write-rules.md` 4, 104, 183, 184, `scope-core.md` 4 (shop-name/ssh-alias; workspace-dir in rwr 4, 183 and scope-core 4). After T9's commit these lines differ at HEAD from their `979079d` form; the rewrite rules only need to clean the history versions.

## Review round 1 (CHANGES_REQUESTED, 2026-12-01)

| # | Finding | Change |
|---|---|---|
| 1 | The public `WriteScope::commands()` lets a tagged rule refuse a delete because of another command of the write; the rule saw only the deletes early, allowed them, they were marked and `WriteRuleSubscriber` then skipped them: looser | `WriteRuleSubscriber` no longer takes `CheckedDeletes` and never skips: tagged rules see every delete again with the whole write. The built-in guards keep their marks. `DeleteGuardSubscriber` first calls `CheckedDeletes::forget()` on the event's commands, so a `RetryableTransaction` retry re-checks everything. Contract in `docs/compatibility.md`, `docs/extending.md`, CHANGELOG 1.0.0, `docs/architecture.md`, docblocks of `DeleteGuardSubscriber`, `WriteRuleSubscriber`, `CheckedDeletes`: a tagged rule is called twice for a delete (early with the deletes only, then with the whole write); a refusal in either refuses. |
| 2 | README SwagCommercial line | names that the leak check refuses every write attempt but exits 1, and why (Commercial's record type groups without attempts and not limited, Advanced Search configurations and fields readable, review summaries unit-tested only); no counts |
| 3 | RELEASING.md §4 step 2 | per the owner decision (PRD decision log, 2026-12-01, option A): every write attempt refused, no `LEAK` on Shopware's own record types, remaining `LEAK`/`MISS` only on Commercial types of the README list; anything new is a finding for the owner |
| 4 | `ChannelScopeException` docblock | inside a write, Shopware's write error answers HTTP 400 |
| 5 | `api-review.md` (T7's file, authorised) | 403 for refused requests, 400 inside Shopware's write error for refused entity writes |

Tests: `WriteRuleSubscriberTest::testDeletesAreCheckedAgainWithTheWholeWrite` (a rule refuses deleting an `acme_record` when the write also has another non-delete command; early check through `DeleteGuardSubscriber` with only the delete: allowed and marked; then `PreWriteValidationEvent` with the marked delete, an unmarked delete and an update: both deletes refused, the update allowed; the rule's `WriteScope` held 1, then 3 commands). `DeleteGuardSubscriberTest::testARetriedWriteIsCheckedAgain` (a delete marked by an earlier attempt is refused again, and its mark dropped). Break runs (container copy, restored): rules skip the marked delete again → the first test fails; `forget()` removed → the second fails.

Fresh `dockware/shopware:6.7.16.0` shop C (only this plugin, `APP_ENV=test`, removed afterwards): unit 164 tests, 1442 assertions, 1 skipped (`zend.assertions=1`; skip check `--min-tests 164` exit 0); PHPStan level 8 no errors; integration 13 tests, 75 assertions, default and random order (seed 1796112929), skip check exit 0; leak check exit 0, "No leaks found": 94 read paths, 627 attempts, 619 refused by the plugin, 8 as expected, 0 LEAK/INCO/MISS, 115 types. CI floor unit raised to 164.

## Open items

- **For T10 (contextual rules, not solved here):** the three root-commit README lines (`fbb14d0`: 211, 213, 217) and `read-write-rules.md` lines 104, 183, 184 of `979079d` read as sentences about the live shop's own plugins and operator; bare term rules leave them ungrammatical. Lines 4 (both files) and `ownership-sources.md` 101 are path/version remarks.
- ~~RELEASING.md §4 step 2~~ resolved by the owner decision (review round 1).
- ~~`api-review.md` 403 for every refusal~~ corrected in review round 1.
- `product_review_summary` has no leak-check target (Commercial only); its rule is unit-tested.
