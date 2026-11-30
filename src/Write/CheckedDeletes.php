<?php declare(strict_types=1);

namespace Mn\SalesChannelScope\Write;

use Shopware\Core\Framework\DataAbstractionLayer\Write\WriteContext;

/**
 * The writes whose deletes DeleteGuardSubscriber already checked and allowed
 * (before Shopware's delete listeners), so the write guards skip them when
 * the same write is validated. Held per write context, released with it.
 *
 * @internal
 */
final class CheckedDeletes
{
    /** @var \WeakMap<WriteContext, true> */
    private \WeakMap $checked;

    public function __construct()
    {
        $this->checked = new \WeakMap();
    }

    public function markAllowed(WriteContext $writeContext): void
    {
        $this->checked[$writeContext] = true;
    }

    public function areAllowed(WriteContext $writeContext): bool
    {
        return isset($this->checked[$writeContext]);
    }
}
