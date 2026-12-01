<?php declare(strict_types=1);

namespace Mn\SalesChannelScope\Write;

use Shopware\Core\Framework\DataAbstractionLayer\Write\Command\DeleteCommand;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Command\WriteCommand;

/**
 * The delete commands DeleteGuardSubscriber already checked and allowed
 * (before Shopware's delete listeners), so the built-in write guards
 * (WriteGuardSubscriber, CmsGuardSubscriber, PromotionGuardSubscriber) skip
 * exactly these commands when the same write is validated. The tagged write
 * rules don't skip them (WriteRuleSubscriber). Shopware passes the same
 * command objects to both events. Marked per command, not per write context,
 * so a later delete in the same write context is always checked; held
 * weakly, released with the command.
 *
 * @internal
 */
final class CheckedDeletes
{
    /** @var \WeakMap<DeleteCommand, true> */
    private \WeakMap $checked;

    public function __construct()
    {
        $this->checked = new \WeakMap();
    }

    /**
     * @param iterable<WriteCommand> $commands only the delete commands are marked
     */
    public function markAllowed(iterable $commands): void
    {
        foreach ($commands as $command) {
            if ($command instanceof DeleteCommand) {
                $this->checked[$command] = true;
            }
        }
    }

    /**
     * Drops the marks of these commands, so a retried write is checked again.
     *
     * @param iterable<WriteCommand> $commands
     */
    public function forget(iterable $commands): void
    {
        foreach ($commands as $command) {
            if ($command instanceof DeleteCommand) {
                unset($this->checked[$command]);
            }
        }
    }

    public function isAllowed(WriteCommand $command): bool
    {
        return $command instanceof DeleteCommand && isset($this->checked[$command]);
    }
}
