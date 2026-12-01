# Contributing

Thank you for helping. Bug reports and feature ideas go into [GitHub issues](https://github.com/ShopwareCommunityProjects/MnSalesChannelScope/issues); security problems never do: see [SECURITY.md](SECURITY.md). Changes come as pull requests. Support is best effort, so a review can take a while.

This plugin is an Open Foundation of the [ShopwareCommunityProjects](https://github.com/ShopwareCommunityProjects) organisation and follows its contribution rules: the rules of Shopware's own [CONTRIBUTING.md](https://github.com/shopware/shopware/blob/trunk/CONTRIBUTING.md) apply (licence, pull request checklist, conventional commit titles, tests, release notes, review), with the additions below. Maintainer: Moritz Naczenski (GitHub `mnaczenski`), who reviews and decides on changes.

Start with the [README](README.md) (what a limited user gets, how it works, known limitations), then [docs/architecture.md](docs/architecture.md) (every rule and guard and why it is needed), [docs/compatibility.md](docs/compatibility.md) (what is public API), [docs/testing.md](docs/testing.md) (the suites and the leak check) and [docs/data-and-privacy.md](docs/data-and-privacy.md) (what the plugin stores).

## Setting up a development shop

You need a Shopware 6.7 shop you can throw away. The simplest is a [dockware](https://dockware.io) container, for example `dockware/shopware:6.7.16.0` (PHP 8.2 or newer and Node are included); any Shopware 6.7.14 or newer development installation works the same way. Never develop or run the tests against a live shop: the integration tests create and delete sales channels, categories, layouts, promotions, roles and users, and the seed script adds a limited user with broad write privileges, an administrator and test data that stay in the shop.

1. Clone your fork into the shop's `custom/plugins/MnSalesChannelScope` (or copy it there) and make it readable by the web server user.
2. In the shop root:

   ```bash
   bin/console plugin:refresh
   bin/console plugin:install --activate MnSalesChannelScope
   bin/console cache:clear
   ```

   The administration build is committed, so nothing needs to be built until you change its sources (see [Builds](#builds)). CI runs with only this plugin active; do the same when a test result matters, because other plugins can add entities and rules.
3. The tests need Shopware's classes. `tests/bootstrap.php` takes them from `SHOPWARE_DIR`, else from the shop the plugin sits in, else from the plugin's own `vendor/` (`composer install` in the plugin directory, as CI does for the static checks). Tests inside the shop need PHPUnit 11.5 as `<shop root>/vendor/bin/phpunit` (a shop installed with its development dependencies has it; dockware images don't, so install PHPUnit 11.5 separately and use that, see [docs/testing.md](docs/testing.md#inside-a-shop)).

## Running the tests

From the plugin directory unless noted. `<shop root>` is the shop's root directory (`/var/www/html` in dockware), `<shop url>` its address.

| What | Command |
|---|---|
| Unit tests | `SHOPWARE_DIR=<shop root> <shop root>/vendor/bin/phpunit --testsuite unit`, or `composer test` after `composer install` |
| PHPStan (level 8; `src` and `tests`) | `composer phpstan`, or any PHPStan 2 with `SHOPWARE_DIR=<shop root> phpstan analyse --memory-limit=2G` |
| Administration services (Node 24) | `composer test:js`, or `node --test tests/js/*.test.mjs` |
| Preset files | `for f in src/Resources/config/presets/*.json; do python3 -m json.tool "$f" > /dev/null; done` |
| Administration override check | `php tests/ci/check-admin-overrides.php <shop root>/vendor/shopware/administration/Resources/app/administration/src` |
| Integration tests | plugin active; from `custom/plugins/MnSalesChannelScope`: `APP_ENV=test ../../../vendor/bin/phpunit --testsuite integration` (add `--filter <Test>` for one class) |
| Leak check (reads and writes) | plugin active, in a fresh shop: `php tests/ci/seed.php <shop root> > <env file>`; in the shop root `for p in orders products categories marketing cms settings; do bin/console mn:channel-scope:preset $p scope-ci; done`; `set -a; . <env file>; set +a`; `SCOPE_SHOP_URL=<shop url> php tests/acceptance/leak-check.php` |
| Build matches its sources | `php tests/ci/check-builds.php` |

Notes:
- **The integration tests create their own data** (two sales channels of type API with their own entry categories, and the categories, layouts, landing pages, promotions, roles and users each test needs) and delete it afterwards. They don't need the seed and don't depend on the shop's catalogue.
- **The seed runs once per shop.** It refuses a second run with a message, because the leak check needs a known starting point; use a fresh shop for the next run. It prints `SCOPE_USER`, `SCOPE_PASSWORD`, `SCOPE_ADMIN_USER`, `SCOPE_ADMIN_PASSWORD`, `SCOPE_FOREIGN_CHANNEL`, `SCOPE_FOREIGN_ORDER`, `SCOPE_FOREIGN_CUSTOMER`, `SCOPE_FOREIGN_PRODUCT` and `SCOPE_TARGETS` (the path of the target manifest). Never print or commit the env file: it holds two passwords.
- **The leak check exits with 1** on a leak, on a search the read filter broke, on an attempt it can't classify and on a record type without a target; **with 2** when its setup is wrong (a variable missing, the user not limited). Details in [docs/testing.md](docs/testing.md#leak-check).
- **One test skips without SwagCommercial** (review summaries in `WriteGuardSubscriberTest`). A change to a rule for Commercial entities needs it run in a shop with SwagCommercial; say in the pull request whether you could.

CI runs PHPStan and the unit tests, the administration services, the preset files, the build check, and in an installed shop the override check, the integration tests and the leak check, on Shopware 6.7.14.0 and the newest released 6.7, resolved on every run; trunk as an early warning. A pull request is merged only when CI is green.

## Rules for the test shop

- **One integration or leak-check run at a time per database.** Both create roles, users and records; two runs at once break each other.
- **Tests own their data:** each integration test creates what it needs through the helpers of `tests/Integration/IntegrationTestCase.php` (which track and delete it), and never depends on the shop's own catalogue, the seed or another test. No raw SQL rows "for a quick check".
- **Reset the scope between users:** the plugin keeps a limited user's channels, category trees and layout usage per request. In integration tests call `resetScope()` after setup writes and between users, as Shopware does between two requests.
- **After service changes, delete the compiled container:** `cache:clear` doesn't always rebuild the test kernel's container. After adding, removing or rewiring services delete `<shop root>/var/cache/*/Shopware_Core_Kernel*Container.php*`; otherwise tests silently run old code.
- **Build the administration only with `SHOPWARE_ADMIN_BUILD_ONLY_EXTENSIONS=1`.** A full administration build needs a lot of memory and, when it fails halfway, leaves the shop's administration broken.

## Builds

The administration build (`src/Resources/public/administration`) is committed, so a Composer install works without Node. After changing a file in `src/Resources/app/administration/src`:

1. In the shop root, with the plugin active: `SHOPWARE_ADMIN_BUILD_ONLY_EXTENSIONS=1 bin/build-administration.sh` (Shopware's script, not the plugin's).
2. Commit your source changes (the next step refuses untracked files in the source directory), then record the source hash: `php tests/ci/check-builds.php --write`.
3. Commit the build and `src/Resources/app/build-sources.sha256` together with the change.

CI fails when the sources changed without a recorded rebuild, or when a build output is missing.

## Conventions

- `declare(strict_types=1);` in every PHP file; constructor injection with `private readonly`; services in `src/Resources/config/services.php` (PHP config, not XML).
- **Public API vs internal:** public classes carry the docblock `Public API: stable within a major version`, everything else `@internal`. Everything listed in [docs/compatibility.md](docs/compatibility.md) (classes and interfaces, service tags, the administration service `mnChannelScope`, the Admin API routes and their fields, `acl_role.mnSalesChannels`, the preset file format and preset names, the console command, the error codes) only changes incompatibly in a major version. A change to the public API updates `docs/compatibility.md` and the table in [docs/extending.md](docs/extending.md#public-api).
- **A new scoped entity needs a read rule and a write rule** (`ScopeRules` or a tagged `ReadRule`, `WriteGuardSubscriber` or a tagged `WriteRule`). The two lists are kept in sync by hand, so add both, with unit tests for the cases in [docs/testing.md](docs/testing.md#writing-tests), and a target in the leak check's write section (or a `NOT_WRITTEN` entry with the reason). Update the entity table in [docs/architecture.md](docs/architecture.md).
- **Guards for endpoints around the data layer** match Shopware's route names and events as strings; a renamed route makes a guard silently do nothing. Add a new one to [docs/architecture.md](docs/architecture.md#paths-around-the-data-layer) and the known risks in [docs/compatibility.md](docs/compatibility.md#known-risks).
- **Administration overrides:** add the component and the methods, computed properties and Twig blocks the override builds on to `tests/ci/admin-overrides.json`. The administration only helps the user; every rule must hold on the server.
- **Errors:** `ChannelScopeException` with `MN_CHANNEL_SCOPE__WRITE_DENIED`, `MN_CHANNEL_SCOPE__SETTINGS_DENIED` and `MN_CHANNEL_SCOPE__ROUTE_DENIED`: HTTP 403 for refused requests, HTTP 400 (Shopware's write error) for refused entity writes.
- **Presets:** after changing a preset's roles, recompute its `expandedPrivileges` with `node bin/expand-preset.js <preset file> <shop root>` ([docs/presets.md](docs/presets.md#keeping-presets-up-to-date)).
- **Texts in English and German:** administration snippets in `src/Resources/app/administration/src/snippet`; keep both in sync.
- **Data:** a new table, stored value, configuration, log entry, cookie or other stored item goes into [docs/data-and-privacy.md](docs/data-and-privacy.md) with purpose, retention and consent, and into the uninstall.
- **Changelog:** every change that matters to users gets a line in `CHANGELOG.md` under the next version, with new public API named explicitly, security fixes described by their effect, and upgrade notes where an update needs more than `plugin:update` and `cache:clear`.
- **Generic examples:** README, docs and tests describe a generic shop (sales channels such as *Austria* or *B2B*), never a particular project.
- **Tests** mirror `src/` under `tests/Unit/<Area>`, with the static doubles in `tests/Static*.php` and ids from `tests/Ids.php`; integration tests extend `tests/Integration/IntegrationTestCase.php`. One test per requirement and real risk, on the most suitable layer; no tests of Shopware core behaviour the plugin only passes through. Every guard test also checks that unrestricted users are not affected. Every test must be able to fail: break the input once and see it fail before you rely on it.

## Engineering rules

- Use Shopware's extension points only; never patch the core.
- Build for extension: other plugins limit their own entities, presets and settings pages through the public API, without a fork.
- Stay upgrade-safe: follow the Shopware release cycle and the supported range in [docs/compatibility.md](docs/compatibility.md).
- Add tests that fail without your change.
- Write documentation for humans and for AI coding agents: exact class names, file paths and commands.

## Submitting a change

- **Bug fix:** reproduce it and open an issue (a security problem: [SECURITY.md](SECURITY.md) instead); fix it with a test that fails without the fix; open a pull request titled `fix: <what>` that references the issue.
- **Large change** (a new extension point, a changed public API, a change to who counts as limited or to what limited users may read or write, a new kind of guard): open an **RFC first**, as an issue titled `RFC: <topic>`, before writing the code. Describe the problem, your proposed solution and the alternatives, and give the maintainer a clear decision to make; state a deadline for comments. When it has passed, the maintainer decides and writes the decision and its reasons into the issue. Accepted RFCs are then implemented in pull requests that link the issue. This keeps big discussions out of pull request comments.
- **Everything else:** open a pull request directly; for anything beyond a small fix, an issue first helps to agree on the approach.

Steps:
1. Fork the repository and create a branch.
2. Make the change with tests, update the docs and the changelog as above.
3. Run the unit tests, PHPStan, the JS tests, the build check, and the integration tests and leak check your change touches.
4. Open a pull request with a [conventional commit](https://www.conventionalcommits.org) title (`feat:`, `fix:`, `docs:`, `test:`, `refactor:`, `chore:`; `!` after the type for a breaking change) that says what changed and why, and how you tested it. CI must be green.
5. **Release notes:** a change that matters to users or extension developers gets its `CHANGELOG.md` line under the next version (see *Changelog* above); breaking changes and deprecations also get an upgrade note there. New public API needs its documentation in `docs/compatibility.md` and `docs/extending.md`.
6. **Licence:** state in the pull request that you contribute your code under the project's [MIT license](LICENSE). By contributing you agree that your contribution is licensed under it.

Write access to the repository is granted after your first merged pull request.
