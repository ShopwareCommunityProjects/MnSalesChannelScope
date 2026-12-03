---
id: LRN-0007
type: convention
scope: global
status: accepted
created: 2026-12-01
source: FEAT-0001
seen: 4
---
# Keep release work on public history free of leaks beyond the term list

## Context
FEAT-0001 T2 and T10: a publish command broke in zsh (`"$t:composer.json"`); a plain SHA-256 of the one-line mailmap would let anyone confirm guesses of the machine host; the root README described the live shop without any term; the orchestrator proposed a backup path that contained terms.

## Rule
Test the owner's commands in zsh (write `${t}:`). Hash short secret files with the term key (HMAC), never plain SHA-256. Before a rewrite, read every affected file of already-public commits in full, not only the lines with terms. Never propose paths for evidence that contain terms; use `~/Backups/...`.

## Example
Wrong: `sha256(mailmap)` in public evidence.
Right: HMAC-SHA256 with the term-list key.
