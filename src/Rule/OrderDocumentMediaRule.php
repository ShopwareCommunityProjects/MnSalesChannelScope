<?php declare(strict_types=1);

namespace Mn\SalesChannelScope\Rule;

use Mn\SalesChannelScope\Write\ScopeLookup;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\AndFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsAnyFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\Filter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\OrFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Command\InsertCommand;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Command\WriteCommand;

/**
 * Media records that are the file of an order document follow the order,
 * like the document itself: visible and changeable only when the order
 * belongs to one of the user's sales channels. Other media records (product
 * images, layouts, …) apply to all channels and stay as they are.
 *
 * A document finds its file through document_file (since Shopware 6.7.14)
 * and through its own columns document_media_file_id and
 * document_a11y_media_file_id (older documents, uploads).
 *
 * Writes: a document's file, its translations, tags and thumbnails only
 * for the user's orders; a document or document file of the user's can't take another
 * channel's document file.
 *
 * @internal a built-in rule; it may become stricter in any version
 */
final class OrderDocumentMediaRule implements ReadRule, WriteRule
{
    /** entity => path to the media record */
    public const READ = ['media' => '', 'media_translation' => 'media.', 'media_thumbnail' => 'media.'];

    /** Records of a media record (its translations, its tags), keyed by media_id. */
    public const MEDIA_CHILDREN = ['media_translation', 'media_tag'];

    /** Columns that point a document or document file to its media record. */
    private const MEDIA_COLUMNS = [
        'document_file' => ['media_id'],
        'document' => ['document_media_file_id', 'document_a11y_media_file_id'],
    ];

    public function __construct(private readonly ScopeLookup $lookup)
    {
    }

    public function readFilter(string $entity, array $salesChannelIds): ?Filter
    {
        $prefix = self::READ[$entity] ?? null;
        if ($prefix === null) {
            return null;
        }

        // each link: no document there, or the document's order is the user's
        $filters = [];
        foreach (['documentFile.document.' => 'documentFile.id', 'documents.' => 'documents.id', 'a11yDocuments.' => 'a11yDocuments.id'] as $path => $id) {
            $filters[] = new OrFilter([
                new EqualsFilter($prefix . $id, null),
                new EqualsAnyFilter($prefix . $path . 'order.salesChannelId', $salesChannelIds),
            ]);
        }

        return new AndFilter($filters);
    }

    public function deny(WriteCommand $command, WriteScope $scope): ?string
    {
        $entity = $command->getEntityName();
        $primaryKey = $command->getPrimaryKey();

        if ($entity === 'media' && !$command instanceof InsertCommand) {
            return $this->denyMedia($primaryKey['id'] ?? null, $scope);
        }
        if (\in_array($entity, self::MEDIA_CHILDREN, true)) {
            return $this->denyMedia($primaryKey['media_id'] ?? $command->getPayload()['media_id'] ?? null, $scope);
        }
        if ($entity === 'media_thumbnail') {
            $id = $primaryKey['id'] ?? null;
            $stored = !$command instanceof InsertCommand && \is_string($id) ? $this->lookup->parentOf($entity, 'media_id', $id) : null;

            return $this->denyMedia($stored, $scope) ?? $this->denyMedia($command->getPayload()['media_id'] ?? null, $scope);
        }

        foreach (self::MEDIA_COLUMNS[$entity] ?? [] as $column) {
            $mediaId = $command->getPayload()[$column] ?? null;
            if ($mediaId !== null && $this->denyMedia($mediaId, $scope) !== null) {
                return 'the file is a document of another sales channel\'s order';
            }
        }

        return null;
    }

    private function denyMedia(mixed $mediaId, WriteScope $scope): ?string
    {
        if (!\is_string($mediaId) || \strlen($mediaId) !== 16) {
            return null;
        }
        $channels = $this->lookup->mediaOrderChannels($mediaId);

        return $channels === [] || $scope->ownsAll($channels) ? null : 'the file is a document of another sales channel\'s order';
    }
}
