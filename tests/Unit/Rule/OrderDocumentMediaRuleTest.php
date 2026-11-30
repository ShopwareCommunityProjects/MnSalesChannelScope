<?php declare(strict_types=1);

namespace Mn\SalesChannelScope\Tests\Unit\Rule;

use Mn\SalesChannelScope\Rule\OrderDocumentMediaRule;
use Mn\SalesChannelScope\Rule\WriteScope;
use Mn\SalesChannelScope\Tests\Ids;
use Mn\SalesChannelScope\Tests\StaticScopeLookup;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\AndFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsAnyFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\OrFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Command\DeleteCommand;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Command\InsertCommand;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Command\UpdateCommand;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Command\WriteCommand;
use Shopware\Core\Framework\Uuid\Uuid;

#[CoversClass(OrderDocumentMediaRule::class)]
class OrderDocumentMediaRuleTest extends TestCase
{
    private const OWN_DOCUMENT_FILE = '0190cccccccccccccccccccccccccc01';
    private const FOREIGN_DOCUMENT_FILE = '0190cccccccccccccccccccccccccc02';
    private const PRODUCT_IMAGE = '0190cccccccccccccccccccccccccc03';
    private const OWN_THUMBNAIL = '0190cccccccccccccccccccccccccc11';
    private const FOREIGN_THUMBNAIL = '0190cccccccccccccccccccccccccc12';

    public function testDocumentFilesAreReadThroughTheirOrder(): void
    {
        $filter = $this->rule()->readFilter('media_translation', [Ids::DE]);

        static::assertEquals(new AndFilter([
            new OrFilter([new EqualsFilter('media.documentFile.id', null), new EqualsAnyFilter('media.documentFile.document.order.salesChannelId', [Ids::DE])]),
            new OrFilter([new EqualsFilter('media.documents.id', null), new EqualsAnyFilter('media.documents.order.salesChannelId', [Ids::DE])]),
            new OrFilter([new EqualsFilter('media.a11yDocuments.id', null), new EqualsAnyFilter('media.a11yDocuments.order.salesChannelId', [Ids::DE])]),
        ]), $filter, 'media without a document stays visible');
        static::assertInstanceOf(AndFilter::class, $this->rule()->readFilter('media', [Ids::DE]));
        static::assertNull($this->rule()->readFilter('document', [Ids::DE]));
    }

    public function testOnlyDocumentFilesOfOwnOrdersChange(): void
    {
        static::assertNull($this->deny(UpdateCommand::class, 'media', ['id' => self::OWN_DOCUMENT_FILE], ['private' => 0]));
        static::assertNotNull($this->deny(UpdateCommand::class, 'media', ['id' => self::FOREIGN_DOCUMENT_FILE], ['private' => 0]));
        static::assertNotNull($this->deny(DeleteCommand::class, 'media', ['id' => self::FOREIGN_DOCUMENT_FILE]));
        static::assertNotNull($this->deny(UpdateCommand::class, 'media_translation', ['media_id' => self::FOREIGN_DOCUMENT_FILE, 'language_id' => Uuid::randomHex()], ['title' => 'x']));
        static::assertNotNull($this->deny(InsertCommand::class, 'media_translation', ['media_id' => self::FOREIGN_DOCUMENT_FILE, 'language_id' => Uuid::randomHex()], ['title' => 'x']));
        static::assertNull($this->deny(UpdateCommand::class, 'media_translation', ['media_id' => self::OWN_DOCUMENT_FILE, 'language_id' => Uuid::randomHex()], ['title' => 'x']));
    }

    public function testTagsAndThumbnailsOfDocumentFilesFollowTheOrder(): void
    {
        $tag = fn (string $media) => ['media_id' => $media, 'tag_id' => Uuid::randomHex()];
        static::assertNotNull($this->deny(InsertCommand::class, 'media_tag', $tag(self::FOREIGN_DOCUMENT_FILE), ['media_id' => Uuid::fromHexToBytes(self::FOREIGN_DOCUMENT_FILE)]));
        static::assertNotNull($this->deny(DeleteCommand::class, 'media_tag', $tag(self::FOREIGN_DOCUMENT_FILE)));
        static::assertNull($this->deny(InsertCommand::class, 'media_tag', $tag(self::OWN_DOCUMENT_FILE)));
        static::assertNull($this->deny(InsertCommand::class, 'media_tag', $tag(self::PRODUCT_IMAGE)));

        static::assertNotNull($this->deny(UpdateCommand::class, 'media_thumbnail', ['id' => self::FOREIGN_THUMBNAIL], ['custom_fields' => '{}']));
        static::assertNotNull($this->deny(DeleteCommand::class, 'media_thumbnail', ['id' => self::FOREIGN_THUMBNAIL]));
        static::assertNotNull($this->deny(InsertCommand::class, 'media_thumbnail', ['id' => Uuid::randomHex()], ['media_id' => Uuid::fromHexToBytes(self::FOREIGN_DOCUMENT_FILE)]));
        static::assertNotNull($this->deny(UpdateCommand::class, 'media_thumbnail', ['id' => self::OWN_THUMBNAIL], ['media_id' => Uuid::fromHexToBytes(self::FOREIGN_DOCUMENT_FILE)]), 'moved to another channel\'s document file');
        static::assertNull($this->deny(UpdateCommand::class, 'media_thumbnail', ['id' => self::OWN_THUMBNAIL], ['custom_fields' => '{}']));
        static::assertInstanceOf(AndFilter::class, $this->rule()->readFilter('media_thumbnail', [Ids::DE]));
    }

    public function testOtherMediaStaysAsItIs(): void
    {
        static::assertNull($this->deny(UpdateCommand::class, 'media', ['id' => self::PRODUCT_IMAGE], ['title' => 'x']));
        static::assertNull($this->deny(InsertCommand::class, 'media', ['id' => Uuid::randomHex()], ['private' => 1]));
    }

    public function testDocumentsCanNotTakeAnotherChannelsDocumentFile(): void
    {
        $file = fn (string $media) => ['media_id' => Uuid::fromHexToBytes($media)];
        static::assertNotNull($this->deny(InsertCommand::class, 'document_file', ['id' => Uuid::randomHex()], $file(self::FOREIGN_DOCUMENT_FILE)));
        static::assertNull($this->deny(InsertCommand::class, 'document_file', ['id' => Uuid::randomHex()], $file(self::OWN_DOCUMENT_FILE)));
        static::assertNotNull($this->deny(UpdateCommand::class, 'document', ['id' => Uuid::randomHex()], ['document_a11y_media_file_id' => Uuid::fromHexToBytes(self::FOREIGN_DOCUMENT_FILE)]));
        static::assertNull($this->deny(UpdateCommand::class, 'document', ['id' => Uuid::randomHex()], ['document_media_file_id' => Uuid::fromHexToBytes(self::PRODUCT_IMAGE)]));
    }

    private function rule(): OrderDocumentMediaRule
    {
        return new OrderDocumentMediaRule(new StaticScopeLookup(parents: [self::OWN_THUMBNAIL => self::OWN_DOCUMENT_FILE, self::FOREIGN_THUMBNAIL => self::FOREIGN_DOCUMENT_FILE], mediaOrders: [
            self::OWN_DOCUMENT_FILE => [Ids::DE],
            self::FOREIGN_DOCUMENT_FILE => [Ids::EN],
        ]));
    }

    /**
     * @param class-string<WriteCommand> $class
     * @param array<string, string> $primaryKey hex
     * @param array<string, mixed> $payload
     */
    private function deny(string $class, string $entity, array $primaryKey, array $payload = []): ?string
    {
        $command = $this->createMock($class);
        $command->method('getEntityName')->willReturn($entity);
        $command->method('getPrimaryKey')->willReturn(array_map(static fn (string $id) => Uuid::fromHexToBytes($id), $primaryKey));
        $command->method('getPayload')->willReturn($payload);

        return $this->rule()->deny($command, new WriteScope([Ids::DE], [$command], Ids::context()));
    }
}
