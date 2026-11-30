<?php declare(strict_types=1);

namespace Mn\SalesChannelScope\Tests\Integration\Ownership;

use Mn\SalesChannelScope\Cms\DbalCmsUsageSource;
use Mn\SalesChannelScope\Subscriber\CmsGuardSubscriber;
use Mn\SalesChannelScope\Subscriber\WriteGuardSubscriber;
use Mn\SalesChannelScope\Tests\Integration\IntegrationTestCase;
use Mn\SalesChannelScope\Write\DbalScopeLookup;
use PHPUnit\Framework\Attributes\CoversClass;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Shopping Experiences:
 *
 * - a layout belongs to the channels that use it (DbalCmsUsageSource: through
 *   categories of their trees, landing pages of the channel, ...);
 * - a landing page belongs to the channels it is assigned to
 *   (landing_page_sales_channel, read by DbalScopeLookup);
 * - a layout a limited user creates belongs to that user's channels
 *   (owner table mn_cms_page_sales_channel) until something uses it.
 */
#[CoversClass(DbalCmsUsageSource::class)]
#[CoversClass(CmsGuardSubscriber::class)]
#[CoversClass(DbalScopeLookup::class)]
#[CoversClass(WriteGuardSubscriber::class)]
class CmsOwnershipTest extends IntegrationTestCase
{
    private const ENTITIES = ['cms_page', 'cms_page_translation', 'cms_section', 'cms_block', 'cms_slot', 'cms_slot_translation', 'landing_page', 'landing_page_translation', 'landing_page_sales_channel'];

    private static string $channelA;
    private static string $channelB;
    private static string $ownLayout;
    private static string $foreignLayout;
    private static string $ownLandingPage;
    private static string $foreignLandingPage;
    private static string $ownLandingPageLayout;
    private static string $foreignLandingPageLayout;

    protected static function createFixtures(): void
    {
        $rootA = static::createCategory('Scope IT root A');
        $rootB = static::createCategory('Scope IT root B');
        self::$channelA = static::createSalesChannel('Scope IT A', $rootA);
        self::$channelB = static::createSalesChannel('Scope IT B', $rootB);

        self::$ownLayout = self::layout('Scope IT own layout');
        self::$foreignLayout = self::layout('Scope IT foreign layout');
        static::createCategory('Scope IT own', $rootA, ['cmsPageId' => self::$ownLayout]);
        static::createCategory('Scope IT foreign', $rootB, ['cmsPageId' => self::$foreignLayout]);

        self::$ownLandingPageLayout = self::layout('Scope IT own landing page layout', 'landingpage');
        self::$foreignLandingPageLayout = self::layout('Scope IT foreign landing page layout', 'landingpage');
        self::$ownLandingPage = self::landingPage('scope-it-own', self::$channelA, self::$ownLandingPageLayout);
        self::$foreignLandingPage = self::landingPage('scope-it-foreign', self::$channelB, self::$foreignLandingPageLayout);
    }

    public function testLayoutUsedByAnOwnCategoryIsFoundAndSaves(): void
    {
        $context = static::limitedContext([self::$channelA], self::ENTITIES);

        static::assertTrue(static::find('cms_page', self::$ownLayout, $context));
        static::assertUpdateSaves('cms_page', self::$ownLayout, 'name', 'Scope IT own layout renamed', $context);
    }

    public function testLayoutUsedOnlyInTheOtherChannelIsHiddenAndRefused(): void
    {
        $context = static::limitedContext([self::$channelA], self::ENTITIES);

        static::assertFalse(static::find('cms_page', self::$foreignLayout, $context));
        static::assertUpdateRefused('cms_page', self::$foreignLayout, 'name', $context);
    }

    public function testLayoutOfALandingPageFollowsTheLandingPagesChannel(): void
    {
        $context = static::limitedContext([self::$channelA], self::ENTITIES);

        static::assertTrue(static::find('cms_page', self::$ownLandingPageLayout, $context));
        static::assertUpdateSaves('cms_page', self::$ownLandingPageLayout, 'name', 'Scope IT own landing page layout renamed', $context);
        static::assertFalse(static::find('cms_page', self::$foreignLandingPageLayout, $context));
        static::assertUpdateRefused('cms_page', self::$foreignLandingPageLayout, 'name', $context);
    }

    public function testOwnLandingPageIsFoundAndSaves(): void
    {
        $context = static::limitedContext([self::$channelA], self::ENTITIES);

        static::assertTrue(static::find('landing_page', self::$ownLandingPage, $context));
        static::assertUpdateSaves('landing_page', self::$ownLandingPage, 'name', 'Scope IT own landing page renamed', $context);
    }

    public function testLandingPageOfTheOtherChannelIsHiddenAndRefused(): void
    {
        $context = static::limitedContext([self::$channelA], self::ENTITIES);

        static::assertFalse(static::find('landing_page', self::$foreignLandingPage, $context));
        static::assertUpdateRefused('landing_page', self::$foreignLandingPage, 'name', $context);
    }

    public function testNewLayoutBelongsToItsCreatorsChannels(): void
    {
        $userA = static::limitedContext([self::$channelA], self::ENTITIES);
        $id = Uuid::randomHex();
        static::track('cms_page', $id);

        static::assertSame([], static::errors(static fn () => static::repository('cms_page')->create([
            ['id' => $id, 'name' => 'Scope IT new layout', 'type' => 'page'],
        ], $userA)));

        static::assertSame([self::$channelA], static::connection()->fetchFirstColumn(
            'SELECT LOWER(HEX(sales_channel_id)) FROM mn_cms_page_sales_channel WHERE cms_page_id = :id AND cms_page_version_id = :version',
            ['id' => Uuid::fromHexToBytes($id), 'version' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)],
        ));
        static::assertTrue(static::find('cms_page', $id, $userA));
        static::assertUpdateSaves('cms_page', $id, 'name', 'Scope IT new layout renamed', $userA);

        $userB = static::limitedContext([self::$channelB], self::ENTITIES);
        static::assertFalse(static::find('cms_page', $id, $userB));
        static::assertUpdateRefused('cms_page', $id, 'name', $userB);
    }

    private static function layout(string $name, string $type = 'product_list'): string
    {
        return static::create('cms_page', ['name' => $name, 'type' => $type]);
    }

    private static function landingPage(string $url, string $salesChannelId, string $layoutId): string
    {
        return static::create('landing_page', [
            'name' => 'Scope IT landing page ' . $url,
            'url' => $url . '-' . Uuid::randomHex(),
            'cmsPageId' => $layoutId,
            'salesChannels' => [['id' => $salesChannelId]],
        ]);
    }
}
