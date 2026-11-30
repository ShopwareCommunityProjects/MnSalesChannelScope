---
id: ADR-0009
status: accepted
scope: global
created: 2026-11-30
source: FEAT-0001
---
# Binding semver promise for the public API from 1.0.0; 1.x supported 12 months after 2.0.0

## Context
1.0.0 is the first release installable with Composer (`mnaczenski/sales-channel-scope`, FEAT-0001). Agencies and extension developers add read and write rules, presets, settings domains and administration screens against the plugin's public API and need a promise they can rely on. Until 0.12.2 the policy in docs/compatibility.md (ADR-0007) only planned semver "from 1.0" and allowed minor versions to break. Before the freeze, the whole public API was reviewed once (specs/public-stable-release/api-review.md): it made the promise per class explicit (public marker or `@internal` on every class), narrowed what can't be kept stable (constructors of services, `ChannelScope::reset()`, `SettingsDomains::shopware()`, the storage interfaces, `ParentChannelRule`, `AclRoleExtension`), and listed contracts that were relied on but not named (route names, the presets route's fields, HTTP 403, the console command, the built-in preset names). No code changed.

## Decision
- From 1.0.0 on, everything listed in docs/compatibility.md only changes incompatibly in a new major version. Anything a major version removes or changes is first marked `@deprecated` (or named as deprecated in compatibility.md) in an earlier minor version, with the replacement named.
- No new methods on public interfaces (`ReadRule`, `WriteRule`, `RoleChannelLoader`, `ChannelColumnLookup`) in minor versions; a new capability gets a new, optional interface. Constructors of services are internal; constructors of the classes extensions build themselves (`SalesChannelColumnRule`, `PresetDirectory`, `SettingsDomains`, `WriteScope`) only get optional trailing arguments.
- The built-in rules and guards stay outside the promise: what they allow can become stricter in any version, also in a patch, when a gap is found (kept from ADR-0007). Who counts as limited (ADR-0002) is part of the promise and only changes in a major version.
- 1.x receives bug and security fixes for 12 months after 2.0.0 is released. 0.x receives no fixes.
- Best effort applies to support and fix response times only; no warranty (MIT).
- Every change to the public API is named in the changelog.

## Alternatives considered
- Keep ADR-0007's intent without a support period: outsiders can't plan updates, which is the point of publishing on Packagist.
- Promise the built-in guards' behaviour too: a permissions plugin must be able to close a gap in any version; freezing what a guard allows would turn security fixes into breaking changes.
- Support 1.x for 6 or 24 months after 2.0.0: 12 months matches the sibling plugins and is what one maintainer can keep.

## Consequences
- Supersedes ADR-0007. ADR-0002 (unrestricted by default) and ADR-0008 (S3/S4 as limitations) stay.
- Every public change needs a compatibility.md, extending.md and changelog update and, for removals, a deprecation in a minor version first.
- Classes carry either `Public API: stable within a major version` or `@internal` in their docblock; a new class needs one of them.
- A stricter guard can still break an extension that relied on a limited user being allowed something; it is named in the changelog as a fix.
