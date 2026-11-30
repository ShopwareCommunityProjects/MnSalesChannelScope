<?php declare(strict_types=1);

namespace Mn\SalesChannelScope\Tests\Unit\Rule;

use Mn\SalesChannelScope\Rule\ChannelColumnLookup;
use Mn\SalesChannelScope\Rule\ParentChannelRule;
use Mn\SalesChannelScope\Rule\ReadRule;
use Mn\SalesChannelScope\Rule\SalesChannelColumnRule;
use Mn\SalesChannelScope\Rule\WriteRule;
use Mn\SalesChannelScope\Rule\WriteScope;
use Mn\SalesChannelScope\Tags;
use Mn\SalesChannelScope\Tests\Ids;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsAnyFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Command\DeleteCommand;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Command\InsertCommand;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Command\UpdateCommand;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Command\WriteCommand;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\PhpFileLoader;

/**
 * The rules that exist only as configuration in services.php
 * (SalesChannelColumnRule and ParentChannelRule services), loaded from
 * there and checked together, as the read filter and WriteRuleSubscriber
 * apply them.
 */
#[CoversClass(SalesChannelColumnRule::class)]
#[CoversClass(ParentChannelRule::class)]
class ConfiguredRulesTest extends TestCase
{
    private const ORDER_DE = '0190dddddddddddddddddddddddddd01';
    private const ORDER_EN = '0190dddddddddddddddddddddddddd02';
    private const CUSTOMER_DE = '0190ffffffffffffffffffffffffff01';
    private const CUSTOMER_EN = '0190ffffffffffffffffffffffffff02';
    private const RECIPIENT_DE = '0190eeeeeeeeeeeeeeeeeeeeeeeeee01';
    private const RECIPIENT_EN = '0190eeeeeeeeeeeeeeeeeeeeeeeeee02';
    private const TRACKING_DE = '0190cccccccccccccccccccccccccc01';
    private const TRACKING_EN = '0190cccccccccccccccccccccccccc02';
    private const TRACKING_DE_FOREIGN_ORDER = '0190cccccccccccccccccccccccccc03';

    /** @var array<string, array<string, array<string, string>>> table => hex id => column => hex value */
    private const RECORDS = [
        'order' => [self::ORDER_DE => ['sales_channel_id' => Ids::DE], self::ORDER_EN => ['sales_channel_id' => Ids::EN]],
        'customer' => [self::CUSTOMER_DE => ['sales_channel_id' => Ids::DE], self::CUSTOMER_EN => ['sales_channel_id' => Ids::EN]],
        'newsletter_recipient' => [self::RECIPIENT_DE => ['sales_channel_id' => Ids::DE], self::RECIPIENT_EN => ['sales_channel_id' => Ids::EN]],
        'sales_channel_tracking_order' => [
            self::TRACKING_DE => ['sales_channel_id' => Ids::DE, 'order_id' => self::ORDER_DE],
            self::TRACKING_EN => ['sales_channel_id' => Ids::EN, 'order_id' => self::ORDER_EN],
            self::TRACKING_DE_FOREIGN_ORDER => ['sales_channel_id' => Ids::DE, 'order_id' => self::ORDER_EN],
        ],
        'sales_channel_tracking_customer' => [
            self::TRACKING_DE => ['sales_channel_id' => Ids::DE, 'customer_id' => self::CUSTOMER_DE],
            self::TRACKING_EN => ['sales_channel_id' => Ids::EN, 'customer_id' => self::CUSTOMER_EN],
            self::TRACKING_DE_FOREIGN_ORDER => ['sales_channel_id' => Ids::DE, 'customer_id' => self::CUSTOMER_EN],
        ],
    ];

    /** @var array<string, object> */
    private array $rules = [];

    protected function setUp(): void
    {
        $container = new ContainerBuilder();
        (new PhpFileLoader($container, new FileLocator(\dirname(__DIR__, 3) . '/src/Resources/config')))->load('services.php');
        $container->removeAlias(ChannelColumnLookup::class);
        $container->set(ChannelColumnLookup::class, new class(self::RECORDS) implements ChannelColumnLookup {
            /**
             * @param array<string, array<string, array<string, string>>> $records
             */
            public function __construct(private readonly array $records)
            {
            }

            public function channelOf(string $table, string $column, array $primaryKey): ?string
            {
                if (isset($primaryKey[$column])) {
                    return Uuid::fromBytesToHex($primaryKey[$column]); // mapping rows: the column is part of the key
                }

                return $this->records[$table][Uuid::fromBytesToHex($primaryKey['id'])][$column] ?? null;
            }
        });

        foreach ([...array_keys($container->findTaggedServiceIds(Tags::READ_RULE)), ...array_keys($container->findTaggedServiceIds(Tags::WRITE_RULE))] as $id) {
            $class = $container->getDefinition($id)->getClass() ?? $id;
            if (\in_array($class, [SalesChannelColumnRule::class, ParentChannelRule::class], true)) {
                $this->rules[$id] = $container->get($id);
            }
        }
    }

    public function testOrderTrackingNeedsTheUsersChannelAndOrder(): void
    {
        static::assertEquals(
            [new EqualsAnyFilter('salesChannelId', [Ids::DE]), new EqualsAnyFilter('order.salesChannelId', [Ids::DE])],
            $this->readFilters('sales_channel_tracking_order'),
            'the tracking record joins its order',
        );

        $entity = 'sales_channel_tracking_order';
        static::assertSame(0, $this->refusals(UpdateCommand::class, $entity, self::TRACKING_DE));
        static::assertGreaterThan(0, $this->refusals(UpdateCommand::class, $entity, self::TRACKING_EN));
        static::assertGreaterThan(0, $this->refusals(DeleteCommand::class, $entity, self::TRACKING_DE_FOREIGN_ORDER), 'another channel\'s order');
        static::assertGreaterThan(0, $this->refusals(UpdateCommand::class, $entity, self::TRACKING_EN, ['sales_channel_id' => Ids::DE]), 'moved to the user\'s channel');
        static::assertSame(0, $this->refusals(InsertCommand::class, $entity, Uuid::randomHex(), ['sales_channel_id' => Ids::DE, 'order_id' => self::ORDER_DE]));
        static::assertGreaterThan(0, $this->refusals(InsertCommand::class, $entity, Uuid::randomHex(), ['sales_channel_id' => Ids::EN, 'order_id' => self::ORDER_DE]));
        static::assertGreaterThan(0, $this->refusals(InsertCommand::class, $entity, Uuid::randomHex(), ['sales_channel_id' => Ids::DE, 'order_id' => self::ORDER_EN]));
    }

    public function testCustomerTrackingNeedsTheUsersChannelAndCustomer(): void
    {
        static::assertEquals(
            [new EqualsAnyFilter('salesChannelId', [Ids::DE]), new EqualsAnyFilter('customer.salesChannelId', [Ids::DE])],
            $this->readFilters('sales_channel_tracking_customer'),
        );

        $entity = 'sales_channel_tracking_customer';
        static::assertSame(0, $this->refusals(UpdateCommand::class, $entity, self::TRACKING_DE));
        static::assertGreaterThan(0, $this->refusals(UpdateCommand::class, $entity, self::TRACKING_EN));
        static::assertGreaterThan(0, $this->refusals(DeleteCommand::class, $entity, self::TRACKING_DE_FOREIGN_ORDER));
        static::assertSame(0, $this->refusals(InsertCommand::class, $entity, Uuid::randomHex(), ['sales_channel_id' => Ids::DE, 'customer_id' => self::CUSTOMER_DE]));
        static::assertGreaterThan(0, $this->refusals(InsertCommand::class, $entity, Uuid::randomHex(), ['sales_channel_id' => Ids::EN, 'customer_id' => self::CUSTOMER_DE]));
        static::assertGreaterThan(0, $this->refusals(InsertCommand::class, $entity, Uuid::randomHex(), ['sales_channel_id' => Ids::DE, 'customer_id' => self::CUSTOMER_EN]));
    }

    public function testNewsletterRecipientTagsFollowTheirRecipient(): void
    {
        static::assertEquals([new EqualsAnyFilter('newsletterRecipient.salesChannelId', [Ids::DE])], $this->readFilters('newsletter_recipient_tag'));

        $tag = Uuid::randomHex();
        $key = static fn (string $recipient) => ['newsletter_recipient_id' => $recipient, 'tag_id' => $tag];
        static::assertSame(0, $this->refusals(InsertCommand::class, 'newsletter_recipient_tag', null, $key(self::RECIPIENT_DE), $key(self::RECIPIENT_DE)));
        static::assertGreaterThan(0, $this->refusals(InsertCommand::class, 'newsletter_recipient_tag', null, $key(self::RECIPIENT_EN), $key(self::RECIPIENT_EN)));
        static::assertGreaterThan(0, $this->refusals(DeleteCommand::class, 'newsletter_recipient_tag', null, [], $key(self::RECIPIENT_EN)));
        static::assertSame(0, $this->refusals(DeleteCommand::class, 'newsletter_recipient_tag', null, [], $key(self::RECIPIENT_DE)));
    }

    /**
     * @return list<mixed>
     */
    private function readFilters(string $entity): array
    {
        $filters = [];
        foreach ($this->rules as $rule) {
            if ($rule instanceof ReadRule && ($filter = $rule->readFilter($entity, [Ids::DE])) !== null) {
                $filters[] = $filter;
            }
        }

        return $filters;
    }

    /**
     * Number of configured rules that refuse the command.
     *
     * @param class-string<WriteCommand> $class
     * @param array<string, string> $payload column => hex id
     * @param array<string, string>|null $primaryKey column => hex id (default: the id)
     */
    private function refusals(string $class, string $entity, ?string $id, array $payload = [], ?array $primaryKey = null): int
    {
        $bytes = static fn (array $ids) => array_map(static fn (string $value) => Uuid::fromHexToBytes($value), $ids);
        $command = $this->createMock($class);
        $command->method('getEntityName')->willReturn($entity);
        $command->method('getPrimaryKey')->willReturn($bytes($primaryKey ?? ['id' => (string) $id]));
        $command->method('getPayload')->willReturn($bytes($payload));
        $scope = new WriteScope([Ids::DE], [$command], Ids::context());

        $refusals = 0;
        foreach ($this->rules as $rule) {
            if ($rule instanceof WriteRule && $rule->deny($command, $scope) !== null) {
                ++$refusals;
            }
        }

        return $refusals;
    }
}
