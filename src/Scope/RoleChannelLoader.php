<?php declare(strict_types=1);

namespace Mn\SalesChannelScope\Scope;

/**
 * Where a user's sales channels come from. The default reads the role page's
 * mapping (mn_acl_role_sales_channel); decorate the service
 * Mn\SalesChannelScope\Scope\RoleChannelLoader to take them from elsewhere.
 *
 * No method is added to this interface in a minor version.
 *
 * Public API: stable within a major version (docs/compatibility.md).
 */
interface RoleChannelLoader
{
    /**
     * The active roles of an admin user with their sales channels.
     *
     * @return array<string, list<string>> role id => sales channel ids (hex); an empty list = unrestricted role
     */
    public function load(string $userId): array;
}
