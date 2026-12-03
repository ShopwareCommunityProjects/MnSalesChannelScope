# Sales Channel Scope (Shopware 6.7 plugin)

Limits admin roles to sales channels: reads filtered in the data layer, writes and endpoints around it guarded, shared records read-only. A foundation to build on, not a project-ready solution (README). Security-relevant code: every change needs a test, and gaps found must be recorded. Start with `docs/system/overview.md` (including the verified security findings), then `docs/system/modules/`, and the plugin's own `docs/architecture.md`. Decisions and learnings: `knowledge/INDEX.md`. Features: `specs/INDEX.md`.

## Commands
Verified on 2026-12-01 in throwaway dockware Shopware 6.7.16.0 shops with only this plugin active and `APP_ENV=test` (PHP 8.2, Node 24), and in `php:8.2-cli` containers for the static legs (lowest: Shopware 6.7.14.0, PHPStan 2.1.0; highest: 6.7.16.2). The PHP tests need Shopware's classes: `tests/bootstrap.php` uses `SHOPWARE_DIR`, the shop the plugin sits in, or the plugin's own `vendor/`. Dockware images have no `vendor/bin/phpunit`: install PHPUnit 11.5 into a scratch directory there. There's no PHP on the author's machine; copy the working tree into a container with `COPYFILE_DISABLE=1 tar --no-xattrs` (not `git archive`: the export rules leave out `tests/`).

| What | Command | Result on 2026-12-01 |
|---|---|---|
| Unit tests | `SHOPWARE_DIR=<shop root> <shop root>/vendor/bin/phpunit --testsuite unit` (or `composer test` after `composer install`, as CI does); must pass with `zend.assertions=1` | 164 tests, 1 skipped (Commercial review summary; runs with SwagCommercial) |
| PHPStan (level 8) | `SHOPWARE_DIR=<shop root> vendor/bin/phpstan analyse --memory-limit=2G` (or `composer phpstan`) | no errors (shop, lowest, highest) |
| JS tests | `node --test tests/js/*.test.mjs` (= `composer test:js`; CI on Node 24) | 11 tests pass |
| Preset files | `for f in src/Resources/config/presets/*.json; do python3 -m json.tool "$f" >/dev/null; done` | valid |
| Admin override check | `php tests/ci/check-admin-overrides.php <shop>/vendor/shopware/administration/Resources/app/administration/src` | 14 components, 0 problems |
| Build check | `php tests/ci/check-builds.php` (after a rebuild: `--write`, needs a git work tree) | builds recorded, outputs present |
| Skip check | `php tests/ci/check-skips.php <junit.xml> --min-tests <n> [--allow <test>]` (CI: unit 164 with the review-summary test allowed, integration 13 with nothing allowed) | exit 0 |
| Seed and presets | fresh test shop, plugin active: `php tests/ci/seed.php <shop root> > env` (prints `SCOPE_USER`, `SCOPE_PASSWORD`, `SCOPE_ADMIN_USER`, `SCOPE_ADMIN_PASSWORD`, `SCOPE_FOREIGN_CHANNEL`, `SCOPE_FOREIGN_ORDER`, `SCOPE_FOREIGN_CUSTOMER`, `SCOPE_FOREIGN_PRODUCT`, `SCOPE_TARGETS`; refuses a second run); `for p in orders products categories marketing cms settings; do bin/console mn:channel-scope:preset $p scope-ci; done` | ok |
| Integration tests | from `custom/plugins/MnSalesChannelScope`: `APP_ENV=test ../../../vendor/bin/phpunit --testsuite integration` (also `--order-by=random`); test shop only, one run at a time | 13 tests, 75 assertions, no skips |
| Leak check | after seed and presets: export the env; `SCOPE_SHOP_URL=<shop url> php tests/acceptance/leak-check.php` | "No leaks found": 94 read paths; 627 write attempts on 115 record types, 619 refused by the plugin, 8 refused as named, 0 LEAK/INCO/MISS |
| Release tools | `python3 -I tests/release/check-terms.py files\|history\|objects\|idents --expect m.naczenski@shopware.com\|inventory`, `python3 -I tests/release/verify-rewrite.py`; see RELEASING.md | `files`: 0 hits in the work tree |

CI (`.github/workflows/tests.yml`): Shopware 6.7.14.0 and the newest released 6.7, resolved on every run; trunk as an early warning. Order in the `integration` job: override check, seed, presets, integration suite, leak check. SwagCommercial isn't in CI: before a release run the unit suite and the leak check in a shop with Commercial by hand (RELEASING.md section 4; last: 1.0.0 with SwagCommercial 7.16.0).

Never print `SCOPE_PASSWORD`, `SCOPE_ADMIN_PASSWORD` or other credentials from the seed output.

## Conventions (observed in the code)
- `declare(strict_types=1);` in every PHP file; constructor injection with `private readonly`; services in `src/Resources/config/services.php` (PHP config).
- **Public API vs internal:** every class carries either the docblock `Public API: stable within a major version` (11 classes and interfaces) or `@internal` (44); the binding list is `docs/compatibility.md` (overview in `docs/extending.md`). From 1.0.0 the public API only breaks in a major version, deprecated in a minor version before (ADR-0009); guards may become stricter in any version.
- Scope rules: a new scoped entity needs a read rule (`ScopeRules` or a tagged `ReadRule`) **and** a write rule (`WriteGuardSubscriber` or a tagged `WriteRule`); the lists are kept in sync by hand, so add both, with tests, and a leak-check target (the coverage rule in `tests/acceptance/leak-check-writes.php` fails on a reachable record type without one; that often needs a seed record in `tests/ci/seed.php` too).
- Logic classes depend on storage interfaces (`CategoryTreeSource`, `CmsUsageSource`, `PromotionSource`, `ScopeLookup`, `RoleChannelLoader`) with `Dbal*` implementations; unit tests use the static doubles in `tests/Static*.php` and ids from `tests/Ids.php`.
- Guards match core route names and events by string; when Shopware renames one, the guard silently stops working, so check them against new Shopware versions.
- Errors: `ChannelScopeException` with `MN_CHANNEL_SCOPE__WRITE_DENIED`, `__SETTINGS_DENIED`, `__ROUTE_DENIED`; HTTP 403 from route guards, HTTP 400 (inside Shopware's write error) for refused entity writes.
- Admin texts in English and German (`src/Resources/app/administration/src/snippet`); the admin build in `src/Resources/public` is committed (Shopware's `bin/build-administration.sh` in the shop root).
- Every version gets a `CHANGELOG.md` entry; keep `docs/architecture.md` in sync with the rules (the module docs list current mismatches).
- **Never write the live shop's references** (its name, domains, theme names, server, paths, IP addresses, deploy or backup details, machine host names) into files, commit messages or tags; the docs stay generic, local paths are written as `<workspace>/…` or `<shop root>`. Check with `python3 -I tests/release/check-terms.py files` (and `history`, `idents`) before committing; RELEASING.md section 2 explains the term list. Commits use the repository-local identity `m.naczenski@shopware.com`.
- Before any irreversible publish step (force-push, tag), the full workflow runs green on GitHub (private fork or branch): local dockware shops differ from setup-shopware's source checkout (theme, port 8000, test entities in `APP_ENV=test`, `php -S` environment). LRN-0001.
- Release work on public history: test the owner's commands in zsh (`${t}:`), hash short secret files with the term key (HMAC), read every affected file of public commits before a rewrite, never propose evidence paths containing terms. LRN-0007.
