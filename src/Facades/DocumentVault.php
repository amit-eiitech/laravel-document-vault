<?php

namespace Eii\DocumentVault\Facades;

use Illuminate\Support\Facades\Facade;

/** @method static \Eii\DocumentVault\Models\DocumentVersion archive(object $document, string $contents, string $type, ?string $filename = null, array $snapshot = [], array $metadata = [], ?int $userId = null, bool $forceRevision = false) */
/** @method static bool softDeleteArchive(object $document, string $type) */
/** @method static bool softDeleteRevision(object $document, string $type, int $revision) */
/** @method static int purgeDeletedVersions(int $olderThanDays) */
/** @method static bool forceDeleteArchive(object $document, string $type) */
/** @method static bool forceDeleteRevision(object $document, string $type, int $revision) */
/** @method static bool forceDeleteArchiveQueued(object $document, string $type) */
/** @method static bool forceDeleteRevisionQueued(object $document, string $type, int $revision) */
/** @method static bool queueForceDeleteArchive(object $document, string $type) */
/** @method static bool queueForceDeleteRevision(object $document, string $type, int $revision) */
class DocumentVault extends Facade
{
    protected static function getFacadeAccessor(): string { return 'eii.document-vault'; }
}
