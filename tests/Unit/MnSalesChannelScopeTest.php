<?php declare(strict_types=1);

namespace Mn\SalesChannelScope\Tests\Unit;

use Doctrine\DBAL\Connection;
use Mn\SalesChannelScope\MnSalesChannelScope;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Framework\Plugin\Context\UninstallContext;
use Symfony\Component\DependencyInjection\Container;

#[CoversClass(MnSalesChannelScope::class)]
class MnSalesChannelScopeTest extends TestCase
{
    public function testUninstallWithoutKeepingDataDropsBothTables(): void
    {
        static::assertSame(
            ['DROP TABLE IF EXISTS `mn_acl_role_sales_channel`', 'DROP TABLE IF EXISTS `mn_cms_page_sales_channel`'],
            $this->uninstall(keepUserData: false),
        );
    }

    public function testUninstallKeepingDataDropsNothing(): void
    {
        static::assertSame([], $this->uninstall(keepUserData: true));
    }

    /**
     * @return list<string> the statements executed
     */
    private function uninstall(bool $keepUserData): array
    {
        $statements = [];
        $connection = $this->createMock(Connection::class);
        $connection->method('executeStatement')->willReturnCallback(static function (string $sql) use (&$statements): int {
            $statements[] = $sql;

            return 0;
        });
        $container = new Container();
        $container->set(Connection::class, $connection);

        $plugin = new MnSalesChannelScope(true, \dirname(__DIR__, 2));
        $plugin->setContainer($container);

        $context = $this->createMock(UninstallContext::class);
        $context->method('keepUserData')->willReturn($keepUserData);
        $plugin->uninstall($context);

        return $statements;
    }
}
