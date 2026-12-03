---
id: ADR-0013
status: accepted
scope: global
created: 2026-12-01
source: FEAT-0001
---
# Release term list as an HMAC list; one-time history rewrite with contextual rules

## Context
The repository was public with commits that named the live shop and the machine address. FEAT-0001 needed a check that never publishes the terms themselves, and a cleaned history.

## Decision
`tests/release/check-terms.py` holds only HMAC hashes of the terms; plaintext and key live outside the repository (`~/.config/mn-release-terms/<plugin>/`, 0700/0600). It scans files, history, objects and commit identities. The history was rewritten once with git-filter-repo: a contextual rule per affected line before each bare-term rule, a mailmap for the machine address, a positive control and a break run, verified by `tests/release/verify-rewrite.py`, with a backup bundle. Rule files are deleted after review; evidence keeps their hashes (HMAC for short files).

## Alternatives considered
Plain term list in the repository (publishes the terms). A fresh repository without history (loses the public history and its tags).

## Consequences
Every release runs the scanners. Phrases that describe the live shop without a term need a human read of the affected files (LRN-0007).
