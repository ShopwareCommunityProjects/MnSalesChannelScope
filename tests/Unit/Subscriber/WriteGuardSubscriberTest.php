<?php declare(strict_types=1);

namespace Mn\SalesChannelScope\Tests\Unit\Subscriber;

use Mn\SalesChannelScope\Entity\AclRoleSalesChannelDefinition;
use Mn\SalesChannelScope\Exception\ChannelScopeException;
use Mn\SalesChannelScope\Subscriber\WriteGuardSubscriber;
use Mn\SalesChannelScope\Tests\Ids;
use Mn\SalesChannelScope\Tests\StaticScopeLookup;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Checkout\Customer\Aggregate\CustomerAddress\CustomerAddressDefinition;
use Shopware\Core\Checkout\Customer\Aggregate\CustomerTag\CustomerTagDefinition;
use Shopware\Core\Checkout\Customer\CustomerDefinition;
use Shopware\Core\Checkout\Order\Aggregate\OrderTag\OrderTagDefinition;
use Shopware\Core\Checkout\Order\Aggregate\OrderLineItem\OrderLineItemDefinition;
use Shopware\Core\Checkout\Order\OrderDefinition;
use Shopware\Core\Content\Product\Aggregate\ProductPrice\ProductPriceDefinition;
use Shopware\Core\Content\Product\Aggregate\ProductReview\ProductReviewDefinition;
use Shopware\Core\Content\Product\Aggregate\ProductVisibility\ProductVisibilityDefinition;
use Shopware\Core\Content\Product\ProductDefinition;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Command\DeleteCommand;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Command\InsertCommand;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Command\UpdateCommand;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Command\WriteCommand;
use Shopware\Core\Framework\DataAbstractionLayer\Write\EntityExistence;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Validation\PreWriteValidationEvent;
use Shopware\Core\Framework\DataAbstractionLayer\Write\WriteContext;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SalesChannel\SalesChannelDefinition;
use Shopware\Core\System\SystemConfig\SystemConfigDefinition;
use Shopware\Core\Content\Rule\RuleDefinition;
use Shopware\Core\Content\Rule\Aggregate\RuleCondition\RuleConditionDefinition;
use Shopware\Core\Checkout\Payment\PaymentMethodDefinition;
use Shopware\Commercial\ReviewSummary\Entity\ProductReviewSummary\ProductReviewSummaryDefinition;
use Shopware\Core\System\SalesChannel\Aggregate\SalesChannelCountry\SalesChannelCountryDefinition;
use Shopware\Core\System\SalesChannel\Aggregate\SalesChannelAnalytics\SalesChannelAnalyticsDefinition;
use Shopware\Core\Content\LandingPage\LandingPageDefinition;
use Shopware\Core\Content\LandingPage\Aggregate\LandingPageTranslation\LandingPageTranslationDefinition;
use Shopware\Core\Content\LandingPage\Aggregate\LandingPageSalesChannel\LandingPageSalesChannelDefinition;
use Shopware\Core\Content\Product\SalesChannel\Sorting\ProductSortingDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\Write\EntityWriteGatewayInterface;
use Shopware\Core\Checkout\Customer\Aggregate\CustomerRecovery\CustomerRecoveryDefinition;
use Shopware\Core\Test\Stub\DataAbstractionLayer\StaticDefinitionInstanceRegistry;
use Symfony\Component\Validator\Validation;
use Shopware\Core\Checkout\Customer\Aggregate\CustomerGroupRegistrationSalesChannel\CustomerGroupRegistrationSalesChannelDefinition;
use Shopware\Core\Checkout\Promotion\Aggregate\PromotionPersonaCustomer\PromotionPersonaCustomerDefinition;
use Shopware\Core\Content\Product\Aggregate\ProductCategoryTree\ProductCategoryTreeDefinition;
use Shopware\Core\Content\Product\Aggregate\ProductCrossSelling\ProductCrossSellingDefinition;
use Shopware\Core\Content\Product\Aggregate\ProductCrossSellingAssignedProducts\ProductCrossSellingAssignedProductsDefinition;
use Shopware\Core\Content\Product\Aggregate\ProductCrossSellingTranslation\ProductCrossSellingTranslationDefinition;
use Shopware\Core\Content\Product\Aggregate\ProductStreamMapping\ProductStreamMappingDefinition;
use Mn\SalesChannelScope\Write\CheckedDeletes;
use Shopware\Core\System\NumberRange\Aggregate\NumberRangeSalesChannel\NumberRangeSalesChannelDefinition;
use Symfony\Component\EventDispatcher\EventDispatcher;

#[CoversClass(WriteGuardSubscriber::class)]
class WriteGuardSubscriberTest extends TestCase
{
    private const ORDER_DE = '0190dddddddddddddddddddddddddd01';
    private const ORDER_EN = '0190dddddddddddddddddddddddddd02';
    private const ITEM_DE = '0190eeeeeeeeeeeeeeeeeeeeeeeeee01';
    private const ITEM_EN = '0190eeeeeeeeeeeeeeeeeeeeeeeeee02';
    private const CUSTOMER_DE = '0190ffffffffffffffffffffffffff01';
    private const CUSTOMER_EN = '0190ffffffffffffffffffffffffff02';
    private const CUSTOMER_EN_BOUND_DE = '0190ffffffffffffffffffffffffff03';
    private const ADDRESS_EN = '0190999999999999999999999999ff02';
    private const RECOVERY_EN = '0190999999999999999999999999ff03';
    private const PRODUCT_DE = '0190777777777777777777777777aa01';
    private const PRODUCT_SHARED = '0190777777777777777777777777aa02';
    private const PRODUCT_EN = '0190777777777777777777777777aa03';
    private const PRICE_SHARED = '0190666666666666666666666666aa02';
    private const VISIBILITY_SHARED_DE = '0190555555555555555555555555aa01';
    private const VISIBILITY_SHARED_EN = '0190555555555555555555555555aa02';
    private const REVIEW_EN = '0190444444444444444444444444aa03';
    private const CONFIG_DE = '0190333333333333333333333333aa01';
    private const CONFIG_EN = '0190333333333333333333333333aa02';
    private const CONFIG_ALL = '0190333333333333333333333333aa00';
    private const CONFIG_DE_LISTING = '0190333333333333333333333333aa03';
    private const LANDING_DE = '0190222222222222222222222222aa01';
    private const ANALYTICS_DE = '0190111111111111111111111111aa01';
    private const ANALYTICS_EN = '0190111111111111111111111111aa02';
    private const LANDING_SHARED = '0190222222222222222222222222aa02';
    private const CUSTOMER_EN_ORDERED_DE = '0190ffffffffffffffffffffffffff04';
    private const CROSS_SELLING_DE = '0190888888888888888888888888aa01';
    private const CROSS_SELLING_SHARED = '0190888888888888888888888888aa02';
    private const ASSIGNED_DE = '0190888888888888888888888888bb01';
    private const ASSIGNED_SHARED = '0190888888888888888888888888bb02';
    private const NUMBER_RANGE_DE = '0190333333333333333333333333bb01';
    private const NUMBER_RANGE_EN = '0190333333333333333333333333bb02';
    private const DOCUMENT_CONFIG_ALL = '0190333333333333333333333333cc00';
    private const DOCUMENT_CONFIG_DE = '0190333333333333333333333333cc01';
    private const LANGUAGE = '0190000000000000000000000000ee01';
    private const THEME_DE = '0190000000000000000000000000ff01';
    private const THEME_EN = '0190000000000000000000000000ff02';
    private const THEME_SHARED = '0190000000000000000000000000ff03';
    private const THEME_DE_CHILD = '0190000000000000000000000000ff04';

    public function testProductIndexRowsFollowTheirProduct(): void
    {
        foreach ([ProductCategoryTreeDefinition::class => 'category_id', ProductStreamMappingDefinition::class => 'product_stream_id'] as $class => $column) {
            $entity = $this->definition($class)->getEntityName();
            $other = Uuid::randomHex();
            static::assertSame([], $this->denied([$this->assign($class, ['product_id' => self::PRODUCT_DE, $column => $other])]), $entity);
            static::assertSame([$entity], $this->denied([$this->assign($class, ['product_id' => self::PRODUCT_EN, $column => $other])]), $entity);
            static::assertSame([$entity], $this->denied([$this->assign($class, ['product_id' => self::PRODUCT_SHARED, $column => $other], delete: true)]), $entity . ': shared products are read-only');
        }
    }

    public function testCrossSellingAssignmentsFollowTheCrossSellingsProduct(): void
    {
        $definition = $this->definition(ProductCrossSellingAssignedProductsDefinition::class);
        $assign = fn (string $crossSelling, string $product) => $this->insert($definition, Uuid::randomHex(), ['cross_selling_id' => Uuid::fromHexToBytes($crossSelling), 'product_id' => Uuid::fromHexToBytes($product)]);

        static::assertSame([], $this->denied([$assign(self::CROSS_SELLING_DE, self::PRODUCT_DE)]));
        static::assertSame([], $this->denied([$assign(self::CROSS_SELLING_DE, self::PRODUCT_SHARED)]), 'a shared product the user sees');
        static::assertSame(['product_cross_selling_assigned_products'], $this->denied([$assign(self::CROSS_SELLING_SHARED, self::PRODUCT_DE)]), 'the shared product\'s cross-selling');
        static::assertSame(['product_cross_selling_assigned_products'], $this->denied([$assign(self::CROSS_SELLING_DE, self::PRODUCT_EN)]), 'a product the user doesn\'t see');
        static::assertSame(['product_cross_selling_assigned_products'], $this->denied([$assign(Uuid::randomHex(), self::PRODUCT_DE)]), 'an unknown cross-selling');

        static::assertSame([], $this->denied([$this->update($definition, self::ASSIGNED_DE, ['position' => 2])]));
        static::assertSame(['product_cross_selling_assigned_products'], $this->denied([$this->update($definition, self::ASSIGNED_SHARED, ['position' => 2])]));
        static::assertSame(['product_cross_selling_assigned_products'], $this->denied([$this->update($definition, self::ASSIGNED_DE, ['cross_selling_id' => Uuid::fromHexToBytes(self::CROSS_SELLING_SHARED)])]), 'moved to a shared cross-selling');
        static::assertSame(['product_cross_selling_assigned_products'], $this->denied([$this->delete($definition, self::ASSIGNED_SHARED)]));

        $crossSelling = Uuid::randomHex();
        static::assertSame([], $this->denied([
            $this->insert($this->definition(ProductCrossSellingDefinition::class), $crossSelling, ['product_id' => Uuid::fromHexToBytes(self::PRODUCT_DE)]),
            $assign($crossSelling, self::PRODUCT_DE),
        ]), 'a new cross-selling with its products');
    }

    public function testCrossSellingTranslationsFollowTheCrossSellingsProduct(): void
    {
        $key = fn (string $crossSelling) => ['product_cross_selling_id' => Uuid::fromHexToBytes($crossSelling), 'language_id' => Uuid::fromHexToBytes(self::LANGUAGE)];
        $definition = $this->definition(ProductCrossSellingTranslationDefinition::class);
        $existence = $this->existence('product_cross_selling_translation', true);

        static::assertSame([], $this->denied([new UpdateCommand($definition, ['name' => 'x'], $key(self::CROSS_SELLING_DE), $existence, '')]));
        static::assertSame(['product_cross_selling_translation'], $this->denied([new UpdateCommand($definition, ['name' => 'x'], $key(self::CROSS_SELLING_SHARED), $existence, '')]));
        static::assertSame(['product_cross_selling_translation'], $this->denied([new InsertCommand($definition, ['name' => 'x'] + $key(self::CROSS_SELLING_SHARED), $key(self::CROSS_SELLING_SHARED), $existence, '')]));
        static::assertSame(['product_cross_selling_translation'], $this->denied([new DeleteCommand($definition, $key(self::CROSS_SELLING_SHARED), $existence)]));
    }

    public function testPersonaCustomersMustBeCustomersTheUserSees(): void
    {
        $promotion = Uuid::randomHex();
        $add = fn (string $customer, bool $delete = false) => $this->assign(PromotionPersonaCustomerDefinition::class, ['promotion_id' => $promotion, 'customer_id' => $customer], $delete);

        static::assertSame([], $this->denied([$add(self::CUSTOMER_DE)]));
        static::assertSame([], $this->denied([$add(self::CUSTOMER_EN_BOUND_DE)]));
        static::assertSame([], $this->denied([$add(self::CUSTOMER_EN_ORDERED_DE)]), 'ordered in the user\'s channel');
        static::assertSame(['promotion_persona_customer'], $this->denied([$add(self::CUSTOMER_EN)]));
        static::assertSame(['promotion_persona_customer'], $this->denied([$add(Uuid::randomHex())]));
    }

    public function testNumberRangesAndDocumentSettingsFollowTheirChannel(): void
    {
        $numberRange = $this->definition(NumberRangeSalesChannelDefinition::class);
        static::assertSame([], $this->denied([$this->update($numberRange, self::NUMBER_RANGE_DE, ['number_range_id' => Uuid::randomBytes()])]));
        static::assertSame(['number_range_sales_channel'], $this->denied([$this->update($numberRange, self::NUMBER_RANGE_EN, ['number_range_id' => Uuid::randomBytes()])]));
        static::assertSame(['number_range_sales_channel'], $this->denied([$this->update($numberRange, self::NUMBER_RANGE_DE, ['sales_channel_id' => Uuid::fromHexToBytes(Ids::EN)])]));
        static::assertSame(['number_range_sales_channel'], $this->denied([$this->insert($numberRange, Uuid::randomHex(), ['sales_channel_id' => Uuid::fromHexToBytes(Ids::EN)])]));
        static::assertSame(['number_range_sales_channel'], $this->denied([$this->delete($numberRange, self::NUMBER_RANGE_EN)]));

        $documents = $this->definition(self::documentSettings());
        static::assertSame([], $this->denied([$this->insert($documents, Uuid::randomHex(), ['sales_channel_id' => Uuid::fromHexToBytes(Ids::DE)])]));
        static::assertSame([], $this->denied([$this->delete($documents, self::DOCUMENT_CONFIG_DE)]));
        static::assertSame(['document_base_config_sales_channel'], $this->denied([$this->update($documents, self::DOCUMENT_CONFIG_ALL, ['sales_channel_id' => Uuid::fromHexToBytes(Ids::DE)])]), 'the setting for all channels');
        static::assertSame(['document_base_config_sales_channel'], $this->denied([$this->insert($documents, Uuid::randomHex(), ['sales_channel_id' => Uuid::fromHexToBytes(Ids::EN)])]));
    }

    public function testCustomerGroupRegistrationOnlyInTheUsersChannels(): void
    {
        $group = Uuid::randomHex();
        $class = CustomerGroupRegistrationSalesChannelDefinition::class;
        static::assertSame([], $this->denied([$this->assign($class, ['customer_group_id' => $group, 'sales_channel_id' => Ids::DE])]));
        static::assertSame(['customer_group_registration_sales_channels'], $this->denied([$this->assign($class, ['customer_group_id' => $group, 'sales_channel_id' => Ids::EN])]));
        static::assertSame(['customer_group_registration_sales_channels'], $this->denied([$this->assign($class, ['customer_group_id' => $group, 'sales_channel_id' => Ids::EN], delete: true)]));
    }

    public function testTheGuardRefusesBeforeShopwaresListeners(): void
    {
        // Shopware's customer language check reads the channel through the user's filtered context and adds its own error
        $seen = [];
        $dispatcher = new EventDispatcher();
        $dispatcher->addSubscriber($this->guard());
        $dispatcher->addListener(PreWriteValidationEvent::class, static function (PreWriteValidationEvent $event) use (&$seen): void {
            $seen[] = \count($event->getExceptions()->getExceptions());
        });
        $register = fn (string $channel) => new PreWriteValidationEvent(
            WriteContext::createFromContext(Ids::context()),
            [$this->insert($this->definition(CustomerDefinition::class), Uuid::randomHex(), ['sales_channel_id' => Uuid::fromHexToBytes($channel)])],
        );

        $refused = $dispatcher->dispatch($register(Ids::EN));
        static::assertSame([1], $seen, 'Shopware\'s listeners still run, after the refusal');
        static::assertInstanceOf(ChannelScopeException::class, $refused->getExceptions()->getExceptions()[0]);

        $dispatcher->dispatch($register(Ids::DE));
        static::assertSame([1, 0], $seen);
    }

    public function testDeletesAllowedBeforeShopwaresDeleteListenersAreNotCheckedAgain(): void
    {
        $checked = new CheckedDeletes();
        $guard = $this->guard($checked);
        $write = WriteContext::createFromContext(Ids::context());
        $delete = $this->delete($this->definition(CustomerDefinition::class), self::CUSTOMER_EN);
        $update = $this->update($this->definition(CustomerDefinition::class), self::CUSTOMER_EN, ['first_name' => 'x']);

        $event = new PreWriteValidationEvent(WriteContext::createFromContext(Ids::context()), [$delete, $update]);
        $guard->onPreWrite($event);
        static::assertCount(2, $event->getExceptions()->getExceptions(), 'not marked: every command is checked');

        // the early check marks the commands it allowed (updates are never marked)
        $checked->markAllowed([$delete, $update]);
        $later = $this->delete($this->definition(CustomerDefinition::class), self::CUSTOMER_EN);
        $event = new PreWriteValidationEvent($write, [$delete, $update, $later]);
        $guard->onPreWrite($event);
        static::assertCount(2, $event->getExceptions()->getExceptions(), 'marked: only the checked delete is skipped; the update and another delete in the same write context are checked');
    }

    public function testRecordsOfGlobalRecordsFollowThem(): void
    {
        foreach (['shipping_method_tag' => ['shipping_method_id', 'tag_id'], 'product_sorting_translation' => ['product_sorting_id', 'language_id']] as $entity => $key) {
            static::assertSame([$entity], $this->denied([$this->mocked(InsertCommand::class, $entity, array_fill_keys($key, Uuid::randomHex()))]), $entity);
            static::assertSame([$entity], $this->denied([$this->mocked(DeleteCommand::class, $entity, array_fill_keys($key, Uuid::randomHex()))]), $entity);
        }
        static::assertSame(['shipping_method_price'], $this->denied([$this->mocked(UpdateCommand::class, 'shipping_method_price', ['id' => Uuid::randomHex()], ['quantity_start' => 7])]));
        static::assertSame(['shipping_method_price'], $this->denied([$this->mocked(InsertCommand::class, 'shipping_method_price', ['id' => Uuid::randomHex()])]));
    }

    public function testRuleTagsOnlyForNewRules(): void
    {
        $rule = Uuid::randomHex();
        $tag = ['rule_id' => $rule, 'tag_id' => Uuid::randomHex()];
        static::assertSame(['rule_tag'], $this->denied([$this->mocked(InsertCommand::class, 'rule_tag', $tag)]), 'an existing rule');
        static::assertSame(['rule_tag'], $this->denied([$this->mocked(DeleteCommand::class, 'rule_tag', $tag)]));
        static::assertSame([], $this->denied([
            $this->insert($this->definition(RuleDefinition::class), $rule, []),
            $this->mocked(InsertCommand::class, 'rule_tag', $tag),
        ]), 'a new rule with its tags');
    }

    public function testThemeRecordsFollowTheTheme(): void
    {
        foreach (['theme_translation' => 'theme_id', 'theme_media' => 'theme_id'] as $entity => $column) {
            static::assertSame([], $this->denied([$this->mocked(UpdateCommand::class, $entity, [$column => self::THEME_DE, 'language_id' => Uuid::randomHex()], ['description' => 'x'])]), $entity);
            static::assertSame([$entity], $this->denied([$this->mocked(InsertCommand::class, $entity, [$column => self::THEME_EN, 'media_id' => Uuid::randomHex()])]), $entity);
            static::assertSame([$entity], $this->denied([$this->mocked(DeleteCommand::class, $entity, [$column => self::THEME_SHARED, 'media_id' => Uuid::randomHex()])]), $entity . ': shared');
        }
        static::assertSame([], $this->denied([$this->mocked(InsertCommand::class, 'theme_child', ['parent_id' => self::THEME_DE, 'child_id' => self::THEME_DE_CHILD])]));
        static::assertSame(['theme_child'], $this->denied([$this->mocked(InsertCommand::class, 'theme_child', ['parent_id' => self::THEME_EN, 'child_id' => self::THEME_DE])]));
        static::assertSame(['theme_child'], $this->denied([$this->mocked(DeleteCommand::class, 'theme_child', ['parent_id' => self::THEME_DE, 'child_id' => self::THEME_EN])]), 'the child must be the user\'s too');
    }

    public function testOrdersOfTheUsersChannelCanChange(): void
    {
        static::assertSame([], $this->denied([$this->update($this->definition(OrderDefinition::class), self::ORDER_DE, ['custom_fields' => '{}'])]));
    }

    public function testOrdersOfOtherChannelsCanNotChange(): void
    {
        static::assertSame(['order'], $this->denied([$this->update($this->definition(OrderDefinition::class), self::ORDER_EN, ['custom_fields' => '{}'])]));
        static::assertSame(['order'], $this->denied([$this->delete($this->definition(OrderDefinition::class), self::ORDER_EN)]));
    }

    public function testOrdersCanNotMoveToOtherChannels(): void
    {
        $move = $this->update($this->definition(OrderDefinition::class), self::ORDER_DE, ['sales_channel_id' => Uuid::fromHexToBytes(Ids::EN)]);

        static::assertSame(['order'], $this->denied([$move]));
    }

    public function testOrdersAreOnlyCreatedInTheUsersChannels(): void
    {
        $id = Uuid::randomHex();
        static::assertSame([], $this->denied([$this->insert($this->definition(OrderDefinition::class), $id, ['sales_channel_id' => Uuid::fromHexToBytes(Ids::DE)])]));
        static::assertSame(['order'], $this->denied([$this->insert($this->definition(OrderDefinition::class), $id, ['sales_channel_id' => Uuid::fromHexToBytes(Ids::EN)])]));
    }

    public function testOrderDetailsFollowTheirOrder(): void
    {
        static::assertSame([], $this->denied([$this->update($this->definition(OrderLineItemDefinition::class), self::ITEM_DE, ['label' => 'x'])]));
        static::assertSame(['order_line_item'], $this->denied([$this->update($this->definition(OrderLineItemDefinition::class), self::ITEM_EN, ['label' => 'x'])]));
        static::assertSame(['order_line_item'], $this->denied([
            $this->insert($this->definition(OrderLineItemDefinition::class), Uuid::randomHex(), ['order_id' => Uuid::fromHexToBytes(self::ORDER_EN)]),
        ]));
    }

    public function testDetailsOfAnOrderInsertedInTheSameWriteAreChecked(): void
    {
        // e.g. a new order version: the order and its items are inserted together
        $orderId = Uuid::randomHex();
        $order = $this->insert($this->definition(OrderDefinition::class), $orderId, ['sales_channel_id' => Uuid::fromHexToBytes(Ids::DE)]);
        $item = $this->insert($this->definition(OrderLineItemDefinition::class), Uuid::randomHex(), ['order_id' => Uuid::fromHexToBytes($orderId)]);

        static::assertSame([], $this->denied([$order, $item]));
    }

    public function testTagsFollowTheirOrder(): void
    {
        $tag = Uuid::randomHex();
        static::assertSame([], $this->denied([$this->assign(OrderTagDefinition::class, ['order_id' => self::ORDER_DE, 'tag_id' => $tag])]));
        static::assertSame(['order_tag'], $this->denied([$this->assign(OrderTagDefinition::class, ['order_id' => self::ORDER_EN, 'tag_id' => $tag])]));
        static::assertSame(['order_tag'], $this->denied([$this->assign(OrderTagDefinition::class, ['order_id' => self::ORDER_EN, 'tag_id' => $tag], delete: true)]), 'removing a tag too');

        $orderId = Uuid::randomHex();
        $order = $this->insert($this->definition(OrderDefinition::class), $orderId, ['sales_channel_id' => Uuid::fromHexToBytes(Ids::DE)]);
        static::assertSame([], $this->denied([$order, $this->assign(OrderTagDefinition::class, ['order_id' => $orderId, 'tag_id' => $tag])]), 'a new order with its tags');
    }

    public function testTagsFollowTheirCustomer(): void
    {
        $tag = Uuid::randomHex();
        static::assertSame([], $this->denied([$this->assign(CustomerTagDefinition::class, ['customer_id' => self::CUSTOMER_DE, 'tag_id' => $tag])]));
        static::assertSame([], $this->denied([$this->assign(CustomerTagDefinition::class, ['customer_id' => self::CUSTOMER_EN_BOUND_DE, 'tag_id' => $tag])]));
        static::assertSame(['customer_tag'], $this->denied([$this->assign(CustomerTagDefinition::class, ['customer_id' => self::CUSTOMER_EN, 'tag_id' => $tag])]));
        static::assertSame(['customer_tag'], $this->denied([$this->assign(CustomerTagDefinition::class, ['customer_id' => self::CUSTOMER_EN, 'tag_id' => $tag], delete: true)]));
    }

    public function testCustomersRegisteredOrBoundInTheUsersChannelsCanChange(): void
    {
        static::assertSame([], $this->denied([$this->update($this->definition(CustomerDefinition::class), self::CUSTOMER_DE, ['title' => 'x'])]));
        static::assertSame([], $this->denied([$this->update($this->definition(CustomerDefinition::class), self::CUSTOMER_EN_BOUND_DE, ['title' => 'x'])]));
        static::assertSame(['customer'], $this->denied([$this->update($this->definition(CustomerDefinition::class), self::CUSTOMER_EN, ['title' => 'x'])]));
    }

    public function testCustomersCanNotBeRegisteredOrBoundElsewhere(): void
    {
        static::assertSame(['customer'], $this->denied([
            $this->update($this->definition(CustomerDefinition::class), self::CUSTOMER_DE, ['sales_channel_id' => Uuid::fromHexToBytes(Ids::EN)]),
        ]));
        static::assertSame(['customer'], $this->denied([
            $this->update($this->definition(CustomerDefinition::class), self::CUSTOMER_DE, ['bound_sales_channel_id' => Uuid::fromHexToBytes(Ids::EN)]),
        ]));
        static::assertSame([], $this->denied([
            $this->update($this->definition(CustomerDefinition::class), self::CUSTOMER_DE, ['bound_sales_channel_id' => null]),
        ]));
    }

    public function testAddressesFollowTheirCustomer(): void
    {
        static::assertSame(['customer_address'], $this->denied([$this->update($this->definition(CustomerAddressDefinition::class), self::ADDRESS_EN, ['city' => 'x'])]));

        $customerId = Uuid::randomHex();
        $customer = $this->insert($this->definition(CustomerDefinition::class), $customerId, ['sales_channel_id' => Uuid::fromHexToBytes(Ids::DE)]);
        $address = $this->insert($this->definition(CustomerAddressDefinition::class), Uuid::randomHex(), ['customer_id' => Uuid::fromHexToBytes($customerId)]);
        static::assertSame([], $this->denied([$customer, $address]), 'a new customer with its addresses');
    }

    public function testRecoveryLinksFollowTheirCustomer(): void
    {
        static::assertSame(['customer_recovery'], $this->denied([$this->update($this->definition(CustomerRecoveryDefinition::class), self::RECOVERY_EN, ['hash' => 'x'])]));
        static::assertSame(['customer_recovery'], $this->denied([
            $this->insert($this->definition(CustomerRecoveryDefinition::class), Uuid::randomHex(), ['customer_id' => Uuid::fromHexToBytes(self::CUSTOMER_EN)]),
        ]));
        static::assertSame([], $this->denied([
            $this->insert($this->definition(CustomerRecoveryDefinition::class), Uuid::randomHex(), ['customer_id' => Uuid::fromHexToBytes(self::CUSTOMER_DE)]),
        ]));
    }

    public function testSalesChannelsAndRoleChannelsAreProtected(): void
    {
        static::assertSame([], $this->denied([$this->update($this->definition(SalesChannelDefinition::class), Ids::DE, ['active' => 1])]));
        static::assertSame(['sales_channel'], $this->denied([$this->update($this->definition(SalesChannelDefinition::class), Ids::EN, ['active' => 1])]));
        static::assertSame(['sales_channel'], $this->denied([$this->insert($this->definition(SalesChannelDefinition::class), Uuid::randomHex(), [])]));
        static::assertSame(['mn_acl_role_sales_channel'], $this->denied([
            new InsertCommand($this->definition(AclRoleSalesChannelDefinition::class), [], ['acl_role_id' => 'r', 'sales_channel_id' => 's'], $this->existence('mn_acl_role_sales_channel', false), ''),
        ]));
    }

    public function testProductsSoldOnlyInTheUsersChannelsCanChange(): void
    {
        static::assertSame([], $this->denied([$this->update($this->definition(ProductDefinition::class), self::PRODUCT_DE, ['stock' => 5])]));
        static::assertSame(['product'], $this->denied([$this->update($this->definition(ProductDefinition::class), self::PRODUCT_SHARED, ['stock' => 5])]), 'shared products are read-only');
        static::assertSame(['product'], $this->denied([$this->delete($this->definition(ProductDefinition::class), self::PRODUCT_SHARED)]));
        static::assertSame(['product_price'], $this->denied([$this->update($this->definition(ProductPriceDefinition::class), self::PRICE_SHARED, ['price' => '[]'])]));
    }

    public function testANewProductNeedsAVisibilityInTheUsersChannels(): void
    {
        $id = Uuid::randomHex();
        $product = $this->insert($this->definition(ProductDefinition::class), $id, ['product_number' => 'X']);
        $own = $this->insert($this->definition(ProductVisibilityDefinition::class), Uuid::randomHex(), ['product_id' => Uuid::fromHexToBytes($id), 'sales_channel_id' => Uuid::fromHexToBytes(Ids::DE)]);
        $other = $this->insert($this->definition(ProductVisibilityDefinition::class), Uuid::randomHex(), ['product_id' => Uuid::fromHexToBytes($id), 'sales_channel_id' => Uuid::fromHexToBytes(Ids::EN)]);
        $price = $this->insert($this->definition(ProductPriceDefinition::class), Uuid::randomHex(), ['product_id' => Uuid::fromHexToBytes($id)]);

        static::assertSame([], $this->denied([$product, $own, $price]));
        static::assertSame(['product'], $this->denied([$product]), 'no visibility');
        static::assertSame(['product_visibility'], $this->denied([$product, $own, $other]), 'not in other channels');
    }

    public function testVariantsNeedAParentTheUserOwns(): void
    {
        $variant = fn (string $parent) => $this->insert($this->definition(ProductDefinition::class), Uuid::randomHex(), ['parent_id' => Uuid::fromHexToBytes($parent)]);

        static::assertSame([], $this->denied([$variant(self::PRODUCT_DE)]));
        static::assertSame(['product'], $this->denied([$variant(self::PRODUCT_SHARED)]));
    }

    public function testOwnChannelVisibilitiesOfSharedProductsCanChange(): void
    {
        $visibility = $this->definition(ProductVisibilityDefinition::class);

        static::assertSame([], $this->denied([$this->update($visibility, self::VISIBILITY_SHARED_DE, ['visibility' => 10])]));
        static::assertSame([], $this->denied([$this->delete($visibility, self::VISIBILITY_SHARED_DE)]));
        static::assertSame(['product_visibility'], $this->denied([$this->delete($visibility, self::VISIBILITY_SHARED_EN)]));
        static::assertSame(['product_visibility'], $this->denied([
            $this->insert($visibility, Uuid::randomHex(), ['product_id' => Uuid::fromHexToBytes(self::PRODUCT_EN), 'sales_channel_id' => Uuid::fromHexToBytes(Ids::DE)]),
        ]), 'hidden products stay hidden');
        static::assertSame([], $this->denied([
            $this->update($this->definition(ProductDefinition::class), self::PRODUCT_SHARED, ['updated_at' => '2026-11-10 12:00:00.000']),
        ]), 'touching a shared product through a nested write of its own visibility');
    }

    public function testReviewsOfOtherChannelsCanNotChange(): void
    {
        static::assertSame(['product_review'], $this->denied([$this->update($this->definition(ProductReviewDefinition::class), self::REVIEW_EN, ['status' => 1])]));
    }

    public function testOnlySettingsOfTheUsersChannelsCanChange(): void
    {
        $config = $this->definition(SystemConfigDefinition::class);

        $cart = ['configuration_key' => 'core.cart.maxQuantity'];

        static::assertSame([], $this->denied([$this->update($config, self::CONFIG_DE, ['configuration_value' => '{}'])]));
        static::assertSame(['system_config'], $this->denied([$this->update($config, self::CONFIG_EN, ['configuration_value' => '{}'])]));
        static::assertSame(['system_config'], $this->denied([$this->delete($config, self::CONFIG_ALL)]));
        static::assertSame([], $this->denied([$this->insert($config, Uuid::randomHex(), $cart + ['sales_channel_id' => Uuid::fromHexToBytes(Ids::DE)])]));
        static::assertSame(['system_config'], $this->denied([$this->insert($config, Uuid::randomHex(), $cart + ['sales_channel_id' => null])]));
        static::assertSame(['system_config'], $this->denied([$this->update($config, self::CONFIG_DE, ['sales_channel_id' => Uuid::fromHexToBytes(Ids::EN)])]));
    }

    public function testOnlySettingsOfThePresetPagesCanChange(): void
    {
        $config = $this->definition(SystemConfigDefinition::class);
        $de = ['sales_channel_id' => Uuid::fromHexToBytes(Ids::DE)];

        static::assertSame(['system_config'], $this->denied([$this->insert($config, Uuid::randomHex(), $de + ['configuration_key' => 'core.mailerSettings.password'])]));
        static::assertSame(['system_config'], $this->denied([$this->insert($config, Uuid::randomHex(), $de + ['configuration_key' => 'SwagPayPal.settings.clientSecret'])]));
        static::assertSame(['system_config'], $this->denied([$this->update($config, self::CONFIG_DE_LISTING, ['configuration_value' => '{}'])]));
    }

    public function testOnlyLandingPagesOfTheUsersChannelsCanChange(): void
    {
        $landing = $this->definition(LandingPageDefinition::class);
        $mapping = $this->definition(LandingPageSalesChannelDefinition::class);
        $live = Uuid::fromHexToBytes(Defaults::LIVE_VERSION);
        $map = fn (string $page, string $channel) => new InsertCommand($mapping, [], ['landing_page_id' => Uuid::fromHexToBytes($page), 'landing_page_version_id' => $live, 'sales_channel_id' => Uuid::fromHexToBytes($channel)], $this->existence('landing_page_sales_channel', false), '');

        static::assertSame([], $this->denied([$this->update($landing, self::LANDING_DE, ['active' => 1])]));
        static::assertSame(['landing_page'], $this->denied([$this->update($landing, self::LANDING_SHARED, ['active' => 1])]));
        static::assertSame(['landing_page'], $this->denied([$this->delete($landing, self::LANDING_SHARED)]));
        static::assertSame(['landing_page_sales_channel'], $this->denied([$map(self::LANDING_DE, Ids::EN)]));

        $new = Uuid::randomHex();
        static::assertSame([], $this->denied([$this->insert($landing, $new, ['active' => 1]), $map($new, Ids::DE)]));
        static::assertSame(['landing_page_sales_channel'], $this->denied([$this->insert($landing, $new, ['active' => 1]), $map($new, Ids::EN)]));

        // the administration creates a landing page with its translation
        $translation = new InsertCommand($this->definition(LandingPageTranslationDefinition::class), ['name' => 'x'], ['landing_page_id' => Uuid::fromHexToBytes($new), 'landing_page_version_id' => $live, 'language_id' => Uuid::fromHexToBytes(Defaults::LANGUAGE_SYSTEM)], $this->existence('landing_page_translation', false), '');
        static::assertSame([], $this->denied([$this->insert($landing, $new, ['active' => 1]), $translation, $map($new, Ids::DE)]));
    }

    public function testWhatAChannelOffersOnlyChangesForTheUsersChannels(): void
    {
        $country = $this->definition(SalesChannelCountryDefinition::class);
        $key = fn (string $channel) => ['sales_channel_id' => Uuid::fromHexToBytes($channel), 'country_id' => Uuid::fromHexToBytes('0190000000000000000000000000c001')];
        $insert = fn (string $channel) => new InsertCommand($country, [], $key($channel), $this->existence('sales_channel_country', false), '');
        $delete = fn (string $channel) => new DeleteCommand($country, $key($channel), $this->existence('sales_channel_country', true));

        static::assertSame([], $this->denied([$insert(Ids::DE), $delete(Ids::DE)]));
        static::assertSame(['sales_channel_country', 'sales_channel_country'], $this->denied([$insert(Ids::EN), $delete(Ids::EN)]));
    }

    public function testAnalyticsOfOtherChannelsCanNotChange(): void
    {
        $analytics = $this->definition(SalesChannelAnalyticsDefinition::class);

        static::assertSame([], $this->denied([$this->update($analytics, self::ANALYTICS_DE, ['active' => 1])]));
        static::assertSame(['sales_channel_analytics'], $this->denied([$this->update($analytics, self::ANALYTICS_EN, ['active' => 1])]));
        static::assertSame([], $this->denied([$this->insert($analytics, Uuid::randomHex(), ['active' => 1])]));
    }

    public function testReviewSummariesOfOtherChannelsCanNotChange(): void
    {
        if (!class_exists(ProductReviewSummaryDefinition::class)) {
            static::markTestSkipped('Shopware Commercial is not installed.');
        }
        $summary = $this->definition(ProductReviewSummaryDefinition::class); // @phpstan-ignore argument.type (unknown without Shopware Commercial)

        static::assertSame([], $this->denied([$this->update($summary, self::CONFIG_DE, ['visible' => 1])]));
        static::assertSame(['product_review_summary'], $this->denied([$this->update($summary, self::CONFIG_EN, ['visible' => 1])]));
        static::assertSame(['product_review_summary'], $this->denied([$this->insert($summary, Uuid::randomHex(), ['sales_channel_id' => Uuid::fromHexToBytes(Ids::EN)])]));
    }

    public function testOnlyNewRulesAndNoPaymentMethods(): void
    {
        $rule = Uuid::randomHex();
        $condition = fn (string $ruleId) => $this->insert($this->definition(RuleConditionDefinition::class), Uuid::randomHex(), ['rule_id' => Uuid::fromHexToBytes($ruleId)]);

        static::assertSame([], $this->denied([$this->insert($this->definition(RuleDefinition::class), $rule, ['name' => 'x']), $condition($rule)]));
        static::assertSame(['rule'], $this->denied([$this->update($this->definition(RuleDefinition::class), $rule, ['name' => 'y'])]));
        static::assertSame(['rule_condition'], $this->denied([$condition($rule)]));
        static::assertSame(['payment_method'], $this->denied([$this->update($this->definition(PaymentMethodDefinition::class), Uuid::randomHex(), ['active' => 0])]));
    }

    public function testProductSortingsApplyToAllChannels(): void
    {
        static::assertSame(['product_sorting'], $this->denied([$this->update($this->definition(ProductSortingDefinition::class), Uuid::randomHex(), ['priority' => 1])]));
    }

    public function testCurrenciesApplyToAllChannels(): void
    {
        $records = ['currency' => ['id'], 'currency_translation' => ['currency_id', 'language_id'], 'currency_country_rounding' => ['id']];
        foreach ($records as $entity => $key) {
            foreach ([InsertCommand::class, UpdateCommand::class, DeleteCommand::class] as $class) {
                $command = $this->mocked($class, $entity, array_fill_keys($key, Uuid::randomHex()), ['factor' => 1]);
                static::assertSame([$entity], $this->denied([$command]), $entity . ' ' . $class);
                static::assertSame([], $this->denied([$command], Ids::context(Ids::FREE_USER)), $entity . ' ' . $class . ' unrestricted');
            }
        }

        // what a channel offers stays the channel's: its own currencies can still be chosen
        $offer = fn (string $channel) => $this->mocked(InsertCommand::class, 'sales_channel_currency', ['sales_channel_id' => $channel, 'currency_id' => Uuid::randomHex()]);
        static::assertSame([], $this->denied([$offer(Ids::DE)]));
        static::assertSame(['sales_channel_currency'], $this->denied([$offer(Ids::EN)]));
    }

    public function testUnrestrictedUsersAreNotChecked(): void
    {
        static::assertSame([], $this->denied([$this->delete($this->definition(OrderDefinition::class), self::ORDER_EN)], Ids::context(Ids::FREE_USER)));
    }

    /**
     * @param list<WriteCommand> $commands
     *
     * @return list<string> entities of the refused commands
     */
    private function denied(array $commands, ?Context $context = null): array
    {
        $event = new PreWriteValidationEvent(WriteContext::createFromContext($context ?? Ids::context()), $commands);
        $this->guard()->onPreWrite($event);

        $entities = [];
        foreach ($event->getExceptions()->getExceptions() as $exception) {
            static::assertInstanceOf(ChannelScopeException::class, $exception);
            $entities[] = $exception->getParameters()['entity'];
        }

        return $entities;
    }

    private function guard(?CheckedDeletes $checked = null): WriteGuardSubscriber
    {
        $lookup = new StaticScopeLookup(
            orders: [self::ORDER_DE => Ids::DE, self::ORDER_EN => Ids::EN],
            children: [self::ITEM_DE => self::ORDER_DE, self::ITEM_EN => self::ORDER_EN],
            customers: [
                self::CUSTOMER_DE => ['salesChannelId' => Ids::DE, 'boundSalesChannelId' => null],
                self::CUSTOMER_EN => ['salesChannelId' => Ids::EN, 'boundSalesChannelId' => null],
                self::CUSTOMER_EN_BOUND_DE => ['salesChannelId' => Ids::EN, 'boundSalesChannelId' => Ids::DE],
                self::CUSTOMER_EN_ORDERED_DE => ['salesChannelId' => Ids::EN, 'boundSalesChannelId' => null],
            ],
            customerOrders: [self::CUSTOMER_EN_ORDERED_DE => [Ids::EN, Ids::DE], self::CUSTOMER_EN => [Ids::EN]],
            addresses: [self::ADDRESS_EN => self::CUSTOMER_EN],
            parents: [self::RECOVERY_EN => self::CUSTOMER_EN, self::ASSIGNED_DE => self::CROSS_SELLING_DE, self::ASSIGNED_SHARED => self::CROSS_SELLING_SHARED],
            products: [self::PRODUCT_DE => [Ids::DE], self::PRODUCT_SHARED => [Ids::DE, Ids::EN], self::PRODUCT_EN => [Ids::EN]],
            productChildren: [self::PRICE_SHARED => self::PRODUCT_SHARED, self::CROSS_SELLING_DE => self::PRODUCT_DE, self::CROSS_SELLING_SHARED => self::PRODUCT_SHARED],
            channelRecords: [
                self::VISIBILITY_SHARED_DE => ['product' => self::PRODUCT_SHARED, 'channel' => Ids::DE],
                self::VISIBILITY_SHARED_EN => ['product' => self::PRODUCT_SHARED, 'channel' => Ids::EN],
            ],
            reviews: [self::REVIEW_EN => Ids::EN],
            settings: [
                self::CONFIG_DE => Ids::DE, self::CONFIG_EN => Ids::EN, self::CONFIG_ALL => '', self::CONFIG_DE_LISTING => Ids::DE,
                self::NUMBER_RANGE_DE => Ids::DE, self::NUMBER_RANGE_EN => Ids::EN, self::DOCUMENT_CONFIG_ALL => '', self::DOCUMENT_CONFIG_DE => Ids::DE,
            ],
            analytics: [self::ANALYTICS_DE => [Ids::DE], self::ANALYTICS_EN => [Ids::EN]],
            themes: [self::THEME_DE => [Ids::DE], self::THEME_EN => [Ids::EN], self::THEME_SHARED => [Ids::DE, Ids::EN], self::THEME_DE_CHILD => [Ids::DE]],
            landingPages: [self::LANDING_DE => [Ids::DE], self::LANDING_SHARED => [Ids::DE, Ids::EN]],
            configKeys: [
                self::CONFIG_DE => 'core.cart.maxQuantity',
                self::CONFIG_EN => 'core.cart.maxQuantity',
                self::CONFIG_ALL => 'core.cart.maxQuantity',
                self::CONFIG_DE_LISTING => 'core.listing.productsPerPage',
            ],
        );

        return new WriteGuardSubscriber(Ids::scope(), $lookup, null, null, $checked);
    }

    /**
     * The definition of document_base_config_sales_channel: its namespace changed in Shopware 6.7.16.
     *
     * @return class-string<EntityDefinition>
     */
    private static function documentSettings(): string
    {
        foreach (['DocumentV2', 'Document'] as $namespace) {
            $class = 'Shopware\\Core\\Checkout\\' . $namespace . '\\Aggregate\\DocumentBaseConfigSalesChannel\\DocumentBaseConfigSalesChannelDefinition';
            // @phpstan-ignore function.alreadyNarrowedType (true on 6.7.16 and newer, where the class moved; false on 6.7.14 for DocumentV2)
            if (is_subclass_of($class, EntityDefinition::class)) {
                return $class;
            }
        }
        static::fail('no definition of document_base_config_sales_channel');
    }

    /**
     * @param class-string<EntityDefinition> $class
     */
    private function definition(string $class): EntityDefinition
    {
        static $registry = null;
        /** @var list<class-string<EntityDefinition>> $definitions Commercial's review summary definition is optional */
        $definitions = [
            OrderDefinition::class, OrderLineItemDefinition::class, OrderTagDefinition::class, CustomerTagDefinition::class, CustomerDefinition::class, CustomerAddressDefinition::class, CustomerRecoveryDefinition::class, SalesChannelDefinition::class, AclRoleSalesChannelDefinition::class, ProductDefinition::class, ProductPriceDefinition::class, ProductVisibilityDefinition::class, ProductReviewDefinition::class, SystemConfigDefinition::class, ProductSortingDefinition::class, LandingPageDefinition::class, LandingPageTranslationDefinition::class, LandingPageSalesChannelDefinition::class, SalesChannelCountryDefinition::class, SalesChannelAnalyticsDefinition::class, RuleDefinition::class, RuleConditionDefinition::class, PaymentMethodDefinition::class,
            ProductCategoryTreeDefinition::class, ProductStreamMappingDefinition::class, ProductCrossSellingDefinition::class, ProductCrossSellingAssignedProductsDefinition::class, ProductCrossSellingTranslationDefinition::class,
            PromotionPersonaCustomerDefinition::class, NumberRangeSalesChannelDefinition::class, self::documentSettings(), CustomerGroupRegistrationSalesChannelDefinition::class,
            ...(class_exists(ProductReviewSummaryDefinition::class) ? [ProductReviewSummaryDefinition::class] : []),
        ];
        $registry ??= new StaticDefinitionInstanceRegistry(
            $definitions,
            Validation::createValidator(),
            $this->createMock(EntityWriteGatewayInterface::class),
        );

        return $registry->get($class);
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function insert(EntityDefinition $definition, string $id, array $payload): InsertCommand
    {
        return new InsertCommand($definition, $payload, $this->key($id), $this->existence($definition->getEntityName(), false), '');
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function update(EntityDefinition $definition, string $id, array $payload): UpdateCommand
    {
        return new UpdateCommand($definition, $payload, $this->key($id), $this->existence($definition->getEntityName(), true), '');
    }

    /**
     * An insert or delete of a mapping row (order_tag, customer_tag): its primary key holds both ids.
     *
     * @param class-string<EntityDefinition> $class
     * @param array<string, string>          $ids    column => hex id
     */
    private function assign(string $class, array $ids, bool $delete = false): WriteCommand
    {
        $definition = $this->definition($class);
        $key = array_map(static fn (string $id) => Uuid::fromHexToBytes($id), $ids);
        if (isset($ids['order_id'])) {
            $key['order_version_id'] = Uuid::fromHexToBytes(Defaults::LIVE_VERSION);
        }

        return $delete
            ? new DeleteCommand($definition, $key, $this->existence($definition->getEntityName(), true))
            : new InsertCommand($definition, $key, $key, $this->existence($definition->getEntityName(), false), '');
    }

    /**
     * A command of an entity the test registry doesn't hold (Storefront's themes aren't in every test setup).
     *
     * @param class-string<WriteCommand> $class
     * @param array<string, string> $primaryKey hex
     * @param array<string, mixed> $payload
     */
    private function mocked(string $class, string $entity, array $primaryKey, array $payload = []): WriteCommand
    {
        $key = array_map(static fn (string $id) => Uuid::fromHexToBytes($id), $primaryKey);
        $command = $this->createMock($class);
        $command->method('getEntityName')->willReturn($entity);
        $command->method('getPrimaryKey')->willReturn($key);
        $command->method('getPayload')->willReturn($class === DeleteCommand::class ? [] : $payload + $key);

        return $command;
    }

    private function delete(EntityDefinition $definition, string $id): DeleteCommand
    {
        return new DeleteCommand($definition, $this->key($id), $this->existence($definition->getEntityName(), true));
    }

    /**
     * @return array<string, string>
     */
    private function key(string $id): array
    {
        return ['id' => Uuid::fromHexToBytes($id), 'version_id' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)];
    }

    private function existence(string $entity, bool $exists): EntityExistence
    {
        return new EntityExistence($entity, [], $exists, false, false, []);
    }
}
