<?php declare(strict_types=1);

namespace Mn\SalesChannelScope;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Plugin;
use Shopware\Core\Framework\Plugin\Context\UninstallContext;

/**
 * @internal the technical name MnSalesChannelScope is public, the class isn't
 */
class MnSalesChannelScope extends Plugin
{
    /** The plugin's tables, dropped on uninstall unless the user data is kept. */
    public const TABLES = ['mn_acl_role_sales_channel', 'mn_cms_page_sales_channel'];

    public function uninstall(UninstallContext $uninstallContext): void
    {
        parent::uninstall($uninstallContext);

        if ($uninstallContext->keepUserData()) {
            return;
        }

        $connection = $this->container?->get(Connection::class);
        if ($connection instanceof Connection) {
            foreach (self::TABLES as $table) {
                $connection->executeStatement('DROP TABLE IF EXISTS `' . $table . '`');
            }
        }
    }
}
