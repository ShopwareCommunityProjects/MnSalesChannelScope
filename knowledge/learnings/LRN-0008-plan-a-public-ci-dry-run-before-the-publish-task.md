---
id: LRN-0008
type: mistake
scope: planning
status: accepted
created: 2026-12-01
source: FEAT-0001
seen: 2
---
# Plan a public-CI dry run before the publish task

## Context
FEAT-0001: R1 and R10 (CI green on the release commit) only held after four fixes on public `main` (see LRN-0001). The plan had the first end-to-end CI run in T11, after the irreversible force-push.

## Rule
Release plans include a task that runs the full workflow on GitHub (private fork or branch) before the publish task, with that run as its "done when".

## Example
Wrong: T9 local gate, T10 rewrite, owner pushes, CI first runs.
Right: T9 local gate plus CI on a fork, then rewrite and push.
