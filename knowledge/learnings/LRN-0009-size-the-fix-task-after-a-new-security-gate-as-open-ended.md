---
id: LRN-0009
type: mistake
scope: planning
status: accepted
created: 2026-12-01
source: FEAT-0001
seen: 1
---
# Size the fix task after a new security gate as open-ended

## Context
FEAT-0001 T4/T6: the new write section found 34 write leaks and 11 read leaks; T6 grew to about 30 fixes plus 8 from derived coverage, and T4's "read section unchanged" was not met.

## Rule
When a task adds a stronger check to a security plugin, plan the following fix task without a fixed list, with a reviewer, and expect it to grow; say so in the plan's risks.

## Example
Wrong: T6 "fix the gaps T4 finds" estimated like a small task.
Right: T6 planned as the largest task, reviewer and two rounds expected.
