<?php declare(strict_types=1);

namespace Mn\SalesChannelScope\Tests\Unit\Subscriber;

use Mn\SalesChannelScope\Exception\ChannelScopeException;
use Mn\SalesChannelScope\Subscriber\StateTransitionGuardSubscriber;
use Mn\SalesChannelScope\Tests\Ids;
use Mn\SalesChannelScope\Tests\StaticScopeLookup;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Framework\Context;
use Shopware\Core\PlatformRequest;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

#[CoversClass(StateTransitionGuardSubscriber::class)]
class StateTransitionGuardSubscriberTest extends TestCase
{
    private const ORDER_DE = '0190dddddddddddddddddddddddddd01';
    private const ORDER_EN = '0190dddddddddddddddddddddddddd02';
    private const TRANSACTION_DE = '0190dddddddddddddddddddddddddd11';
    private const TRANSACTION_EN = '0190dddddddddddddddddddddddddd12';
    private const DELIVERY_EN = '0190dddddddddddddddddddddddddd22';
    private const CAPTURE_EN = '0190dddddddddddddddddddddddddd32';
    private const REFUND_DE = '0190dddddddddddddddddddddddddd41';
    private const REFUND_EN = '0190dddddddddddddddddddddddddd42';
    private const CAPTURE_DE = '0190dddddddddddddddddddddddddd31';

    public function testTransitionsOfOwnOrdersPass(): void
    {
        static::assertNull($this->deny('api.action.order.state_machine.order.transition_state', ['orderId' => self::ORDER_DE]));
        static::assertNull($this->deny('api.action.order.state_machine.order_transaction.transition_state', ['orderTransactionId' => strtoupper(self::TRANSACTION_DE)]));
        static::assertNull($this->deny('api.state_machine.transition_state', ['entityName' => 'order', 'entityId' => self::ORDER_DE]));
        static::assertNull($this->deny('api.action.order.order_transaction_capture_refund', ['refundId' => self::REFUND_DE]));
    }

    public function testTransitionsOfOtherChannelsOrdersAreRefused(): void
    {
        // Shopware changes the state in the system scope and only then answers "not found"
        static::assertNotNull($this->deny('api.action.order.state_machine.order.transition_state', ['orderId' => self::ORDER_EN]));
        static::assertNotNull($this->deny('api.action.order.state_machine.order_transaction.transition_state', ['orderTransactionId' => self::TRANSACTION_EN]));
        static::assertNotNull($this->deny('api.action.order.state_machine.order_delivery.transition_state', ['orderDeliveryId' => self::DELIVERY_EN]));
        static::assertNotNull($this->deny('api.state_machine.transition_state', ['entityName' => 'order', 'entityId' => self::ORDER_EN]));
        static::assertNotNull($this->deny('api.state_machine.transition_state', ['entityName' => 'order_transaction_capture', 'entityId' => self::CAPTURE_EN]));
        static::assertNotNull($this->deny('api.action.order.order_transaction_capture_refund', ['refundId' => self::REFUND_EN]), 'processing a refund');
        static::assertNotNull($this->deny('api.action.order.state_machine.order.transition_state', ['orderId' => 'no-id']));
        static::assertNotNull($this->deny('api.state_machine.transition_state', ['entityName' => 'order_transaction_capture_refund', 'entityId' => '0190dddddddddddddddddddddddddd99']), 'an unknown refund');
    }

    public function testUnrestrictedUsersAndOtherEntitiesAndRoutesAreNotChecked(): void
    {
        static::assertNull($this->deny('api.action.order.state_machine.order.transition_state', ['orderId' => self::ORDER_EN], Ids::context(Ids::FREE_USER)));
        static::assertNull($this->deny('api.state_machine.transition_state', ['entityName' => 'acme_return', 'entityId' => self::ORDER_EN]), 'entities the plugin doesn\'t limit');
        static::assertNull($this->deny('api.order.update', ['orderId' => self::ORDER_EN]));
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function deny(string $route, array $attributes, ?Context $context = null): ?ChannelScopeException
    {
        $lookup = new StaticScopeLookup(
            orders: [self::ORDER_DE => Ids::DE, self::ORDER_EN => Ids::EN],
            children: [self::TRANSACTION_DE => self::ORDER_DE, self::TRANSACTION_EN => self::ORDER_EN, self::DELIVERY_EN => self::ORDER_EN],
            parents: [
                self::CAPTURE_DE => self::TRANSACTION_DE,
                self::CAPTURE_EN => self::TRANSACTION_EN,
                self::REFUND_DE => self::CAPTURE_DE,
                self::REFUND_EN => self::CAPTURE_EN,
            ],
        );
        $request = new Request();
        $request->attributes->add($attributes + ['_route' => $route, PlatformRequest::ATTRIBUTE_CONTEXT_OBJECT => $context ?? Ids::context()]);
        $event = new ControllerEvent($this->createMock(HttpKernelInterface::class), static fn () => null, $request, HttpKernelInterface::MAIN_REQUEST);

        try {
            (new StateTransitionGuardSubscriber(Ids::scope(), $lookup))->onController($event);
        } catch (ChannelScopeException $exception) {
            static::assertSame(ChannelScopeException::WRITE_DENIED, $exception->getErrorCode());

            return $exception;
        }

        return null;
    }
}
