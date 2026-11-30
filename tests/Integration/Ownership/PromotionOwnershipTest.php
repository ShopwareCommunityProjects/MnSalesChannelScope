<?php declare(strict_types=1);

namespace Mn\SalesChannelScope\Tests\Integration\Ownership;

use Mn\SalesChannelScope\Promotion\DbalPromotionSource;
use Mn\SalesChannelScope\Subscriber\PromotionGuardSubscriber;
use Mn\SalesChannelScope\Tests\Integration\IntegrationTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * A promotion belongs to the sales channels it is assigned to
 * (promotion_sales_channel, read by DbalPromotionSource); it can only change
 * when it is assigned to the user's channels only.
 */
#[CoversClass(DbalPromotionSource::class)]
#[CoversClass(PromotionGuardSubscriber::class)]
class PromotionOwnershipTest extends IntegrationTestCase
{
    private const ENTITIES = ['promotion', 'promotion_translation', 'promotion_sales_channel'];

    private static string $channelA;
    private static string $own;
    private static string $foreign;
    private static string $shared;

    protected static function createFixtures(): void
    {
        self::$channelA = static::createSalesChannel('Scope IT A', static::createCategory('Scope IT root A'));
        $channelB = static::createSalesChannel('Scope IT B', static::createCategory('Scope IT root B'));
        self::$own = self::promotion('Scope IT own promotion', [self::$channelA]);
        self::$foreign = self::promotion('Scope IT foreign promotion', [$channelB]);
        self::$shared = self::promotion('Scope IT shared promotion', [self::$channelA, $channelB]);
    }

    public function testPromotionOfTheOwnChannelIsFoundAndSaves(): void
    {
        $context = static::limitedContext([self::$channelA], self::ENTITIES);

        static::assertTrue(static::find('promotion', self::$own, $context));
        static::assertUpdateSaves('promotion', self::$own, 'name', 'Scope IT own promotion renamed', $context);
    }

    public function testPromotionOfTheOtherChannelIsHiddenAndRefused(): void
    {
        $context = static::limitedContext([self::$channelA], self::ENTITIES);

        static::assertFalse(static::find('promotion', self::$foreign, $context));
        static::assertUpdateRefused('promotion', self::$foreign, 'name', $context);
    }

    public function testPromotionOfBothChannelsIsFoundButReadOnly(): void
    {
        $context = static::limitedContext([self::$channelA], self::ENTITIES);

        static::assertTrue(static::find('promotion', self::$shared, $context));
        static::assertUpdateRefused('promotion', self::$shared, 'name', $context);
    }

    /**
     * @param list<string> $salesChannelIds
     */
    private static function promotion(string $name, array $salesChannelIds): string
    {
        return static::create('promotion', [
            'name' => $name,
            'active' => false,
            'priority' => 1,
            'exclusive' => false,
            'useCodes' => false,
            'useIndividualCodes' => false,
            'useSetGroups' => false,
            'preventCombination' => false,
            'salesChannels' => array_map(static fn (string $id): array => ['salesChannelId' => $id, 'priority' => 1], $salesChannelIds),
        ]);
    }
}
