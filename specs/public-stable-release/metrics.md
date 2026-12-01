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
- Acceptance criteria met first time:
- Acceptance criteria needing rework:
- Total escalations to user:
- agent-stack plugin version: 1.0.0
