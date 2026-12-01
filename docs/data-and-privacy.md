# Data and privacy

Everything Sales Channel Scope stores or changes in a shop: two tables of its own, the privileges presets add to roles, Shopware's bookkeeping of the plugin and its administration files, with purpose, retention and consent, and what uninstalling deletes. It describes what the code does; whether that fits your shop's legal requirements is for you to assess.

Status: derived from the code of the plugin (1.0.0) and of Shopware 6.7; deactivating, uninstalling (with and without keeping user data) and installing again were observed in a Shopware 6.7.16.0 test shop on 2026-12-01 (a limited role with presets, a layout created by its user): tables, rows, the role's privileges and what the user sees matched this page.

Short version:
- **No personal data.** The plugin stores which sales channels a role is limited to and which sales channels a new layout belongs to: ids of roles, sales channels and layouts, nothing about a person.
- **No configuration, custom fields, log entries, cookies, `localStorage` or `sessionStorage`**, no scheduled tasks, no third-party services; no data leaves the shop.
- **Deactivating the plugin lifts every limit at once:** every limited user immediately sees and changes the data of all sales channels, with the privileges of their roles. Nothing is deleted; activating it again restores the limits.
- **Uninstalling without keeping user data** deletes both tables: every role is unrestricted afterwards, also after installing again. The privileges presets added to roles stay.

**Contents:** [Tables](#tables) · [Role privileges from presets](#role-privileges-from-presets) · [Other stored items](#other-stored-items) · [What isn't stored](#what-isnt-stored) · [Deactivating](#deactivating) · [Uninstalling](#uninstalling)

## Tables

Created by the plugin's migrations. Both hold ids only; consent isn't needed (shop configuration made by administrators, no personal data).

| Table | Contents | Purpose | Written when | Retention |
|---|---|---|---|---|
| `mn_acl_role_sales_channel` | role id, sales channel id | The sales channels a role is limited to. A user is limited when every one of their roles has rows here; a role without rows is unrestricted ([who is limited](architecture.md#who-is-limited)). Read and written through the role association `acl_role.mnSalesChannels`. | An unrestricted user saves a role with sales channels (*Settings → Users & permissions → Roles*, or the Admin API). Limited users can't change it. | Until the sales channel is removed from the role, or the role or the sales channel is deleted (foreign keys delete the row with them). Uninstalling without keeping user data deletes the table. |
| `mn_cms_page_sales_channel` | layout id, layout version id, sales channel id | The sales channels a Shopping Experience layout created by a limited user belongs to, so a new, still unused layout (and a copy of a shared one) stays with its team ([Shopping Experiences](architecture.md#shopping-experiences)). Which user created it isn't stored. | A limited user creates a layout, or copies one with Shopware's clone action: one row per sales channel of the user, in the same transaction. | Until the layout or the sales channel is deleted (foreign keys). Uninstalling without keeping user data deletes the table. |

## Role privileges from presets

A [permission preset](presets.md) adds privileges to a role; it is Shopware's own role data (`acl_role.privileges`), not the plugin's.

| Item | Where | Purpose | Written when | Retention | Consent |
|---|---|---|---|---|---|
| Privileges added by a preset | Shopware's roles (`acl_role.privileges`) | Everything a module needs, for example document and payment state privileges for order management. | On the role page an administrator adds a preset and saves the role (the administration adds the preset's roles and additional privileges, Shopware expands them as for every role); or `bin/console mn:channel-scope:preset <preset> <role>` writes the preset's expanded privileges into the role directly. Nothing is ever removed. | Shopware's: until someone changes the role or deletes it. **Deactivating or uninstalling the plugin doesn't remove them** (see [Deactivating](#deactivating)). | Not needed (shop configuration by an administrator). |

Presets themselves are files of the plugin (`src/Resources/config/presets/*.json`) and of other plugins; they aren't stored in the database.

## Other stored items

| Item | Where | Purpose | Retention |
|---|---|---|---|
| Migration bookkeeping | Shopware's `migration` table, rows for the classes `Mn\SalesChannelScope\Migration\*` | Shopware records which of the plugin's migrations ran. | Shopware deletes them when the plugin is uninstalled without keeping user data. |
| Plugin record | Shopware's `plugin` table | Shopware's own record of the installed plugin (name, version, active). | Shopware's. |
| Administration files | `public/bundles/mnsaleschannelscope` (or the shop's configured asset storage) | The administration scripts and styles. No data. | Copied when the plugin is activated or updated. Shopware is meant to delete them when it is uninstalled, but in Shopware 6.7.16.0 they were observed to stay; delete the directory by hand if you want (static files only). |

## What isn't stored

- **Configuration:** the plugin has no settings. Other plugins configure it in code (rules, presets, settings domains; see [extending](extending.md)).
- **Totals and the dashboard:** a limited user's order counts, turnover, ratings and the dashboard chart are calculated for their sales channels when they are loaded; nothing is written.
- **Refusals:** a refused write or request returns an error with an `MN_CHANNEL_SCOPE__*` code (HTTP 403 for refused requests, HTTP 400 inside Shopware's write error for refused entity writes); the plugin doesn't log it. Shopware and the web server may log requests as configured.
- **Caches:** a user's sales channels, category trees and layout usage are kept in memory for the current request only.
- **Administration:** the scripts ask the server for the user's scope on every page load and keep it in memory; no cookies, `localStorage` or `sessionStorage`.
- **Test data:** the seed script and the tests (`tests/`) aren't part of the Composer package; they create users, roles and records only in the test shop they are run in.

## Deactivating

Deactivating deletes nothing, but **lifts every limit at once**: the read filter and the guards stop, so every user whose roles were limited immediately sees and changes the orders, customers, products, categories, layouts, promotions and settings of every sales channel, as far as their roles' privileges reach (including the privileges presets added). Before deactivating, remove privileges from such roles, or take the roles from their users, if that isn't wanted.

While the plugin is inactive, the tables stay and Shopware still deletes their rows with a deleted role, sales channel or layout. Layouts created in that time get no owner rows: once the plugin is active again they belong to the sales channels that use them, and an unused one is visible to unrestricted users only. Activating the plugin again restores every role's limits as they were.

## Uninstalling

Uninstalling first deactivates the plugin, so every limit is lifted at once (see [Deactivating](#deactivating)).

**Without keeping user data** (`bin/console plugin:uninstall MnSalesChannelScope`, or uninstalling in the administration without the option to keep the data):
- the tables `mn_acl_role_sales_channel` and `mn_cms_page_sales_channel` are deleted (by the plugin's `uninstall()`), and Shopware deletes the plugin's migration rows;
- **every role is unrestricted afterwards, also after installing again:** installing creates empty tables, so pick the sales channels of each role again;
- layouts that limited users created no longer belong to their sales channels: after installing again, they belong to the channels that use them, and unused ones are visible to unrestricted users only.

**Keeping user data** (`bin/console plugin:uninstall MnSalesChannelScope --keep-user-data`, or the corresponding option in the administration): both tables and the migration rows stay. Installing and activating the plugin again restores every role's limits and the layouts' sales channels; rows of roles, sales channels and layouts deleted in between are gone (foreign keys).

**In both cases these stay** and can be changed by hand if you want:
- **Role privileges** that presets added: the roles keep them. Users whose roles were limited keep those privileges, now for every sales channel. Review such roles before uninstalling.
- **Layouts, promotions, categories and every other record** limited users created or changed are ordinary Shopware data and stay unchanged.

The administration files in `public/bundles/mnsaleschannelscope` stayed after uninstalling in Shopware 6.7.16.0 (see [Other stored items](#other-stored-items)); delete the directory by hand if you want. After `composer remove mnaczenski/sales-channel-scope` run `bin/console cache:clear`.
