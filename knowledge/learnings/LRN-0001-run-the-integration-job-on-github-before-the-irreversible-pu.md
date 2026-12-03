---
id: LRN-0001
type: mistake
scope: global
status: accepted
created: 2026-12-01
source: FEAT-0001
seen: 5
---
# Run the integration job on GitHub before the irreversible publish step

## Context
FEAT-0001: the integration job first ran on GitHub after the force-push (T11) and needed four fixes on public `main` (`.github/workflows/tests.yml`, `tests/acceptance/leak-check.php`). Local dockware shops differ from the shop `shopware/setup-shopware` builds from Shopware's source checkout. T5 had already noted that the first full run would only happen in public CI.

## Rule
Before any force-push, tag or other irreversible publish step, run the full workflow on GitHub: a private fork, or a branch with `workflow_dispatch`. Known differences from dockware: setup-extension doesn't assign the storefront theme; setup-shopware's own server already holds port 8000; `APP_ENV=test` in the source checkout loads Shopware's internal test entities, which break `/api/_info/entity-schema.json`; `php -S` needs `-d variables_order=EGPCS` to see the job's environment (`APP_SECRET`).

## Example
Wrong: green in a local dockware shop, then force-push and fix CI on public `main`.
Right: green on a private fork first, then publish.
