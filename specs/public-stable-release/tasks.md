---
status: draft
---
# Tasks: Public stable release 1.0.0

> Published with the repository: name the live shop's references **only by category**, never the terms, in this file, in commit messages, evidence and handoffs. Agents never push, never tag, never add, remove or change remotes or GitHub settings.

Shared rules: repository-local git identity (T1) before any commit; scratch git work outside the repository sets `GIT_AUTHOR_EMAIL`/`GIT_COMMITTER_EMAIL=m.naczenski@shopware.com`. No PHP on the host: PHP runs in throwaway containers (Open question 2: images already present, no published ports, one per task, removed by the task) or, for short checks only, in tier-app under the shop lock (`docker exec tier-app mkdir /tmp/mn-shop-lock`; wait if it exists; `rmdir` only if you took it; tier-app runs two other plugins, so it never counts as a CI-equivalent run). Shop runs that stand in for CI: only this plugin active, `APP_ENV=test`. Never print `SCOPE_PASSWORD`, `SCOPE_ADMIN_PASSWORD`, a term or a token. Raw evidence in `specs/public-stable-release/evidence/` (categories only).

Agent sizing: one implementer per task. Reviewer only where risk justifies it: T2 (term leaks, verifier), T3 and T4 (release gate tests of a permissions plugin), T6 (security fixes), T10 (history rewrite). No reviewer for T1, T5, T7, T8, T9, T11 (small or checked by later tasks; the orchestrator reads the diff). T5 gets a reviewer only if the owner wants one for the first public CI run.

Owner answers needed before start (architecture.md, Open questions): 1 (T2); 2 (T3, T4, T5, T9); 3 (T6, T8); 6, 9 (T1); 7, 11 (T2); 9 (T8); 10, 12 (T5, T9); 4 is a checkpoint inside T7; 5 a checkpoint inside T6; 8 is a publish-step detail (T2 writes it as decided).

| ID | Title | Depends on | Requirements | Status |
|---|---|---|---|---|
| T1 | Foundation: identity, package metadata 1.0.0, export rules, integration suite, changelog stub | owner OQ 6, 9 | R2, R6, R8, R11 | done |
| T2 | Release tooling: term list, scanner, rewrite verifier, RELEASING.md | owner OQ 1, 7, 11 | R1, R2, R3, R4, R10, R15 | done |
| T3 | Integration-test base and ownership tests against a real shop | T1, owner OQ 2 | R6 | done |
| T4 | Leak check covers writes: seed and write section | owner OQ 2 | R5 | done |
| T5 | CI for the public repository | T1, owner OQ 2, 12 | R8, R10 | done |
| T6 | Fix gaps found by R5/R6, uninstall cleanup | T3, T4, T7, owner OQ 3 (checkpoint OQ 5) | R5, R6, R12 | done |
| T7 | Public API review and the 1.0.0 promise | T1 (checkpoint OQ 4) | R9, R14 | done |
| T8 | Docs for outsiders: README, data page, SECURITY, CONTRIBUTING, testing.md | T1, T7, owner OQ 3, 9 | R7, R11, R12, R13, R14 | done |
| T9 | Local release gate, consistency, docs/system and CLAUDE.md | T1–T8, owner OQ 2, 10 | R1 (files), R5–R9, R11–R14 (local part) | | done |
| T10 | History rewrite, verification, swap | T9 | R1, R2, R3, R4 (local refs) | done |
| T11 | After the owner's push: public CI, tag gate, install from Packagist | T10 + owner publish steps | R1 (re-check), R4, R8, R10, R11, R15 | done (public CI green, tag 1.0.0 run 46627185217; Packagist and protection rules deferred by the owner) |

Waves (no two tasks of a wave own the same file): **W1** T1, T2, T4 · **W2** T3, T5, T7 · **W3** T6, T8 · **W4** T9 (exclusive) · **W5** T10 (exclusive repository: no other agent working) · **W6** T11 (owner pushes first).

Cross-task conventions: **package name, version, URLs** owned by T1, verified by T9 (no stale `mn/sales-channel-scope` outside the README's switch step, old changelog entries, specs and knowledge). **Seed variables and manifest** (`SCOPE_USER`, `SCOPE_PASSWORD`, `SCOPE_ADMIN_USER`, `SCOPE_ADMIN_PASSWORD`, `SCOPE_FOREIGN_CHANNEL|ORDER|CUSTOMER|PRODUCT`, `SCOPE_TARGETS`) fixed in architecture.md, produced by T4, passed by T5's workflow. **Integration suite name and paths** (`integration`, `tests/Integration/Ownership/*`) fixed by T1/T3, run by T5. **Tag naming** (`1.0.0` style) owned by T2, used by T5 (trigger, tag check) and T10. **CI and supported-range wording** fixed in architecture.md, built by T5, written by T7 (compatibility.md) and T8 (README); T9 verifies they agree. **12-month 1.x sentence** owned by T7, repeated by T8. **CHANGELOG `## 1.0.0`**: stub T1, content T7, "Fixed"/"Security" lines T6, corrections T9.

## T1: Foundation: identity, package metadata 1.0.0, export rules, integration suite, changelog stub
- Goal: Every shared hotspot change made once before parallel work, and no further commit with the machine address.
- Owns files: `.git/config` (`user.email`, `user.name` only); `composer.json` (all but `scripts` and `require-dev`); `.gitattributes` (new); `phpunit.xml.dist`; `CHANGELOG.md` (only the `## 1.0.0` heading with a placeholder line).
- Depends on: owner answers to Open questions 6 (export rules) and 9 (authors).
- Requirements: R2, R6 (suite), R8, R11.
- Done when:
  - `git config --local user.email` is `m.naczenski@shopware.com`, `user.name` `Moritz Naczenski`; every commit after `979079d` (incl. the planning commit) has that author and committer email, or the handoff lists the commits for T10's mailmap.
  - `composer.json`: name `mnaczenski/sales-channel-scope`, version `1.0.0`, authors as decided, `homepage`, `support.issues|source|security` on `https://github.com/ShopwareCommunityProjects/MnSalesChannelScope`; nothing else changed (diff reviewed).
  - `phpunit.xml.dist` has the `integration` suite (`tests/Integration`) next to `unit`; `--testsuite unit` still runs the 132 tests.
  - `.gitattributes` as decided; `git archive --worktree-attributes HEAD | tar -t` (and plainly after the commit) misses the excluded paths and contains `src/` incl. the admin build, `bin/`, `composer.json`, `README.md`, `LICENSE`, `CHANGELOG.md`.
  - `composer validate --strict --no-check-lock --no-check-version` passes in a throwaway `composer:2` container (file piped in).
  - Handoff: every remaining `mn/sales-channel-scope` and old-URL occurrence (README badge, docs, CLAUDE.md) for T7, T8, T9.

## T2: Release tooling: term list, scanner, rewrite verifier, RELEASING.md
- Goal: R1–R4 checkable without writing a term into the repository; the owner's publish steps and the tag gate written down.
- Owns files: `RELEASING.md` (new); `tests/release/check-terms.py` (new, copied); `tests/release/verify-rewrite.py` (new, adapted); `specs/public-stable-release/evidence/tooling.md`; outside the repository: additions to `~/.config/mn-release-terms/sales-channel-scope/terms.tsv` (the orchestrator creates the directory, OQ 1).
- Depends on: owner answers to Open questions 1, 7, 11.
- Requirements: R1, R2, R3, R4, R10, R15.
- Done when:
  - Term list present (0700/0600) and reviewed against this repository's files, history and paths for terms the copied list lacks; additions by category only; `RELEASING.md` table generated with `check-terms.py table`.
  - `check-terms.py`: only the default directory (`sales-channel-scope`) and the feature id changed; refusals still work (list inside a work tree, readable by others, empty, table mismatch).
  - `verify-rewrite.py`: tag mapping `v<x>` → `<x>` for lightweight tags; per-commit allowed paths (`README.md`, `docs/system/`, `specs/`, `knowledge/`, `CLAUDE.md`) checked for **every** commit (history-paths), not only HEAD; positive control picked at run time by property.
  - `RELEASING.md` §1–§5 as in architecture.md, adapted from `<workspace>/MnMultiDelivery/RELEASING.md`: gate rows R5/R6 name the leak check's write section and `tests/Integration/Ownership/*`; §3 records `old-ids-replaced.txt` (here all 24 commits, since the root changes) and uses it for every old-id check; §5 uses the organisation URL, deletes the 19 `v*` tags, creates annotated `0.11.3`/`0.12.0`/`0.12.1` on the mapped commits, pushes 22 tags, deletes old workflow runs, Packagist incl. organisation third-party access, R10 gate for `1.0.0`, rulesets last; §4 the manual SwagCommercial check.
  - Evidence: `inventory` reproduces the known categories (3 files at HEAD, root-commit README lines, `979079d` lines, 19 machine identities, reflogs) and nothing unexpected; no binary to inspect (recorded); break runs: planted term in a scratch clone fails `files`/`history`/`objects`; wrong email fails `idents`; tampered blob, path changed outside the allowed set in a middle commit, and a wrongly renamed tag fail `verify-rewrite.py`.
  - Trial filter-repo run on a scratch single-branch clone (neutral run-time token, `--tag-rename v:`) passes the verifier and fails with one extra rule. Scratch clones removed.
  - `check-terms.py files` reports 0 hits in `RELEASING.md`, `tests/release/` and `specs/public-stable-release/**`.

## T3: Integration-test base and ownership tests against a real shop
- Goal: Every ownership decision of R6 proven against real SQL, with an allowed and a refused case.
- Owns files: `tests/Integration/IntegrationTestCase.php` (new); `tests/Integration/Ownership/CategoryOwnershipTest.php`, `CmsOwnershipTest.php`, `PromotionOwnershipTest.php` (new); `specs/public-stable-release/evidence/t3-ownership.md`.
- Depends on: T1 (suite); owner answer to Open question 2.
- Requirements: R6.
- Done when:
  - `IntegrationTestCase` boots the shop kernel (`APP_ENV` from the environment), creates limited users per channel set (role, mapping row, user; `AdminApiSource` context), resets request-scoped services between users, creates two own sales channels with own entry categories; cleanup verified (row counts of the touched tables equal before and after a full run).
  - Tests per architecture.md table: category tree, layout used in a channel, landing page, promotion, new layout owned by its creator; each with an allowed case (found, update saves) and a refused case (not found, update refused with `MN_CHANNEL_SCOPE__WRITE_DENIED`); plus the shared-category case.
  - Break runs recorded: one SQL condition each in `DbalCategoryTreeSource`, `DbalCmsUsageSource`, `DbalPromotionSource` changed in a scratch edit (reverted) makes the matching test fail.
  - Suite passes in a throwaway `dockware/shopware:6.7.16.0` shop with only this plugin active, under `APP_ENV=test` and `prod`, twice in a row; PHPStan level 8 clean on the new files (also with the lowest dependencies in a `php:8.2-cli` container, as CI's lowest leg).
  - Any refused case that passes (a gap) is reported to the orchestrator for T6, with the test marked accordingly (not deleted).

## T4: Leak check covers writes: seed and write section
- Goal: CI proves that a limited user can't create, change, delete, move or cross-assign records of another channel or shared records, for every reachable record type.
- Owns files: `tests/ci/seed.php`; `tests/acceptance/leak-check.php`; a helper file under `tests/acceptance/` if the write section is split out; `specs/public-stable-release/evidence/t4-leak-writes.md`.
- Depends on: owner answer to Open question 2.
- Requirements: R5.
- Done when:
  - Seed as in architecture.md: write privileges for the limited role (role/user/integration/app management excluded), the oracle administrator, foreign, shared and own records per record type with dedicated entry categories, the `SCOPE_TARGETS` manifest; prints the fixed variables; refuses a second run with a clear message; read section of the leak check unchanged in result.
  - Write section: PATCH, DELETE, create, move and cross-channel assignment attempts as listed in architecture.md, through the entity API and once through the Sync API, plus the guarded endpoints (clone, state transition, theme assign, settings batch); refused = plugin code **and** unchanged oracle; INCONCLUSIVE fails unless the target names the outcome with a reason; coverage rule fails on any reachable type without a target or a reasoned `NOT_WRITTEN` entry.
  - In a throwaway 6.7.16.0 shop with only this plugin (seed, six presets, `php -S` or the shop's web server): the full check runs; every result recorded by category. Each `LEAK` is a finding for T6 (the check stays red for it, nothing is accepted silently).
  - Break runs recorded: a guard branch removed (scratch, reverted) turns a refused attempt into a `LEAK`; a target removed fails the coverage rule; a payload typo yields INCONCLUSIVE and fails.
  - Handoff to T5: exact commands and variables; to T8: what the write section covers for docs/testing.md; to T6: the list of leaks with entity, attempt and response code.

## T5: CI for the public repository
- Goal: A workflow that runs every R8 job on 6.7.14.0 and the newest released 6.7, can't be green without having tested, and checks tags.
- Owns files: `.github/workflows/tests.yml`; `tests/ci/resolve-shopware-versions.py`, `tests/ci/check-skips.php`, `tests/ci/check-builds.php` (new, copied and adapted); `src/Resources/app/build-sources.sha256` (new); `src/Resources/public/administration/**` (only if the rebuild differs); `composer.json` (`scripts`, `require-dev` only); `specs/public-stable-release/evidence/t5-ci.md`.
- Depends on: T1; owner answers to Open questions 2 and 12. Uses T3's and T4's commands as fixed in architecture.md (doesn't wait for them).
- Requirements: R8, R10.
- Done when:
  - Jobs as in architecture.md: `versions`, `static` (version assertions, PHPStan, unit with JUnit, skip check allowing only the Commercial review-summary test, `--min-tests` floor), `integration` (version assertion, override check, seed into `$GITHUB_ENV`, presets, integration suite with `APP_ENV=test` and skip check without allowed skips, leak check incl. writes, JUnit artifact), `js` (Node 24, glob form), `presets`, `builds`, `tag-check`; trigger without `v`; `permissions: contents: read`; actions pinned by SHA with the release in a comment; nested floating calls commented; header with the convention wording.
  - Throwaway `php:8.2-cli` + `composer:2`: `--prefer-lowest` installs `shopware/core 6.7.14.*` and PHPStan reports 0 errors (raise `phpstan/phpstan` only if needed); highest installs the newest 6.7; unit tests pass on both with `zend.assertions=1`.
  - Admin build rebuilt once in a throwaway shop (`SHOPWARE_ADMIN_BUILD_ONLY_EXTENSIONS=1`); identical or committed; `check-builds.php` passes and fails after a one-byte source change (break run, reverted); hash over git-tracked content with normalised paths.
  - `actionlint` clean; resolver prints `v6.7.14.0` and the current newest and fails on an unreachable URL; `check-skips.php` fails on an unexpected skip and on too few tests (fixtures in the scratch area); `composer test:js` works on Node 24.
  - Handoff to T7/T8/T9: CI wording as built; floors to raise once T3/T4/T6 have landed.

## T6: Fix gaps found by R5/R6, uninstall cleanup
- Goal: No known write gap or ownership error ships in 1.0.0; uninstall removes everything it should.
- Owns files: the `src/` files each fix needs (expected: `src/Subscriber/WriteGuardSubscriber.php` and/or a new tagged rule, `src/Scope/ScopeRules.php`, `src/Resources/config/services.php`, `src/MnSalesChannelScope.php`); matching unit tests under `tests/Unit/**` and doubles `tests/Static*.php`; `CHANGELOG.md` (`## 1.0.0` "Fixed"/"Security" lines only); `specs/public-stable-release/evidence/t6-fixes.md`.
- Depends on: T3, T4 (findings), T7 (docblock edits committed first); owner answer to Open question 3; checkpoint Open question 5 for any fix that would change the scope model.
- Requirements: R5, R6, R12.
- Done when:
  - Every `LEAK` from T4 and every failing refused case from T3 is fixed (read rule **and** write rule where an entity is new to the rules, unit test per CLAUDE.md's five cases) or, by owner decision, recorded as a limitation for T8 (wording handed over).
  - Uninstall without keeping data drops both plugin tables (if OQ 3 accepted); with keeping data drops nothing; unit-tested.
  - T4's leak check (read and write) and T3's suite pass in a throwaway 6.7.16.0 shop with only this plugin; unit suite and PHPStan (lowest and highest) green.
  - Each fix has a changelog line naming the effect (security wording for leaks); no public API change (or named, with owner approval).

## T7: Public API review and the 1.0.0 promise
- Goal: One recorded review of the whole public API before the freeze; the binding promise and support period written down.
- Owns files: `specs/public-stable-release/api-review.md` (new); `docs/compatibility.md`; `docs/extending.md`; `CHANGELOG.md` (`## 1.0.0` content); `knowledge/decisions/ADR-0007…`, new `ADR-0009…`; `knowledge/INDEX.md`; class docblocks in `src/**/*.php` (docblocks only, no code). Not the administration sources (their hash is recorded by T5); an approved change there is handed to T9, which rebuilds and re-records the hash.
- Depends on: T1. Checkpoint: Open question 4.
- Requirements: R9, R14.
- Done when:
  - `api-review.md`: one row per public item as listed in architecture.md, verdict and reason; every review question answered; cross-checked against `grep` of `src/` for classes named in the docs.
  - Every non-public PHP class carries `@internal`; public classes carry a short public marker; doc-only changes applied; breaking proposals listed and applied only after approval.
  - compatibility.md: binding promise, deprecation rule, stricter guards allowed in any version, 0.x unsupported, 12-month 1.x period, best effort for response times and security fixes, supported range and CI wording per convention, package name; extending.md's public API table equals compatibility.md's.
  - ADR-0007 `superseded by ADR-0009`; ADR-0009 written; INDEX updated; no term in any touched knowledge file.
  - CHANGELOG `## 1.0.0`: rename and switch, review and every change (or "no public API changed"), promise and support period, range, CI, leak check writes, integration tests; earlier entries untouched.
  - Unit tests and PHPStan pass (throwaway container). Handoff to T8: README wording for versioning, support period and extending.

## T8: Docs for outsiders: README, data page, SECURITY, CONTRIBUTING, testing.md
- Goal: Someone outside can install, update, set up, uninstall, contribute and report vulnerabilities from the repository alone, and knows what the plugin stores.
- Owns files: `README.md`; `docs/data-and-privacy.md` (new); `SECURITY.md` (new); `CONTRIBUTING.md` (new); `docs/testing.md`; `docs/architecture.md` (Limitations section only).
- Depends on: T1, T7; owner answers to Open questions 3 and 9. T4's and T6's handoffs (write coverage, new limitations) are applied by T9 if they arrive later.
- Requirements: R7, R11, R12, R13, R14.
- Done when:
  - README covers every R11 topic (Composer install, activation, update, switch from a copied/cloned install and from `mn/sales-channel-scope`, uninstall incl. "deactivating lifts every limit", setup and presets, supported range, support promise, versioning promise, 12-month period) and the foundation wording replaces the proof-of-concept banner; badge on the organisation URL; **Known limitations** lists every item of R7 (incl. "unrestricted by default" and the untested admin components, preset CLI and expand script; Commercial checked by hand with version; verified on the supported versions only); generic shop examples only.
  - Data page lists every item of architecture.md with purpose, retention, consent and uninstall with/without keeping data, marked "derived from code" until T9 observes it.
  - SECURITY.md and CONTRIBUTING.md contain the R13 items, adapted from the sibling; nothing about the owner's machine or the live shop.
  - docs/testing.md: integration suite, seed variables, leak check write section and coverage rule, CI as built; the stale points listed in architecture.md fixed.
  - `check-terms.py files` (T2) finds nothing in the owned files.

## T9: Local release gate, consistency, docs/system and CLAUDE.md
- Goal: Everything provable before the push is proven on the final content; project docs match the release.
- Owns files: `specs/public-stable-release/verification.md` (new); `specs/public-stable-release/evidence/**` (except files of T2–T6); `CLAUDE.md`; `docs/system/**`; corrections the checks require in `README.md`, `docs/*.md`, `SECURITY.md`, `CONTRIBUTING.md`, `RELEASING.md` (§1/§5 wording only), `CHANGELOG.md`, the `--min-tests` floors in `.github/workflows/tests.yml`.
- Depends on: T1–T8; owner answers to Open questions 2 and 10. Exclusive slot.
- Requirements: local part of R1, R5–R9, R11–R14.
- Done when:
  - Fresh throwaway `dockware/shopware:6.7.16.0` with only this plugin, `APP_ENV=test`: unit, PHPStan, JS, presets, override check, `check-builds.php`, seed, presets, integration suite (default and random order), leak check incl. writes — all green; counts recorded; CI floors set to the final counts. A 6.7.14.0 shop is attempted (OQ 2) and the result recorded.
  - Following only the README in a fresh shop: Composer install from a local artifact of the release commit (stand-in for Packagist), activate, limit a role to a channel, apply a preset, log in as that user and see only that channel (R11); a copied 0.12.2 install switched per README keeps its role limits.
  - Uninstall observed once without and once with keeping data (tables, role privileges, behaviour of formerly limited roles); data page corrected to "observed" (R12).
  - SwagCommercial check per OQ 10, or the README wording the owner chose.
  - Consistency checklist in verification.md: package name and URLs; tag naming in RELEASING.md and workflow; supported range and CI wording in README, compatibility.md, CHANGELOG, workflow; 12-month period; every R7 limitation (incl. T6's), R11 topic, R13 item; `api-review.md` covers every public item; late handoffs of T4/T6 applied to docs.
  - docs/system corrections and CLAUDE.md updates from architecture.md applied (absolute local paths and term lines replaced by generic wording); `check-terms.py files` reports 0 hits on HEAD and in the work tree; `inventory` saved for T10 (categories only).

## T10: History rewrite, verification, swap
- Goal: `main` and its tags free of the live shop's references and the machine address, otherwise identical, tags renamed, with a restorable backup.
- Owns files: the repository's `.git` (exclusively); outside the repository: backup folder, rules, mailmap, scratch clones; after the swap `specs/public-stable-release/evidence/rewrite.md` (new commit).
- Depends on: T9; working tree clean, every task committed, no other agent in the repository.
- Requirements: R1, R2, R3, R4 (local refs).
- Done when:
  - Backup verified (bundle verify; directory copy HEAD, count, fsck, tracked checksums; old refs and `ls-remote` recorded incl. the full `main` id) before anything else.
  - Rules: a contextual rule per affected line (from `inventory`) before each bare-term rule; rewritten lines read for grammar; mailmap maps the machine address only.
  - Positive control (run-time token) passes and its break run fails, on scratch clones.
  - On a `--no-local --single-branch` clone: filter-repo with rules, mailmap, `--tag-rename v:`, `--prune-empty never --prune-degenerate never`; `check-terms.py files|history|objects` 0 hits; `idents` clean; `verify-rewrite.py` PASS (24 + this feature's commits, content equal apart from listed replacements, per-commit paths in the allowed set, 19 tags `0.2.0`…`0.12.2` on mapped commits, lightweight); `git fsck --full` clean; `old-ids-replaced.txt` written.
  - Swap in place; no remote, no `refs/original`, reflogs expired, `gc --prune=now`; scanners repeated; local identity set again.
  - `evidence/rewrite.md` (categories only): counts, old/new ids, mapping of every release commit incl. the new ids of `f318658`, `eb78dd0`, `4545b60` for the owner's tags, scanner/verifier summaries, rule-file hashes; committed; scanners still pass.

## T11: After the owner's push: public CI, tag gate, install from Packagist
- Goal: Close R4, R8, R10, R11 and R15 on the public repository; agents only read CI and prepare fix commits locally.
- Owns files: `specs/public-stable-release/verification.md` (append); any file a CI fix requires (each a normal local commit scoped to the failing job, handed to the owner); `RELEASING.md` corrections if a publish step was wrong.
- Depends on: T10 and the owner's publish steps up to the push of `main` and the 22 tags.
- Requirements: R1 (re-check), R4, R8, R10, R11, R15.
- Done when:
  - `git ls-remote origin` equals `git show-ref -d --heads --tags`: `main`, 22 0.x tags without `v`, no `v*`, no replaced id (R4).
  - CI run for the release commit: every job green on 6.7.14.0 and the resolved newest 6.7 (trunk may fail); resolved versions and jobs recorded (read-only `gh`).
  - Before the owner tags: `check-terms.py files history objects idents` pass; RELEASING.md gate ticked R1–R9.
  - After the owner tags `1.0.0`: tag commit = green commit, tag-check green (R10); Packagist shows `mnaczenski/sales-channel-scope` 1.0.0 (R15).
  - Throwaway shop: install from Packagist following only the README works (R11 final); container removed. verification.md lists every AC R1–R15 with result and evidence.
