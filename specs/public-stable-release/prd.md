---
id: FEAT-0001
status: approved
owner: m.naczenski
created: 2026-11-30
related: []
---
# Public stable release 1.0.0

## Problem (WHY)
Sales Channel Scope (0.12.2, MIT) is public on GitHub (`github.com/ShopwareCommunityProjects/MnSalesChannelScope`, moved there by the owner on 2026-11-30; 24 commits, 19 tags `v0.2.0`–`v0.12.2`), but nobody can install it with Composer: it isn't on Packagist, and its package name `mn/sales-channel-scope` (author "mn") uses a vendor that belongs to another maintainer. The README calls it a "proof of concept, not for production use yet", and the compatibility promise (ADR-0007) only starts at 1.0, so outsiders can't rely on the API. 19 of the 24 public commits carry a machine-generated email address, and files or history may contain references to the live shop it was built for. Three released versions (0.11.3, 0.12.0, 0.12.1) have no tag.

It is a permissions plugin: a gap leaks other sales channels' data. Today the automated leak check covers reads only; whether a limited user can change shared or foreign records (onboarding gap S2) and the database queries that decide ownership of categories, layouts and promotions are not tested against a real shop.

Who is affected: agencies, extension developers and technical merchants who want admin users limited to their sales channels and would install it with Composer and build on its extension points; the owner, who wants to publish it in the same quality as MnRecommendations and MnMultiDelivery.

Evidence: owner decision (2026-11-30), modelled on MnRecommendations FEAT-0010 and MnMultiDelivery FEAT-0001. No external request.

If we do nothing: the plugin stays a proof of concept nobody can install with Composer, the API promise stays non-binding, write paths stay unchecked, and the machine address (and any shop references) stay public.

## Target users and context
- **Agency / extension developer** (primary): installs with Composer, adds read and write rules, presets and settings domains for own entities against the documented public API, and needs a stable promise.
- **Technical merchant / administrator**: installs, limits roles to sales channels and applies presets from the README without help.
- **Contributor**: reports issues or sends pull requests following the contribution guide.
- **Owner/maintainer**: publishes, answers issues best effort, releases 1.x fixes.

## Goals and success metrics
- 1.0.0 is published on GitHub (organisation ShopwareCommunityProjects, existing repository) and Packagist (`mnaczenski/sales-channel-scope`).
- Three months after publishing: the package installs from Packagist on a fresh Shopware 6.7 shop using only the README's instructions, and CI on the public repository is green. No install or star targets.

## Non-goals
- Shopware Store listing.
- Support for Shopware 6.6 or 6.8.
- New features, apart from fixes the release gate's tests or the API review make necessary.
- Limiting integrations (API keys), Commercial features (B2B, Return Management, Subscriptions, Multi-Warehouse) or Flow Builder; changing the "unrestricted by default" model (ADR-0002); closing S3 (role self-escalation) and S4 (roles left without channels). They stay documented limitations.
- Automated tests for administration components, the preset CLI and the preset expand script (listed as limitations instead).
- A guaranteed support or security response time.
- Fixes for 0.x.
- Attaching a release zip to GitHub releases.
- Hiding the internal working material: specs/, knowledge/ and CLAUDE.md are published (cleaned of shop references).
- Keeping the old history available: clones and forks made before the rewrite are outside the owner's control.

## Requirements (WHAT)
**Cleanup before publishing**
- R1: No file in the repository and no commit or tag in its history (contents, messages, author, committer and tagger data) contains a reference to the live shop it was built for: its name, domains, theme names, server name and paths, IP addresses, or deploy and backup details, nor the machine host name of the old commit email. The terms checked are listed in a term list kept in the repository's release checklist, in a form that doesn't reproduce them. Binary files (screenshots) are checked too; any exception needs an owner decision.
- R2: Every commit's author and committer email, and every tag's tagger email, is `m.naczenski@shopware.com`.
- R3: The cleaned history keeps every commit's content apart from the removed references (same files and changes, new commit IDs where needed), and the code, tests and docs at the last commit are identical to the uncleaned state apart from those references.
- R4: After publishing, the public repository contains only the cleaned history: `main` and every tag point to cleaned commits, no branch or tag on the remote reaches a replaced commit, and every released 0.x version that has a commit keeps a tag without the `v` prefix (the 19 existing tags plus 0.11.3, 0.12.0 and 0.12.1).

**Release gate**
- R5: The automated leak check also covers writes: for every record type a limited user can reach, it tries to create, change and delete a record of another channel and a record shared with another channel, and to assign tags and associations across channels; every attempt is refused. It runs in CI.
- R6: The ownership decisions that depend on the database (a category belongs to a channel's tree, a layout or landing page is used in a channel, a promotion is assigned to a channel, a new layout belongs to its creator's channels) are covered by tests that run against a real shop in CI, each with a case that must be visible or writable and one that must not.
- R7: Every other known gap is listed as a known limitation in the README: at least administration components, the preset CLI and expand script not covered by automated tests; SwagCommercial features not limited and checked by hand only; verified on the supported versions only; next to the existing functional limitations (integrations, Commercial and Flow Builder, totals in filters and sorting, screens offering refused actions, rules created by limited users, role management, deleting a sales channel, "unrestricted by default").
- R8: Supported range: Shopware 6.7.x from 6.7.14. The full test suite (unit, JS, static analysis, the admin-internals check, the leak check including R5, the tests of R6) passes on 6.7.14 and on the newest released 6.7 version, in CI on the public repository.
- R9: Before 1.0.0, the public API (everything listed as public in docs/compatibility.md) is reviewed once; every change from that review is named in the 1.0.0 changelog entry. From 1.0.0 on, the public API only breaks in a major version (deprecated in a minor version before); guards may still become stricter in any version when a gap is found, as compatibility.md states today.
- R10: The 1.0.0 tag is only created after R1–R9 hold and CI on the public repository is green for the tagged commit.

**Docs for outsiders**
- R11: The README covers installation with Composer (`mnaczenski/sales-channel-scope`), activation, update (including the switch from a copied or cloned install and from the old package name), uninstall, setup (limiting a role, applying presets), the supported range, the support promise ("best effort, no guaranteed response time"), the versioning promise and the known limitations. "Proof of concept, not for production use" is replaced by the foundation wording: a foundation to build on, not a project-ready solution; projects verify it for their own setup.
- R12: A page lists every piece of data the plugin stores or changes (its database tables, role associations, presets, configuration, anything else found), its purpose, retention and consent, and what uninstalling deletes with and without keeping user data, including what happens to roles that were limited.
- R13: `SECURITY.md` sends vulnerability reports to Shopware's security reporting form (the organisation's guidance) and says that the plugin is a foundation: reports are welcome, but assessment, answer, fix and timeline are not guaranteed. `CONTRIBUTING.md` follows the organisation's contribution rules and names how to set up, test (including the leak check) and submit changes.
- R14: The support period is stated: 1.x receives bug and security fixes for 12 months after 2.0.0 is released.
- R15: The publish steps (force-push the cleaned history and tags, remove the old tags and old CI runs from the remote, register on Packagist, tag 1.0.0, protection rules afterwards) are written down so the owner can publish without further help.

## Acceptance criteria
- R1: Given the cleaned repository, when the files and every commit and tag (contents, messages, author/committer/tagger data, every stored object) are searched case-insensitively for every term in the term list, then nothing is found; binary files are listed and either clean or covered by an owner decision.
- R2: Given the cleaned history, when author, committer and tagger emails of all commits and tags are listed, then each is `m.naczenski@shopware.com`.
- R3: Given the uncleaned and cleaned repositories, when their trees at the last commit are compared, then the only differences are the removed references (listed), and the commit count is unchanged.
- R4: Given the public repository after publishing, when its branches and tags are listed (`git ls-remote`), then they equal the local cleaned refs, the tags are the 22 0.x versions without `v` and `1.0.0`, and none of the old `v*` tags or commit IDs replaced by the rewrite remain.
- R5: Given CI, when the leak check runs, then its write section attempts create, change, delete and cross-channel assignments for another channel's and for shared records of every reachable record type, every attempt is refused, and the check fails if any attempt succeeds.
- R6: Given CI, when the suite runs, then a test exists and passes for each ownership decision listed in R6, each with an allowed and a refused case.
- R7: Given the README, when it is read, then each listed known limitation is present.
- R8: Given CI on the public repository, when it runs for the release commit, then every job passes on Shopware 6.7.14 and on the newest 6.7 version.
- R9: Given docs/compatibility.md and the changelog, when the 1.0.0 entry is read, then it states the API review and lists every change it made, and compatibility.md states the binding promise from 1.0.0.
- R10: Given the tag 1.0.0, when its commit's CI run is checked, then it is green.
- R11: Given a fresh Shopware 6.7 shop, when a person follows only the README to install, activate and limit a role to a sales channel, then it works without other information.
- R12: Given the data page, when compared with what the plugin stores and changes, then every item is listed with purpose, retention and consent, and the uninstall behaviour matches what uninstalling actually does (checked once with and once without keeping data).
- R13: Given SECURITY.md and CONTRIBUTING.md, when read, then each contains the listed content.
- R14: Given the README or docs/compatibility.md, when read, then the 12-month 1.x support period is stated.
- R15: Given the written publish steps, when the owner follows them, then the remote holds only the cleaned history and tags, the Packagist package exists, and the 1.0.0 tag exists.

## Constraints and dependencies
- Publishing (force-push, tag and run deletion on the remote, Packagist registration, tagging, protection rules) is done by the owner or on the owner's explicit go; agents prepare everything and never push.
- The repository is already public: the rewrite needs a force-push over `main` and replaces every tag. Clones and forks made before keep the old history.
- Docs stay generic: no live-shop names.
- ADR-0007 already plans semver from 1.0; R9 makes it binding. ADR-0002 (unrestricted by default) and ADR-0008 (S3/S4 as limitations) stay.
- A gap found by R5 or R6 is fixed before 1.0.0 (security fix, changelog entry); the owner decides if a fix would change the scope model.
- CI on the public repository is needed for R8 and R10; they can only be verified after the publish.
- Reuse what MnRecommendations FEAT-0010 and MnMultiDelivery FEAT-0001 built where it fits (release checklist, hashed term list, scanners, rewrite verifier, publish steps, SECURITY/CONTRIBUTING wording).

## Open questions
None.

## Decision log
- 2026-11-30: Same preparation as MnRecommendations and MnMultiDelivery: Packagist (`mnaczenski/sales-channel-scope`), outsider docs, cleanup of shop references and machine email, API review with a binding promise, CI on 6.7.14 and newest 6.7, release gate, written publish steps, best-effort support, foundation wording, Shopware's security form, organisation contribution rules, no release zip, no Store listing. (owner)
- 2026-11-30: The owner moved the repository to ShopwareCommunityProjects before the build. (owner)
- 2026-11-30: First stable version is 1.0.0; 0.x gets no fixes; 1.x gets 12 months of fixes after 2.0.0. (owner)
- 2026-11-30: The public history is rewritten and force-pushed; all tags are replaced without the `v` prefix, and the untagged releases 0.11.3, 0.12.0 and 0.12.1 get a tag (0.1.0 has no commit). (owner; added tags by analogy with MnMultiDelivery's 1.3.0)
- 2026-11-30: Before release: write paths in the leak check (S2) and the ownership queries tested against a real shop; admin components, preset CLI and expand script listed as limitations; the "unrestricted by default" model is kept and documented. (owner, proposal accepted)
- 2026-12-01: Currencies count as installation-wide records like payment and shipping methods: limited users can't create, change or delete currencies (with translations and country roundings), even with the privilege granted by hand. No preset grants currency writes (the T4 note that they did was wrong), so the presets stay unchanged. (owner, recommendation A accepted)
- 2026-12-01: Deletes are checked before Shopware's own delete listeners (T6). A write rule from an extension then sees only the deletes of a write, not the whole write. That is stricter, never looser. It is documented in `docs/compatibility.md`, `docs/extending.md` and the 1.0.0 changelog. (owner, recommendation A accepted)
- 2026-12-01: SwagCommercial in 1.0.0: documented, not fixed. With Commercial 7.16.0 the leak check refuses every write attempt, but 73 Commercial record types have no write attempts and another channel's Advanced Search configurations are readable. The README *Known limitations* names this, and RELEASING.md §4 step 2 checks "every write attempt refused, Commercial findings match the documented list" instead of "No leaks found". Limiting Commercial's records is the follow-up feature FEAT-0002. (owner, option A)
- 2026-12-01: The root commit's README keeps its wording without terms (a "de" storefront, the furniture shop and team, the channel renamed to "Furniture" by the rewrite, demo order counts). No term is involved, and the wording was public before. No second rewrite. (owner, option A)
- 2026-12-01: The SwagCommercial rerun on the final content matched the earlier run, with two record types missing from the README list: customer groups (Shopware's own, reachable only through Commercial's B2B catalogs, not limited, no preset grants writes) and Spatial Commerce scenes, plus B2B wording and the preview endpoint that can't be checked without a license. The README list is completed and nothing is refused in 1.0.0. Whether customer groups are refused like currencies is part of FEAT-0002. (owner, option A)
