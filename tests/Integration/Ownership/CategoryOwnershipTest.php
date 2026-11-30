<?php declare(strict_types=1);

namespace Mn\SalesChannelScope\Tests\Integration\Ownership;

use Mn\SalesChannelScope\Category\DbalCategoryTreeSource;
use Mn\SalesChannelScope\Subscriber\WriteGuardSubscriber;
use Mn\SalesChannelScope\Tests\Integration\IntegrationTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * A category belongs to the sales channels whose entry category (navigation,
 * footer, service) is the category itself or one of its ancestors
 * (DbalCategoryTreeSource: entry points from sales_channel, paths from category).
 *
 * Tree: root A (navigation of A) > own; root B (navigation of B) > foreign;
 * root shared (footer of A and B) > shared.
 */
#[CoversClass(DbalCategoryTreeSource::class)]
#[CoversClass(WriteGuardSubscriber::class)]
class CategoryOwnershipTest extends IntegrationTestCase
{
    private const ENTITIES = ['category', 'category_translation'];

    private static string $channelA;
    private static string $channelB;
    private static string $own;
    private static string $foreign;
    private static string $shared;

    protected static function createFixtures(): void
    {
        $rootA = static::createCategory('Scope IT root A');
        $rootB = static::createCategory('Scope IT root B');
        $rootShared = static::createCategory('Scope IT shared root');
        self::$own = static::createCategory('Scope IT own', $rootA);
        self::$foreign = static::createCategory('Scope IT foreign', $rootB);
        self::$shared = static::createCategory('Scope IT shared', $rootShared);
        self::$channelA = static::createSalesChannel('Scope IT A', $rootA, $rootShared);
        self::$channelB = static::createSalesChannel('Scope IT B', $rootB, $rootShared);
    }

    public function testCategoryBelowTheOwnEntryIsFoundAndSaves(): void
    {
        $context = static::limitedContext([self::$channelA], self::ENTITIES);

        static::assertTrue(static::find('category', self::$own, $context));
        static::assertUpdateSaves('category', self::$own, 'name', 'Scope IT own renamed', $context);
    }

    public function testCategoryBelowTheOtherChannelsEntryIsHiddenAndRefused(): void
    {
        $context = static::limitedContext([self::$channelA], self::ENTITIES);

        static::assertFalse(static::find('category', self::$foreign, $context));
        static::assertUpdateRefused('category', self::$foreign, 'name', $context);
    }

    public function testCategoryBelowAnEntryOfBothChannelsIsFoundButReadOnly(): void
    {
        $context = static::limitedContext([self::$channelA], self::ENTITIES);

        static::assertTrue(static::find('category', self::$shared, $context));
        static::assertUpdateRefused('category', self::$shared, 'name', $context);
    }

    public function testTheOtherChannelsUserSeesTheMirrorImage(): void
    {
        $context = static::limitedContext([self::$channelB], self::ENTITIES);

        static::assertTrue(static::find('category', self::$foreign, $context));
        static::assertFalse(static::find('category', self::$own, $context));
        static::assertUpdateSaves('category', self::$foreign, 'name', 'Scope IT foreign renamed', $context);
        static::assertUpdateRefused('category', self::$own, 'name', $context);
    }
}
