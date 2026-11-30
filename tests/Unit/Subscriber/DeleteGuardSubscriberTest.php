<?php declare(strict_types=1);

namespace Mn\SalesChannelScope\Tests\Unit\Subscriber;

use Mn\SalesChannelScope\Exception\ChannelScopeException;
use Mn\SalesChannelScope\Rule\WriteRule;
use Mn\SalesChannelScope\Rule\WriteScope;
use Mn\SalesChannelScope\Subscriber\DeleteGuardSubscriber;
use Mn\SalesChannelScope\Subscriber\WriteGuardSubscriber;
use Mn\SalesChannelScope\Subscriber\WriteRuleSubscriber;
use Mn\SalesChannelScope\Tests\Ids;
use Mn\SalesChannelScope\Tests\StaticScopeLookup;
use Mn\SalesChannelScope\Write\CheckedDeletes;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\Event\EntityDeleteEvent;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Command\DeleteCommand;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Command\WriteCommand;
use Shopware\Core\Framework\DataAbstractionLayer\Write\WriteContext;
use Shopware\Core\Framework\DataAbstractionLayer\Write\WriteException;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\EventDispatcher\EventDispatcher;

#[CoversClass(DeleteGuardSubscriber::class)]
#[CoversClass(CheckedDeletes::class)]
class DeleteGuardSubscriberTest extends TestCase
{
    private const CUSTOMER_DE = '0190ffffffffffffffffffffffffff01';
    private const CUSTOMER_EN = '0190ffffffffffffffffffffffffff02';

    private int $shopware = 0;

    private CheckedDeletes $checked;

    private EventDispatcher $dispatcher;

    protected function setUp(): void
    {
        // Shopware's customer delete listener reads the customers through the user's filtered context
        $this->checked = new CheckedDeletes();
        $lookup = new StaticScopeLookup(customers: [
            self::CUSTOMER_DE => ['salesChannelId' => Ids::DE, 'boundSalesChannelId' => null],
            self::CUSTOMER_EN => ['salesChannelId' => Ids::EN, 'boundSalesChannelId' => null],
        ]);
        $rule = new class implements WriteRule {
            public function deny(WriteCommand $command, WriteScope $scope): ?string
            {
                return $command->getEntityName() === 'acme_record' ? 'refused by a tagged rule' : null;
            }
        };
        $this->dispatcher = new EventDispatcher();
        $this->dispatcher->addSubscriber(new DeleteGuardSubscriber(Ids::scope(), $this->checked, [
            new WriteGuardSubscriber(Ids::scope(), $lookup, null, null, $this->checked),
            new WriteRuleSubscriber(Ids::scope(), [$rule], $this->checked),
        ]));
        $this->dispatcher->addListener(EntityDeleteEvent::class, function (): void {
            ++$this->shopware;
        });
    }

    public function testDeletesRefusedByAnyGuardStopBeforeShopwaresDeleteListeners(): void
    {
        foreach (['customer' => self::CUSTOMER_EN, 'acme_record' => Uuid::randomHex()] as $entity => $id) {
            try {
                $this->dispatcher->dispatch($this->event($entity, $id));
                static::fail($entity . ': the delete was not refused');
            } catch (WriteException $exception) {
                static::assertCount(1, $exception->getExceptions(), $entity);
                static::assertInstanceOf(ChannelScopeException::class, $exception->getExceptions()[0]);
            }
        }
        static::assertSame(0, $this->shopware);
    }

    public function testAllowedDeletesReachShopwareAndAreMarkedAsChecked(): void
    {
        $event = $this->event('customer', self::CUSTOMER_DE);
        $this->dispatcher->dispatch($event);

        static::assertSame(1, $this->shopware);
        static::assertTrue($this->checked->areAllowed($event->getWriteContext()));
        static::assertFalse($this->checked->areAllowed(WriteContext::createFromContext(Ids::context())), 'only this write');
    }

    public function testUnrestrictedUsersAreNotChecked(): void
    {
        $event = $this->event('customer', self::CUSTOMER_EN, Ids::context(Ids::FREE_USER));
        $this->dispatcher->dispatch($event);

        static::assertSame(1, $this->shopware);
        static::assertFalse($this->checked->areAllowed($event->getWriteContext()));
    }

    private function event(string $entity, string $id, ?Context $context = null): EntityDeleteEvent
    {
        $command = $this->createMock(DeleteCommand::class);
        $command->method('getEntityName')->willReturn($entity);
        $command->method('getPrimaryKey')->willReturn(['id' => Uuid::fromHexToBytes($id)]);
        $command->method('getPayload')->willReturn([]);

        return EntityDeleteEvent::create(WriteContext::createFromContext($context ?? Ids::context()), [$command]);
    }
}
