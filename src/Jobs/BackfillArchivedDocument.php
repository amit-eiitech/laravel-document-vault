<?php

namespace Eii\DocumentVault\Jobs;

use Eii\DocumentVault\Contracts\DocumentBackfillResolver;
use Eii\DocumentVault\Facades\DocumentVault;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class BackfillArchivedDocument implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    public array $backoff = [60, 300];

    public function __construct(
        private readonly string $modelClass,
        private readonly int|string $modelId,
        private readonly string $documentType,
        private readonly string $resolverClass,
        private readonly bool $force = false,
    ) {}

    /**
     * Resolve the model, generate its document contents, and archive it when
     * the checksum differs from the latest active revision.
     */
    public function handle(): void
    {
        /** @var Model|null $model */
        $model = $this->modelClass::query()->find($this->modelId);
        if (! $model) {
            return;
        }

        /** @var DocumentBackfillResolver $resolver */
        $resolver = app($this->resolverClass);

        if (! $this->force) {
            $latest = DocumentVault::latest($model, $this->documentType);

            if ($latest) {
                $snapshot = $resolver->snapshot($model);
                $metadata = array_merge($resolver->metadata($model), [
                    'backfill' => true,
                ]);
                $filename = $resolver->filename($model);

                if ($latest->original_filename === $filename
                    && $latest->snapshot === $snapshot
                    && $latest->metadata === $metadata) {
                    return;
                }
            }
        }

        $contents = $resolver->contents($model);

        DocumentVault::archive(
            document: $model,
            contents: $contents,
            type: $this->documentType,
            filename: $resolver->filename($model),
            snapshot: $resolver->snapshot($model),
            metadata: array_merge($resolver->metadata($model), [
                'backfill' => true,
            ]),
        );
    }
}
