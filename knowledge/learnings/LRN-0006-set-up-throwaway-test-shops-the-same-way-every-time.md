---
id: LRN-0006
type: gotcha
scope: tests-ci
status: accepted
created: 2026-12-01
source: FEAT-0001
seen: 7
---
# Set up throwaway test shops the same way every time

## Context
FEAT-0001 T1, T3, T5, T6: dockware unpacks Shopware for about a minute after start; it has no `vendor/bin/phpunit`; macOS tar copies AppleDouble files that make PHPUnit warn; two demo plugins are active; parallel agents overwrote a shared scratchpad helper; `pkill -f` inside `docker exec bash -c` killed its own shell; time-window cleanup deleted other writers' rows.

## Rule
Wait for `vendor/shopware/core`; remove DockwareSamplePlugin and SwagPlatformDemoData; install PHPUnit ^11.5 into a scratch directory; copy with `COPYFILE_DISABLE=1 tar --no-xattrs`; prefix scratchpad scripts with the task id; stop servers by PID, not `pkill -f`; clean up side-effect rows only by the ids the test produced.

## Example
Wrong: `DELETE FROM log_entry WHERE created_at > :start`.
Right: delete the log rows that reference the ids the test created.
