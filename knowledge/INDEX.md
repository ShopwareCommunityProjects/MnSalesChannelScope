# Knowledge index
One line per entry. Agents read this file first, then open only the entries relevant to their module or task.
Maintained by /learn, /retro and /tidy. Keep it short: retired entries are removed from this index.

## Learnings
| ID | Type | Scope | Summary | Status |
|---|---|---|---|---|
| [LRN-0001](learnings/LRN-0001-run-the-integration-job-on-github-before-the-irreversible-pu.md) | mistake | global | Run the integration job on GitHub (fork/branch) before any irreversible publish step | accepted |
| [LRN-0002](learnings/LRN-0002-make-a-gate-that-checked-nothing-fail.md) | mistake | tests-ci | A gate that checked nothing (no schema, 0 paths) must fail | accepted |
| [LRN-0003](learnings/LRN-0003-classify-write-attempts-with-the-administrator-oracle-never.md) | gotcha | read-write-rules | Classify write attempts with the admin oracle; the DAL drops unknown fields, has immutable fields, 404-then-transition, 409 | accepted |
| [LRN-0004](learnings/LRN-0004-never-let-a-guard-change-what-extension-points-see.md) | convention | guards | Guards never change what extension points see: no stopPropagation, early checks only allow, marks cleared per check | accepted |
| [LRN-0005](learnings/LRN-0005-give-mappings-translations-and-child-tables-the-same-rule-wh.md) | convention | read-write-rules | A new channel-owned type brings its mappings, translations and children, seed records and leak-check targets in one change | accepted |
| [LRN-0006](learnings/LRN-0006-set-up-throwaway-test-shops-the-same-way-every-time.md) | gotcha | tests-ci | Throwaway dockware shops: wait for unpack, drop demo plugins, scratch PHPUnit, tar without xattrs, cleanup by produced ids | accepted |
| [LRN-0007](learnings/LRN-0007-keep-release-work-on-public-history-free-of-leaks-beyond-the.md) | convention | global | Public-history release work: zsh-safe commands, keyed hashes for short secrets, read whole affected files, no term paths | accepted |
| [LRN-0008](learnings/LRN-0008-plan-a-public-ci-dry-run-before-the-publish-task.md) | mistake | planning | Plan a public-CI dry run before the publish task | accepted |
| [LRN-0009](learnings/LRN-0009-size-the-fix-task-after-a-new-security-gate-as-open-ended.md) | mistake | planning | Size the fix task after a new security gate as open-ended, with a reviewer | accepted |
| [LRN-0010](learnings/LRN-0010-run-optional-dependency-checks-before-writing-their-document.md) | mistake | planning | Run optional-dependency checks (SwagCommercial) before writing their docs | accepted |
| [LRN-0011](learnings/LRN-0011-observe-destructive-lifecycle-steps-before-documenting-them.md) | mistake | planning | Observe uninstall/upgrade in a test shop before documenting them | accepted |

## Decisions
| ID | Title | Scope | Status |
|---|---|---|---|
| [ADR-0001](decisions/ADR-0001-data-layer-filter.md) | Enforce channel scope in the data layer, like Shopware's media visibility | global | proposed |
| [ADR-0002](decisions/ADR-0002-scope-model-default-open.md) | Scope model: limited only if every role has channels; everything else unrestricted | scope-core | proposed |
| [ADR-0003](decisions/ADR-0003-write-guard-read-only-shared.md) | Writes: shared records are read-only; hard-coded guard plus tagged WriteRules | read-write-rules | proposed |
| [ADR-0004](decisions/ADR-0004-derived-ownership.md) | Derive ownership of categories, layouts and promotions instead of storing it | ownership-sources | proposed |
| [ADR-0005](decisions/ADR-0005-permission-presets.md) | Permission presets as JSON files with expanded privilege snapshots | presets | proposed |
| [ADR-0006](decisions/ADR-0006-admin-ux-only.md) | The administration is UX only; the server enforces everything | administration | proposed |
| [ADR-0007](decisions/ADR-0007-compat-policy-0x.md) | Compatibility: semver from 1.0; 0.x may break; guards may become stricter any time | global | superseded by ADR-0009 |
| [ADR-0008](decisions/ADR-0008-known-limitations-s3-s4.md) | Role self-escalation (S3) and roles left without channels (S4) stay documented limitations | scope-core | accepted |
| [ADR-0009](decisions/ADR-0009-binding-semver-promise.md) | Binding semver promise from 1.0.0; guards may still become stricter; 1.x supported 12 months after 2.0.0 | global | accepted |
| [ADR-0010](decisions/ADR-0010-leak-check-release-gate.md) | The leak check is the release gate for every reachable record type | tests-ci | accepted |
| [ADR-0011](decisions/ADR-0011-early-delete-check.md) | Deletes checked early per command; tagged write rules called twice for a delete | guards | accepted |
| [ADR-0012](decisions/ADR-0012-installation-wide-records-read-only.md) | Installation-wide records (payment/shipping methods, currencies) are read-only for limited users | read-write-rules | accepted |
| [ADR-0013](decisions/ADR-0013-release-term-list.md) | Release term list as HMAC hashes; one-time history rewrite with contextual rules | global | accepted |
