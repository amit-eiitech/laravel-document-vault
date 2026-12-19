<?php

namespace Eii\DocumentVault\Concerns;

use Eii\DocumentVault\Facades\DocumentVault;
use Eii\DocumentVault\Models\DocumentVersion;

trait HasDocumentArchive
{
    /**
     * Archive a generated document as an immutable revision.
     *
     * The first revision for this model and document type is R0. Each later
     * archive increments the revision number while preserving existing revisions.
     *
     * @param  string  $contents  Raw file contents, such as generated PDF bytes.
     * @param  string  $type  Stable document category, for example "invoice".
     * @param  string|null  $filename  Original download filename. A UUID filename is used when omitted.
     * @param  array<string, mixed>  $snapshot  Point-in-time data describing the source record.
     * @param  array<string, mixed>  $metadata  Optional application-specific archive metadata.
     * @param  int|null  $userId  User responsible for generating the archive. The authenticated user is used when omitted.
     * @param  bool  $forceRevision  Create a revision even when the contents match the latest revision.
     */
    public function archive(string $contents, string $type, ?string $filename = null, array $snapshot = [], array $metadata = [], ?int $userId = null, bool $forceRevision = false): DocumentVersion
    {
        return DocumentVault::archive($this, $contents, $type, $filename, $snapshot, $metadata, $userId, $forceRevision);
    }

    /**
     * Get the latest active archived revision for this model and document type.
     *
     * Soft-deleted archives and revisions are excluded. Returns null when no
     * active revision exists.
     */
    public function latestArchive(string $type): ?DocumentVersion
    {
        return DocumentVault::latest($this, $type);
    }

    /**
     * Get the active revision history for this model and document type.
     *
     * Soft-deleted archives and revisions are excluded. The result is ordered
     * from the highest revision number to the lowest.
     *
     * @return \Illuminate\Support\Collection<int, DocumentVersion>
     */
    public function archiveHistory(string $type)
    {
        return DocumentVault::history($this, $type);
    }

    /**
     * Get one active archived revision by its revision number.
     *
     * @param  string  $type  Stable document category, for example "invoice".
     * @param  int  $revision  Revision number, starting at 0.
     */
    public function archiveRevision(string $type, int $revision): ?DocumentVersion
    {
        return DocumentVault::revision($this, $type, $revision);
    }

    /**
     * Soft-delete the archive and all of its revisions.
     *
     * Files and database records remain until a configured cleanup job purges
     * them. Normal archive and history queries stop returning these records
     * immediately.
     *
     * @param  string  $type  Stable document category, for example "invoice".
     */
    public function softDeleteArchive(string $type): bool
    {
        return DocumentVault::softDeleteArchive($this, $type);
    }

    /**
     * Soft-delete one revision without affecting the other revisions.
     *
     * If the deleted revision is the latest one, the archive's latest revision
     * reference is updated to the highest remaining active revision.
     *
     * @param  string  $type  Stable document category, for example "invoice".
     * @param  int  $revision  Revision number to soft-delete.
     */
    public function softDeleteArchiveRevision(string $type, int $revision): bool
    {
        return DocumentVault::softDeleteRevision($this, $type, $revision);
    }

    /**
     * Immediately and permanently delete the archive and all of its revisions.
     *
     * This removes each stored file and all related vault database records.
     *
     * @param  string  $type  Stable document category, for example "invoice".
     */
    public function forceDeleteArchive(string $type): bool
    {
        return DocumentVault::forceDeleteArchive($this, $type);
    }

    /**
     * Immediately and permanently delete one revision.
     *
     * The stored file and revision database record are removed. Other revisions
     * remain unchanged.
     *
     * @param  string  $type  Stable document category, for example "invoice".
     * @param  int  $revision  Revision number to permanently delete.
     */
    public function forceDeleteArchiveRevision(string $type, int $revision): bool
    {
        return DocumentVault::forceDeleteRevision($this, $type, $revision);
    }

    /**
     * Queue permanent deletion of the archive and all of its revisions.
     *
     * @param  string  $type  Stable document category, for example "invoice".
     */
    public function queueForceDeleteArchive(string $type): bool
    {
        return DocumentVault::queueForceDeleteArchive($this, $type);
    }

    /**
     * Queue permanent deletion of one revision.
     *
     * @param  string  $type  Stable document category, for example "invoice".
     * @param  int  $revision  Revision number to permanently delete.
     */
    public function queueForceDeleteArchiveRevision(string $type, int $revision): bool
    {
        return DocumentVault::queueForceDeleteRevision($this, $type, $revision);
    }

    /** @deprecated Use archive() instead. */
    public function archiveDocument(string $contents, string $type, ?string $filename = null, array $snapshot = [], array $metadata = [], ?int $userId = null, bool $forceRevision = false): DocumentVersion
    {
        return $this->archive($contents, $type, $filename, $snapshot, $metadata, $userId, $forceRevision);
    }

    /** @deprecated Use latestArchive() instead. */
    public function latestArchivedDocument(string $type): ?DocumentVersion
    {
        return $this->latestArchive($type);
    }

    /** @deprecated Use archiveHistory() instead. */
    public function archivedDocumentHistory(string $type)
    {
        return $this->archiveHistory($type);
    }

    /** @deprecated Use archiveRevision() instead. */
    public function archivedDocumentRevision(string $type, int $revision): ?DocumentVersion
    {
        return $this->archiveRevision($type, $revision);
    }

    /** @deprecated Use softDeleteArchive() instead. */
    public function softDeleteArchivedDocument(string $type): bool
    {
        return $this->softDeleteArchive($type);
    }

    /** @deprecated Use softDeleteArchiveRevision() instead. */
    public function softDeleteArchivedDocumentRevision(string $type, int $revision): bool
    {
        return $this->softDeleteArchiveRevision($type, $revision);
    }

    /** @deprecated Use forceDeleteArchive() instead. */
    public function forceDeleteArchivedDocument(string $type): bool
    {
        return $this->forceDeleteArchive($type);
    }

    /** @deprecated Use forceDeleteArchiveRevision() instead. */
    public function forceDeleteArchivedDocumentRevision(string $type, int $revision): bool
    {
        return $this->forceDeleteArchiveRevision($type, $revision);
    }

    /** @deprecated Use queueForceDeleteArchive() instead. */
    public function forceDeleteArchivedDocumentQueued(string $type): bool
    {
        return $this->queueForceDeleteArchive($type);
    }

    /** @deprecated Use queueForceDeleteArchiveRevision() instead. */
    public function forceDeleteArchivedDocumentRevisionQueued(string $type, int $revision): bool
    {
        return $this->queueForceDeleteArchiveRevision($type, $revision);
    }
}
