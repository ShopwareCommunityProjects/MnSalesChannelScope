---
id: ADR-0010
status: accepted
scope: tests-ci
created: 2026-12-01
source: FEAT-0001
---
# The leak check is the release gate for every reachable record type

## Context
The plugin limits reads and writes for limited admin roles across more than a hundred Shopware record types. Unit and integration tests prove single rules, but not that every reachable type is covered. FEAT-0001 needed a release gate (R5, R6) that also catches types added by Shopware or by new rules. The architecture marked this as an ADR candidate.

## Decision
`tests/acceptance/leak-check.php` (reads, endpoints, records by id, settings) and `leak-check-writes.php` (create, change, delete, move and cross-channel assignments through the entity and Sync APIs) run against a seeded shop in CI and before every release. A write counts as refused only when every error code in the response is the plugin's and the administrator oracle sees the record unchanged. Coverage is per record type and operation, with mappings and translations derived automatically: a reachable type without a target fails (MISS) until it is classified. Fields Shopware itself makes immutable are not attempted and count as a note. A run that gets no schema fails.

## Alternatives considered
Unit tests per rule only (no proof of coverage). A list of entities maintained by hand (goes stale with every Shopware version).

## Consequences
New Shopware versions or optional plugins (SwagCommercial) make the gate fail until their types are classified, which is intended. The seed must hold unused records for deletes. A change of rules in `src/` usually changes `tests/ci/seed.php` too (LRN-0005).
