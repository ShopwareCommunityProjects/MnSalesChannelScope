---
id: LRN-0002
type: mistake
scope: tests-ci
status: accepted
created: 2026-12-01
source: FEAT-0001
seen: 1
---
# Make a gate that checked nothing fail

## Context
`tests/acceptance/leak-check.php` printed "0 paths checked" and kept going when the entity schema request failed with HTTP 500 (publish CI, FEAT-0001). Every write field then looked "unknown". The run only failed because of the write section by luck.

## Rule
A gate exits non-zero when it gets no input to check: no schema, zero paths, zero attempts. It prints the response that was missing instead of an empty summary.

## Example
Wrong: `[, $schema] = call(...)` and loop over whatever came back.
Right: check status 200 and expected keys (`product`, `order`), otherwise `fail()` with the response.
