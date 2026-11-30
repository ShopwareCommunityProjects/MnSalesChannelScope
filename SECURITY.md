# Security policy

## A foundation, not a project-ready solution

This plugin is an Open Foundation of the [ShopwareCommunityProjects](https://github.com/ShopwareCommunityProjects) organisation: a foundation to build on, not a project-ready solution. It limits what admin users can read and change, so a gap can expose another sales channel's data. Check it like your own code before you use it in a shop, verify it for your own setup (roles, presets, other plugins), and keep it up to date.

## Reporting a vulnerability

You can report a vulnerability **privately** through Shopware's [security reporting form](https://www.shopware.com/en/contact/security-reporting/). We suggest the scope **Shopware 6** and a title starting with `MnSalesChannelScope (ShopwareCommunityProjects):`. The form's page also describes Shopware's disclosure policy.

Reports are welcome, but there is **no guarantee** that a report is assessed, answered or fixed, and no timeline. Any fix is made by the maintainer on a best-effort basis.

Please don't open a public issue, pull request or discussion for a vulnerability, and don't publish details before a fix is released. GitHub's private vulnerability reporting isn't used for this repository.

A vulnerability in Shopware itself, not in this plugin, goes to Shopware through the same form: see also [Shopware's security policy](https://github.com/shopware/shopware/security/policy).

Before reporting, check the README's [Known limitations](README.md#known-limitations): a documented limitation (for example integrations, which are never limited, or a limited user who is given role-management privileges) isn't a new vulnerability. A way around a limit that isn't listed there is.

## What to include

- The affected version of the plugin and the Shopware and PHP versions.
- The limited user's setup: their roles and each role's sales channels, the presets or privileges the roles have, and whether the user also has a role without sales channels or is an administrator (both make a user unrestricted by design).
- Where the problem is: Admin API route or entity (`/api/search/…`, `/api/<entity>/…`, the Sync API `/api/_action/sync`, a special endpoint such as settings, clone, theme or *Log in as customer*), administration screen, or file and line.
- Steps to reproduce, ideally the smallest request that shows it, and what the limited user gains: which data of another sales channel they read, which record of another channel or which shared record they created, changed or deleted, or which limit they lifted.
- Any conditions it needs: SwagCommercial, other plugins (especially ones registering their own read or write rules), admin search with OpenSearch, a specific Shopware setting.
- Whether and how you'd like to be credited.

Please test only against a shop you own or are allowed to test, and never access or change other people's data.

## What may happen next

Nothing below is promised. If a report is confirmed and the maintainer fixes it:

- the fix is released as a patch release for the supported version lines (see below); a fix may make a built-in guard stricter, which the [compatibility policy](docs/compatibility.md) allows in any version;
- a changelog entry, and where it fits a GitHub security advisory, describes the fixed versions; you are credited unless you prefer not to be.

Until a fix is released, please keep the details private.

## Supported versions

| Version | Security fixes (best effort, no guarantee) |
|---|---|
| 1.x | Yes. After 2.0.0 is released, for 12 months more. |
| 0.x | No. Please update to 1.x. |

Fixes, if any, are released for the newest minor version of a supported line; update to it to receive them.
