# Releasing

How a release of `mnaczenski/sales-channel-scope` is checked and published: the release gate (R1–R10 of FEAT-0001), the term list of references that must never be published, the one-time history rewrite of the already public history, the manual SwagCommercial check, and the owner's publish steps. Only the owner pushes, deletes remote tags, registers the package and creates tags; agents prepare and verify, and never add, remove or change remotes or GitHub settings.

This file is published. It names the live shop's references **only by category, length and keyed hash**, never in plaintext; the same rule holds for every spec, evidence file, commit message and handoff.

Tags have no `v` prefix: `1.0.0`, `1.1.0`. A tag equals `composer.json`'s `version` and has a `## <version>` entry in `CHANGELOG.md`. The 0.x tags keep the same style after the rewrite (`0.2.0` … `0.12.2`).

## 1. Release gate

Every item must hold before a tag is created. Run the tools from the repository root (`python3 -I`, standard library only).

| Req | What must hold | How it is checked |
|---|---|---|
| R1 | No file and no commit or tag (contents, messages, author, committer and tagger data, paths, refs, unreachable objects) contains a term of the term list (section 2), and no IPv4 address outside the allow list. The repository holds no images or videos (2026-11-30); the committed administration build (`src/Resources/public/administration/`) is text and scanned like every other file. Any image or video added later is viewed before the release (section 2, *Limits*) | `python3 -I tests/release/check-terms.py files`, `… history`, `… objects`: each exits 0 with `hits 0`; every `FLAG` line (compressed content, not scanned) checked by hand. `git log --all --format= --name-only \| sort -u \| grep -Ei '\.(png\|jpe?g\|gif\|webp\|svg\|mp4\|webm\|mov\|pdf)$'` lists nothing, or every listed file was viewed |
| R2 | Every author, committer and tagger email is `m.naczenski@shopware.com` | `python3 -I tests/release/check-terms.py idents --expect m.naczenski@shopware.com`: exit 0, `wrong identities 0` (commits and annotated tags) |
| R3 | The cleaned history keeps every commit of `main` (same count, order, names, dates, paths), every blob and message equals the uncleaned one with only the rewrite rules applied, every commit changes content only under the allowed paths, and the differences at the last commit are listed by category | `python3 -I tests/release/verify-rewrite.py …` (section 3, step 6): exit 0, `RESULT PASS`; output summarised in `specs/public-stable-release/evidence/rewrite.md` |
| R4 | The public repository holds only the cleaned history: `main`, the 22 tags `0.2.0`–`0.12.2` (the 19 renamed ones plus `0.11.3`, `0.12.0`, `0.12.1`) and `1.0.0`; no `v*` tag; no commit id the rewrite replaced | `git ls-remote origin` equals `git show-ref -d --heads --tags`, and no id of `"$B/old-ids-replaced.txt"` is published (section 5, step 8) |
| R5 | The leak check covers writes: for every record type a limited user can reach it tries to create, change, delete, move and cross-assign another channel's and shared records (entity API, Sync API and the guarded endpoints), and every attempt is refused (plugin error code **and** the administrator's re-read shows nothing changed); the coverage rule passes (every reachable type is a target or a reasoned `NOT_WRITTEN` entry) | the write section of `tests/acceptance/leak-check.php` passes in the CI `integration` job ("No leaks found", exit 0; no `LEAK`, no unexplained `INCONCLUSIVE`, no coverage failure) |
| R6 | The ownership decisions that depend on the database (category tree, layout used in a channel, landing page, promotion, new layout owned by its creator) are tested against a real shop, each with an allowed and a refused case | `tests/Integration/Ownership/*` (`CategoryOwnershipTest`, `CmsOwnershipTest`, `PromotionOwnershipTest`) exist and pass in the CI `integration` job (no skips: the job's skip check) |
| R7 | README *Known limitations* names: administration components, the preset CLI and `bin/expand-preset.js` without automated tests; SwagCommercial features not limited and checked by hand only (with the version checked, section 4); verified on the supported versions only; integrations (API keys); Commercial and Flow Builder; totals in filters and sorting; screens offering refused actions; rules created by limited users; role management (S3); deleting a sales channel (S4); "unrestricted by default" | read the README section against this list |
| R8 | Full suite (unit, JS, PHPStan, admin override check, build check, integration suite incl. R6, leak check incl. R5) passes on Shopware 6.7.14.0 and on the newest released 6.7 in CI on the public repository | every job of the workflow run for the release commit is `success`, except the `trunk` leg (`continue-on-error`) (section 5, step 10) |
| R9 | Public API reviewed once; the 1.0.0 changelog entry names the review and every change; the binding promise is in `docs/compatibility.md`; ADR-0007 is superseded by ADR-0009 | `specs/public-stable-release/api-review.md`, `CHANGELOG.md` `## 1.0.0`, `docs/compatibility.md`, `knowledge/decisions/ADR-0007-…`, `ADR-0009-…` |
| R10 | The tag is created only after R1–R9 hold and CI is green for the tagged commit | `gh run list -R ShopwareCommunityProjects/MnSalesChannelScope --commit "$SHA" --workflow tests.yml --json conclusion,status --jq 'length>0 and all(.status=="completed" and .conclusion=="success")'` prints `true`: at least one run of `tests.yml` exists for that commit and every one completed with success. An empty list prints `false`. The run conclusion is the gate: the `trunk` leg is `continue-on-error`, so its failure doesn't fail the run. After the tag push the workflow's tag check passes |

Before every later release, R1 and R2 are re-run (`files`, `history`, `objects`, `idents`) so no reference is reintroduced by new commits, and section 4 is repeated.

## 2. Term list

The plaintext list and the key are kept by the owner outside the repository (directory 0700, files 0600):

- `~/.config/mn-release-terms/sales-channel-scope/terms.tsv`: one `<category><TAB><term>` per line, `#` comments allowed;
- `~/.config/mn-release-terms/sales-channel-scope/key`: the HMAC key (64 hex characters).

This is a per-repository copy, seeded from the list kept for the owner's other plugins with the same key (so equal terms have equal rows); a term added here doesn't invalidate another plugin's table. Reviewed on 2026-11-30 against this repository's files, history, paths and commit messages: no term was missing (`specs/public-stable-release/evidence/tooling.md`). Other locations: `--terms`/`--key` or `MN_RELEASE_TERMS`/`MN_RELEASE_KEY`. The scanner refuses to run (exit 2) when either file lies inside the repository or another git work tree, is readable by group or others, when the list is empty or misses a required category, or when the table below and the plaintext list differ in any row.

Matching is case-insensitive and finds a term anywhere, also inside compounds and paths. Every row: category, length of the term in characters, `HMAC-SHA256(key, lowercase(term))` in hex. The same term may appear in two categories (then both rows carry the same hash, and per-category totals count each hit twice).

Categories: `shop-name` (the shop name in any case, also inside compounds), `workspace-dir` (the local workspace directory name), `storefront-domain` (the shop's storefront and app domains), `theme-name` (the shop's theme names), `server-host` (the server's host name), `ssh-alias` (the SSH alias of the server), `server-path` (shop root and other server paths), `backup-path` (backup paths on the server), `server-ip` (the server's address), `client-ip` (client addresses; currently none known, so the category may be empty and is covered by the IPv4 rule), `commit-host` and `commit-domain` (machine host name and home-router domain of the machine-generated commit address).

<!-- term-list:start -->
| # | Category | Length | HMAC-SHA256 |
|---|---|---|---|
| 1 | shop-name | 8 | `58ee09fec5415eac9c8b5e2f6d543face391ac0a4bcc5bab0d7a69f84dfe3ae3` |
| 2 | workspace-dir | 15 | `bbdb52aaeff6dea4721c8dc6386805ca9caa9be21cf0114fc4cf1684ec5e063f` |
| 3 | storefront-domain | 21 | `30d615cc7041af2405ad6b9699162c7652652193430c6af59a9c5352809241fa` |
| 4 | storefront-domain | 22 | `951a27994713b3fbe2c052f20bcb6a1667d530ae8151b6f7194289180613bed7` |
| 5 | storefront-domain | 16 | `be35a33493470b8bb24cd06e9c4c9fd9816c3fb97bdbec55362bd0ba6caab3ed` |
| 6 | storefront-domain | 12 | `d604a2001dc5f0e1deb1c5cc4c797ef9c8ececf8772cb9f2ff7ecc222dcba5c5` |
| 7 | theme-name | 20 | `6a9dafbcf54545d0aab518f82a34469f1f5239dd804b01d0ec92d686c588ab41` |
| 8 | theme-name | 21 | `6e4e32b4ca1c5b3a1a51684e9e593cbebb763f27a2e637b78d04233401061976` |
| 9 | server-host | 12 | `d604a2001dc5f0e1deb1c5cc4c797ef9c8ececf8772cb9f2ff7ecc222dcba5c5` |
| 10 | ssh-alias | 8 | `58ee09fec5415eac9c8b5e2f6d543face391ac0a4bcc5bab0d7a69f84dfe3ae3` |
| 11 | server-path | 16 | `b2813fea8e83a54963c7f00d7da97017270ddb10d839771259c435582dff94c8` |
| 12 | server-path | 26 | `b85201e7858043b0d3bf90429b37bd8fdec6c0c6c2883fd22218cf3b74cdb78f` |
| 13 | server-path | 17 | `ca88418e247698c84a438cbe2ca265e114926f6266db24a1983bc82e9250ead2` |
| 14 | backup-path | 13 | `2f4c7322332ca45d161e723a94b7344c8f859fbff8e92407723a717ae9a78ba4` |
| 15 | server-ip | 13 | `ffc6cd06e76cc66ff9f28509bf4be8ddbff1a6ad170d246cd3cf934274fc1443` |
| 16 | commit-host | 13 | `bb94bc62dc983513c72d65e05f578f93e6106a1b95c8a948fbd6714c56f6662d` |
| 17 | commit-domain | 9 | `fb484b351bf256014adc6eee3b595ca461e62c3b9de720a9439f602c78056ccc` |
<!-- term-list:end -->

**IPv4 rule:** every IPv4 address that isn't a listed term is reported as `ipv4-unlisted`, except the allow list: `127.0.0.1`, `0.0.0.0`, Shopware-6-like versions `6.<one digit>.<one or two digits>.<one or two digits>` (`6.7.16.0`) and browser-like versions `<two or three digits>.0.0.0` (`Chrome/131.0.0.0`). So addresses of exactly these shapes are never reported (for example `6.7.1.20` or `100.0.0.0`); the shop's own addresses are listed terms and are found regardless.

**Limits:**
- Text only. Pixels aren't scanned. The repository has no images or videos today; an image or video added later is viewed before the release (videos: frames sampled, for example one every 3 seconds with `ffmpeg` in a throwaway container, frames kept outside the repository and deleted afterwards). A visible reference (shop name, logo, domain, theme name) stops the release for an owner decision (re-record it in a neutral test shop before it is committed). Binary blobs aren't touched by the text rules of the rewrite; replacing a binary in the history would fail `verify-rewrite.py` and would need an owner-approved, explicit blob mapping in the verifier first.
- Compressed content isn't scanned. Content that starts with a gzip, zip, bzip2, xz, zstd, 7z, WOFF or WOFF2 signature is reported as a `FLAG … compressed-<kind>` line (the scan still exits 0 for it); every flagged file is unpacked and checked by hand before the gate passes. Compressed parts inside other formats (for example compressed text chunks in PNG images) are neither scanned nor flagged; check them with a metadata tool when such a file is added.
- Terms are matched as ASCII text only; other encodings (UTF-16, URL or Base64 encoding) aren't decoded. The minified administration build is plain text and scanned.
- A term in a file or directory name is a stop for an owner decision: the rewrite would need `--path-rename` and `verify-rewrite.py` would need a path mapping (it requires the same paths). None exists today.
- Sentences that tie the plugin to the live shop without naming a term (deploy notes, "the live shop's database", the owner's other projects) aren't found by the scanner; they are rewritten by contextual rules (section 3, step 3) and checked by reading the rewritten lines. Absolute paths of the owner's machine aren't terms unless they contain one; the docs use generic wording (`<workspace>/…`, `<shop root>`).

**Adding a term:** append it to `terms.tsv`, run `python3 -I tests/release/check-terms.py table` (prints the rows above, never the terms) and replace the table with its output. A key is never rotated without regenerating the table.

**Tools** (output names category, location and line, never a term; terms inside printed paths become `<category>`):

| Command | Scans | Fails (exit 1) when |
|---|---|---|
| `check-terms.py files [PATH …]` | tracked files at `HEAD` and the working tree (tracked and untracked, not ignored), file contents and paths; with paths only those files or directories | any hit |
| `check-terms.py history` | every commit reachable from any ref: raw commit (author, committer, message), every changed path and every blob it adds or changes (merges compared with each parent), ref names, annotated tags | any hit |
| `check-terms.py objects` | every object in the object database (also unreachable ones) and the local git metadata outside `objects/` (reflogs, config, packed-refs) | any hit |
| `check-terms.py idents --expect <email>` | author and committer email of every commit, tagger of every annotated tag | any email differs |
| `files`, `history`, `objects` | – | additionally print `FLAG` for compressed content (not scanned, exit unaffected; check by hand) |
| `check-terms.py inventory` | `files`, `history` and `objects` with a summary per category | never (informational, exit 0) |
| `check-terms.py table` | – | – (prints the hashed table) |
| `verify-rewrite.py` | old (single-branch clone of the backup) against the rewritten repository, see section 3, step 6 | any check fails |

## 3. History rewrite (one time, before the force-push)

The public history (`main` with 24 commits, the 19 lightweight tags `v0.2.0`–`v0.12.2`) contains references (section 2): three README lines in the root commit (removed by a later commit), lines under `docs/system/` added by the 0.12.2 commit, and the machine-generated address as author and committer of 19 commits. Because the root commit is touched, **every commit id and every tag changes**. The history is rewritten once, after every other task of the release is committed (so this feature's commits are rewritten in the same run), on a single-branch clone: only `main` and the tags reachable from it are rewritten and published. The tags lose their `v` prefix in the same run and stay lightweight; the untagged releases 0.11.3, 0.12.0 and 0.12.1 get annotated tags in section 5, step 7.

1. **Preconditions:** every task committed, `git status` clean, no agent working in the repository, no other local branch and no stash (`git branch`, `git stash list`). The remote is left as it is (agents never change it); the clone made in step 4 has no remote.
2. **Backup** (outside the repository, mode 0700, kept until three months after publishing, never pushed: it contains the references), each step checked before the next, never a cleanup chained after a copy:
   ```sh
   B=~/Backups/MnSalesChannelScope-pre-rewrite-<date>; mkdir -p "$B"; chmod 700 "$B"
   git rev-parse main > "$B/main.txt"; git rev-list main --count > "$B/count.txt"
   git rev-list main > "$B/old-ids.txt"                 # old commits of main
   git show-ref > "$B/refs.txt"; git ls-remote origin > "$B/remote-refs.txt"   # read-only
   git ls-files -z | xargs -0 shasum -a 256 > "$B/tracked.sha256"
   git bundle create "$B/pre-rewrite.bundle" --all && git bundle verify "$B/pre-rewrite.bundle"
   cp -a <repository> "$B/repo"            # full directory incl. .git, reflogs and untracked files
   ```
   Unreachable objects and reflogs exist only in the directory copy (`bundle --all` contains refs and what they reach, nothing else); they never reach the single-branch clone, and `check-terms.py objects` is run on the repository after the swap (step 7) to prove none survived.
   Verify the copy before continuing: `git -C "$B/repo" rev-parse main` equals `main.txt`, `git -C "$B/repo" rev-list main --count` equals `count.txt`, `git -C "$B/repo" fsck --full` reports no error, `shasum -c` of `tracked.sha256` inside `"$B/repo"` passes. `remote-refs.txt` holds the full old ids the force-push is checked against (section 5, steps 1 and 5): the remote's `main` (the 0.12.2 commit, `979079d1bdcbb81ee2f7fe4d8e72deba622d8355` on 2026-11-30) and the 19 `v*` tags. Any mismatch: stop, the original stays untouched.
   The old side for every later comparison is a single-branch clone of the backup (no reflogs, no remote-tracking refs):
   ```sh
   git clone --no-local --single-branch --branch main "$B/repo" "$B/old"
   ```
3. **Rules** (mode 0600, outside the repository, plaintext; generated from the term list, never written by hand into a shared place). From `check-terms.py inventory` (categories, files and lines):
   - `rules.txt` for `--replace-text` and `--replace-message`:
     1. **Contextual rules first, one per affected line**, each a `regex:(?i)…` rule whose pattern is the escaped sentence fragment around the term and whose replacement is a generic sentence that reads well on its own. A bare-term replacement turns possessive and adjectival uses into broken text ("the live shop deploy", "the live shop's the live shop"); the contextual rule avoids that. Deploy details that no term matches but sit in the same sentence (live database, plugin state on the live shop, names of the owner's other projects or checkouts) are dropped or generalised in the same rule ("in a merchant's shop"). Absolute local paths that contain the workspace directory become `<workspace>/…` as a whole. The root commit's README lines get their own contextual rules: the README must read well in that commit too.
     2. **Then one rule per term**, exactly `regex:(?i)<re.escape(term)>==><replacement>`, generated with Python's `re.escape` (dots in domains and addresses would otherwise match any character); longer terms (compounds, paths, domains) before the bare shop name. filter-repo's literal rules are **case-sensitive**; use only these regex rules. `verify-rewrite.py` fails (`term-rules`) when a term has no rule of exactly this form, has an unescaped or case-sensitive rule, or when `--message-rules` is missing. Replacements are generic and never contain a term or an IPv4 literal: shop name → "the live shop", workspace directory → `<workspace>`, theme names → "custom theme A/B", domains and host → `shop.example.com`, server paths → `<shop root>`, backup path → `<backup path>`, server address → `<server address>`, commit host → `<machine>`, commit domain → `<home router domain>`.
     A generator check confirms that no replacement contains a term or a backslash and that every pattern compiles.
   - `mailmap`: `<m.naczenski@shopware.com> <machine-generated address>` (email only, names unchanged).
   Both files are deleted once the evidence commit (step 8) is made; only their hashes stay in the evidence: SHA-256 for the rule files, HMAC-SHA256 with the term-list key (key file bytes as stored) for the mailmap, because a plain hash of a short, guessable file would let anyone confirm guesses. If a second rewrite is ever needed, they are regenerated from the term list with exactly the rule forms above.
   filter-repo leaves binary blobs (a NUL byte in the first 8 KiB) unchanged; `check-terms.py objects` still finds a term in one.
   **Assumptions of `verify-rewrite.py` about filter-repo** (confirmed by the positive control, step 4): binary blobs are skipped; all literal rules run before the regex rules, in file order; commit ids in commit messages are translated after the message rules, to the same length, only for commits processed earlier; tag messages get the message rules but no id translation; the mailmap applies to authors, committers and taggers; `--tag-rename v:` renames the ref (and, for annotated tags, the tag object's name header); lightweight tags stay lightweight; extra commit headers (encoding) are kept, signatures dropped. If the positive control shows a mismatch, **stop for an owner decision**; never adjust the verifier until it passes.
4. **Positive control** before the real rewrite, on scratch clones, with `git-filter-repo` (system install, or a throwaway virtual environment):
   - **Pick the control token at run time** by its property, never from this file: a token that occurs in at least one commit message of `main` and, across the whole history of `main`, only in files under the allowed paths (`specs/`, `knowledge/`, `docs/system/`, `CLAUDE.md`, `README.md`), so the control changes blobs and a message without touching any other path. Check it:
     ```sh
     git -C "$B/old" log main -i -G '<token>' --name-only --format= | sort -u    # only allowed paths
     git -C "$B/old" log main -i --grep '<token>' --format=%h                    # at least one commit
     ```
     A token printed in this file or in the release tools (for example a feature id) also matches `RELEASING.md` and `tests/release/`, which are outside the allowed paths: it fails. Use `(?i)` in the rule if the token's case varies.
   - Run (the rule file is neutral, but keep it with the other rule files):
     ```sh
     printf 'regex:(?i)<token>==><token>-control\n' > neutral.txt; chmod 600 neutral.txt
     git clone --no-local --single-branch --branch main "$B/repo" <scratch>/control && cd <scratch>/control
     git filter-repo --replace-text neutral.txt --replace-message neutral.txt --mailmap mailmap \
       --tag-rename v: --prune-empty never --prune-degenerate never
     python3 -I <repository>/tests/release/verify-rewrite.py --old "$B/old" --new <scratch>/control \
       --commit-map <scratch>/control/.git/filter-repo/commit-map --rules neutral.txt --message-rules neutral.txt \
       --expect-email m.naczenski@shopware.com --tag-rename v: --releasing <repository>/RELEASING.md --positive-control
     ```
     Must print `RESULT PASS` with `term-rules` `SKIP` (informational) and `control-effect` `PASS` (the control changed at least one blob and one message, all under allowed paths; a control that changes nothing fails).
   - **Break run:** a fresh clone rewritten with `neutral.txt` plus one extra rule that changes a word in one file, verified with `neutral.txt` only: must fail (`blobs`). Any other outcome: stop (see the assumptions in step 3). Remove both control clones.
5. **Rewrite on a clone** in a scratch directory:
   ```sh
   git clone --no-local --single-branch --branch main "$B/repo" <scratch>/rewrite && cd <scratch>/rewrite
   git filter-repo --replace-text rules.txt --replace-message rules.txt --mailmap mailmap \
     --tag-rename v: --prune-empty never --prune-degenerate never
   ```
   `--single-branch` leaves everything but `main` out; the tags reachable from `main` come along. `--prune-empty never --prune-degenerate never` keep commits whose only change disappears after replacement (R3: same commit count). filter-repo writes the commit map to `.git/filter-repo/commit-map`, repacks, and removes the clone's `origin` remote itself. Then record the ids the rewrite actually replaced; **every later old-id check uses this file** (section 5, steps 8 and 9):
   ```sh
   { awk 'NR>1 && $1!=$2 {print $1}' <scratch>/rewrite/.git/filter-repo/commit-map
     git -C "$B/repo" for-each-ref --format='%(objectname) %(objecttype)' 'refs/tags/v*' | awk '$2=="tag"{print $1}'; } \
     | sort -u > "$B/old-ids-replaced.txt"
   sort "$B/old-ids.txt" | cmp - "$B/old-ids-replaced.txt" && echo "every commit of main replaced"
   ```
   Here the root commit changes, so `old-ids-replaced.txt` equals `old-ids.txt`: every commit of `main` (the 24 published ones and this feature's commits). The `v*` tags are lightweight, so they add no tag object; their ids are commit ids already in the list. If `cmp` reports a difference, stop and explain it in the evidence before continuing.
   **Read the rewritten lines** before accepting: list every added line of the rewritten history that contains a replacement (`git -C <scratch>/rewrite log main -p --format= | grep '^+' | grep -i -e '<replacement 1>' -e '<replacement 2>' …`, replacements only, no term) and read each one for sense and grammar (for example "the live shop" followed by a noun). A broken sentence gets a contextual rule (step 3) and the rewrite starts again from a fresh clone.
6. **Verify on the clone** (all must pass):
   ```sh
   python3 -I <repository>/tests/release/check-terms.py --repo <scratch>/rewrite --releasing <repository>/RELEASING.md files
   … history; … objects; … idents --expect m.naczenski@shopware.com
   python3 -I <repository>/tests/release/verify-rewrite.py --old "$B/old" --new <scratch>/rewrite \
     --commit-map <scratch>/rewrite/.git/filter-repo/commit-map --rules rules.txt --message-rules rules.txt \
     --expect-email m.naczenski@shopware.com --tag-rename v: --releasing <repository>/RELEASING.md
   git -C <scratch>/rewrite fsck --full
   git -C <scratch>/rewrite tag -l | sort -V | tr '\n' ' '     # exactly the 19 tags 0.2.0 … 0.12.2, none with v
   ```
   The verifier output of this real run must show `PASS term-rules`, `PASS tags … (0 annotated, 19 lightweight)`, `PASS tag-versions`, `PASS ids` and `RESULT PASS`; it is never run with `--positive-control`.
   `verify-rewrite.py` checks: every term has its escaped case-insensitive rule (`term-rules`); commit count, order and parents of `main` through the commit map; per commit the author and committer names and dates, both emails equal the expected one, the message equals the rules applied to the old message with commit ids translated as filter-repo does; per commit the same paths and modes, and every blob equals the rules applied to the old blob; `main` points at the mapped commit; every old tag exists under its new name (`v<x>` → `<x>`) on the mapped commit and no other tag or branch exists; annotated tags stay annotated (name header, target, tagger name and date unchanged, tagger email = expected, message = rules(old message)), lightweight tags stay lightweight; `tag-versions`: every new tag equals the `version` in `composer.json` of the commit it points at (catches a tag renamed wrongly or moved); `ids` lists how many commits kept their id (informational in a positive control; in the real run every old id must be replaced because the root commit changes, otherwise it fails). It lists the differences at `main` per path by category and fails (`allowed-paths`) when a path outside `specs/`, `knowledge/`, `docs/system/`, `CLAUDE.md`, `README.md` changed at `main`: then the full suite is re-run on the rewritten content before continuing. `history-paths` checks **every commit**, not only `main`'s tree: it fails when the rules changed a blob of a path outside those paths in any commit, also content that a later commit removed (a too-broad contextual rule rewriting code in an old release), and names the first such commit; narrow the rule. Every commit message the rules changed is listed as a `MESSAGE` line with its categories; no message on `main` contains a term today, so every listed message is read and explained in the evidence.
7. **Swap in place** (the directory stays, so open sessions keep working): move the original `.git` to `"$B/git-original"`, copy the clone's `.git` in, `git reset --hard` to its `HEAD`; `git status` clean; `git remote -v` empty (filter-repo removed it; agents don't re-add it, the owner does in section 5, step 4); no other branch, no `refs/original`; `git reflog expire --expire=now --all && git gc --prune=now`; remove `.git/filter-repo`. Set the repository's own identity again (it lives in `.git/config`, which the swap replaced): `git config user.email m.naczenski@shopware.com`, `git config user.name "Moritz Naczenski"` (not global; this host has no global identity). Run step 6's `check-terms.py files|history|objects|idents` again on the repository (`objects` proves no old object, reflog or remote-tracking ref survived).
8. **Evidence:** commit `specs/public-stable-release/evidence/rewrite.md` (the backup path `~/Backups/MnSalesChannelScope-pre-rewrite-<date>`, which section 5 needs, counts, old and new `main`, the mapping of every release commit including the new ids of the 0.11.3, 0.12.0 and 0.12.1 commits (old `f318658`, `eb78dd0`, `4545b60`) for the owner's tags, scanner and verifier summaries, changed lines by category, hashes of the rule files; no term, no rule pattern) as a new commit, then re-run `check-terms.py files history objects idents`. Then delete the rule files and the mailmap.

**Rollback** at any step: move the backup `.git` (`"$B/git-original"` or `"$B/repo/.git"`) back, or `git clone "$B/pre-rewrite.bundle"`. Nothing has been pushed by agents.

Commit ids change from the first commit the rewrite touches onward; here that is the root, so no old id survives. Specs and knowledge that cite old short ids keep them as text; the backup bundle keeps them resolvable. Clones and forks made before the force-push keep the old history; that is accepted.

## 4. Manual SwagCommercial check

SwagCommercial is optional, not a Composer dependency and not in CI; its features (B2B, Return Management, Subscriptions, Multi-Warehouse) aren't limited by the plugin (README *Known limitations*). Before every release, in a test shop with SwagCommercial installed (never the live shop; for example a throwaway `dockware/shopware` container with the Commercial version matching the shop's Shopware version, the Shopware package token read from an env file outside the repository and never printed), with only this plugin and SwagCommercial active:

1. Run the unit suite against that shop: `SHOPWARE_DIR=<shop root> <shop root>/vendor/bin/phpunit --testsuite unit --display-skipped` from the plugin directory. `WriteGuardSubscriberTest::testReviewSummariesOfOtherChannelsCanNotChange` (the review-summary test) must run (not skip) and pass, and nothing else is skipped.
2. Run the leak check (seed, six presets, read and write sections) against that shop as in `docs/testing.md`. It exits 1 while Commercial's record types aren't limited (owner decision for 1.0.0; limiting them is FEAT-0002). What must hold instead: every write attempt is refused by the plugin or refused as its target names (`ok`/`note`, no `LEAK` or `INCO` in the write section); no `LEAK` on Shopware's own record types; and every remaining `LEAK` and `MISS` is a record type or endpoint covered by the list in README *Known limitations* (SwagCommercial line: Commercial's record types, and customer groups, which only Commercial makes reachable). Anything new is a finding for the owner: fixed, or added to that list by owner decision.
3. Record Shopware and SwagCommercial versions and the result in the release's verification notes; the README *Known limitations* names the last checked SwagCommercial version. If the check can't be run, the README says which version was last checked and that this release wasn't.

## 5. Publish (owner)

Package `mnaczenski/sales-channel-scope`, repository `https://github.com/ShopwareCommunityProjects/MnSalesChannelScope` (public, default branch `main`; moved from the owner's user account on 2026-11-30, GitHub redirects the old URL). Before the rewrite the remote holds `main` at `979079d1bdcbb81ee2f7fe4d8e72deba622d8355` (0.12.2) and the 19 lightweight tags `v0.2.0`–`v0.12.2` (recorded in `"$B/remote-refs.txt"`). Steps 1–9 replace that history with the cleaned one and tag the untagged releases; steps 10–12 release 1.0.0; step 13 protects `main` and the release tags. Run all steps in one shell that starts with the lines below. The blocks work in zsh (the macOS default) and bash; their read-only forms (steps 1, 6–8) were run in both (`specs/public-stable-release/evidence/tooling.md`). In zsh, a variable directly followed by `:` needs braces (`"${t}:composer.json"`), otherwise zsh reads `:c` as a modifier:

```sh
B=~/Backups/MnSalesChannelScope-pre-rewrite-<date>   # path from evidence/rewrite.md
R=ShopwareCommunityProjects/MnSalesChannelScope
URL=git@github.com:ShopwareCommunityProjects/MnSalesChannelScope.git
```

1. **Remote unchanged:** `diff <(git ls-remote "$URL") "$B/remote-refs.txt"` prints nothing (same `main` id, same 19 `v*` tags, nothing else; the backup recorded the old URL, which redirects to the same repository). Otherwise stop: someone pushed after the backup.
2. **Settings** (organisation admin or repository admin):
   - *Settings → Actions → General*: actions allowed; the workflow uses third-party actions pinned to commits (see `.github/workflows/tests.yml`), so "Allow all actions" or an allow list containing them. Workflow permissions "read" are enough.
   - *Settings → Code security*: private vulnerability reporting is **not used** (owner decision 2026-11-30, architecture Open question 9): `SECURITY.md` sends reports to Shopware's security reporting form, as the organisation's guidance says. Leave it disabled so there's only one channel.
   - The organisation allows force-pushes to `main` and tag deletion: no branch protection or ruleset may block steps 5 and 6. Protection for `main` and the release tags comes last (step 13).
3. **Gate before the push:** section 1 rows R1–R3, R7 and R9 hold on the local repository (`check-terms.py files`, `history`, `objects`, `idents` all exit 0; `verify-rewrite.py` passed in the rewrite); R5/R6 passed in the local full-suite run (`specs/public-stable-release/verification.md`); the CI proof follows in step 10.
4. **Remote:** `git remote add origin "$URL"` (the swap left the repository without one; the old user-owned URL is not used again).
5. **Force-push `main`**, only if the remote still has the recorded id:
   ```sh
   git push --force-with-lease=main:979079d1bdcbb81ee2f7fe4d8e72deba622d8355 origin main
   ```
   It fails if anyone pushed meanwhile; then stop and compare.
6. **Delete the 19 old tags on the remote:**
   ```sh
   git push origin --delete $(awk '$2 ~ /^refs\/tags\/v/ && $2 !~ /\^\{\}$/ {sub("refs/tags/", "", $2); print $2}' "$B/remote-refs.txt")
   git ls-remote origin 'refs/tags/v*' | wc -l      # must print 0
   ```
7. **Create 0.11.3, 0.12.0 and 0.12.1 and push the 22 0.x tags:**
   ```sh
   git tag -a 0.11.3 -m "Sales Channel Scope 0.11.3" <new id of old f318658 from evidence/rewrite.md>
   git tag -a 0.12.0 -m "Sales Channel Scope 0.12.0" <new id of old eb78dd0>
   git tag -a 0.12.1 -m "Sales Channel Scope 0.12.1" <new id of old 4545b60>   # not the later CI fix with the same version
   for t in 0.11.3 0.12.0 0.12.1; do git show "${t}:composer.json" | grep '"version"'; done   # each prints its own version
   python3 -I tests/release/check-terms.py history                                     # includes the new tag objects
   python3 -I tests/release/check-terms.py idents --expect m.naczenski@shopware.com    # includes the taggers
   git tag -l '0.*' | wc -l                                                             # must print 22
   git push origin $(git tag -l '0.*')
   ```
   Both checks exit 0 before the push; otherwise delete the new local tags (`git tag -d 0.11.3 0.12.0 0.12.1`) and fix the identity first (the tagger is the repository's `user.email`). The tagged commits carry either no workflow or the old one with a `v*` tag trigger, so no CI runs for these tags.
8. **Check what was published** (R4): `git ls-remote origin` lists exactly `refs/heads/main` at `git rev-parse main` and the 22 tags `0.2.0`–`0.12.2` (the three annotated ones with their `^{}` lines) equal to `git show-ref -d --heads --tags`; no `v*` tag; no id the rewrite replaced (`"$B/old-ids-replaced.txt"`, here every old commit of `main`):
   ```sh
   diff <(git ls-remote origin 'refs/heads/*' 'refs/tags/*' | tr '\t' ' ' | sort -k2) \
        <(git show-ref -d --heads --tags | sort -k2) && echo "remote equals local"
   git ls-remote origin | awk '{print $1}' | grep -F -x -f "$B/old-ids-replaced.txt" && echo "OLD ID STILL PUBLISHED" || echo "no old id"
   git ls-remote origin | grep -c 'refs/tags/v'      # must print 0
   ```
9. **Delete the old workflow runs** (they show old commits and their metadata):
   ```sh
   gh run list -R "$R" --limit 500 --json databaseId,headSha --jq '.[] | "\(.databaseId) \(.headSha)"' > "$B/runs.txt"
   while read -r id sha; do grep -qx "$sha" "$B/old-ids-replaced.txt" && gh run delete -R "$R" "$id" </dev/null; done < "$B/runs.txt"
   gh run list -R "$R" --limit 500 --json databaseId,headSha --jq '.[] | "\(.databaseId) \(.headSha)"' | grep -F -f "$B/old-ids-replaced.txt" || echo "no old run left"
   ```
   `</dev/null` keeps `gh` from reading the rest of `runs.txt` as input. Any id printed by the last command: delete it and repeat (runs of pull requests from forks may name commits outside `old-ids-replaced.txt`; read the remaining list once by hand).
   GitHub may keep unreachable commits viewable by id for a while; that is accepted like old clones (optionally ask GitHub Support to purge cached views).
10. **Wait for CI on the new `main`:** `gh run watch` or `gh run list -R "$R" --branch main`; every job must pass on 6.7.14.0 and on the newest released 6.7 (trunk may fail). A red run is fixed with ordinary local commits (re-run section 1 R1/R2 on them) and pushed again (`git push origin main`, no force).
11. **Packagist:** sign in at <https://packagist.org> with GitHub, *Submit* `https://github.com/ShopwareCommunityProjects/MnSalesChannelScope`; it must show `mnaczenski/sales-channel-scope`. Connect the GitHub hook so new tags appear automatically. For an organisation repository the Packagist GitHub sync only works when the ShopwareCommunityProjects organisation grants the Packagist OAuth app access (organisation *Settings → Third-party access* policy; an organisation owner approves the request). Otherwise add a repository webhook by hand: payload URL `https://packagist.org/api/github?username=<packagist user>`, content type `application/json`, secret = the owner's Packagist API token (Packagist profile), event *Just the push event*. The 0.x tags are expected to be skipped (their `composer.json` names the old package `mn/sales-channel-scope`), so Packagist lists only `dev-main` until 1.0.0; 0.x is unsupported and 1.0.0 is the first Composer release.
12. **Tag 1.0.0** (R10):
    ```sh
    SHA=$(git rev-parse main)      # check: composer.json "version": "1.0.0", CHANGELOG.md has "## 1.0.0"
    gh run list -R "$R" --commit "$SHA" --workflow tests.yml --json conclusion,status \
      --jq 'length>0 and all(.status=="completed" and .conclusion=="success")'     # must print true
    git tag -a 1.0.0 -m "1.0.0" "$SHA"
    python3 -I tests/release/check-terms.py history
    python3 -I tests/release/check-terms.py idents --expect m.naczenski@shopware.com
    git push origin 1.0.0
    ```
    `false` (no run, a run still in progress, or any run not successful) means no tag. Both checks must exit 0 before the push; otherwise `git tag -d 1.0.0`. The workflow's tag check (tag = `composer.json` version, changelog entry present) must pass for the tag run, and <https://packagist.org/packages/mnaczenski/sales-channel-scope> shows `1.0.0` (after the hook; otherwise *Update* on the package page). Then hand over for the final checks: install from Packagist in a fresh Shopware 6.7 shop following only the README, and confirm remote refs, package and tag (R4, R11, R15).
13. **Protection rules** (owner, in the GitHub UI; agents never change GitHub settings): only after the rewrite's force-push (step 5), the old-tag deletion (step 6) and the 0.x tag push (step 7), once 1.0.0 is published and CI is green, create two rulesets under *Settings → Rules → Rulesets* (available for public repositories on the organisation's free plan), both *Enforcement status: Active*, bypass list empty:
    - **Branch ruleset** `main`: target the default branch (`main`); rules *Restrict deletions* and *Block force pushes*. No required reviews or pull requests (single maintainer, who pushes to `main` directly). Optional later, once CI has been green in the organisation: *Require status checks to pass* with the `tests.yml` jobs, for merging pull requests.
    - **Tag ruleset** `release tags`: target tags, include the pattern `[0-9]*.[0-9]*.[0-9]*` (the `1.0.0` style tags the workflow's tag trigger runs on, also the 0.x tags); rules *Restrict deletions* and *Restrict updates* (a published version tag never moves; Packagist and Composer lock files rely on it). Creating new tags stays allowed.

    Verify (read-only):
    ```sh
    gh api repos/$R/rulesets --jq '.[] | {id, name, target, enforcement}'          # two rulesets, both "active"
    gh api repos/$R/rulesets/<id> --jq '{target, conditions, rules: [.rules[].type]}'  # per ruleset: pattern and rules
    gh api repos/$R/rules/branches/main --jq '[.[].type]'                          # contains "deletion" and "non_fast_forward"
    ```
    The tag ruleset shows `target: "tag"`, the include pattern `refs/tags/[0-9]*.[0-9]*.[0-9]*` and the rules `deletion` and `update`.
