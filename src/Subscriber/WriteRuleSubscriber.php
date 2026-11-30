<?php declare(strict_types=1);

namespace Mn\SalesChannelScope\Subscriber;

use Mn\SalesChannelScope\Exception\ChannelScopeException;
use Mn\SalesChannelScope\Rule\WriteRule;
use Mn\SalesChannelScope\Rule\WriteScope;
use Mn\SalesChannelScope\Scope\ChannelScope;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Validation\PreWriteValidationEvent;
use Mn\SalesChannelScope\Write\CheckedDeletes;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Command\DeleteCommand;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Runs the tagged write rules (Tags::WRITE_RULE) for every write of a
 * restricted user.
 *
 * @internal
 */
class WriteRuleSubscriber implements EventSubscriberInterface
{
    /**
     * @param iterable<WriteRule> $rules
     */
    public function __construct(
        private readonly ChannelScope $scope,
        private readonly iterable $rules,
        private readonly ?CheckedDeletes $checkedDeletes = null,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [PreWriteValidationEvent::class => 'onPreWrite'];
    }

    public function onPreWrite(PreWriteValidationEvent $event): void
    {
        $ids = $this->scope->salesChannelIds($event->getContext());
        if ($ids === null) {
            return;
        }

        $scope = new WriteScope($ids, $event->getCommands(), $event->getContext());
        $skipDeletes = $this->checkedDeletes?->areAllowed($event->getWriteContext()) ?? false;
        foreach ($event->getCommands() as $command) {
            if ($skipDeletes && $command instanceof DeleteCommand) {
                continue;
            }
            foreach ($this->rules as $rule) {
                $reason = $rule->deny($command, $scope);
                if ($reason !== null) {
                    $event->getExceptions()->add(ChannelScopeException::writeDenied($command->getEntityName(), $reason));

                    break;
                }
            }
        }
    }
}
