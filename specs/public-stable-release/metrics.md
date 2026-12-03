# Run metrics: FEAT-0001
Written during the flow. Read by /retro and /evolve.

## Gate edits (how much the human changed agent drafts)
| Artifact | Lines changed | Sections changed | Main reason |
|---|---|---|---|
| prd.md | 1 (status line only) | front matter | owner approved unchanged (status draft → approved) |
| architecture.md | 2 | front matter, Open questions | owner accepted all 12 proposals unchanged; status approved |
| tasks.md | 0 | – | approved unchanged |

## Build
| Task | Review rounds | Escalated | Plan deviation | Owned-file violation |
|---|---|---|---|---|
| T1 | 0 (no reviewer planned) | no | no | no |
| T5 | 0 (no reviewer planned) | no | yes (minor: extra CI guard steps; Node 24 downloaded) | no |
| T7 | 0 (no reviewer planned) | no | yes (one added promise, doc-only) | no |
| T2 | 2 | no | yes (added verifier checks ids, tag-versions) | no |
| T3 | 1 | no | minor (limitedContext takes entity list; landing pages in CmsOwnershipTest) | no |
| T8 | 0 (no reviewer planned) | no | minor (testing.md from T3 evidence; dockware phpunit note) | no |
| T9 | 2 (reviewer added: guard code changed) | yes (after round 2: one README phrase, applied by the orchestrator with owner consent; SwagCommercial rerun before tagging) | yes (src scope extension: currency refusal, per-command delete marks, WriteRule contract; seed.php of T4, RELEASING §4 of T2, api-review of T7) | no (all extra files authorised by the orchestrator) |
| T10 | 1 (APPROVED) | no | minor (mailmap hash keyed instead of SHA-256; rule files kept until review; backup under ~/Backups per RELEASING, not the suggested path) | no |
| T4 | 2 | no | yes (done-when "read section unchanged in result" not met: new seed data exposed 11 read leaks, for T6) | no |
| T6 | 2 | no (owner decision pending on WriteRule delete contract) | yes (extra refund guard; 8 further gaps from derived coverage; DeleteGuardSubscriber) | yes (edited T4's seed.php and leak-check-writes.php; accepted by reviewer) |

## Outcome
- Acceptance criteria met first time: R2, R3, R4, R10, R13, R14 (6 of 15)
- Acceptance criteria needing rework:
  - R1: term hits in docs/system found in T9; T10 review round 1: plain SHA-256 of short secret files, root-commit README phrases without a term (owner kept them)
  - R5: T4 two review rounds (coverage per operation, "refused" too loose, state transitions not probed); the new write section found 45 leaks fixed in T6 (2 rounds); T9 round 1 found the early delete check looser for tagged WriteRules; on public CI the leak check first checked 0 paths silently and talked to the wrong server
  - R6: T3 review round 1 (side-effect cleanup by produced ids); CI seed failed on GitHub (theme not assigned)
  - R7: README SwagCommercial wording overstated (T9 rounds 1 and 2); limitation list completed after the Commercial rerun
  - R8: integration job red on public main 6 times; 4 fixes (theme, port 8000, test entities in APP_ENV=test, php -S env) plus immutable media.private on 6.7.16.2
  - R9: api-review promised 403 for every refusal; corrected to 403 requests / 400 entity writes (T9 round 1)
  - R11: Packagist install (final check) still open; local walkthrough passed first time
  - R12: data page written before T6 changed uninstall; T9 observation corrected the `public/bundles` leftover
  - R15: publish steps worked, but Packagist (step 11) and protection rules (step 13) not done yet
- Total escalations to user: 6 (currency writes, early-delete WriteRule contract, SwagCommercial documented not fixed, T9 README phrase after 2 review rounds, root-commit README wording, Commercial list completion after rerun); the 12 architecture open questions answered at the plan gate are not counted
- agent-stack plugin version: 1.0.0
