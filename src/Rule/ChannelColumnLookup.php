<?php declare(strict_types=1);

namespace Mn\SalesChannelScope\Rule;

/**
 * Reads the stored sales channel column of a record. Inject the service
 * Mn\SalesChannelScope\Rule\ChannelColumnLookup into SalesChannelColumnRule;
 * implementing it (e.g. a test double) is covered too: no method is added to
 * it in a minor version.
 *
 * Public API: stable within a major version (docs/compatibility.md).
 */
interface ChannelColumnLookup
{
    /**
     * The stored value (hex) of the column, '' when it is NULL, null when the
     * record doesn't exist.
     *
     * @param array<string, string> $primaryKey storage format (bytes)
     */
    public function channelOf(string $table, string $column, array $primaryKey): ?string;
}
