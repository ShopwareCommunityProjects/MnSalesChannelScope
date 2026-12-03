---
id: LRN-0004
type: convention
scope: guards
status: accepted
created: 2026-12-01
source: FEAT-0001
seen: 4
---
# Never let a guard change what extension points see

## Context
FEAT-0001 T6 and T9: `stopPropagation()` on Shopware's validation events silently disabled other plugins' validators and the public WriteRule extension point. The early delete check (`DeleteGuardSubscriber`) saw only deletes, and skipping deletes it had marked made a tagged rule that refuses based on another command looser. Marks kept across a retried write would have skipped the check.

## Rule
Don't stop Shopware's DAL events. An early check on part of a write may only allow what the late check confirms; tagged rules see the whole write again. A "skip what was already checked" mark is cleared at the start of each check and ignored by any check that depends on context it didn't see.

## Example
Wrong: mark the WriteContext as checked and skip all its deletes later.
Right: mark each `DeleteCommand`, `forget()` before the early check, and call tagged rules again with the full write.
