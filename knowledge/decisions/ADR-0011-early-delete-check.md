---
id: ADR-0011
status: accepted
scope: guards
created: 2026-12-01
source: FEAT-0001
---
# Deletes are checked early, per command; tagged write rules are called twice for a delete

## Context
Shopware's own delete listeners can fail before the plugin's `PreWriteValidationEvent` check runs (wrong errors, or work done before the refusal). T6 added an earlier check; the T6 and T9 reviews found that a partial early check and skip marks could loosen the public WriteRule contract (LRN-0004).

## Decision
`DeleteGuardSubscriber` listens to `EntityDeleteEvent` at priority 1000 and runs every built-in guard and every tagged WriteRule on the delete commands. It marks each allowed `DeleteCommand` (`CheckedDeletes`, keyed by command) after calling `forget()` on them first, so a retried write is checked from scratch. Built-in guards skip their marked deletes later. Tagged WriteRules are called again with the whole write and ignore the marks, so a refusal in either call refuses the write. Owner decision of 2026-12-01; documented in docs/compatibility.md, docs/extending.md and the 1.0.0 changelog.

## Alternatives considered
(a) No early check: Shopware may answer with its own error first. (b) Early check with skipped tagged rules later: looser for rules that refuse because of other commands. (c) Stopping event propagation: disables other plugins' validators.

## Consequences
Extension rules may run twice for a delete and should keep `deny()` free of side effects. "Stricter, never looser" holds for every guard.
