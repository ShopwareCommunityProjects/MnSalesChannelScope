# Learning candidates: FEAT-0001
Raw log written during /build. Reviewed by /retro. Not read by other features.

| When | Task | Source | Observation |
|---|---|---|---|
| 2026-11-30 | T1 | implementer surprise | dockware/shopware:6.7.16.0 has no vendor/bin/phpunit; install phpunit ^11.5 into a scratch dir in the container. CLAUDE.md's unit command assumes a shop with dev deps. |
| 2026-11-30 | T1 | implementer surprise | dockware unpacks shopware.tar.zst at start: wait for vendor/shopware/core (~1 min) before running anything. |
| 2026-11-30 | T1 | implementer surprise | macOS tar copies AppleDouble ._* files; PHPUnit warns (failOnWarning). Use COPYFILE_DISABLE=1 tar --no-xattrs. |
| 2026-11-30 | T1 | implementer surprise | phpunit.xml.dist integration suite fails ("directory not found") until tests/Integration exists (T3); T5 must not run it before. |
| 2026-11-30 | T5 | implementer surprise | No Node on host; dockware ships Node 22; Node 24 had to be downloaded (checksum verified) into php:8.2-cli. Newest 6.7 is 6.7.16.2, not the 6.7.16.0 dockware pins. actionlint uses -no-color. |
| 2026-11-30 | T5 | implementer surprise | Integration job is red by design until T3 (tests/Integration) and T4 (SCOPE_* seed vars, SCOPE_TARGETS) land; first full run is T9 or public CI. |
| 2026-11-30 | T7 | implementer surprise | PHPStan config analyses tests/, so parallel tasks' in-progress files fail PHPStan in the shared tree. php:8.2-cli composer install needs --ignore-platform-req="ext-*". |
| 2026-11-30 | T7 | plan deviation | New binding promise added as doc-only: "who counts as limited (ADR-0002) only changes in a major version" (compatibility.md, ADR-0009). Owner informed. |
| 2026-11-30 | T2 | reviewer [LEARNING] | Commands the owner runs must be tested in the owner's shell (zsh on macOS): `"$t:composer.json"` is read as a zsh modifier (`:c`); write `${t}`. Extends MnMultiDelivery's publish-step shell-variable review item. |
| 2026-11-30 | T2 | review round 1 | CHANGES_REQUESTED: zsh-breaking variable in RELEASING §5 step 7; evidence/tooling.md promised a final run that wasn't there. |
| 2026-11-30 | T2 | review round 2 | APPROVED after zsh fix, evidence and json-based tag-versions. |
| 2026-11-30 | T3 | reviewer [LEARNING] | Test cleanup of Shopware side-effect rows (queue, log, invalidation) must target the ids the test produced; an id/time window alone also deletes other writers' rows on a shared DB. |
| 2026-11-30 | T3 | implementer surprise | Shopware leaves log_entry, full reindex messenger_messages and (prod) invalidation_tags rows behind when tests create channels/users; dockware ships two active demo plugins that must be deactivated for CI's plugin set. |
| 2026-11-30 | T3 | handoff | CI integration floor --min-tests 5 → 13 (T9); layouts via products and core.cms.default_* not integration-tested → README limitation wording (T9). |
| 2026-11-30 | T8 | handoff | Docs describe the T6-fixed uninstall before T6 lands; README has a SwagCommercial "not yet checked" placeholder; write-section docs based on T4's unfinished file — T9 must re-check all three. |
| 2026-11-30 | T3 follow-up | implementer surprise | Parallel agents overwrote each other's scratchpad helper (counts.sh); use task-prefixed script names in the shared scratchpad. Also: PHPStan offsetAccess.notFound in T4's tests/ci/seed.php:211 (handed to T4). |
| 2026-11-30 | T4 | reviewer [LEARNING] | Shopware's data layer silently drops unknown fields on update; validation never catches a misspelled update payload — check field names against the schema. |
| 2026-11-30 | T4 | review round 1 | CHANGES_REQUESTED: coverage per type not per operation (R5 AC needs C/U/D); "refused" passed with extra Shopware validation errors; transaction/delivery/generic state transitions not probed (and leak); expect matched status only; plugin_translation not excluded; preview-search probe 404 counted ok. |
| 2026-11-30 | T4 | implementer surprise | Shopware refuses deleting in-use records (409) before any guard; seed needs unused records to test deletes. Order state transition on a foreign order answers 404 but changes the state. |
| 2026-11-30 | T4 | review round 2 | APPROVED: 546 attempts, 34 write LEAKs, 11 read leaks, 0 INCO, 0 MISS; reproduced in CI order. Open scope-model question: presets grant currency:update though a currency applies to all channels (like payment methods, which are refused). |
| 2026-11-30 | T4 | implementer surprise | Shopware code that reads with the user's filtered context fails oddly instead of the plugin refusing (customer delete 500 INVALID_CRITERIA_IDS; registration customer_language_not_in_sales_channel). |
