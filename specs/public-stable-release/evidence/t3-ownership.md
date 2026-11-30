# T3 evidence: ownership decisions against a real shop (R6)

Date: 2026-11-30. Shop: throwaway `dockware/shopware:6.7.16.0` container (no published ports, removed after the task), PHP 8.2.35. Plugins: `MnSalesChannelScope` active; the image's two bundled plugins (sample plugin, demo data) deactivated, so only this plugin was active. PHPUnit 11.5.58 and PHPStan 2.1 installed into a scratch directory in the container (the image has no `vendor/bin/phpunit`). The plugin was copied in as a snapshot of the work tree (`COPYFILE_DISABLE=1 tar --no-xattrs`, without `.git` and `vendor`).

Command (from the plugin directory, as CI runs it; `/tmp/tools/vendor/bin/phpunit` instead of `../../../vendor/bin/phpunit` because the image has none):

```
APP_ENV=test phpunit --testsuite integration
```

## Files

- `tests/Integration/IntegrationTestCase.php`: boots the shop kernel (`APP_ENV` from the environment, default `prod`; `SHOPWARE_DIR` or the shop the plugin sits in); `createFixtures()` per class; helpers `createSalesChannel()` (type API, own entry categories), `createCategory()`, `create()`/`track()`, `limitedContext($salesChannelIds, $entities)` (role with privileges for the given entities and the channel mapping through `acl_role.mnSalesChannels`, user, `AdminApiSource` with `isAdmin = false` and those permissions), `resetScope()` (`services_resetter`), `find()`, `assertUpdateSaves()`, `assertUpdateRefused()` (error code `MN_CHANNEL_SCOPE__WRITE_DENIED` **and** the field re-read unchanged with the system context), `errors()`.
- `tests/Integration/Ownership/CategoryOwnershipTest.php` (4 tests), `CmsOwnershipTest.php` (6), `PromotionOwnershipTest.php` (3).

## Decisions covered (architecture.md table)

| Decision | Allowed case | Refused case | Test |
|---|---|---|---|
| category belongs to a channel's tree | category below own navigation entry: found, rename saves | below the other channel's entry: not found, rename refused | `CategoryOwnershipTest::testCategoryBelowTheOwnEntryIsFoundAndSaves`, `…OtherChannelsEntryIsHiddenAndRefused`, mirror test for user B |
| shared category (core promise "shared is read-only") | category below an entry (footer) of both channels: found | rename refused | `testCategoryBelowAnEntryOfBothChannelsIsFoundButReadOnly` |
| layout used in a channel | layout used by an own category: found, saves | layout used only by the other channel's category: not found, refused | `CmsOwnershipTest::testLayoutUsedByAnOwnCategoryIsFoundAndSaves`, `testLayoutUsedOnlyInTheOtherChannelIsHiddenAndRefused` |
| layout used through a landing page (extra) | layout of own landing page: found, saves | layout of the other channel's landing page: not found, refused | `testLayoutOfALandingPageFollowsTheLandingPagesChannel` |
| landing page in a channel | own landing page: found, saves | other channel's: not found, refused | `testOwnLandingPageIsFoundAndSaves`, `testLandingPageOfTheOtherChannelIsHiddenAndRefused` |
| new layout belongs to its creator's channels | user A creates a layout: owner row = exactly A's channel; found and saved by A | user B (other channel): not found, refused | `testNewLayoutBelongsToItsCreatorsChannels` |
| promotion assigned to a channel | own promotion: found, saves | other channel's: not found, refused | `PromotionOwnershipTest::testPromotionOfTheOwnChannelIsFoundAndSaves`, `…OtherChannelIsHiddenAndRefused` |
| shared promotion (extra) | assigned to both channels: found | rename refused | `testPromotionOfBothChannelsIsFoundButReadOnly` |

Not covered by an integration test (unit tests only): layouts used through products and through the default layout settings (`DbalCmsUsageSource` product and `system_config` queries); `DbalRoleChannelLoader` is exercised implicitly by every limited context.

## Runs

| Run | Result |
|---|---|
| `APP_ENV=test`, 1st | OK (13 tests, 72 assertions) |
| `APP_ENV=test`, 2nd | OK (13 tests, 72 assertions) |
| `APP_ENV=prod`, 1st | OK (13 tests, 72 assertions) |
| `APP_ENV=prod`, 2nd | OK (13 tests, 72 assertions) |
| `APP_ENV=test --order-by=random` (seed 1796052872) | OK (13 tests, 72 assertions) |
| unit suite (same shop) | OK, 132 tests, 1 skipped |
| PHPStan level 8, whole configuration (`src`, `tests`), shop's dependencies (6.7.16.0) | No errors |
| PHPStan level 8, `php:8.2-cli` + `composer update --prefer-lowest` (`shopware/core` v6.7.14.0, `--ignore-platform-req=ext-*`) | No errors; unit suite there: 132 tests, 1 skipped |

No test skipped in the integration suite.

## Cleanup

Row counts of **every** base table of the shop database (252 tables, exact `COUNT(*)`) taken before and after the five runs above: identical.

The first run showed three kinds of rows Shopware writes by itself because of the fixtures; the base class now removes them after each class:

- `log_entry`: one `system_activity` `user:create` entry per created user (removed by the created record's id in `context.entityId`);
- `messenger_messages`: a full `category.indexer` and `product.indexer` iteration message per new sales channel (core `CategoryTreeMovedSubscriber` reacts to entry category changes); `createSalesChannel()` records the ids of exactly these messages queued between the highest id before and after its write, and only those ids are removed (follow-up after review; before, every such message queued during the class was removed, whoever queued it);
- `invalidation_tags` (only with `APP_ENV=prod`, delayed cache invalidation): tags ending in a created record's id (`category-route-<channel>`, `cms-page-<id>`, …).

Rollback of a wrapping transaction was not used: tracked deletes keep the tests independent of the guards' own transactions and of indexers writing outside the DAL; the row counts show nothing remains.

## Break runs (scratch edits inside the container, file restored and compared with the work tree afterwards)

| # | Scratch edit | Result |
|---|---|---|
| B1 | `DbalCategoryTreeSource::paths()`: `version_id = :version` → `version_id <> :version` | 3 failures: own category update refused (`CategoryOwnershipTest` allowed case and mirror test), own category's layout not found (`CmsOwnershipTest` allowed case) |
| B2 | `DbalCmsUsageSource::pages()` category usage: `cms_page_id IS NOT NULL` → `IS NULL` | 1 failure: `testLayoutUsedByAnOwnCategoryIsFoundAndSaves` (not found) |
| B3 | `DbalCmsUsageSource::pages()` landing page usage: join condition `lps.landing_page_id = lp.id` removed | 1 failure: refused case of `testLayoutOfALandingPageFollowsTheLandingPagesChannel` (other channel's layout found) |
| B4 | `DbalPromotionSource::channels()`: `WHERE promotion_id = :id` → `… AND 1 = 0` | 1 failure: `testPromotionOfTheOwnChannelIsFoundAndSaves` (update refused) |
| B5 | `DbalPromotionSource::channels()` existence check: `id = :id` → `id <> :id` | no failure: an equivalent change while the shop has more than one promotion (the query still returns a row); recorded, not a gap |
| B6 | `DbalCmsUsageSource::pages()` owner table: `cms_page_version_id = :v` → `<> :v` | 1 failure: `testNewLayoutBelongsToItsCreatorsChannels` (A can't find its new layout) |
| B7 | `DbalScopeLookup::landingPageChannels()`: `landing_page_id = :id` → `<> :id` | 2 failures: `testOwnLandingPageIsFoundAndSaves` (update not saved), `testLandingPageOfTheOtherChannelIsHiddenAndRefused` (no `WRITE_DENIED`) |
| B8 | `DbalCategoryTreeSource::entryPoints()`: `FROM sales_channel` → `FROM sales_channel WHERE 1 = 0` | 4 failures: `CategoryOwnershipTest` own, shared and mirror tests (category not found), `CmsOwnershipTest::testLayoutUsedByAnOwnCategoryIsFoundAndSaves` (layout not found) |

B7 and B8 were run in the follow-up container (see below); the row counts were still identical after them (failed tests clean up too).

Observation on B1: the category read filter doesn't use `paths()` for categories below an entry (it filters by `path` containing the entry), so only the write side failed; the read side of the category decision is proven by the refused case and by B1 failing the CMS read.

## Gaps found

None. Every refused case is refused with `MN_CHANNEL_SCOPE__WRITE_DENIED` and the record stays unchanged; every hidden record is not found.

## Follow-up after review (2026-11-30)

Changes: targeted cleanup of the reindex messages (see Cleanup); `testLayoutOfALandingPageFollowsTheLandingPagesChannel` also asserts the own landing page's layout saves; break runs B7 and B8 added. Fresh throwaway `dockware/shopware:6.7.16.0` container, only this plugin active, removed afterwards:

| Run | Result |
|---|---|
| `APP_ENV=test`, 1st | OK (13 tests, 75 assertions) |
| `APP_ENV=test`, 2nd | OK (13 tests, 75 assertions) |
| Row counts of all 252 base tables before / after both runs and the break runs | identical (`messenger_messages` back to its starting count) |
| PHPStan level 8 on `tests/Integration` | No errors |
