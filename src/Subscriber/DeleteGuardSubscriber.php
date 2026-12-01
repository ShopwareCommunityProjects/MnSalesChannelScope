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
 * write with the usual write error. Allowed delete commands are marked one by
 * one (CheckedDeletes), so the built-in guards don't check these commands
 * again in PreWriteValidationEvent; any other command of the write still is.
 *
 * Tagged write rules are called twice for a delete: here, with a WriteScope
 * holding only the write's delete commands, and again in
 * PreWriteValidationEvent with the whole write (WriteRuleSubscriber ignores
 * the marks). A refusal in either call refuses the write.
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

        // a retried write (RetryableTransaction) brings the same commands: check them all again
        $this->checked->forget($event->getCommands());

        // the delete commands alone, in a write context of their own: its exceptions are the guards' answer
        $check = new PreWriteValidationEvent(WriteContext::createFromContext($event->getContext()), array_values($event->getCommands()));
        foreach ($this->guards as $guard) {
            $guard->onPreWrite($check);
        }

        $refusals = $check->getExceptions()->getExceptions();
        if ($refusals === []) {
            $this->checked->markAllowed($event->getCommands());

            return;
        }
        foreach ($refusals as $refusal) {
            $event->getWriteContext()->getExceptions()->add($refusal);
        }
        $event->getWriteContext()->getExceptions()->tryToThrow();
    }
}
