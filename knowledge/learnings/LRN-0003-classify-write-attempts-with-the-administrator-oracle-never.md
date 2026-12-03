---
id: LRN-0003
type: gotcha
scope: read-write-rules
status: accepted
created: 2026-12-01
source: FEAT-0001
seen: 5
---
# Classify write attempts with the administrator oracle, never by HTTP status alone

## Context
FEAT-0001 T4, T6 and publish CI: Shopware's data layer silently drops unknown fields on update; makes some fields immutable for everyone (`media.private` from 6.7.16.2); runs state transitions in system scope after answering 404 (the state changes anyway); refuses in-use records with 409 before any guard; and code that reads through the limited user's filtered context fails with odd errors (500 `INVALID_CRITERIA_IDS`) instead of the plugin's refusal.

## Rule
A write check re-reads the record as the administrator before and after the attempt. It counts as refused only if the plugin's code is present and the record is unchanged. Update field names are checked against the schema; immutable fields are not attempted. Deletes need unused seed records.

## Example
Wrong: HTTP 404 on a foreign order's state transition counted as refused.
Right: the oracle sees the state changed: LEAK.
