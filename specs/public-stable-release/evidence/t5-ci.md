# T5 evidence: CI for the public repository

Date: 2026-11-30. Throwaway containers only (no published ports, removed afterwards): `php:8.2-cli` with Composer copied from `composer:2` (extensions intl, zip, gd, pdo_mysql added; Node 24 from nodejs.org, checksum verified, for `composer test:js`), `dockware/shopware:6.7.16.0` (admin rebuild), `rhysd/actionlint` (`--network none`). Plugin copied in as the git-tracked files of the work tree plus the new CI helpers (`COPYFILE_DISABLE=1 tar --no-xattrs`); untracked files of parallel tasks (e.g. `tests/Integration/`) were not part of the static runs.

## Files
- `.github/workflows/tests.yml`: jobs `versions`, `static`, `builds`, `integration`, `js`, `presets`, `tag-check`; trigger `tags: ['[0-9]+.[0-9]+.[0-9]+']`; `permissions: contents: read`; header with the convention wording.
- `tests/ci/resolve-shopware-versions.py`, `tests/ci/check-skips.php`: copied from the sibling (`<workspace>/MnMultiDelivery/tests/ci/`), only the skip check's doc examples adapted.
- `tests/ci/check-builds.php`: copied and reduced to the administration build (source `src/Resources/app/administration/src`, output manifest + every file it names).
- `src/Resources/app/build-sources.sha256`: `ce7b5fae9f06772ddc0e30609fd11dae48fb18aa21fcc1f4fc1307fcc1d54a40` (30 git-tracked source files).
- `composer.json` scripts: `test:js` = `node --test tests/js/*.test.mjs`; new `test:integration`. `require-dev` unchanged (`phpstan/phpstan ^2.1` suffices for the lowest leg).

## Action pins (commit, release)
| Action | Commit | Release |
|---|---|---|
| actions/checkout | d23441a48e516b6c34aea4fa41551a30e30af803 | v6.1.0 |
| shivammathur/setup-php | f3e473d116dcccaddc5834248c87452386958240 | 2.37.2 |
| actions/upload-artifact | b7c566a772e6b6bfb58ed0dc250532a479d7789f | v6.0.0 |
| actions/setup-node | 949feb2413d6458794dcd2491c4babbbce0c15c1 | v7.1.0 (latest release) |
| shopware/github-actions/setup-extension | 8e9ec5370ce16b4b30c712155982f7fcf2139f44 | `main` on 2026-11-19 (still `main` on 2026-11-30; no tags) |

Each tag resolved with `gh api repos/<action>/git/ref/tags/<tag>` (all lightweight → commit). Nested floating calls of setup-extension (`shopware/setup-shopware@main`, `shopware/github-actions/shopware-version@main`) are named in the workflow comment. setup-extension's `env` input defaults to `test`; the workflow sets it and `APP_ENV: test` on the job explicitly.

## Results
| Check | Result |
|---|---|
| `actionlint` | clean (after replacing the unused loop variable `i` in the server wait loop, SC2034) |
| resolver | `lowest=v6.7.14.0`, `newest=v6.7.16.2`, static and integration matrices printed; `--url https://unreachable.invalid/core.json` → exit 1 with the error |
| lowest (`--prefer-lowest`, PHP 8.2) | `shopware/core 6.7.14.0`, `phpstan/phpstan 2.1.0`; PHPStan level 8: no errors; unit (`zend.assertions=1`): 132 tests, 1217 assertions, 1 skipped (Commercial review summary); skip check exit 0 |
| highest (PHP 8.2) | `shopware/core 6.7.16.2`; PHPStan: no errors; unit: 132 tests, 1 skipped; skip check exit 0 |
| skip check breaks | without `--allow` → exit 1 (unexpected skip named); `--min-tests 133` → exit 1 ("Too few tests"); missing file → exit 2 |
| admin rebuild (dockware 6.7.16.0, only this plugin active, `SHOPWARE_ADMIN_BUILD_ONLY_EXTENSIONS=1 bin/build-administration.sh`, Node 22 of the image) | files rewritten, byte-identical to the committed build (same 4 files, same SHA-256); nothing to commit |
| `check-builds.php` | `--write` in a git copy → hash above; check → exit 0; one space appended to `main.js` → exit 1 ("Sources changed …"); reverted → exit 0; JS output removed → exit 1; file-system mode (no git, `._junk` and `.DS_Store` planted) → same hash, exit 0 |
| `composer test:js` on Node 24.22.3 | 11 tests pass; old directory form `node --test tests/js/` fails on Node 24 (as documented) |
| seed-variable step (bash, outside CI) | partial variables → exit 1 naming the missing ones; all set + manifest → exit 0; passwords masked |
| `bin/console plugin:list --json` + `jq` (6.7.16.0) | lists active plugin names as used by the "Only this plugin is active" step |

Not run locally: the 8.3/8.4 highest legs (only `php:8.2-cli` allowed; highest dependencies were run on 8.2), the `integration` job end to end (needs T3's `tests/Integration/` and T4's seed/write section; T9 runs it in a throwaway shop), `tag-check` (copied unchanged from the sibling).

## Floors (raise in T9 to the final counts)
- unit `--min-tests 132` (current count; T6 adds tests).
- integration `--min-tests 5` plus a check that `CategoryOwnershipTest`, `CmsOwnershipTest` and `PromotionOwnershipTest` appear in the JUnit file; raise to T3's final count.
