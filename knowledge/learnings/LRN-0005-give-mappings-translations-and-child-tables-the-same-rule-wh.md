---
id: LRN-0005
type: convention
scope: read-write-rules
status: accepted
created: 2026-12-01
source: FEAT-0001
seen: 3
---
# Give mappings, translations and child tables the same rule when a record type becomes channel-owned

## Context
FEAT-0001 T6: limiting document media missed `media_tag`; derived coverage found 6 more gaps, and two (FK outside the primary key) were found by hand. T6 had to edit T4's `tests/ci/seed.php` and `tests/acceptance/leak-check-writes.php`, because the coverage rule requires a target for every reachable type.

## Rule
A rule change in `src/` names every mapping, translation and child table of the entity, with tests, in the same change as the seed records and leak-check targets. Plans give the task that adds a rule ownership of `seed.php` and `leak-check-writes.php`.

## Example
Wrong: add `media` to a rule; the leak check reports `media_tag` as MISS in another task.
Right: one change adds `media`, `media_translation`, `media_tag`, `media_thumbnail`, their seed records and targets.
