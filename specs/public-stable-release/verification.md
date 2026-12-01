# Verification: Public stable release 1.0.0 (local part)

Date: 2026-12-01 (T9). What can be proven before the push, proven on the final content; the public part (CI on the public repository, Packagist, the tag) follows in T10/T11. Details, break runs and environments: `evidence/t9-gate.md`. No term of the term list appears in this file.

## Recorded counts

| Check | Where | Result |
|---|---|---|
| Unit tests (`zend.assertions=1`) | fresh shop C 6.7.16.0 after review round 1 | 164 tests, 1442 assertions, 1 skipped (Commercial review summary); earlier runs on the round-0 code (shop B, lowest core 6.7.14.0, highest 6.7.16.2, 6.7.14.0 shop): 162 tests, 1435 assertions, 1 skipped |
| Unit tests with SwagCommercial 7.16.0 | 6.7.16.0 + Commercial (round-0 code) | 162 tests, 1440 assertions, 0 skipped |
| PHPStan level 8 | shop B, lowest (2.1.0), highest (2.3.7) | no errors |
| JS tests (Node 24) | shop B | 11 tests pass |
| Preset files | shop B | 6 valid |
| Admin override check | shop B, 6.7.14.0 shop | 14 components, 0 problems |
| `check-builds.php` | shop B | builds recorded for these sources, outputs present |
| Integration suite, default and `--order-by=random` | shop C, shop B, 6.7.14.0 shop, Commercial shop | 13 tests, 75 assertions, no skips |
| Leak check, reads | shop C, shop B, 6.7.14.0 shop | 94 paths, 0 read leaks; endpoint probes 5 refused, 1 skipped (Commercial route) |
| Leak check, writes | shop C, shop B, 6.7.14.0 shop | 627 attempts: 619 refused by the plugin, 8 refused as expected (`note`), 0 LEAK, 0 INCO, 0 MISS; 115 reachable record types (NOT_WRITTEN 15, mappings without an update 30); exit 0 |
| CI floors (`--min-tests`) | `.github/workflows/tests.yml` | unit 164, integration 13 (`actionlint` exit 0) |
| `check-terms.py files` | work tree | 0 hits (HEAD: 15 hits in 6 lines of `docs/system`, gone with T9's commit) |

The 8 expected refusals: deleting an address of the foreign order, the foreign document file and its media (409 `FRAMEWORK__DELETE_RESTRICTED`, API and Sync), registering a customer in the foreign channel (400, the plugin's code plus Shopware's `customer_language_not_in_sales_channel`, API and Sync).

## Open questions decided by running

- **OQ 2 (6.7.14.0 shop):** built from the dockware 6.7.16.0 image with a Composer downgrade to 6.7.14.0 (one template recipe file, `config/packages/mcp.yaml`, had to be moved away); unit, override check, integration suite and leak check green with the same counts.
- **OQ 10 (SwagCommercial):** checked with SwagCommercial 7.16.0 on 6.7.16.0; README names it. Unit (review-summary test runs) and integration green; the leak check refuses every write attempt but exits 1 on Commercial's own record types (not limited) and Advanced Search reads; owner decision 2026-12-01: documented, not fixed (FEAT-0002); RELEASING.md §4 step 2 checks against the README list.

## R11: README walkthrough

Fresh shop, README steps only, a local Composer artifact of the release content as the stand-in for Packagist: install, activate, role limited to one channel, presets by the README's command, non-admin user: the user sees only that channel and its product. Switch from a copied 0.12.2 install per README: the role's limit and the user's view are kept, plugin 1.0.0 from Composer. (`evidence/t9-gate.md`, *README walkthrough*.)

## R12: uninstall observed

With and without keeping data, deactivate/activate, reinstall: tables, rows, migration rows, role privileges and the limited user's view match `docs/data-and-privacy.md`, which now says "observed". Correction found: Shopware 6.7.16.0 leaves `public/bundles/mnsaleschannelscope` after uninstall; the data page says so.

## Consistency checklist

| Item | Checked against | Result |
|---|---|---|
| Package name `mnaczenski/sales-channel-scope` | `composer.json`, README, CHANGELOG, RELEASING, compatibility.md, docs/system/overview.md | consistent; `mn/sales-channel-scope` only where the switch from the old name is described (README, CHANGELOG) and in specs/knowledge history |
| URLs | every `github.com/…/MnSalesChannelScope` in `*.md`, `*.json`, `*.yml` | all `ShopwareCommunityProjects` (homepage, issues, source, security policy, badge, Packagist step); no other owner |
| Tag naming | RELEASING.md (no `v`, `1.0.0`; 22 `0.x` tags), workflow trigger `[0-9]+.[0-9]+.[0-9]+`, `tag-check` job, CHANGELOG | consistent; `v*` only where the old tags are described |
| Supported range and CI wording | README (Requirements, Support and versions), compatibility.md, CHANGELOG, workflow header, docs/testing.md | "Shopware 6.7.14 and newer 6.7 releases; CI runs on 6.7.14.0 and the newest released 6.7, resolved on every run; trunk as an early warning" in all; `composer.json` `~6.7.14` |
| 12-month period | README, compatibility.md (twice), SECURITY.md, CHANGELOG | 1.x fixes for 12 months after 2.0.0, best effort, in all |
| R7 limitations in README | unrestricted by default; integrations; Commercial and Flow Builder; totals in filters and sorting; screens offering refused actions; rules of limited users; role management (S3); deleting a channel (S4); mail, documents, Import/Export not probed; admin components, preset CLI, `bin/expand-preset.js` without automated tests; SwagCommercial by hand (with version); verified on supported versions only; **T6:** generic state transition route for unlimited entities; **T3:** layouts via products and default settings not integration-tested | all present |
| R11 topics in README | Composer install, activation, update, switch from copied/cloned install and from the old package name, uninstall, setup, presets, supported range, support promise, versioning promise, limitations, foundation wording | all present; walked through (above) |
| R13 | SECURITY.md: Shopware's security reporting form, foundation wording, no guarantee of assessment, answer, fix or timeline; CONTRIBUTING.md: organisation rules (licence, conventional commits, large changes first), setup, tests incl. leak check, submitting | present |
| R9: `api-review.md` covers every public item | every class marked `Public API: stable` (11) and every item of compatibility.md (tags, interfaces, rule building blocks, configuration classes, services, errors, constants, admin service, three routes, `acl_role.mnSalesChannels`, presets, command) | all named in the review; the HTTP status statement corrected (403 requests, 400 entity writes) |
| Late handoffs applied | T3: integration floor 13, layouts limitation; T4/T6: write-section docs (every attempt through both APIs, 400 vs 403, attempt count, `note` entries, derived coverage), docs/architecture.md rule tables, code map, cross-selling row removed, "state transitions … none needed" row replaced by `StateTransitionGuardSubscriber`, `ParentChannelRule` internal, `DeleteGuardSubscriber` and priorities; data page "observed"; T5: unit floor 164; T8: README SwagCommercial placeholder replaced | applied |
| Owner decisions 2026-12-01 | currencies refused (code, unit test, leak check, README, architecture, docs/system); delete contract in compatibility.md, extending.md, CHANGELOG | applied |
| docs/system and CLAUDE.md | architecture.md list of corrections (overview version, package, status, CI, open questions; tests-ci; read-write-rules incl. `order_tag`/`customer_tag`, cross-selling, currency; ownership-sources; scope-core); absolute local paths and term lines generic; CLAUDE.md commands, counts, Node issue (resolved), public/internal markers, check-terms convention | applied; `files` 0 hits in the work tree |

## Open items (handed back)

1. **T10:** contextual rewrite rules for the root commit's README lines 211, 213, 217 and `read-write-rules.md` lines 104, 183, 184 of `979079d` (sentences about the live shop's plugins and operator); inventory in `evidence/t9-gate.md`.
2. ~~RELEASING.md §4 step 2 expects "No leaks found" with SwagCommercial.~~ Resolved by the owner decision of 2026-12-01 (SwagCommercial documented, not fixed; FEAT-0002): §4 step 2 now requires every write attempt refused, no `LEAK` on Shopware's own record types and the Commercial findings matching README *Known limitations*.
3. ~~`api-review.md` promises HTTP 403 for every refusal.~~ Resolved in review round 1: 403 for refused requests, 400 inside Shopware's write error for refused entity writes (also in the `ChannelScopeException` docblock).
4. **Before tagging (owner decision 2026-12-01):** rerun the SwagCommercial check (RELEASING.md §4) on the final content after T10. The recorded SwagCommercial 7.16.0 run used the round-0 code. Review rounds 1 and 2 only made delete checks stricter and didn't touch Commercial's types. The README's "Last checked" line stays valid only once this rerun matches.
5. **Rewrite rule files:** deleted after the T10 review on 2026-12-01 (RELEASING.md §3 step 8); only their hashes stay in evidence/rewrite.md. Root-commit README kept as it is by owner decision (PRD decision log).
6. **SwagCommercial rerun on the final content (2026-12-01, RELEASING.md §4):** Shopware 6.7.16.0 with SwagCommercial 7.16.0.
   - Unit: 164 tests, 0 skipped. PHPStan: no errors. Integration: 13 tests, default and random order.
   - Leak check writes: 627 attempts, 619 refused by the plugin, 8 expected, 0 LEAK, 0 INCO.
   - MISS: 73 types. 72 are Commercial's; 1 is Shopware's own (`customer_group`, reachable only through Commercial).
   - Read leaks: only Advanced Search configurations and their fields.
   - Same counts as the round-0 run. The README list is completed by owner decision (PRD decision log). The result now matches §4 step 2.
