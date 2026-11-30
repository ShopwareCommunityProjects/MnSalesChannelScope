<?php declare(strict_types=1);

namespace Mn\SalesChannelScope\Tests\Integration;

use Doctrine\DBAL\Connection;
use Mn\SalesChannelScope\Exception\ChannelScopeException;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Adapter\Kernel\KernelFactory;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\Api\Util\AccessKeyHelper;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityCollection;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Write\WriteException;
use Shopware\Core\Framework\ShopwareHttpException;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Runs against a real Shopware installation with the plugin active (the
 * ownership decisions that depend on SQL: category trees, layout usage,
 * landing page and promotion assignments, owners of new layouts).
 *
 * Every test class creates its own data in createFixtures(): two sales
 * channels of type API with their own entry categories (createSalesChannel()),
 * and whatever the decisions need. Nothing depends on the shop's catalogue or
 * on tests/ci/seed.php. Everything created through the helpers is tracked and
 * deleted after the class (sales channels, categories, layouts, landing pages,
 * promotions, roles, users; their mappings go with them by foreign key).
 *
 * Limited users act through the real repositories (limitedContext()), so the
 * read filter, the write guards and the Dbal* sources all run. Between users
 * and after setup writes, resetScope() clears the request-scoped memos
 * (ChannelScope, DbalCategoryTreeSource, DbalCmsUsageSource, CmsPages), as
 * Shopware does between two requests.
 *
 *   SHOPWARE_DIR  shop root (default: the shop this plugin sits in, custom/plugins/MnSalesChannelScope)
 *   APP_ENV       defaults to prod (CI runs the suite with test)
 */
abstract class IntegrationTestCase extends TestCase
{
    private static ?KernelInterface $kernel = null;

    /**
     * Created records, deleted in reverse order after the class: [entity, id].
     *
     * @var list<array{string, string}>
     */
    private static array $created = [];

    /**
     * Ids of the reindex messages Shopware queued for the sales channels of
     * createSalesChannel() (see removeSideEffects()).
     *
     * @var list<int>
     */
    private static array $indexerMessages = [];

    /**
     * Creates the data of the test class (system context). Everything created
     * through the helpers of this class is cleaned up, also when this fails.
     */
    abstract protected static function createFixtures(): void;

    public static function setUpBeforeClass(): void
    {
        self::$created = [];
        self::$indexerMessages = [];
        try {
            static::createFixtures();
        } catch (\Throwable $e) {
            self::cleanUp();

            throw $e;
        }
    }

    public static function tearDownAfterClass(): void
    {
        self::cleanUp();
    }

    protected function setUp(): void
    {
        static::resetScope();
    }

    protected static function kernel(): KernelInterface
    {
        if (self::$kernel === null) {
            $shopwareDir = getenv('SHOPWARE_DIR') ?: \dirname(__DIR__, 5);
            // a Shopware checkout in CI may have no .env: the variables then come from the environment
            if (is_file($shopwareDir . '/.env') || is_file($shopwareDir . '/.env.dist')) {
                (new Dotenv())->usePutenv()->bootEnv($shopwareDir . '/.env');
            }
            $classLoader = require $shopwareDir . '/vendor/autoload.php';
            $kernel = KernelFactory::create(environment: getenv('APP_ENV') ?: 'prod', debug: false, classLoader: $classLoader);
            \assert($kernel instanceof KernelInterface);
            self::$kernel = $kernel;
            self::$kernel->boot();
        }

        return self::$kernel;
    }

    protected static function container(): ContainerInterface
    {
        return static::kernel()->getContainer();
    }

    protected static function connection(): Connection
    {
        $connection = static::container()->get(Connection::class);
        \assert($connection instanceof Connection);

        return $connection;
    }

    /**
     * @return EntityRepository<EntityCollection<Entity>>
     */
    protected static function repository(string $entity): EntityRepository
    {
        $repository = static::container()->get($entity . '.repository');
        \assert($repository instanceof EntityRepository);

        return $repository;
    }

    /**
     * Clears the request-scoped memos (services tagged kernel.reset), as
     * Shopware does between two requests.
     */
    protected static function resetScope(): void
    {
        $resetter = static::container()->get('services_resetter');
        \assert($resetter instanceof ResetInterface);
        $resetter->reset();
    }

    /**
     * Creates a record with the system context and tracks it for cleanup.
     *
     * @param array<string, mixed> $data without id
     */
    protected static function create(string $entity, array $data): string
    {
        $id = Uuid::randomHex();
        static::repository($entity)->create([['id' => $id] + $data], Context::createDefaultContext());
        self::$created[] = [$entity, $id];

        return $id;
    }

    /**
     * Tracks a record created otherwise (e.g. by a limited user) for cleanup.
     */
    protected static function track(string $entity, string $id): void
    {
        self::$created[] = [$entity, $id];
    }

    /**
     * A category; without parent a root (an entry category for createSalesChannel()).
     *
     * @param array<string, mixed> $data
     */
    protected static function createCategory(string $name, ?string $parentId = null, array $data = []): string
    {
        return static::create('category', ['name' => $name, 'parentId' => $parentId] + $data);
    }

    /**
     * A sales channel of type API with the given entry categories
     * (navigation, footer, service).
     */
    protected static function createSalesChannel(string $name, string $navigationCategoryId, ?string $footerCategoryId = null, ?string $serviceCategoryId = null): string
    {
        $first = static fn (string $sql): string => (string) static::connection()->fetchOne($sql);
        $paymentMethodId = $first('SELECT LOWER(HEX(id)) FROM payment_method WHERE active = 1 ORDER BY position, id LIMIT 1');
        $shippingMethodId = $first('SELECT LOWER(HEX(id)) FROM shipping_method WHERE active = 1 ORDER BY position, id LIMIT 1');
        $countryId = $first('SELECT LOWER(HEX(id)) FROM country WHERE active = 1 ORDER BY position, id LIMIT 1');
        $customerGroupId = $first('SELECT LOWER(HEX(id)) FROM customer_group ORDER BY created_at, id LIMIT 1');

        $lastMessage = self::lastMessage();
        $id = static::create('sales_channel', [
            'typeId' => Defaults::SALES_CHANNEL_TYPE_API,
            'name' => $name,
            'accessKey' => AccessKeyHelper::generateAccessKey('sales-channel'),
            'languageId' => Defaults::LANGUAGE_SYSTEM,
            'currencyId' => Defaults::CURRENCY,
            'paymentMethodId' => $paymentMethodId,
            'shippingMethodId' => $shippingMethodId,
            'countryId' => $countryId,
            'customerGroupId' => $customerGroupId,
            'navigationCategoryId' => $navigationCategoryId,
            'footerCategoryId' => $footerCategoryId,
            'serviceCategoryId' => $serviceCategoryId,
            'languages' => [['id' => Defaults::LANGUAGE_SYSTEM]],
            'currencies' => [['id' => Defaults::CURRENCY]],
            'countries' => [['id' => $countryId]],
            'paymentMethods' => [['id' => $paymentMethodId]],
            'shippingMethods' => [['id' => $shippingMethodId]],
        ]);
        // core CategoryTreeMovedSubscriber queues a full category and product reindex for new entry categories
        $messages = static::connection()->fetchFirstColumn(
            'SELECT id FROM messenger_messages WHERE id > :from AND id <= :to AND (body LIKE :category OR body LIKE :product)',
            [
                'from' => $lastMessage,
                'to' => self::lastMessage(),
                'category' => '%"indexer":"category.indexer","offset":null%',
                'product' => '%"indexer":"product.indexer","offset":null%',
            ],
        );
        array_push(self::$indexerMessages, ...array_map('intval', $messages));

        return $id;
    }

    private static function lastMessage(): int
    {
        return (int) static::connection()->fetchOne('SELECT COALESCE(MAX(id), 0) FROM messenger_messages');
    }

    /**
     * A context of a new user whose only role is limited to the given sales
     * channels (role, mapping row through acl_role.mnSalesChannels, user).
     * The role and the context may read, create, update and delete the given
     * entities, so Shopware's own privilege check doesn't decide the outcome.
     *
     * @param list<string> $salesChannelIds
     * @param list<string> $entities
     */
    protected static function limitedContext(array $salesChannelIds, array $entities): Context
    {
        $privileges = [];
        foreach ($entities as $entity) {
            foreach (['read', 'create', 'update', 'delete'] as $operation) {
                $privileges[] = $entity . ':' . $operation;
            }
        }

        $roleId = static::create('acl_role', [
            'name' => 'scope-it-' . Uuid::randomHex(),
            'privileges' => $privileges,
            'mnSalesChannels' => array_map(static fn (string $id): array => ['id' => $id], $salesChannelIds),
        ]);
        $localeId = (string) static::connection()->fetchOne(
            'SELECT LOWER(HEX(locale_id)) FROM language WHERE id = :id',
            ['id' => Uuid::fromHexToBytes(Defaults::LANGUAGE_SYSTEM)],
        );
        $name = 'scope-it-' . Uuid::randomHex();
        $userId = static::create('user', [
            'username' => $name,
            'firstName' => 'Scope',
            'lastName' => 'Integration',
            'email' => $name . '@example.com',
            'password' => Uuid::randomHex(),
            'localeId' => $localeId,
            'aclRoles' => [['id' => $roleId]],
        ]);
        // creating the role and the user was a write of the system context: forget memos of other users
        static::resetScope();

        $source = new AdminApiSource($userId);
        $source->setIsAdmin(false);
        $source->setPermissions($privileges);

        return new Context($source);
    }

    protected static function find(string $entity, string $id, Context $context): bool
    {
        return static::repository($entity)->search(new Criteria([$id]), $context)->has($id);
    }

    /**
     * A stored value, read with the system context.
     */
    protected static function stored(string $entity, string $id, string $field): mixed
    {
        $record = static::repository($entity)->search(new Criteria([$id]), Context::createDefaultContext())->get($id);
        static::assertNotNull($record, $entity . ' ' . $id . ' not found');

        return $record->get($field);
    }

    /**
     * Updates a record as the given user; returns the error codes of the
     * write (empty when it saved).
     *
     * @param array<string, mixed> $data without id
     *
     * @return list<string>
     */
    protected static function update(string $entity, string $id, array $data, Context $context): array
    {
        return static::errors(static fn () => static::repository($entity)->update([['id' => $id] + $data], $context));
    }

    /**
     * Asserts the update saved: no error and the field reads back changed.
     */
    protected static function assertUpdateSaves(string $entity, string $id, string $field, string $value, Context $context): void
    {
        static::assertSame([], static::update($entity, $id, [$field => $value], $context), $entity . ' update should save');
        static::assertSame($value, static::stored($entity, $id, $field));
    }

    /**
     * Asserts the plugin refused the update (MN_CHANNEL_SCOPE__WRITE_DENIED)
     * and the field still has its value.
     */
    protected static function assertUpdateRefused(string $entity, string $id, string $field, Context $context): void
    {
        $before = static::stored($entity, $id, $field);
        $errors = static::update($entity, $id, [$field => 'changed-' . Uuid::randomHex()], $context);
        static::assertContains(ChannelScopeException::WRITE_DENIED, $errors, $entity . ' update should be refused, errors: ' . json_encode($errors));
        static::assertSame($before, static::stored($entity, $id, $field), $entity . ' changed although refused');
    }

    /**
     * Error codes of a write (empty when it succeeded).
     *
     * @return list<string>
     */
    protected static function errors(callable $write): array
    {
        try {
            $write();
        } catch (WriteException $e) {
            return array_values(array_map(
                static fn (\Throwable $inner): string => $inner instanceof ShopwareHttpException ? $inner->getErrorCode() : $inner::class,
                $e->getExceptions(),
            ));
        } catch (ShopwareHttpException $e) {
            return [$e->getErrorCode()];
        } finally {
            static::resetScope();
        }

        return [];
    }

    private static function cleanUp(): void
    {
        if (self::$created === []) {
            return;
        }
        $context = Context::createDefaultContext();
        $failure = null;
        // sales channels first (they reference their entry categories), then the rest in reverse order
        $created = array_reverse(self::$created);
        usort($created, static fn (array $a, array $b): int => ($b[0] === 'sales_channel') <=> ($a[0] === 'sales_channel'));
        foreach ($created as [$entity, $id]) {
            try {
                $repository = static::repository($entity);
                if ($repository->searchIds(new Criteria([$id]), $context)->getTotal() > 0) {
                    $repository->delete([['id' => $id]], $context);
                }
            } catch (\Throwable $e) {
                $failure ??= $e;
            }
        }
        try {
            self::removeSideEffects(array_column($created, 1));
        } catch (\Throwable $e) {
            $failure ??= $e;
        }
        self::$created = [];
        static::resetScope();
        if ($failure !== null) {
            throw $failure;
        }
    }

    /**
     * What Shopware itself writes because of the fixtures: the activity log
     * entries of the created records (user:create), the delayed cache
     * invalidations naming them, and the full category and product reindex it
     * queues for every new sales channel entry category
     * (CategoryTreeMovedSubscriber; only the messages queued by
     * createSalesChannel(), recorded by id).
     *
     * @param list<string> $ids
     */
    private static function removeSideEffects(array $ids): void
    {
        $connection = static::connection();
        $connection->executeStatement(
            "DELETE FROM log_entry WHERE channel = 'system_activity' AND JSON_UNQUOTE(JSON_EXTRACT(context, '$.entityId')) IN (:ids)",
            ['ids' => $ids],
            ['ids' => \Doctrine\DBAL\ArrayParameterType::STRING],
        );
        // delayed cache invalidation (prod): tags naming a created record, e.g. category-route-<sales channel id>
        foreach ($ids as $id) {
            $connection->executeStatement('DELETE FROM invalidation_tags WHERE tag LIKE :tag', ['tag' => '%-' . $id]);
        }
        if (self::$indexerMessages !== []) {
            $connection->executeStatement(
                'DELETE FROM messenger_messages WHERE id IN (:ids)',
                ['ids' => self::$indexerMessages],
                ['ids' => \Doctrine\DBAL\ArrayParameterType::INTEGER],
            );
            self::$indexerMessages = [];
        }
    }
}
