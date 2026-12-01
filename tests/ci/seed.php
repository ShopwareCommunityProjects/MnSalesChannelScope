<?php declare(strict_types=1);

/*
 * Test data for the leak check (tests/acceptance/leak-check.php) in a freshly
 * installed shop with two sales channels (Storefront and Headless):
 *
 * - a role limited to the Storefront channel ("own") that may read every
 *   entity and create, change and delete every entity except role, user,
 *   integration, app and plugin management (role self-escalation is a
 *   documented limitation, not part of the check), and a user with that role;
 * - an administrator, the oracle of the write section: it re-reads every
 *   record after a refused write;
 * - per record type records of the Headless channel only ("foreign"), records
 *   of both channels ("shared", read-only for the limited user) and records of
 *   the own channel (for move and assignment attempts): products, customers,
 *   orders with their details, categories below dedicated entry categories,
 *   layouts, landing pages, promotions, reviews, wishlists, newsletter
 *   recipients, tags, per-channel settings and channel mappings.
 *
 * Writes the ids into a manifest (JSON, default <shop>/var/scope-ci-targets.json)
 * that the write section of the leak check reads. Refuses a second run: the
 * check needs a fresh shop.
 *
 * The presets are added by the workflow afterwards
 * (bin/console mn:channel-scope:preset <preset> scope-ci). Prints the
 * variables the leak check reads as KEY=value lines:
 *
 *   php tests/ci/seed.php /path/to/shopware [/path/to/manifest.json] >> "$GITHUB_ENV"
 *
 * SCOPE_PASSWORD and SCOPE_ADMIN_PASSWORD are credentials: never print them.
 */

use Doctrine\DBAL\Connection;
use Shopware\Core\Checkout\Cart\Price\Struct\CalculatedPrice;
use Shopware\Core\Checkout\Cart\Price\Struct\CartPrice;
use Shopware\Core\Checkout\Cart\Tax\Struct\CalculatedTaxCollection;
use Shopware\Core\Checkout\Cart\Tax\Struct\TaxRuleCollection;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Adapter\Kernel\KernelFactory;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Pricing\CashRoundingConfig;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\Dotenv\Dotenv;

$root = $argv[1] ?? dirname(__DIR__, 5);
$manifest = $argv[2] ?? $root . '/var/scope-ci-targets.json';
$classLoader = require $root . '/vendor/autoload.php';
// errors to the log, not into $GITHUB_ENV with the output
ini_set('display_errors', 'stderr');
// a Shopware checkout in CI has no .env: the variables come from the environment
if (is_file($root . '/.env') || is_file($root . '/.env.dist')) {
    (new Dotenv())->usePutenv()->bootEnv($root . '/.env');
}
$kernel = KernelFactory::create(environment: getenv('APP_ENV') ?: 'prod', debug: false, classLoader: $classLoader);
assert($kernel instanceof Symfony\Component\HttpKernel\KernelInterface);
$kernel->boot();
$container = $kernel->getContainer();
$connection = $container->get(Connection::class);
assert($connection instanceof Connection);
$context = Context::createCLIContext();

if ($connection->fetchOne("SELECT COUNT(*) FROM `user` WHERE username IN ('scope-ci', 'scope-ci-admin')") > 0) {
    fwrite(STDERR, "The seed already ran in this shop (user scope-ci exists). It needs a fresh shop: the leak check's write section relies on unchanged records.\n");
    exit(1);
}

$repository = static function (string $entity) use ($container): EntityRepository {
    $repository = $container->get($entity . '.repository');
    assert($repository instanceof EntityRepository);

    return $repository;
};
$create = static function (string $entity, array $payload) use ($repository, $context): string {
    $payload['id'] ??= Uuid::randomHex();
    $repository($entity)->create([$payload], $context);

    return $payload['id'];
};
$hex = static fn (mixed $value): string => is_string($value) && $value !== '' ? strtolower($value) : throw new RuntimeException('Missing data in the installation.');
$one = static fn (string $sql, array $params = []): string => $hex($connection->fetchOne($sql, $params));
$channel = static fn (string $type): string => $one(
    'SELECT LOWER(HEX(id)) FROM sales_channel WHERE type_id = UNHEX(:type) ORDER BY created_at LIMIT 1',
    ['type' => $type],
);
$stateMachine = static fn (string $machine): string => $one('SELECT LOWER(HEX(id)) FROM state_machine WHERE technical_name = :name', ['name' => $machine]);
$initialState = static fn (string $machine): string => $one(
    'SELECT LOWER(HEX(initial_state_id)) FROM state_machine WHERE technical_name = :name',
    ['name' => $machine],
);
$now = static fn (string $modifier = 'now'): string => (new DateTimeImmutable($modifier))->format(Defaults::STORAGE_DATE_TIME_FORMAT);

$own = $channel(Defaults::SALES_CHANNEL_TYPE_STOREFRONT);
$foreign = $channel(Defaults::SALES_CHANNEL_TYPE_API);
$taxId = $one('SELECT LOWER(HEX(id)) FROM tax ORDER BY position, tax_rate DESC LIMIT 1');
$salutationId = $one('SELECT LOWER(HEX(id)) FROM salutation LIMIT 1');
$countryId = $one('SELECT LOWER(HEX(country_id)) FROM sales_channel WHERE id = UNHEX(:id)', ['id' => $foreign]);
$customerGroupId = $one('SELECT LOWER(HEX(customer_group_id)) FROM sales_channel WHERE id = UNHEX(:id)', ['id' => $foreign]);
$paymentMethodId = $one('SELECT LOWER(HEX(payment_method_id)) FROM sales_channel WHERE id = UNHEX(:id)', ['id' => $foreign]);
$shippingMethodId = $one('SELECT LOWER(HEX(shipping_method_id)) FROM sales_channel WHERE id = UNHEX(:id)', ['id' => $foreign]);
$localeId = $one('SELECT LOWER(HEX(locale_id)) FROM language WHERE id = UNHEX(:id)', ['id' => Defaults::LANGUAGE_SYSTEM]);
$snippetSetId = $one('SELECT LOWER(HEX(id)) FROM snippet_set ORDER BY created_at LIMIT 1');
$ruleId = $one('SELECT LOWER(HEX(id)) FROM rule ORDER BY created_at LIMIT 1');
$numberRangeId = $one("SELECT LOWER(HEX(nr.id)) FROM number_range nr JOIN number_range_type t ON t.id = nr.type_id WHERE t.technical_name = 'order' ORDER BY nr.created_at LIMIT 1");
// another number range (a channel can use each number range once)
$spareNumberRangeId = $one('SELECT LOWER(HEX(id)) FROM number_range WHERE id <> UNHEX(:id) ORDER BY created_at LIMIT 1', ['id' => $numberRangeId]);
$spareNumberRangeTypeId = $one('SELECT LOWER(HEX(type_id)) FROM number_range WHERE id = UNHEX(:id)', ['id' => $spareNumberRangeId]);
$numberRangeTypeId = $one("SELECT LOWER(HEX(id)) FROM number_range_type WHERE technical_name = 'order'");
$documentTypeId = $one("SELECT LOWER(HEX(id)) FROM document_type WHERE technical_name = 'invoice'");
$documentBaseConfigId = $one("SELECT LOWER(HEX(id)) FROM document_base_config WHERE document_type_id = UNHEX(:id) ORDER BY created_at LIMIT 1", ['id' => $documentTypeId]);
$sortingId = $one('SELECT LOWER(HEX(id)) FROM product_sorting ORDER BY priority DESC LIMIT 1');
$themeId = $one('SELECT LOWER(HEX(theme_id)) FROM theme_sales_channel WHERE sales_channel_id = UNHEX(:id)', ['id' => $own]);

// all or nothing
$connection->beginTransaction();

// The limited role and user
$roleId = Uuid::randomHex();
$registry = $container->get(Shopware\Core\Framework\DataAbstractionLayer\DefinitionInstanceRegistry::class);
assert($registry instanceof Shopware\Core\Framework\DataAbstractionLayer\DefinitionInstanceRegistry);
// Role, user, integration, app and plugin management stay read-only: a limited user who can change
// their own role is a documented limitation (ADR-0008), not something the leak check can refuse.
$managed = static fn (string $entity): bool => in_array($entity, ['acl_role', 'acl_user_role', 'user', 'mn_acl_role_sales_channel'], true)
    || preg_match('/^(user_|integration|app|acl_|plugin)/', $entity) === 1;
$privileges = [];
foreach (array_keys($registry->getDefinitions()) as $entity) {
    // read access to every entity: only the plugin stands between the user and other channels' records
    $privileges[] = $entity . ':read';
    if (!$managed($entity)) {
        // and write access: only the plugin may refuse a write (a missing privilege proves nothing)
        array_push($privileges, $entity . ':create', $entity . ':update', $entity . ':delete');
    }
}
// and the endpoints the leak check probes, so the plugin (not a missing privilege) has to refuse them
$privileges = [...$privileges, 'api_proxy_imitate-customer', 'api_proxy_switch-customer'];
$repository('acl_role')->create([['id' => $roleId, 'name' => 'scope-ci', 'privileges' => $privileges]], $context);
$connection->insert('mn_acl_role_sales_channel', [
    'acl_role_id' => Uuid::fromHexToBytes($roleId),
    'sales_channel_id' => Uuid::fromHexToBytes($own),
]);
$password = bin2hex(random_bytes(12));
$repository('user')->create([[
    'username' => 'scope-ci',
    'firstName' => 'Scope',
    'lastName' => 'CI',
    'email' => 'scope-ci@example.com',
    'password' => $password,
    'localeId' => $localeId,
    'admin' => false,
    'aclRoles' => [['id' => $roleId]],
]], $context);

// The administrator: the oracle that re-reads records after a write attempt
$adminPassword = bin2hex(random_bytes(12));
$repository('user')->create([[
    'username' => 'scope-ci-admin',
    'firstName' => 'Scope',
    'lastName' => 'CI Admin',
    'email' => 'scope-ci-admin@example.com',
    'password' => $adminPassword,
    'localeId' => $localeId,
    'admin' => true,
]], $context);

$tagId = $create('tag', ['name' => 'scope-ci']);
// a rule nothing uses (a rule in use can't be deleted at all)
$spareRuleId = $create('rule', ['name' => 'Scope CI rule', 'priority' => 1, 'conditions' => [['type' => 'alwaysValid']]]);
// assigned nowhere: for assignment attempts
$spareTagId = $create('tag', ['name' => 'scope-ci-spare']);
$spareCustomerGroupId = $create('customer_group', ['name' => 'Scope CI group']);

// Categories: dedicated entry categories instead of the install's shared default tree.
// own: navigation of the own channel; foreign: navigation of the foreign channel; shared: footer of both.
$categories = [];
foreach (['own', 'foreign', 'shared'] as $owner) {
    $categories[$owner . 'Entry'] = $create('category', ['name' => "Scope CI $owner entry"]);
    $categories[$owner] = $create('category', ['name' => "Scope CI $owner category", 'parentId' => $categories[$owner . 'Entry']]);
}
$repository('sales_channel')->update([
    ['id' => $own, 'navigationCategoryId' => $categories['ownEntry'], 'footerCategoryId' => $categories['sharedEntry'], 'serviceCategoryId' => null],
    ['id' => $foreign, 'navigationCategoryId' => $categories['foreignEntry'], 'footerCategoryId' => $categories['sharedEntry'], 'serviceCategoryId' => null],
], $context);
$repository('category')->update([['id' => $categories['foreign'], 'tags' => [['id' => $tagId]]]], $context);

// Layouts, each used by one category: foreign (foreign tree), shared (shared tree), own (own tree)
$layouts = [];
foreach (['own', 'foreign', 'shared'] as $owner) {
    $ids = ['section' => Uuid::randomHex(), 'block' => Uuid::randomHex(), 'slot' => Uuid::randomHex()];
    $layouts[$owner] = $create('cms_page', [
        'name' => "Scope CI $owner layout",
        'type' => 'page',
        'sections' => [[
            'id' => $ids['section'],
            'position' => 0,
            'type' => 'default',
            'blocks' => [[
                'id' => $ids['block'],
                'position' => 0,
                'type' => 'text',
                'slots' => [['id' => $ids['slot'], 'type' => 'text', 'slot' => 'content', 'config' => ['content' => ['source' => 'static', 'value' => 'Scope CI']]]],
            ]],
        ]],
    ]);
    $repository('category')->update([['id' => $categories[$owner], 'cmsPageId' => $layouts[$owner]]], $context);
    $layouts[$owner . 'Section'] = $ids['section'];
    $layouts[$owner . 'Block'] = $ids['block'];
    $layouts[$owner . 'Slot'] = $ids['slot'];
}

// A new layout of the foreign channel, not used yet: it belongs to the channel of its creator (owner
// table), so it can be deleted (a layout in use can't be deleted at all)
$layouts['foreignUnused'] = $create('cms_page', ['name' => 'Scope CI foreign unused layout', 'type' => 'page']);
$connection->insert('mn_cms_page_sales_channel', [
    'cms_page_id' => Uuid::fromHexToBytes($layouts['foreignUnused']),
    'cms_page_version_id' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION),
    'sales_channel_id' => Uuid::fromHexToBytes($foreign),
]);

// Landing pages: foreign, shared, own
$landingPages = [];
foreach (['own' => [$own], 'foreign' => [$foreign], 'shared' => [$own, $foreign]] as $owner => $channels) {
    $landingPages[$owner] = $create('landing_page', [
        'name' => "Scope CI $owner landing page",
        'url' => "scope-ci-$owner",
        'active' => true,
        'salesChannels' => array_map(static fn (string $id): array => ['id' => $id], $channels),
    ]);
}
$repository('landing_page')->update([['id' => $landingPages['foreign'], 'tags' => [['id' => $tagId]]]], $context);

// Media: one spare file record for assignments, and the foreign order's document file
$spareMediaId = $create('media', ['private' => false]);
$documentMediaId = $create('media', ['private' => true]);

// Products: foreign (sold only in the foreign channel), shared (both), own
$optionGroupId = $create('property_group', ['name' => 'Scope CI property', 'options' => [['name' => 'Scope CI option']]]);
$optionId = $one('SELECT LOWER(HEX(id)) FROM property_group_option WHERE property_group_id = UNHEX(:id)', ['id' => $optionGroupId]);
$customFieldSetId = $create('custom_field_set', ['name' => 'scope_ci', 'config' => ['label' => ['en-GB' => 'Scope CI']]]);
$productStreamId = $create('product_stream', ['name' => 'Scope CI stream', 'filters' => [['type' => 'equals', 'field' => 'active', 'value' => '1']]]);
$products = [];
foreach (['foreign' => [$foreign], 'shared' => [$own, $foreign], 'own' => [$own]] as $owner => $channels) {
    $products[$owner] = $create('product', [
        'productNumber' => 'SCOPE-CI-' . strtoupper($owner),
        'name' => "Scope CI $owner product",
        'stock' => 10,
        'taxId' => $taxId,
        'price' => [['currencyId' => Defaults::CURRENCY, 'gross' => 10, 'net' => 8.4, 'linked' => true]],
        'visibilities' => array_map(static fn (string $id): array => ['salesChannelId' => $id, 'visibility' => 30], $channels),
        'categories' => [['id' => $categories[$owner]]],
        'tags' => [['id' => $tagId]],
        'properties' => [['id' => $optionId]],
    ]);
}
$crossSellings = [];
foreach (['foreign', 'shared'] as $owner) {
    $crossSellings[$owner] = $create('product_cross_selling', [
        'productId' => $products[$owner],
        'name' => "Scope CI $owner cross-selling",
        'type' => 'productList',
        'position' => 1,
        'active' => true,
        'assignedProducts' => [['productId' => $products[$owner], 'position' => 1]],
    ]);
}
$assignedProducts = [];
foreach ($crossSellings as $owner => $crossSellingId) {
    $assignedProducts[$owner] = $one('SELECT LOWER(HEX(id)) FROM product_cross_selling_assigned_products WHERE cross_selling_id = UNHEX(:id)', ['id' => $crossSellingId]);
}
$foreignPriceId = $create('product_price', [
    'productId' => $products['foreign'],
    'ruleId' => $ruleId,
    'quantityStart' => 1,
    'price' => [['currencyId' => Defaults::CURRENCY, 'gross' => 9, 'net' => 7.5, 'linked' => true]],
]);
$foreignProductMediaId = $create('product_media', ['productId' => $products['foreign'], 'mediaId' => $spareMediaId, 'position' => 1]);
$sharedForeignVisibility = $one(
    'SELECT LOWER(HEX(id)) FROM product_visibility WHERE product_id = UNHEX(:product) AND sales_channel_id = UNHEX(:channel)',
    ['product' => $products['shared'], 'channel' => $foreign],
);
$sharedForeignMainCategory = $create('main_category', [
    'productId' => $products['shared'],
    'categoryId' => $categories['shared'],
    'salesChannelId' => $foreign,
]);
$reviewId = $create('product_review', [
    'productId' => $products['foreign'],
    'salesChannelId' => $foreign,
    'languageId' => Defaults::LANGUAGE_SYSTEM,
    'title' => 'Scope CI foreign review',
    'content' => 'Scope CI foreign review content',
    'points' => 5.0,
    'status' => true,
]);

// Customers: foreign (registered in the foreign channel), shared (registered in the foreign channel,
// ordered in the own one: readable, not changeable), own
$customer = static fn (string $owner, string $channelId) => [
    'customerNumber' => 'SCOPE-CI-' . strtoupper($owner),
    'salesChannelId' => $channelId,
    'groupId' => $customerGroupId,
    'defaultPaymentMethodId' => $paymentMethodId,
    'salutationId' => $salutationId,
    'firstName' => ucfirst($owner),
    'lastName' => 'Customer',
    'email' => "scope-ci-$owner@example.com",
    'password' => bin2hex(random_bytes(12)),
    'tags' => [['id' => $tagId]],
];
$address = static fn (string $owner): array => [
    'salutationId' => $salutationId,
    'firstName' => ucfirst($owner),
    'lastName' => 'Customer',
    'street' => 'Street 1',
    'zipcode' => '12345',
    'city' => 'City',
    'countryId' => $countryId,
];
$customers = [];
$addresses = [];
foreach (['foreign' => $foreign, 'shared' => $foreign, 'own' => $own] as $owner => $channelId) {
    $addresses[$owner] = Uuid::randomHex();
    $customers[$owner] = $create('customer', [
        ...$customer($owner, $channelId),
        'defaultBillingAddressId' => $addresses[$owner],
        'defaultShippingAddressId' => $addresses[$owner],
        'addresses' => [['id' => $addresses[$owner], ...$address($owner)]],
    ]);
}
$recoveryId = $create('customer_recovery', ['customerId' => $customers['foreign'], 'hash' => bin2hex(random_bytes(16))]);
$wishlistId = $create('customer_wishlist', [
    'customerId' => $customers['foreign'],
    'salesChannelId' => $foreign,
    'products' => [['productId' => $products['foreign']]],
]);
$newsletterId = $create('newsletter_recipient', [
    'email' => 'scope-ci-newsletter@example.com',
    'status' => 'direct',
    'hash' => bin2hex(random_bytes(16)),
    'salesChannelId' => $foreign,
    'languageId' => Defaults::LANGUAGE_SYSTEM,
    'tags' => [['id' => $tagId]],
]);

// Orders: foreign (customer foreign) with every detail, own (customer shared)
$price = static fn (float $amount): CalculatedPrice => new CalculatedPrice($amount, $amount, new CalculatedTaxCollection(), new TaxRuleCollection());
$rounding = json_decode(json_encode(new CashRoundingConfig(2, 0.01, true), \JSON_THROW_ON_ERROR), true);
$order = static function (string $owner, string $channelId, string $customerId, string $productId) use ($price, $rounding, $initialState, $now, $salutationId, $countryId, $shippingMethodId, $paymentMethodId, $tagId): array {
    $ids = [
        'order' => Uuid::randomHex(), 'lineItem' => Uuid::randomHex(), 'address' => Uuid::randomHex(), 'customer' => Uuid::randomHex(),
        'delivery' => Uuid::randomHex(), 'deliveryPosition' => Uuid::randomHex(), 'transaction' => Uuid::randomHex(),
        'capture' => Uuid::randomHex(), 'refund' => Uuid::randomHex(), 'refundPosition' => Uuid::randomHex(),
    ];
    $payload = [
        'id' => $ids['order'],
        'orderNumber' => 'SCOPE-CI-' . strtoupper($owner),
        'salesChannelId' => $channelId,
        'currencyId' => Defaults::CURRENCY,
        'languageId' => Defaults::LANGUAGE_SYSTEM,
        'currencyFactor' => 1.0,
        'orderDateTime' => $now(),
        'stateId' => $initialState('order.state'),
        'price' => new CartPrice(10, 10, 10, new CalculatedTaxCollection(), new TaxRuleCollection(), CartPrice::TAX_STATE_GROSS),
        'shippingCosts' => $price(0),
        'itemRounding' => $rounding,
        'totalRounding' => $rounding,
        'billingAddressId' => $ids['address'],
        'tags' => [['id' => $tagId]],
        'orderCustomer' => [
            'id' => $ids['customer'],
            'customerId' => $customerId,
            'email' => "scope-ci-$owner-order@example.com",
            'firstName' => ucfirst($owner),
            'lastName' => 'Customer',
            'salutationId' => $salutationId,
        ],
        'addresses' => [[
            'id' => $ids['address'],
            'salutationId' => $salutationId,
            'firstName' => ucfirst($owner),
            'lastName' => 'Customer',
            'street' => 'Street 1',
            'zipcode' => '12345',
            'city' => 'City',
            'countryId' => $countryId,
        ]],
        'lineItems' => [[
            'id' => $ids['lineItem'],
            'identifier' => $productId,
            'referencedId' => $productId,
            'productId' => $productId,
            'type' => 'product',
            'label' => "Scope CI $owner product",
            'quantity' => 1,
            'position' => 1,
            'price' => $price(10),
            'payload' => ['productNumber' => 'SCOPE-CI-' . strtoupper($owner)],
        ]],
        'deliveries' => [[
            'id' => $ids['delivery'],
            'shippingOrderAddressId' => $ids['address'],
            'shippingMethodId' => $shippingMethodId,
            'stateId' => $initialState('order_delivery.state'),
            'shippingDateEarliest' => $now(),
            'shippingDateLatest' => $now('+3 days'),
            'shippingCosts' => $price(0),
            'positions' => [['id' => $ids['deliveryPosition'], 'orderLineItemId' => $ids['lineItem'], 'price' => $price(10)]],
        ]],
        'transactions' => [[
            'id' => $ids['transaction'],
            'paymentMethodId' => $paymentMethodId,
            'stateId' => $initialState('order_transaction.state'),
            'amount' => $price(10),
            'captures' => [[
                'id' => $ids['capture'],
                'stateId' => $initialState('order_transaction_capture.state'),
                'amount' => $price(10),
                'refunds' => [[
                    'id' => $ids['refund'],
                    'stateId' => $initialState('order_transaction_capture_refund.state'),
                    'amount' => $price(5),
                    'positions' => [['id' => $ids['refundPosition'], 'orderLineItemId' => $ids['lineItem'], 'quantity' => 1, 'amount' => $price(5)]],
                ]],
            ]],
        ]],
    ];

    return [$ids, $payload];
};
[$foreignOrder, $payload] = $order('foreign', $foreign, $customers['foreign'], $products['foreign']);
$repository('order')->create([$payload], $context);
[$ownOrder, $payload] = $order('own', $own, $customers['shared'], $products['own']);
$repository('order')->create([$payload], $context);

// a state transition of the foreign order, with an internal comment
$stateHistoryId = $create('state_machine_history', [
    'stateMachineId' => $stateMachine('order.state'),
    'entityName' => 'order',
    'referencedId' => $foreignOrder['order'],
    'referencedVersionId' => Defaults::LIVE_VERSION,
    'fromStateId' => $initialState('order.state'),
    'toStateId' => $initialState('order.state'),
    'transitionActionName' => 'process',
    'internalComment' => 'Scope CI internal comment',
]);
// a document of the foreign order with its file
$documentId = $create('document', [
    'orderId' => $foreignOrder['order'],
    'documentTypeId' => $documentTypeId,
    'config' => ['documentNumber' => 'SCOPE-CI-1'],
    'deepLinkCode' => bin2hex(random_bytes(16)),
    'static' => true,
]);
$documentFileId = $create('document_file', ['documentId' => $documentId, 'mediaId' => $documentMediaId, 'documentFormat' => 'pdf']);
$downloadMediaId = $create('media', ['private' => true]);
$lineItemDownloadId = $create('order_line_item_download', [
    'orderLineItemId' => $foreignOrder['lineItem'],
    'mediaId' => $downloadMediaId,
    'position' => 1,
    'accessGranted' => false,
]);

// Promotions: foreign (with a discount, a set group and an individual code), shared, own
$promotions = [];
foreach (['foreign' => [$foreign], 'shared' => [$own, $foreign], 'own' => [$own]] as $owner => $channels) {
    $promotions[$owner] = $create('promotion', [
        'name' => "Scope CI $owner promotion",
        'active' => true,
        'useIndividualCodes' => $owner === 'foreign',
        'salesChannels' => array_map(static fn (string $id): array => ['salesChannelId' => $id, 'priority' => 1], $channels),
    ]);
}
$promotionDiscountId = $create('promotion_discount', [
    'promotionId' => $promotions['foreign'],
    'scope' => 'cart',
    'type' => 'absolute',
    'value' => 1.0,
    'considerAdvancedRules' => false,
]);
$promotionSetgroupId = $create('promotion_setgroup', [
    'promotionId' => $promotions['foreign'],
    'packagerKey' => 'COUNT',
    'sorterKey' => 'PRICE_ASC',
    'value' => 1.0,
]);
$promotionCodeId = $create('promotion_individual_code', ['promotionId' => $promotions['foreign'], 'code' => 'SCOPE-CI-FOREIGN']);

// Per-channel settings of the foreign channel
$systemConfigId = $create('system_config', [
    'configurationKey' => 'core.cart.maxQuantity',
    'configurationValue' => 50,
    'salesChannelId' => $foreign,
]);
$foreignDomainId = $create('sales_channel_domain', [
    'url' => 'http://scope-ci-foreign.example',
    'salesChannelId' => $foreign,
    'languageId' => Defaults::LANGUAGE_SYSTEM,
    'currencyId' => Defaults::CURRENCY,
    'snippetSetId' => $snippetSetId,
]);
// a second domain, not used by the product export (a domain in use can't be deleted at all)
$spareDomainId = $create('sales_channel_domain', [
    'url' => 'http://scope-ci-foreign-2.example',
    'salesChannelId' => $foreign,
    'languageId' => Defaults::LANGUAGE_SYSTEM,
    'currencyId' => Defaults::CURRENCY,
    'snippetSetId' => $snippetSetId,
]);
$seoUrlId = $create('seo_url', [
    'salesChannelId' => $foreign,
    'languageId' => Defaults::LANGUAGE_SYSTEM,
    'foreignKey' => $products['foreign'],
    'routeName' => 'frontend.detail.page',
    'pathInfo' => '/detail/' . $products['foreign'],
    'seoPathInfo' => 'scope-ci-foreign-product',
    'isCanonical' => true,
]);
$seoUrlTemplateId = $create('seo_url_template', [
    'salesChannelId' => $foreign,
    'entityName' => 'product',
    'routeName' => 'frontend.detail.page',
    'template' => '{{ product.productNumber }}',
    'isValid' => true,
]);
$productExportId = $create('product_export', [
    'productStreamId' => $productStreamId,
    'storefrontSalesChannelId' => $foreign,
    'salesChannelId' => $foreign,
    'salesChannelDomainId' => $foreignDomainId,
    'currencyId' => Defaults::CURRENCY,
    'fileName' => 'scope-ci.csv',
    'accessKey' => bin2hex(random_bytes(8)),
    'encoding' => 'UTF-8',
    'fileFormat' => 'csv',
    'generateByCronjob' => false,
    'interval' => 3600,
]);
$salesChannelFileId = $create('sales_channel_file', [
    'salesChannelId' => $foreign,
    'fileFamily' => 'robots',
    'fileName' => 'robots.txt',
    'enabled' => true,
]);
$analyticsId = $create('sales_channel_analytics', ['trackingId' => 'SCOPE-CI', 'active' => false]);
$repository('sales_channel')->update([['id' => $foreign, 'analyticsId' => $analyticsId]], $context);
// a theme used only by the foreign channel
$foreignThemeId = $create('theme', ['name' => 'Scope CI foreign theme', 'author' => 'Scope CI', 'active' => true, 'salesChannels' => [['id' => $foreign]]]);

// Channel mappings of the foreign channel that the plugin doesn't list (Shopware's own)
$numberRangeChannelId = $create('number_range_sales_channel', ['numberRangeId' => $numberRangeId, 'salesChannelId' => $foreign, 'numberRangeTypeId' => $numberRangeTypeId]);
$documentConfigChannelId = $create('document_base_config_sales_channel', ['documentBaseConfigId' => $documentBaseConfigId, 'salesChannelId' => $foreign, 'documentTypeId' => $documentTypeId]);
$connection->insert('customer_group_registration_sales_channels', [
    'customer_group_id' => Uuid::fromHexToBytes($customerGroupId),
    'sales_channel_id' => Uuid::fromHexToBytes($foreign),
    'created_at' => $now(),
]);
$trackingCustomerId = $create('sales_channel_tracking_customer', ['customerId' => $customers['foreign'], 'salesChannelId' => $foreign]);
$trackingOrderId = $create('sales_channel_tracking_order', ['orderId' => $foreignOrder['order'], 'salesChannelId' => $foreign]);

// Records so that every record type can be created, changed and deleted (and every mapping assigned and removed)
$locale = static fn (string $code): string => $one('SELECT LOWER(HEX(id)) FROM locale WHERE code = :code', ['code' => $code]);
// a second language (offered by the foreign channel, so it can be removed) and a third (translations to delete)
$languages = [];
foreach (['second' => 'fr-FR', 'third' => 'nl-NL'] as $name => $code) {
    $languages[$name] = $create('language', ['name' => "Scope CI $name language", 'localeId' => $locale($code), 'translationCodeId' => $locale($code)]);
}
$currencyPayload = static fn (string $iso): array => [
    'isoCode' => $iso, 'factor' => 1.0, 'symbol' => $iso, 'shortName' => $iso, 'name' => "Scope CI $iso",
    'itemRounding' => $rounding, 'totalRounding' => $rounding,
];
$spareCurrencyId = $create('currency', $currencyPayload('XSA'));
$offeredCurrencyId = $create('currency', $currencyPayload('XSB'));
$sparePaymentMethodId = $create('payment_method', ['name' => 'Scope CI payment', 'technicalName' => 'scope_ci_payment', 'handlerIdentifier' => Shopware\Core\Checkout\Payment\Cart\PaymentHandler\DefaultPayment::class]);
$spareShippingMethodId = $create('shipping_method', [
    'name' => 'Scope CI shipping',
    'technicalName' => 'scope_ci_shipping',
    'deliveryTimeId' => $one('SELECT LOWER(HEX(id)) FROM delivery_time ORDER BY created_at LIMIT 1'),
]);
$spareCountryId = $one(
    'SELECT LOWER(HEX(id)) FROM country WHERE id NOT IN (SELECT country_id FROM sales_channel_country WHERE sales_channel_id = UNHEX(:id)) ORDER BY iso LIMIT 1',
    ['id' => $foreign],
);
$repository('sales_channel')->update([[
    'id' => $foreign,
    'languages' => [['id' => $languages['second']]],
    'currencies' => [['id' => $offeredCurrencyId]],
    // a translation in the third language, to delete
    'translations' => [$languages['third'] => ['name' => 'Scope CI foreign channel']],
]], $context);

// products: a second option, and every product detail on the foreign product
$spareOptionId = $create('property_group_option', ['groupId' => $optionGroupId, 'name' => 'Scope CI second option']);
// (no search keywords: Shopware's indexer writes them, with new ids on every indexing; the check looks them up)
$repository('product')->update([[
    'id' => $products['foreign'],
    'options' => [['id' => $optionId]],
    'customFieldSets' => [['id' => $customFieldSetId]],
    'configuratorSettings' => [['optionId' => $optionId]],
    'downloads' => [['mediaId' => $create('media', ['private' => true]), 'position' => 1]],
]], $context);
$productChild = static fn (string $table): string => $one("SELECT LOWER(HEX(id)) FROM `$table` WHERE product_id = UNHEX(:id) ORDER BY created_at LIMIT 1", ['id' => $products['foreign']]);
// the stream above maps every active product (indexer); this one maps none, for assignment attempts
$spareStreamId = $create('product_stream', ['name' => 'Scope CI empty stream', 'filters' => [['type' => 'equals', 'field' => 'productNumber', 'value' => 'SCOPE-CI-NONE']]]);
// translations in the third language of the shared records (and the global ones), to delete
$third = static fn (array $fields): array => ['translations' => [$languages['third'] => $fields]];
$repository('product')->update([['id' => $products['shared'], ...$third(['name' => 'Scope CI shared product'])]], $context);
$repository('product_cross_selling')->update([['id' => $crossSellings['shared'], ...$third(['name' => 'Scope CI shared cross-selling'])]], $context);
$repository('category')->update([['id' => $categories['shared'], ...$third(['name' => 'Scope CI shared category'])]], $context);
$repository('cms_page')->update([['id' => $layouts['shared'], ...$third(['name' => 'Scope CI shared layout'])]], $context);
$repository('cms_slot')->update([['id' => $layouts['sharedSlot'], ...$third(['config' => ['content' => ['source' => 'static', 'value' => 'Scope CI']]])]], $context);
$repository('landing_page')->update([['id' => $landingPages['shared'], ...$third(['name' => 'Scope CI shared landing page', 'url' => 'scope-ci-shared-third'])]], $context);
$repository('promotion')->update([['id' => $promotions['shared'], ...$third(['name' => 'Scope CI shared promotion'])]], $context);
$repository('payment_method')->update([['id' => $paymentMethodId, ...$third(['name' => 'Scope CI payment'])]], $context);
$repository('shipping_method')->update([['id' => $shippingMethodId, ...$third(['name' => 'Scope CI shipping'])]], $context);
$repository('currency')->update([['id' => Defaults::CURRENCY, ...$third(['name' => 'Scope CI currency', 'shortName' => 'SCI'])]], $context);
// and of the foreign order's document file (a media record that follows its order)
$repository('media')->update([['id' => $documentMediaId, 'title' => 'Scope CI foreign document', 'tags' => [['id' => $tagId]], ...$third(['title' => 'Scope CI foreign document'])]], $context);
$documentThumbnailId = Uuid::randomHex();
$connection->insert('media_thumbnail', [
    'id' => Uuid::fromHexToBytes($documentThumbnailId),
    'media_id' => Uuid::fromHexToBytes($documentMediaId),
    'media_thumbnail_size_id' => Uuid::fromHexToBytes($one('SELECT LOWER(HEX(id)) FROM media_thumbnail_size ORDER BY width LIMIT 1')),
    'width' => 10,
    'height' => 10,
    'created_at' => $now(),
]);
// records that belong to the global records and the foreign theme: tags, translations, files, child themes
$repository('product_sorting')->update([['id' => $sortingId, ...$third(['label' => 'Scope CI sorting'])]], $context);
$repository('rule')->update([['id' => $spareRuleId, 'tags' => [['id' => $tagId]]]], $context);
$repository('shipping_method')->update([['id' => $shippingMethodId, 'tags' => [['id' => $tagId]]]], $context);
$themeMediaId = $create('media', ['private' => false]);
// a country rounding of the default currency (same rounding as the currency: changes no price), to change and delete
$currencyCountryRoundingId = $create('currency_country_rounding', ['currencyId' => Defaults::CURRENCY, 'countryId' => $spareCountryId, 'itemRounding' => $rounding, 'totalRounding' => $rounding]);
$foreignChildThemeId = $create('theme', ['name' => 'Scope CI foreign child theme', 'author' => 'Scope CI', 'active' => true]);
$repository('theme')->update([['id' => $foreignThemeId, 'media' => [['id' => $themeMediaId]], 'dependentThemes' => [['id' => $foreignChildThemeId]], ...$third(['description' => 'Scope CI foreign theme'])]], $context);

// promotions: rules, persona customers and currency prices of the foreign promotion
$repository('promotion')->update([[
    'id' => $promotions['foreign'],
    'cartRules' => [['id' => $ruleId]],
    'orderRules' => [['id' => $ruleId]],
    'personaRules' => [['id' => $ruleId]],
    'personaCustomers' => [['id' => $customers['foreign']]],
]], $context);
$repository('promotion_discount')->update([[
    'id' => $promotionDiscountId,
    'discountRules' => [['id' => $ruleId]],
    'promotionDiscountPrices' => [['currencyId' => Defaults::CURRENCY, 'price' => 2.0]],
]], $context);
$repository('promotion_setgroup')->update([['id' => $promotionSetgroupId, 'setGroupRules' => [['id' => $ruleId]]]], $context);

// customers and orders: an address that is nobody's default, an order address nothing uses
$foreignSecondAddressId = $create('customer_address', [...$address('foreign'), 'customerId' => $customers['foreign'], 'street' => 'Street 2']);
$foreignOrderAddressId = $create('order_address', [
    'orderId' => $foreignOrder['order'],
    'salutationId' => $salutationId,
    'firstName' => 'Foreign',
    'lastName' => 'Customer',
    'street' => 'Street 3',
    'zipcode' => '12345',
    'city' => 'City',
    'countryId' => $countryId,
]);

$connection->commit();

$more = [
    'productConfiguratorSetting' => $productChild('product_configurator_setting'),
    'productDownload' => $productChild('product_download'),
    'promotionDiscountPrice' => $one('SELECT LOWER(HEX(id)) FROM promotion_discount_prices WHERE discount_id = UNHEX(:id)', ['id' => $promotionDiscountId]),
    'promotionSalesChannel' => $one('SELECT LOWER(HEX(id)) FROM promotion_sales_channel WHERE promotion_id = UNHEX(:id)', ['id' => $promotions['foreign']]),
    'wishlistProduct' => $one('SELECT LOWER(HEX(id)) FROM customer_wishlist_product WHERE customer_wishlist_id = UNHEX(:id)', ['id' => $wishlistId]),
    'ruleCondition' => $one('SELECT LOWER(HEX(id)) FROM rule_condition WHERE rule_id = UNHEX(:id)', ['id' => $spareRuleId]),
    'customerAddress' => $foreignSecondAddressId,
    'orderAddress' => $foreignOrderAddressId,
    'mediaThumbnail' => $documentThumbnailId,
    'shippingMethodPrice' => $one('SELECT LOWER(HEX(id)) FROM shipping_method_price WHERE shipping_method_id = UNHEX(:id) LIMIT 1', ['id' => $shippingMethodId]),
    'themeMedia' => $themeMediaId,
    'foreignChildTheme' => $foreignChildThemeId,
    'currencyCountryRounding' => $currencyCountryRoundingId,
];

$targets = [
    'channels' => ['own' => $own, 'foreign' => $foreign],
    // installation-wide records the attempts refer to
    'refs' => [
        'language' => Defaults::LANGUAGE_SYSTEM,
        'currency' => Defaults::CURRENCY,
        'spareCurrency' => $spareCurrencyId,
        'offeredCurrency' => $offeredCurrencyId,
        'secondLanguage' => $languages['second'],
        'thirdLanguage' => $languages['third'],
        'spareCountry' => $spareCountryId,
        'sparePaymentMethod' => $sparePaymentMethodId,
        'spareShippingMethod' => $spareShippingMethodId,
        'spareOption' => $spareOptionId,
        'spareStream' => $spareStreamId,
        'deliveryTime' => $one('SELECT LOWER(HEX(id)) FROM delivery_time ORDER BY created_at LIMIT 1'),
        'tax' => $taxId,
        'tag' => $tagId,
        'spareTag' => $spareTagId,
        'spareCustomerGroup' => $spareCustomerGroupId,
        'rule' => $ruleId,
        'spareRule' => $spareRuleId,
        'media' => $spareMediaId,
        'option' => $optionId,
        'customFieldSet' => $customFieldSetId,
        'productStream' => $productStreamId,
        'numberRange' => $numberRangeId,
        'spareNumberRange' => $spareNumberRangeId,
        'spareNumberRangeType' => $spareNumberRangeTypeId,
        'numberRangeType' => $numberRangeTypeId,
        'documentType' => $documentTypeId,
        'documentBaseConfig' => $documentBaseConfigId,
        'customerGroup' => $customerGroupId,
        'country' => $countryId,
        'salutation' => $salutationId,
        'paymentMethod' => $paymentMethodId,
        'shippingMethod' => $shippingMethodId,
        'snippetSet' => $snippetSetId,
        'sorting' => $sortingId,
        'theme' => $themeId,
        'orderStateMachine' => $stateMachine('order.state'),
        'orderInitialState' => $initialState('order.state'),
    ],
    'records' => [
        'product' => $products,
        'productCrossSelling' => $crossSellings,
        'productCrossSellingAssignedProducts' => $assignedProducts,
        'productPrice' => ['foreign' => $foreignPriceId],
        'productMedia' => ['foreign' => $foreignProductMediaId],
        'productVisibility' => ['sharedForeign' => $sharedForeignVisibility],
        'mainCategory' => ['sharedForeign' => $sharedForeignMainCategory],
        'productReview' => ['foreign' => $reviewId],
        'category' => $categories,
        'cmsPage' => $layouts,
        'landingPage' => $landingPages,
        'customer' => $customers,
        'customerAddress' => $addresses,
        'customerRecovery' => ['foreign' => $recoveryId],
        'customerWishlist' => ['foreign' => $wishlistId],
        'newsletterRecipient' => ['foreign' => $newsletterId],
        'order' => ['foreign' => $foreignOrder['order'], 'own' => $ownOrder['order']],
        'orderDetails' => ['foreign' => $foreignOrder],
        'orderLineItemDownload' => ['foreign' => $lineItemDownloadId],
        'stateMachineHistory' => ['foreign' => $stateHistoryId],
        'document' => ['foreign' => $documentId],
        'documentFile' => ['foreign' => $documentFileId],
        'media' => ['foreignDocument' => $documentMediaId],
        'promotion' => $promotions,
        'promotionDiscount' => ['foreign' => $promotionDiscountId],
        'promotionSetgroup' => ['foreign' => $promotionSetgroupId],
        'promotionIndividualCode' => ['foreign' => $promotionCodeId],
        'systemConfig' => ['foreign' => $systemConfigId],
        'salesChannelDomain' => ['foreign' => $foreignDomainId, 'foreignUnused' => $spareDomainId],
        'seoUrl' => ['foreign' => $seoUrlId],
        'seoUrlTemplate' => ['foreign' => $seoUrlTemplateId],
        'productExport' => ['foreign' => $productExportId],
        'salesChannelFile' => ['foreign' => $salesChannelFileId],
        'salesChannelAnalytics' => ['foreign' => $analyticsId],
        'theme' => ['foreign' => $foreignThemeId],
        'numberRangeSalesChannel' => ['foreign' => $numberRangeChannelId],
        'documentBaseConfigSalesChannel' => ['foreign' => $documentConfigChannelId],
        'salesChannelTrackingCustomer' => ['foreign' => $trackingCustomerId],
        'salesChannelTrackingOrder' => ['foreign' => $trackingOrderId],
        // foreign records of the remaining types
        'more' => $more,
    ],
];
if (file_put_contents($manifest, json_encode($targets, \JSON_PRETTY_PRINT | \JSON_THROW_ON_ERROR) . "\n") === false) {
    fwrite(STDERR, "Can't write the manifest $manifest\n");
    exit(1);
}

echo "SCOPE_USER=scope-ci\n";
echo "SCOPE_PASSWORD=$password\n";
echo "SCOPE_ADMIN_USER=scope-ci-admin\n";
echo "SCOPE_ADMIN_PASSWORD=$adminPassword\n";
echo "SCOPE_FOREIGN_CHANNEL=$foreign\n";
echo "SCOPE_FOREIGN_ORDER={$foreignOrder['order']}\n";
echo "SCOPE_FOREIGN_CUSTOMER={$customers['foreign']}\n";
echo "SCOPE_FOREIGN_PRODUCT={$products['foreign']}\n";
echo "SCOPE_TARGETS=$manifest\n";
