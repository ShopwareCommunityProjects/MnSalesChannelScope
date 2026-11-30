<?php declare(strict_types=1);

namespace Mn\SalesChannelScope\Subscriber;

use Mn\SalesChannelScope\Exception\ChannelScopeException;
use Mn\SalesChannelScope\Scope\ChannelScope;
use Mn\SalesChannelScope\Write\ScopeLookup;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Routing\KernelListenerPriorities;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\PlatformRequest;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * State transitions of orders, deliveries, transactions, captures and
 * refunds (/api/_action/order/{id}/state/{transition}, the delivery and
 * transaction variants, the generic /api/_action/state-machine/{entity}/{id}/state/{transition})
 * and processing a refund (/api/_action/order_transaction_capture_refund/{id}).
 *
 * Shopware changes the state in the system scope and writes the history
 * entry there, outside the write guard: for another channel's order it
 * answered "order not found" only after the state had changed. The refund
 * route reads the refund with plain SQL and calls the payment handler.
 * A limited user may only use them for records of their own orders.
 *
 * Other entities of the generic route (Commercial's, other plugins') are
 * not limited by the plugin and pass.
 *
 * @internal
 */
class StateTransitionGuardSubscriber implements EventSubscriberInterface
{
    /** route => [request attribute of the id, entity] (entity null: the attribute entityName names it) */
    public const ROUTES = [
        'api.action.order.state_machine.order.transition_state' => ['orderId', 'order'],
        'api.action.order.state_machine.order_transaction.transition_state' => ['orderTransactionId', 'order_transaction'],
        'api.action.order.state_machine.order_delivery.transition_state' => ['orderDeliveryId', 'order_delivery'],
        'api.state_machine.transition_state' => ['entityId', null],
        'api.action.order.order_transaction_capture_refund' => ['refundId', 'order_transaction_capture_refund'],
    ];

    /** Records found through their parents: entity => [column of the parent id, parent entity]. */
    private const PARENTS = [
        'order_transaction_capture' => ['order_transaction_id', 'order_transaction'],
        'order_transaction_capture_refund' => ['capture_id', 'order_transaction_capture'],
    ];

    /** Records whose order ScopeLookup::ownStateRecords() finds directly. */
    private const STATE_RECORDS = ['order', 'order_delivery', 'order_transaction'];

    public function __construct(
        private readonly ChannelScope $scope,
        private readonly ScopeLookup $lookup,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::CONTROLLER => ['onController', KernelListenerPriorities::KERNEL_CONTROLLER_EVENT_SCOPE_VALIDATE_POST],
        ];
    }

    public function onController(ControllerEvent $event): void
    {
        $request = $event->getRequest();
        $route = $request->attributes->get('_route');
        $target = \is_string($route) ? self::ROUTES[$route] ?? null : null;
        if ($target === null) {
            return;
        }

        $context = $request->attributes->get(PlatformRequest::ATTRIBUTE_CONTEXT_OBJECT);
        if (!$context instanceof Context) {
            return;
        }
        $allowed = $this->scope->salesChannelIds($context);
        if ($allowed === null) {
            return;
        }

        [$attribute, $entity] = $target;
        $entity ??= $request->attributes->get('entityName');
        if (!\is_string($entity) || (!\in_array($entity, self::STATE_RECORDS, true) && !isset(self::PARENTS[$entity]))) {
            return;
        }

        $id = $request->attributes->get($attribute);
        $id = \is_string($id) ? strtolower($id) : '';
        if (!Uuid::isValid($id) || !$this->isOwn($entity, $id, $allowed)) {
            throw ChannelScopeException::writeDenied($entity, 'its order belongs to another sales channel');
        }
    }

    /**
     * @param list<string> $allowed
     */
    private function isOwn(string $entity, string $id, array $allowed): bool
    {
        while (isset(self::PARENTS[$entity])) {
            [$column, $parent] = self::PARENTS[$entity];
            $parentId = $this->lookup->parentOf($entity, $column, Uuid::fromHexToBytes($id));
            if ($parentId === null || \strlen($parentId) !== 16) {
                return false;
            }
            $entity = $parent;
            $id = Uuid::fromBytesToHex($parentId);
        }

        return $this->lookup->ownStateRecords([$id], $allowed) === [$id];
    }
}
