<?php

namespace Eii\DocumentVault\Jobs;

use Eii\DocumentVault\Models\DocumentArchive;
use Eii\DocumentVault\Models\DocumentVersion;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ForceDeleteArchivedDocument implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function __construct(
        private readonly int $archiveId,
        private readonly ?int $revisionId = null,
    ) {}

    public function handle(): void
    {
        if ($this->revisionId !== null) {
            $this->forceDeleteRevision();

            return;
        }

        $this->forceDeleteArchive();
    }

    private function forceDeleteRevision(): void
    {
        $version = DocumentVersion::withTrashed()->find($this->revisionId);
        if (! $version) {
            return;
        }

        $archive = DocumentArchive::withTrashed()->find($version->archive_id);
        $this->deleteStoredFile($version);

        DB::transaction(function () use ($archive, $version): void {
            $version->forceDelete();

            if (! $archive) {
                return;
            }

            $latest = $archive->versions()->orderByDesc('revision')->first();
            $archive->forceFill(['latest_version_id' => $latest?->getKey()])->save();

            if (! $latest && ! $archive->versions()->exists()) {
                $archive->forceDelete();
            }
        });
    }

    private function forceDeleteArchive(): void
    {
        $archive = DocumentArchive::withTrashed()->find($this->archiveId);
        if (! $archive) {
            return;
        }

        foreach (DocumentVersion::withTrashed()->where('archive_id', $archive->id)->get() as $version) {
            $this->deleteStoredFile($version);
        }

        DB::transaction(function () use ($archive): void {
            foreach (DocumentVersion::withTrashed()->where('archive_id', $archive->id)->get() as $version) {
                $version->forceDelete();
            }

            $archive->forceDelete();
        });
    }

    private function deleteStoredFile(DocumentVersion $version): void
    {
        Storage::disk($version->disk)->delete($version->file_path);
    }
}
