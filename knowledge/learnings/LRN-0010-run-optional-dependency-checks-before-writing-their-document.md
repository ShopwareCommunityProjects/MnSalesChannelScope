---
id: LRN-0010
type: mistake
scope: planning
status: accepted
created: 2026-12-01
source: FEAT-0001
seen: 3
---
# Run optional-dependency checks before writing their documentation

## Context
FEAT-0001 T8/T9: the README's SwagCommercial line was written before the Commercial check, then reworded three times (overstated, then incomplete, then completed after the rerun on the final content).

## Rule
Run the check against the optional dependency (SwagCommercial) first, on the final content, and write the README wording from its output.

## Example
Wrong: README placeholder, wording guessed, check afterwards.
Right: check, then list exactly the types and endpoints it reports.
