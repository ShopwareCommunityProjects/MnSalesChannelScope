---
id: LRN-0011
type: mistake
scope: planning
status: accepted
created: 2026-12-01
source: FEAT-0001
seen: 2
---
# Observe destructive lifecycle steps before documenting them

## Context
FEAT-0001 R12: the data page described uninstall before it was observed; it was corrected twice (tables dropped, then the bundle folder Shopware leaves in `public/`).

## Rule
Uninstall, reinstall and upgrade are run in a throwaway shop before the docs describe them; the docs say "observed on <version>".

## Example
Wrong: "uninstall removes everything" from reading the code.
Right: run it, list what stays.
