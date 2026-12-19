<?php

namespace Eii\DocumentVault\Services;

use Eii\DocumentVault\Models\DocumentArchive;
use Eii\DocumentVault\Models\DocumentVersion;
use Eii\DocumentVault\Models\DocumentShare;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Illuminate\Support\Carbon;
use Eii\DocumentVault\Jobs\ForceDeleteArchivedDocument;

class ArchiveManager
{
    public function archive(object $document, string $contents, string $type, ?string $filename = null, array $snapshot = [], array $metadata = [], ?int $userId = null): DocumentVersion
    {
        if (! method_exists($document, 'getKey') || ! method_exists($document, 'getMorphClass')) throw new InvalidArgumentException('Document must be an Eloquent model.');
        $disk = config('document-vault.disk', 'local');
        $filename ??= Str::uuid().'.pdf';
        $filename = basename($filename);
        $checksum = hash('sha256', $contents);
        $encrypted = (bool) config('document-vault.encrypt', true);
        $encryptionMetadata = [];
        $storedContents = $contents;
        if ($encrypted) {
            $result = app(EncryptionManager::class)->encrypt($contents);
            $storedContents = $result['contents'];
            $encryptionMetadata = $result['metadata'];
        }

        return DB::transaction(function () use ($document, $contents, $type, $filename, $snapshot, $metadata, $userId, $disk, $checksum, $encrypted, $encryptionMetadata, $storedContents) {
            $archiveClass = config('document-vault.models.archive', DocumentArchive::class);
            $archive = $archiveClass::query()->where('documentable_type', $document->getMorphClass())->where('documentable_id', $document->getKey())->where('document_type', $type)->lockForUpdate()->first();
            if (! $archive) {
                $archive = $archiveClass::create(['documentable_type' => $document->getMorphClass(), 'documentable_id' => $document->getKey(), 'document_type' => $type, 'metadata' => []]);
                $archive = $archiveClass::query()->whereKey($archive->getKey())->lockForUpdate()->first();
            }
            $latestRevision = $archive->versions()->max('revision');
            $revision = $latestRevision === null ? 0 : ((int) $latestRevision) + 1;
            $generatedAt = now();
            $basePath = trim(config('document-vault.path', 'document-vault'), '/').'/'.Str::slug($type).'/'.$archive->getKey();
            $extension = pathinfo($filename, PATHINFO_EXTENSION) ?: 'pdf';
            $baseName = pathinfo($filename, PATHINFO_FILENAME);
            $storedName = sprintf('%s_R%d_%s.%s', $baseName, $revision, $generatedAt->format('Ymd-His'), $extension);
            $path = $basePath.'/'.$storedName.'.'.($encrypted ? 'enc' : 'bin');
            if (! Storage::disk($disk)->put($path, $storedContents)) {
                throw new \RuntimeException('Unable to write archived document to the configured storage disk.');
            }
            $versionClass = config('document-vault.models.version', DocumentVersion::class);
            $version = $versionClass::create([
                'archive_id' => $archive->getKey(), 'revision' => $revision, 'disk' => $disk, 'file_path' => $path,
                'original_filename' => $filename, 'mime_type' => $this->mimeType($filename), 'file_size' => strlen($contents),
                'checksum' => $checksum, 'encrypted' => $encrypted, 'encryption_metadata' => $encryptionMetadata,
                'snapshot' => $snapshot, 'metadata' => $metadata, 'generated_by' => $userId ?? auth()->id(), 'generated_at' => $generatedAt,
            ]);
            $archive->forceFill(['latest_version_id' => $version->getKey()])->save();
            return $version;
        });
    }

    public function latest(object $document, string $type): ?DocumentVersion
    {
        $archive = $this->findArchive($document, $type);
        return $archive?->latestVersion;
    }

    public function history(object $document, string $type)
    {
        return $this->findArchive($document, $type)?->versions()->orderByDesc('revision')->get() ?? collect();
    }

    public function revision(object $document, string $type, int $revision): ?DocumentVersion
    {
        return $this->findArchive($document, $type)?->versions()->where('revision', $revision)->first();
    }

    public function softDeleteArchive(object $document, string $type): bool
    {
        $archive = $this->findArchive($document, $type);
        if (! $archive) {
            return false;
        }

        return DB::transaction(function () use ($archive): bool {
            $archive->versions()->update(['deleted_at' => now()]);
            $archive->forceFill(['latest_version_id' => null])->save();
            $archive->delete();

            return true;
        });
    }

    public function softDeleteRevision(object $document, string $type, int $revision): bool
    {
        $archive = $this->findArchive($document, $type);
        $version = $archive?->versions()->where('revision', $revision)->first();
        if (! $version) {
            return false;
        }

        return DB::transaction(function () use ($archive, $version): bool {
            $version->delete();

            $latest = $archive->versions()->orderByDesc('revision')->first();
            $archive->forceFill(['latest_version_id' => $latest?->getKey()])->save();

            if (! $latest) {
                $archive->delete();
            }

            return true;
        });
    }

    public function forceDeleteArchive(object $document, string $type): bool
    {
        $archive = DocumentArchive::withTrashed()
            ->where('documentable_type', $document->getMorphClass())
            ->where('documentable_id', $document->getKey())
            ->where('document_type', $type)
            ->first();

        if (! $archive) {
            return false;
        }

        dispatch_sync(new ForceDeleteArchivedDocument($archive->getKey()));

        return true;
    }

    public function forceDeleteRevision(object $document, string $type, int $revision): bool
    {
        $archive = DocumentArchive::withTrashed()
            ->where('documentable_type', $document->getMorphClass())
            ->where('documentable_id', $document->getKey())
            ->where('document_type', $type)
            ->first();
        $version = $archive?->versions()->withTrashed()->where('revision', $revision)->first();

        if (! $version) {
            return false;
        }

        dispatch_sync(new ForceDeleteArchivedDocument($archive->getKey(), $version->getKey()));

        return true;
    }

    public function queueForceDeleteArchive(object $document, string $type): bool
    {
        $archive = DocumentArchive::withTrashed()
            ->where('documentable_type', $document->getMorphClass())
            ->where('documentable_id', $document->getKey())
            ->where('document_type', $type)
            ->first();

        if (! $archive) {
            return false;
        }

        dispatch(new ForceDeleteArchivedDocument($archive->getKey()));

        return true;
    }

    public function queueForceDeleteRevision(object $document, string $type, int $revision): bool
    {
        $archive = DocumentArchive::withTrashed()
            ->where('documentable_type', $document->getMorphClass())
            ->where('documentable_id', $document->getKey())
            ->where('document_type', $type)
            ->first();
        $version = $archive?->versions()->withTrashed()->where('revision', $revision)->first();

        if (! $version) {
            return false;
        }

        dispatch(new ForceDeleteArchivedDocument($archive->getKey(), $version->getKey()));

        return true;
    }

    /** @deprecated Use queueForceDeleteArchive() instead. */
    public function forceDeleteArchiveQueued(object $document, string $type): bool
    {
        return $this->queueForceDeleteArchive($document, $type);
    }

    /** @deprecated Use queueForceDeleteRevision() instead. */
    public function forceDeleteRevisionQueued(object $document, string $type, int $revision): bool
    {
        return $this->queueForceDeleteRevision($document, $type, $revision);
    }

    public function purgeDeletedVersions(int $olderThanDays): int
    {
        $cutoff = Carbon::now()->subDays($olderThanDays);
        $purged = 0;

        DocumentVersion::withTrashed()
            ->whereNotNull('deleted_at')
            ->where('deleted_at', '<=', $cutoff)
            ->eachById(function (DocumentVersion $version) use (&$purged): void {
                if (Storage::disk($version->disk)->exists($version->file_path)) {
                    Storage::disk($version->disk)->delete($version->file_path);
                }

                $version->forceDelete();
                $purged++;
            });

        DocumentArchive::withTrashed()
            ->whereNotNull('deleted_at')
            ->whereDoesntHave('versions')
            ->eachById(function (DocumentArchive $archive): void {
                $archive->forceDelete();
            });

        return $purged;
    }

    public function share(DocumentVersion $version, array $options = []): array
    {
        return DocumentShare::createForVersion($version, $options);
    }

    private function findArchive(object $document, string $type): ?DocumentArchive
    {
        return DocumentArchive::query()->where('documentable_type', $document->getMorphClass())->where('documentable_id', $document->getKey())->where('document_type', $type)->first();
    }

    private function mimeType(string $filename): string
    {
        return match (strtolower(pathinfo($filename, PATHINFO_EXTENSION))) { 'pdf' => 'application/pdf', 'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'doc' => 'application/msword', 'png' => 'image/png', 'jpg', 'jpeg' => 'image/jpeg', default => 'application/octet-stream' };
    }
}
