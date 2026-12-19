<?php

namespace Eii\DocumentVault\Console\Commands;

use Eii\DocumentVault\Jobs\BackfillArchivedDocument;
use Illuminate\Console\Command;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class BackfillDocumentsCommand extends Command
{
    protected $signature = 'document-vault:backfill
        {model : Fully qualified model class name}
        {type : Document type, for example invoice or quotation}
        {--id= : Backfill one model ID}
        {--chunk= : Number of model IDs loaded per batch}
        {--limit= : Maximum number of models to process}
        {--queue= : Queue name; omit to use the configured default queue}
        {--service= : Optional fully qualified DocumentService class}
        {--dry-run : Show matching records without generating or archiving documents}
        {--force : Archive even when the document checksum matches the latest revision}
        {--force-revision : Alias for --force}
        {--sync : Generate and archive synchronously}';

    protected $description = 'Backfill archived documents for existing models';

    public function handle(): int
    {
        $modelClass = (string) $this->argument('model');
        $documentType = (string) $this->argument('type');

        if (! class_exists($modelClass)) {
            $this->error("Model class does not exist: {$modelClass}");

            return self::FAILURE;
        }

        if (! is_subclass_of($modelClass, Model::class)) {
            $this->error("{$modelClass} is not an Eloquent model.");

            return self::FAILURE;
        }

        $serviceClass = $this->option('service')
            ? (string) $this->option('service')
            : 'App\\Services\\'.class_basename($modelClass).'DocumentService';

        if (! class_exists($serviceClass)) {
            $this->error("DocumentService class does not exist: {$serviceClass}");

            return self::FAILURE;
        }

        try {
            app($serviceClass);
        } catch (\Throwable $exception) {
            $this->error("Unable to resolve {$serviceClass}: {$exception->getMessage()}");

            return self::FAILURE;
        }

        /** @var Model $modelInstance */
        $modelInstance = new $modelClass;
        /** @var Builder $query */
        $query = $modelClass::query();

        if ($this->option('id') !== null) {
            $query->whereKey($this->option('id'));
        }

        $chunkSize = max(1, (int) ($this->option('chunk') ?: config('document-vault.backfill.chunk', 100)));
        $limit = $this->option('limit') !== null ? max(0, (int) $this->option('limit')) : null;
        $total = 0;
        $archived = 0;
        $skipped = 0;
        $failed = 0;
        $dispatched = 0;
        $forceRevision = (bool) ($this->option('force') || $this->option('force-revision'));

        if ($limit === 0) {
            $this->warn('The backfill limit is zero. No records were processed.');
            $this->reportSummary(0, 0, 0, 0, 0);

            return self::SUCCESS;
        }

        $query->orderBy($modelInstance->getQualifiedKeyName())->chunkById($chunkSize, function ($models) use (
            &$total,
            &$archived,
            &$skipped,
            &$failed,
            &$dispatched,
            $limit,
            $modelClass,
            $documentType,
            $serviceClass,
            $forceRevision,
        ): bool {
            foreach ($models as $model) {
                if ($limit !== null && $total >= $limit) {
                    return false;
                }

                $total++;

                if ($this->option('dry-run')) {
                    $this->line("DRY RUN: {$modelClass} #{$model->getKey()}");

                    continue;
                }

                $job = new BackfillArchivedDocument(
                    modelClass: $modelClass,
                    modelId: $model->getKey(),
                    documentType: $documentType,
                    serviceClass: $serviceClass,
                    forceRevision: $forceRevision,
                );

                if ($this->option('sync')) {
                    try {
                        // The sync queue does not return the job's handle() result.
                        $result = app(Dispatcher::class)->dispatchNow($job);
                        if (($result['status'] ?? null) === 'skipped') {
                            $skipped++;
                        } elseif (($result['status'] ?? null) === 'archived') {
                            $archived++;
                        } else {
                            $failed++;
                            $this->error("Failed {$modelClass} #{$model->getKey()}: Unexpected backfill result.");
                        }
                    } catch (\Throwable $exception) {
                        $failed++;
                        $this->error("Failed {$modelClass} #{$model->getKey()}: {$exception->getMessage()}");
                    }

                    continue;
                }

                try {
                    if ($this->option('queue')) {
                        $job->onQueue((string) $this->option('queue'));
                    } elseif ($queue = config('document-vault.backfill.queue')) {
                        $job->onQueue((string) $queue);
                    }
                    dispatch($job);
                    $dispatched++;
                } catch (\Throwable $exception) {
                    $failed++;
                    $this->error("Failed to dispatch {$modelClass} #{$model->getKey()}: {$exception->getMessage()}");
                }
            }

            return $limit === null || $total < $limit;
        }, $modelInstance->getKeyName());

        $this->reportSummary($total, $archived, $skipped, $failed, $dispatched);

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }

    private function reportSummary(int $total, int $archived, int $skipped, int $failed, int $dispatched): void
    {
        $this->info('Document backfill complete.');
        $this->line("Total records found: {$total}");
        $this->line("Successfully archived: {$archived}");
        $this->line("Skipped identical content: {$skipped}");
        $this->line("Failed: {$failed}");
        $this->line("Dispatched to queue: {$dispatched}");
    }
}
