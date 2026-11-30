<?php declare(strict_types=1);

namespace Mn\SalesChannelScope\Subscriber;

use Mn\SalesChannelScope\Scope\ChannelScope;
use Mn\SalesChannelScope\Write\CheckedDeletes;
use Shopware\Core\Framework\DataAbstractionLayer\Event\EntityDeleteEvent;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Validation\PreWriteValidationEvent;
use Shopware\Core\Framework\DataAbstractionLayer\Write\WriteContext;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Checks the deletes of a limited user's write before Shopware's delete
 * listeners run (EntityDeleteEvent comes before PreWriteValidationEvent).
 * Some of those listeners read the records through the user's filtered
 * context and fail with a misleading error, e.g. deleting another channel's
 * customer answered with a server error.
 *
 * Every built-in write guard (WriteGuardSubscriber, CmsGuardSubscriber,
 * PromotionGuardSubscriber and the tagged write rules through
 * WriteRuleSubscriber) checks the delete commands here; a refusal aborts the
 * write with the usual write error. Allowed deletes are marked
 * (CheckedDeletes), so the guards don't check them again in
 * PreWriteValidationEvent.
 *
 * @internal
 */
class DeleteGuardSubscriber implements EventSubscriberInterface
{
    /** Runs before Shopware's delete listeners (default priority 0). */
    public const PRIORITY = 1000;

    /**
     * @param iterable<WriteGuardSubscriber|CmsGuardSubscriber|PromotionGuardSubscriber|WriteRuleSubscriber> $guards
     */
    public function __construct(
        private readonly ChannelScope $scope,
        private readonly CheckedDeletes $checked,
        private readonly iterable $guards,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [EntityDeleteEvent::class => ['onDelete', self::PRIORITY]];
    }

    public function onDelete(EntityDeleteEvent $event): void
    {
        if ($this->scope->salesChannelIds($event->getContext()) === null) {
            return;
        }

        // the delete commands alone, in a write context of their own: its exceptions are the guards' answer
        $check = new PreWriteValidationEvent(WriteContext::createFromContext($event->getContext()), array_values($event->getCommands()));
        foreach ($this->guards as $guard) {
            $guard->onPreWrite($check);
        }

        $refusals = $check->getExceptions()->getExceptions();
        if ($refusals === []) {
            $this->checked->markAllowed($event->getWriteContext());

            return;
        }
        foreach ($refusals as $refusal) {
            $event->getWriteContext()->getExceptions()->add($refusal);
        }
        $event->getWriteContext()->getExceptions()->tryToThrow();
    }
}
