# T2 evidence: release tooling (term list, scanner, rewrite verifier, RELEASING.md)

Recorded 2026-11-30 on the host (macOS, `python3 -I`, `git-filter-repo` system install). Repository `main` at `909ab72` (26 commits: the 24 published ones, the planning commit and T1's first commit); T2's files uncommitted; T1 and T4 working in parallel in the same tree. No term appears in this file: references are named by category only. Scratch paths are written as `<scratch>`; the control token and the break-run inputs are described by their property only.

## Files

| File | Source | Change |
|---|---|---|
| `tests/release/check-terms.py` | `<workspace>/MnMultiDelivery/tests/release/check-terms.py` | default directory `multi-delivery` → `sales-channel-scope` (docstring and `DEFAULT_DIR`); nothing else. The feature id is `FEAT-0001` in both repositories, so it stays |
| `tests/release/verify-rewrite.py` | `<workspace>/MnMultiDelivery/tests/release/verify-rewrite.py` | docstring; new check `ids` (fails when an old commit kept its id: the root commit is rewritten here; informational with `--positive-control`); new check `tag-versions` (every new tag equals the `version` in `composer.json` of its commit). Unchanged and already as required: tag mapping through `--tag-rename v:` (`v<x>` → `<x>`, lightweight stays lightweight), allowed paths `specs/`, `knowledge/`, `docs/system/`, `CLAUDE.md`, `README.md`, checked per commit by `history-paths` and at `main` by `allowed-paths` |
| `RELEASING.md` | `<workspace>/MnMultiDelivery/RELEASING.md` | §1 gate R1–R10 for this plugin (R5 leak check write section, R6 `tests/Integration/Ownership/*`, R10 `gh run list --commit` gate), §2 term table from `check-terms.py table`, §3 rewrite (all ids change; `old-ids-replaced.txt` = every commit of `main`, used for every old-id check; 19 lightweight tags), §4 SwagCommercial check (review-summary test, leak check), §5 publish steps on the organisation URL (19 `v*` tags deleted, annotated `0.11.3`/`0.12.0`/`0.12.1` on the mapped `f318658`/`eb78dd0`/`4545b60`, 22 tags pushed, old runs deleted, Packagist incl. organisation third-party access, R10 gate for `1.0.0`, rulesets last) |

## Term list (Open question 1)

`~/.config/mn-release-terms/sales-channel-scope/` is 0700, `terms.tsv` and `key` are 0600 (created by the orchestrator as copies of the multi-delivery files, same key). 17 rows, 15 distinct terms (two terms are listed under two categories each), 11 categories (`client-ip` empty, allowed). `check-terms.py table` output equals `<workspace>/MnMultiDelivery/RELEASING.md`'s table row for row; `RELEASING.md` carries it.

**Review for terms the copied list lacks.** Every commit of `main` (all blobs of every tree, commit messages), the working tree (tracked, untracked, `specs/public-stable-release/.drafts/`) were searched for domain-like strings, absolute paths, e-mail addresses, `ssh`/`host:path` forms and IPv4 addresses; every candidate that contains a listed term was dropped, the rest printed only as kind, length, hash and a masked context line.

| Looked for | Found (not containing a listed term) | Decision |
|---|---|---|
| domain-like strings | 9: route names, JS test file names, setting keys and the placeholder value in a unit test, all code identifiers that end like a top-level domain | nothing to add |
| absolute paths | the term-list location of this feature, the `git-filter-repo` path, and in `docs/system/modules/` the plugin root path (contains the workspace directory, already a term) and an unrelated local Shopware checkout path of the owner's machine | nothing to add: no live-shop reference; T9 replaces both local paths with generic wording (architecture, docs/system corrections) |
| e-mail addresses | action references in `tests.yml` (`actions/checkout@v4` style), a unit-test placeholder | nothing to add |
| `ssh` / `host:path` | `https:` URLs and a doc link only | nothing to add |
| IPv4 | none unlisted (`ipv4-unlisted` 0) | – |
| words around every hit (redacted lines read) | a sales channel name built from the shop name (covered by shop-name), order counts of the live demo channels, "operator", "production role presets", "live `acl_role` rows", one of the owner's other projects named next to the shop name | no term; T10's contextual rules generalise these lines (RELEASING.md §3 step 3) |

Result: **no addition** to the term list; the table stays equal to the sibling's.

## Inventory of the current repository

`python3 -I tests/release/check-terms.py inventory` (exit 0, informational):

```
SUMMARY	files	files scanned 384	hits 30	compressed (not scanned, flagged) 0
SUMMARY	files	shop-name	hits 12	locations 6
SUMMARY	files	ssh-alias	hits 12	locations 6
SUMMARY	files	workspace-dir	hits 6	locations 4
SUMMARY	history	commits scanned 26	hits 97	compressed (not scanned, flagged) 0
SUMMARY	history	commit-domain	hits 38	commits 19
SUMMARY	history	commit-host	hits 38	commits 19
SUMMARY	history	shop-name	hits 9	commits 2
SUMMARY	history	ssh-alias	hits 9	commits 2
SUMMARY	history	workspace-dir	hits 3	commits 1
SUMMARY	objects	objects scanned 892	hits 220	compressed (not scanned, flagged) 0
SUMMARY	objects	commit-domain	hits 99	locations 23
SUMMARY	objects	commit-host	hits 100	locations 23
SUMMARY	objects	shop-name	hits 9	locations 4
SUMMARY	objects	ssh-alias	hits 9	locations 4
SUMMARY	objects	workspace-dir	hits 3	locations 2
SUMMARY	inventory	total hits 347 (informational; files/history/objects fail on any hit)
```

The shop name and the SSH alias are the same word, so every such hit counts twice. Compared with the known categories (architecture, *Current state*):

| Known | Found | |
|---|---|---|
| 3 files at HEAD | `docs/system/modules/ownership-sources.md` line 101, `read-write-rules.md` lines 4, 104, 183, 184, `scope-core.md` line 4 (HEAD and working tree: 6 lines, 3 files); categories shop-name/ssh-alias, workspace-dir in 3 lines | as expected |
| root commit README lines | `fbb14d0` `README.md` lines 211, 213, 217 (shop-name/ssh-alias) | as expected |
| `979079d` lines | the same 6 lines of the 3 files, added by `979079d` | as expected |
| 19 machine identities | commit-host/commit-domain in author and committer of 19 commits (`fbb14d0` … `1ef8b41`, `eb78dd0`, `4545b60`, `5e38952`, `979079d`); `idents`: 26 checked, 38 wrong (19 × 2), the planning commit and T1's commit are clean | as expected |
| reflogs | `objects` gitdir hits only in `logs/HEAD`, `logs/refs/heads/main`, `logs/refs/remotes/origin/{HEAD,main}`; object hits: the 4 blobs above and 19 commit objects | as expected |
| commit messages | 0 hits | as expected |
| anything else | none: no hit outside these files, no unlisted IPv4, no `FLAG`, no term in a path or ref name, `specs/public-stable-release/**` clean | nothing unexpected |

**Binaries:** none to inspect. The object database holds 459 blobs, none with a NUL byte in the first 8 KiB; no image, video, font, archive or PDF path in any commit. The committed administration build is text and is scanned (recorded in RELEASING.md §1 R1).

## Scanner break runs (`check-terms.py`)

Refusals, each with a scratch copy outside the repository (deleted afterwards):

| Case | Result |
|---|---|
| term list inside a git work tree | `REFUSED term file lies inside a git work tree`, exit 2 |
| term list mode 0644 | `REFUSED term file is accessible by group or others (mode 644)`, exit 2 |
| empty term list | `REFUSED term list is empty`, exit 2 |
| `RELEASING.md` copy with one table row removed | `REFUSED term list and RELEASING.md differ: plaintext term (category storefront-domain, length 16) has no matching hash`, exit 2 |
| key mode 0640 | `REFUSED key file is accessible by group or others (mode 640)`, exit 2 |
| control: default list, `files RELEASING.md` | `hits 0`, exit 0 |

Planted term (the shop-name term written into a file by a script, never printed) in a fresh scratch repository whose baseline passes `files`/`history`/`objects`/`idents` (all exit 0):

| Step | `files` | `history` | `objects` |
|---|---|---|---|
| planted, untracked | exit 1 (shop-name, ssh-alias) | – | – |
| committed | – | exit 1 (1 commit) | – |
| removed again by a later commit | exit 0 | exit 1 (still in history) | exit 1 |
| only as an unreachable blob (`hash-object -w`) in a second repository | – | exit 0 | exit 1 |

Wrong identities: a commit with another committer address → `idents` exit 1 (`IDENT commit … committer`, wrong identities 1); an annotated tag by another tagger → `idents` exit 1 (`IDENT tag … tagger`).

## Rewrite trial (`verify-rewrite.py`)

Old side: `git clone --no-local --single-branch --branch main` of the repository (26 commits, 19 `v*` tags). Mailmap generated from the root commit's author address (not printed). Each rewrite on a fresh single-branch clone of the old side with `git filter-repo --replace-text R --replace-message R --mailmap mailmap --tag-rename v: --prune-empty never --prune-degenerate never`.

**Positive control.** Token picked at run time by property (a 12-letter word that occurs in a commit message of `main` and, across `main`'s history, only in 2 paths, both under the allowed paths); rule `regex:(?i)<token>==><token>-control`. Result:

```
SKIP	term-rules	positive control: term rules not required (informational, not a pass)
INFO	ids	0 of 26 old commit ids kept (informational in a positive control)
PASS	refs	20 branch/tags (0 other old branches ignored)
PASS	tags	19 tags (0 annotated, 19 lightweight)
PASS	tag-versions	19 tags equal to their commit's composer.json version
PASS	history-paths	2 path(s) with a blob changed by the rules in some commit, all under allowed paths; 1 commit message(s) and 0 tag message(s) changed (listed as MESSAGE)
PASS	control-effect	2 path(s) and 1 message(s) changed by the control
RESULT	PASS
```

Tags after the rewrite: `0.2.0 0.3.0 0.3.1 0.3.2 0.3.3 0.4.0 0.5.0 0.5.1 0.5.2 0.6.0 0.7.0 0.8.0 0.9.0 0.10.0 0.10.1 0.11.0 0.11.1 0.11.2 0.12.2`, all lightweight.

**Break runs** (each must fail; every one did, exit 1):

| Break | Failing checks |
|---|---|
| control rule plus one extra rule (a word that occurs in one file only, `src/Resources/config/services.php`), verified with the control rule only | `blobs` (26: that file in every commit), `allowed-paths` (the file changed at `main`) |
| tampered blob in middle commits: an extra rule changes one line of `src/Resources/config/services.php` that commit #8 (`bc05f4e`) adds and `05da5a1` removes (absent at `main`), verified with the control rule only | `blobs` (9 commits, `bc05f4e` … `ceadd10`); `allowed-paths` passes (nothing differs at `main`) |
| the same rewrite verified **with** that rule (blobs match the rules) | only `history-paths`: `src/Resources/config/services.php changed by the rules in commit bc05f4e…` — the per-commit check catches what `main`'s tree can't show |
| wrongly renamed tag: the newest tag renamed to `9.9.9` | `refs` (missing `0.12.2`, extra `9.9.9`), `tag-versions` |
| tag left with its prefix (`v0.12.2`) | `refs` (missing `0.12.2`, extra `v0.12.2`), `tag-versions` |
| tag moved to the previous commit | `refs` (not the mapped commit), `tag-versions` (`composer.json` there says `0.12.1`) |
| `ids`: synthetic two-commit repository whose rule only touches the second commit (root keeps its id), real-run mode | `ids` (`commit … kept its id`) |

**Real-rule trial** (not required by the task; confirms the tooling end to end): bare term rules generated from the list (`regex:(?i)<re.escape(term)>`, longest first, generic replacements; generator check: no replacement contains a term), mailmap, `--tag-rename v:`, verified without `--positive-control`: every check `PASS` (term-rules 15, count/order/parents/names/dates/emails/headers/messages 26, `ids` 26 replaced, paths and blobs 2627, refs 20, tags 19 lightweight, tag-versions 19, head, allowed-paths: 3 changed paths at `main`, all under `docs/system/`, history-paths: 4 paths, 0 messages), `RESULT PASS`. On the rewritten clone `check-terms.py files`, `history`, `objects` report `hits 0`, `idents` `wrong identities 0`, `git fsck --full` clean, 26 of 26 ids replaced. The bare rules produce ungrammatical lines; T10 adds the contextual rules first (RELEASING.md §3 step 3).

Scratch clones, rule files, mailmap and token files were removed after the runs.

## Review round 1 (2026-11-30)

**zsh fix in RELEASING.md §5.** Step 7's version check used `git show "$t:composer.json"`; zsh reads `:c` after a parameter as a modifier, so the argument became `<id>omposer.json` and git failed. Now `"${t}:composer.json"`. RELEASING.md was searched for every other parameter directly followed by `:` (none left); the §5 preamble now says the blocks work in zsh and bash and names the brace rule.

**§5 read-only forms run in `zsh -c` (zsh 5.9) and `bash -c` (bash 3.2, the macOS default)**, against a scratch stand-in: a bare single-branch clone of the repository as the remote and a clone of it as the local repository, with `remote-refs.txt` recorded from it, then the 19 `v*` tags renamed to `0.x` locally, deleted on the stand-in remote with step 6's `awk` list and the `0.x` tags pushed. Same output in both shells:

| Form | Result (zsh and bash) |
|---|---|
| step 1 `diff <(git ls-remote "$URL") "$B/remote-refs….txt"` | no difference, "equal" |
| step 7 `for t in f318658 eb78dd0 4545b60; do git show "${t}:composer.json" \| grep '"version"'; done` | `0.11.3`, `0.12.0`, `0.12.1` (each commit's own version) |
| the old unbraced form `"$t:composer.json"` | zsh: `fatal: ambiguous argument '<id>omposer.json'` (the reported bug reproduced); bash: works |
| step 8 `diff <(git ls-remote origin 'refs/heads/*' 'refs/tags/*' \| tr '\t' ' ' \| sort -k2) <(git show-ref -d --heads --tags \| sort -k2)` | "remote equals local" |
| step 8 old-id `grep -F -x -f "$B/old-ids-replaced.txt"` | "no old id"; with a control file holding every published commit id: "OLD ID STILL PUBLISHED" |
| step 8 `grep -c 'refs/tags/v'` | `0` |
| step 6 delete list `$(awk … "$B/remote-refs.txt")` | 19 words (the 19 `v*` tags) |
| step 7 `git tag -l '0.*' \| wc -l` and `$(git tag -l '0.*')` as arguments | 19 lines, 19 arguments in both shells (the stand-in has no `0.11.3`/`0.12.0`/`0.12.1`; the real count after step 7 is 22) |

The stand-in remote and clone were removed afterwards.

**`tag-versions` parses `composer.json` with `json.loads(...)['version']`** (was a regular expression); invalid JSON or a missing/non-string version is the existing "no version" failure. Reruns on a fresh control clone (`main` now 28 commits after T5 and T7 committed): positive control `RESULT PASS` (`tag-versions` 19, `tags` 19 lightweight, `control-effect` PASS, `ids` 0 of 28 kept); break runs all exit 1 as before: tag renamed to `9.9.9` (`refs`, `tag-versions`), tag left as `v0.12.2` (`refs`, `tag-versions`), tag moved one commit back (`refs`, `tag-versions` "version is 0.12.1"); new break run: an extra tag on a commit whose `composer.json` isn't valid JSON → `tag-versions` "no version in composer.json of its commit". After restoring the tags the control passes again. Scratch clones, rule files, mailmap and token removed.

## New files scanned (final run)

`python3 -I tests/release/check-terms.py files RELEASING.md tests/release specs/public-stable-release`:

```
TERMS	17 terms in 11 categories (plaintext list outside the repository, hashes match RELEASING.md)
SUMMARY	files	files scanned 15	hits 0	compressed (not scanned, flagged) 0
exit 0
```

The 15 files are `RELEASING.md`, the two tools and every file under `specs/public-stable-release/` at that moment (including other tasks' evidence). Re-run after inserting these lines: same summary, exit 0.
