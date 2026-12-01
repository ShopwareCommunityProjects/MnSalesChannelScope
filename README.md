# Sales Channel Scope for Shopware 6

Limit admin roles to sales channels. A user whose role is limited to the *Austria* storefront sees and changes only what belongs to that channel: its orders, customers, products, categories, layouts, promotions and settings. Lists, detail pages, search, the dashboard and the Admin API all behave as if the other channels didn't exist; records shared with other channels are read-only.

> **Status: a foundation to build on, not a project-ready solution.** Sales Channel Scope is an Open Foundation of the [ShopwareCommunityProjects](https://github.com/ShopwareCommunityProjects) organisation. Projects verify it for their own setup (roles, presets, other plugins and their entities) before they rely on it; see [Known limitations](#known-limitations).

[![Tests](https://github.com/ShopwareCommunityProjects/MnSalesChannelScope/actions/workflows/tests.yml/badge.svg)](https://github.com/ShopwareCommunityProjects/MnSalesChannelScope/actions/workflows/tests.yml)

**Contents:** [Why](#why) · [What a limited user gets](#what-a-limited-user-gets) · [Requirements](#requirements) · [Installation](#installation) · [Updating](#updating) · [Uninstalling](#uninstalling) · [Setup](#setup) · [Permission presets](#permission-presets) · [How it works](#how-it-works) · [Known limitations](#known-limitations) · [Support and versions](#support-and-versions) · [Extending](#extending) · [Documentation](#documentation) · [Development](#development) · [Changelog](CHANGELOG.md) · [Compatibility policy](docs/compatibility.md) · [Data and privacy](docs/data-and-privacy.md) · [Security](SECURITY.md) · [Contributing](CONTRIBUTING.md)

## Why

Merchants with several sales channels (brands, countries, B2B and B2C) want admin users who only work on *their* channel. Shopware's ACL can't express that: a role grants privileges per entity type (`order:read`), never per record, so a user who may read orders reads the orders of all channels.

The data layer can filter records, though: Shopware's own `MediaVisibilityRestrictionSubscriber` hides private media by adding a filter to every media search. This plugin uses the same mechanism for sales channels, and guards every write and the few endpoints that bypass the data layer.

## What a limited user gets

| Area | Sees | Changes |
|---|---|---|
| Orders and their details | orders of their channels | the same |
| Customers | customers registered in, bound to or ordered in their channels | customers registered in or bound to their channels |
| Products, reviews | products sold in their channels, their reviews | products sold only in their channels; shared products are read-only |
| Categories | the category trees of their channels | categories used only by their channels |
| Shopping Experiences, landing pages | layouts and landing pages used in their channels | those used only in their channels; new layouts belong to them |
| Promotions | promotions of their channels | promotions assigned only to their channels |
| Sales channels and their settings | their channels, per-channel settings | the same; settings for all channels stay with administrators |
| Dashboard | turnover of their channels | – |

Records that apply to every channel are read-only for limited users: currencies, payment and shipping methods, product sortings and existing rules (new rules, for example for promotion conditions, can be created). Totals Shopware stores across channels (a customer's order count, a product's rating) are shown for the user's channels. Details per entity: [docs/architecture.md](docs/architecture.md).

**Unrestricted by default:** a user is only limited when **every** one of their roles has sales channels. Administrators, users with at least one role without sales channels, integrations (API keys), the storefront and the CLI are never limited. Nothing changes in an existing shop until a role gets sales channels.

## Requirements

- Shopware 6.7.14 and newer 6.7 releases, installed with Composer (a Composer-based project such as Shopware's production template); PHP 8.2 or newer. CI runs on 6.7.14.0 and the newest released 6.7, resolved on every run; trunk as an early warning.
- No other plugin is needed. SwagCommercial is optional; its features aren't limited (see [Known limitations](#known-limitations)).

## Installation

The plugin is installed with Composer as `mnaczenski/sales-channel-scope`. Its administration build is part of the package, so you don't need Node or Shopware's build scripts. Run the commands in the shop's root directory.

1. Add the package:

   ```bash
   composer require mnaczenski/sales-channel-scope
   ```

2. Install and activate the plugin and clear the cache:

   ```bash
   bin/console plugin:refresh
   bin/console plugin:install --activate MnSalesChannelScope
   bin/console cache:clear
   ```

   Activating (and later `plugin:update`) copies the plugin's files to `public/bundles`, so no separate `assets:install` is needed. You can also install and activate the plugin in the administration (*Extensions › My extensions*) after `plugin:refresh`; run `cache:clear` afterwards.

3. Nothing is limited yet: continue with [Setup](#setup).

1.0.0 is the first version available through Composer; Packagist doesn't list 0.x (it was never published under this package name).

## Updating

1. Read the [changelog](CHANGELOG.md): its notes name anything a version needs beyond these steps.
2. Update the package and the plugin and clear the cache:

   ```bash
   composer update mnaczenski/sales-channel-scope
   bin/console plugin:update MnSalesChannelScope
   bin/console cache:clear
   ```

Within 1.x, updates don't break the public API; the built-in guards may become stricter (see [Support and versions](#support-and-versions)).

**Switching from a copied or cloned install** (0.x in `custom/plugins/MnSalesChannelScope`) **or from the old package name** `mn/sales-channel-scope`: the technical name `MnSalesChannelScope`, its tables, routes and error codes stay, so every role's sales channels and the layouts' owners are kept. Don't uninstall the plugin for the switch.

1. If your project's `composer.json` requires the plugin as `mn/sales-channel-scope` (from a path or VCS repository), run `composer remove mn/sales-channel-scope`. Then delete the directory `custom/plugins/MnSalesChannelScope` if it is still there.
2. Then:

   ```bash
   composer require mnaczenski/sales-channel-scope
   bin/console plugin:refresh
   bin/console plugin:update MnSalesChannelScope
   bin/console cache:clear
   ```

## Uninstalling

> **Deactivating or uninstalling lifts every limit at once.** From that moment every user whose roles were limited sees and changes the data of all sales channels, as far as their roles' privileges reach (including the privileges presets added). Remove those privileges or roles first if that isn't wanted.

```bash
bin/console plugin:uninstall MnSalesChannelScope   # add --keep-user-data to keep the roles' sales channels
composer remove mnaczenski/sales-channel-scope
bin/console cache:clear
```

Without `--keep-user-data` (or the administration's option to keep the data), the plugin's two tables are deleted: which sales channels each role is limited to, and which sales channels the layouts created by limited users belong to. Every role is unrestricted afterwards, also after installing again. With `--keep-user-data` they stay, and installing and activating again restores every limit. In both cases the privileges presets added to roles stay (they are Shopware's role data). Details: [Data and privacy: Uninstalling](docs/data-and-privacy.md#uninstalling).

## Setup

1. Open *Settings → Users & permissions → Roles* and create or edit a role (as an administrator or another unrestricted user).
2. Under *Basic information*, pick the role's **Sales channels**.
3. In the *Permission presets* card, add what the team needs, for example *Order management*, then save.
4. Assign the role to a user who is **not** an administrator. Administrators, and users with any role without sales channels, are never limited.

Log in as that user: lists, menus and the dashboard only show the chosen channels; records of other channels can't be opened, also not by URL or through the API.

Presets can also be applied from the command line (role name or id; adds privileges, never removes any):

```bash
bin/console mn:channel-scope:preset orders "Order team Austria"
```

## Permission presets

Shopware's permissions don't map one to one to its modules: the order module needs document, mail and payment state permissions that live elsewhere. A preset adds everything a module needs in one click and never removes anything.

| Preset | For |
|---|---|
| Order management | orders, documents, refunds, discounts, payment states |
| Product management | products, media, layouts, bundles, review summaries, the Reviews module |
| Category management | categories, their layouts, SEO settings and product assignments |
| Marketing | promotions and Shopping Experiences |
| Shopping Experiences | layouts only |
| Sales channel settings | the role's own sales channels and the settings pages with a sales channel switch |

More in [docs/presets.md](docs/presets.md); other plugins can add their own presets.

## How it works

```mermaid
flowchart LR
    U[Admin user<br/>limited role] --> API[Admin API]
    subgraph Plugin
        S[Channel scope<br/>role → sales channels]
        R[Read filter<br/>every search and aggregation]
        W[Write guard<br/>every insert, update, delete]
        G[Route guards<br/>endpoints that bypass the data layer]
    end
    API --> R --> DB[(Database)]
    API --> W --> DB
    API --> G --> DB
    R -.-> S
    W -.-> S
    G -.-> S
```

- **Channel scope:** which sales channels a user may work with, from their roles (`mn_acl_role_sales_channel`).
- **Read filter:** adds a sales channel filter to every repository search, aggregation and to-many association of a limited user.
- **Write guard:** checks every write command against what the record belongs to now and what it would belong to afterwards.
- **Route guards:** for endpoints that work with plain SQL or in the system scope (settings, clone, customer login, theme assignment, promotion codes, dashboard).
- **Administration:** marks shared records read-only (as for a view-only user), pre-selects the user's channels for new records, hides what doesn't apply. It only helps the user; the server enforces every rule.

## Known limitations

The full list, with the effect and a possible fix for each, is in [docs/architecture.md](docs/architecture.md#limitations).

- **Unrestricted by default:** only users whose every role has sales channels are limited (see [What a limited user gets](#what-a-limited-user-gets)). A user who also has one role without sales channels sees everything; deactivating or uninstalling the plugin lifts every limit at once.
- **Integrations (API keys)** are never limited.
- **Commercial features** (B2B, Return Management, Subscriptions, Multi-Warehouse) and **Flow Builder** are not limited.
- **Filtering and sorting** by customer or product totals still use Shopware's totals across all channels.
- **Some screens** offer actions the server refuses (category tree menus, product bulk edit, layout list actions); the change is refused with `MN_CHANNEL_SCOPE__WRITE_DENIED`.
- **Rules** created by a limited user can't be changed afterwards.
- **State transitions of other entities:** the generic state transition route checks orders, deliveries, payments, captures and refunds; state machines of entities the plugin doesn't limit (Commercial's, other plugins') pass.
- **Role management:** a limited user who is given privileges to create roles and assign them (no preset does) can lift their own limit.
- **Deleting a sales channel** removes it from roles; a role left without channels is no longer limited. Adjust such roles before deleting a channel.
- **Not tested end to end:** mail sending and previews, document generation and Import/Export (when a role is granted them) go through Shopware's data layer, but the leak check doesn't probe them.

Test coverage and verification:

- **Not covered by automated tests:** the administration components (the read-only hints, disabled fields, pre-selected channels and hidden settings pages; the override check only makes sure the Shopware internals they build on still exist), the preset command `mn:channel-scope:preset` and the script `bin/expand-preset.js`. The rules and guards are covered by unit tests, the ownership of categories, layouts, landing pages and promotions by integration tests against a real shop (layouts used through products or the default layout settings only by unit tests and the leak check), and what a limited user can read and write by the leak check (see [docs/testing.md](docs/testing.md)).
- **SwagCommercial is checked by hand, not in CI:** its features aren't limited; before each release, the unit tests (including the review-summary test that needs Commercial) and the leak check run in a shop with SwagCommercial installed. Last checked for 1.0.0: Shopware 6.7.16.0 with SwagCommercial 7.16.0. The unit tests (including the review-summary test) and the integration tests pass. The leak check refuses every write attempt, but exits with failures: Commercial's record types (B2B components, employees, business partners and customer-specific features, quotes, returns, subscriptions, bundles, warehouses, custom prices, SSO, delayed flow actions, Advanced Search settings, Spatial Commerce scenes, review translations) have no write attempts and aren't limited; customer groups become reachable through Commercial's B2B catalogs and have no write attempt either (not limited, as without Commercial; no preset grants writing them); a limited user can read another channel's Advanced Search configurations and fields; the Advanced Search preview couldn't be checked without a Commercial license; review summaries and their translations are limited by the plugin, but only a unit test covers them, the leak check doesn't.
- **Verified on the supported versions only:** CI tests Shopware 6.7.14.0 and the newest released 6.7 at the time of the run. The 6.7 releases in between are within the supported range but aren't tested one by one; Shopware 6.6 and 6.8 aren't supported.

## Support and versions

- **Support:** best effort, no guaranteed response time. Questions and bugs: [GitHub issues](https://github.com/ShopwareCommunityProjects/MnSalesChannelScope/issues). Security problems: never in an issue; report them privately as described in [SECURITY.md](SECURITY.md).
- **Versioning:** [semantic versioning](https://semver.org) for the public API listed in the [compatibility policy](docs/compatibility.md). From 1.0.0 on, the public API listed there only changes incompatibly in a major version, deprecated in a minor version before; what the built-in guards allow may become stricter in any version when a gap is found. Everything not listed there is internal and may change in any version.
- **Support period:** 1.x receives bug and security fixes for 12 months after 2.0.0 is released, best effort (no guarantee that a problem is fixed, nor when); 0.x receives no fixes, update to 1.x.
- **Shopware versions:** 6.7.14 and newer 6.7 releases; CI runs on 6.7.14.0 and the newest released 6.7, resolved on every run; trunk as an early warning. Raising the minimum Shopware version is announced in the changelog.
- **Data:** what the plugin stores and what uninstalling deletes: [Data and privacy](docs/data-and-privacy.md).
- **Contributing:** see [CONTRIBUTING.md](CONTRIBUTING.md).

## Extending

Other plugins limit their own entities, add presets and per-channel settings pages, and use the scope in their administration modules through service tags, a few interfaces and the administration service `mnChannelScope`: see [docs/extending.md](docs/extending.md). The binding list of what is public API, and what may still change, is [docs/compatibility.md](docs/compatibility.md).

## Documentation

- [Architecture](docs/architecture.md): who is limited, how each entity belongs to a sales channel, every guard and why it is needed
- [Permission presets](docs/presets.md): what each preset grants, the file format, keeping presets up to date
- [Extending](docs/extending.md): limit your own entities, add presets and settings pages, use the scope in your administration modules
- [Compatibility policy](docs/compatibility.md): the public API, supported versions, how compatibility is checked
- [Data and privacy](docs/data-and-privacy.md): what the plugin stores and what uninstalling deletes
- [Testing](docs/testing.md): unit and integration tests, the leak check, CI and a manual acceptance checklist
- [Changelog](CHANGELOG.md)

## Development

How to set up a development shop, run the tests, follow the test-shop rules and submit changes: [CONTRIBUTING.md](CONTRIBUTING.md). The tests need Shopware's classes: `tests/bootstrap.php` uses `SHOPWARE_DIR`, then the shop the plugin sits in (`custom/plugins/MnSalesChannelScope`), then the plugin's own `vendor/` (`composer install`, as in CI).

| What | Command |
|---|---|
| Unit tests | `composer test`, or in a shop: `SHOPWARE_DIR=<shop root> <shop root>/vendor/bin/phpunit --testsuite unit` |
| PHPStan (level 8) | `composer phpstan` |
| Administration services (Node 24) | `composer test:js` |
| Integration tests | plugin active in a test shop; from `custom/plugins/MnSalesChannelScope`: `APP_ENV=test ../../../vendor/bin/phpunit --testsuite integration` |
| Leak check | in a fresh test shop: `php tests/ci/seed.php <shop root>`, the six presets for the role `scope-ci`, then `php tests/acceptance/leak-check.php` ([leak check](docs/testing.md#leak-check)) |
| Build matches its sources | `php tests/ci/check-builds.php` |

The integration tests and the seed create roles, users and records: run them only in a test shop. After changing the administration sources, rebuild them in a shop (`SHOPWARE_ADMIN_BUILD_ONLY_EXTENSIONS=1 bin/build-administration.sh` with the plugin in `custom/plugins`), commit the sources and record the source hash with `php tests/ci/check-builds.php --write`; CI fails when sources and recorded hash differ. Details in [CONTRIBUTING.md](CONTRIBUTING.md#builds).

## License

MIT, see [LICENSE](LICENSE).
