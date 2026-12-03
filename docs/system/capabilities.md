# Capabilities (as built)
What the product does today, from a user's perspective. This is the baseline new PRDs build on.
_Written 2026-11-17 by /onboard; statuses corrected for 1.0.0 on 2026-12-01. "Tested" = unit tests exist [verified]; "leak-checked" = covered by tests/acceptance/leak-check.php, (reads since 0.x, writes since 1.0.0), last passed 2026-12-01 in public CI on 6.7.14.0 and 6.7.16.2 [verified]. Why: only where README/docs state it._

| Capability | Users | Modules | Status | Why (if known) |
|---|---|---|---|---|
| Limit an admin role to sales channels (role field "Sales channels"); a user is limited when all roles have channels, to their union | Administrators | Scope core, Administration | built, tested | Shopware's ACL grants per entity type, never per record (README "Why") |
| Orders, customers, products, reviews of other channels invisible (lists, details, search, Admin API) | Limited users | Read & write rules, Guards | built, tested, leak-checked | Teams per brand/country/B2B should see only their channel (README) |
| Shared records (products, categories, layouts, promotions in several channels) read-only | Limited users | Read & write rules, Administration | built, tested, leak-checked (reads and, since 1.0.0, writes) | |
| Categories by the channels' trees; Shopping Experiences and landing pages by usage; new layouts belong to the creator's channels | Limited users | Ownership sources | built, tested (logic); since 1.0.0 the SQL is integration-tested for categories, layouts used by categories and landing pages, new layouts' owners, landing pages and promotions (layouts used by products or default settings: unit tests only) | |
| Promotions of own channels only; promotion codes guarded | Limited users | Ownership sources, Guards | built, tested, integration-tested, leak-checked | |
| Installation-wide records (payment and shipping methods, currencies) read-only | Limited users | Read & write rules | built, tested, leak-checked | apply to all channels (ADR-0012) |
| State transitions and refunds only for orders of own channels | Limited users | Guards | built, tested, leak-checked (1.0.0) | |
| Per-channel settings editable; settings for all channels stay with administrators | Limited users | Guards (system config), Scope core | built, tested, leak-checked; the `core.*` leak (S1) fixed in 0.12.2 | |
| Dashboard turnover and totals (order counts, ratings) for own channels | Limited users | Ownership sources | built, partly tested; filters/sorting still use global totals (documented) | |
| Admin search incl. OpenSearch scoped | Limited users | Guards | built, tested | |
| Permission presets (Order management, products, categories, Marketing, Shopping Experiences, settings) via admin card or CLI; plugins can add presets | Administrators, developers | Presets, Administration | built, tested (CLI and expand script untested) | Shopware's permission tree grants too much or too little for scoped users [inferred from docs/presets.md] |
| Menu entries and settings a limited user can't use are hidden; own channels pre-selected for new products and promotions | Limited users | Administration | built, JS services tested, components untested | |
| Extension API: ReadRule/WriteRule tags, PresetDirectory, SettingsDomains, admin service `mnChannelScope` | Developers | Read & write rules, Presets, Scope core | built, documented in docs/extending.md | |

## Open questions about intent
- ~~Is "unrestricted by default" the intended model?~~ Answered 2026-11-30: yes, documented for 1.0.0 (ADR-0002, README *Known limitations*).
- ~~Should limited users ever manage roles or users (S3)?~~ Answered: documented limitation (ADR-0008).
- Should categories shared by two channels be read-only even for a user holding both channels? (author)
- ~~Are totals in filters and sorting (global values) acceptable for production?~~ Answered: documented limitation (README Known limitations).
- Should the global default layout stay uneditable for every single-channel user? (author)
