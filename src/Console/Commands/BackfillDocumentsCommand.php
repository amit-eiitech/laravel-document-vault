<?php

namespace Eii\DocumentVault\Console\Commands;

use Eii\DocumentVault\Contracts\DocumentBackfillResolver;
use Eii\DocumentVault\Jobs\BackfillArchivedDocument;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

class BackfillDocumentsCommand extends Command
{
    protected $signature = 'document-vault:backfill
        {model : Fully qualified model class name}
        {type : Document type, for example invoice or quotation}
        {--id= : Backfill one model ID}
        {--chunk= : Number of model IDs loaded per batch}
        {--limit= : Maximum number of models to dispatch}
        {--queue= : Queue name; omit to use the configured default queue}
        {--dry-run : Show matching records without generating or dispatching documents}
        {--force : Archive even when the PDF checksum matches the latest revision}
        {--sync : Generate and archive synchronously}';

    protected $description = 'Backfill archived documents for existing models';

    public function handle(): int
    {
        $modelClass = (string) $this->argument('model');
        $documentType = (string) $this->argument('type');
        $resolverClass = config("document-vault.backfill.resolvers.{$modelClass}");

        if (! is_string($resolverClass) || ! class_exists($resolverClass)) {
            $this->error("No backfill resolver is configured for {$modelClass}.");

            return self::FAILURE;
        }

        if (! is_subclass_of($modelClass, \Illuminate\Database\Eloquent\Model::class)) {
            $this->error("{$modelClass} is not an Eloquent model.");

            return self::FAILURE;
        }

        /** @var DocumentBackfillResolver $resolver */
        $resolver = app($resolverClass);
        /** @var Builder $query */
        $query = $resolver->query();

        if ($this->option('id') !== null) {
            $query->whereKey($this->option('id'));
        }

        $chunkSize = max(1, (int) ($this->option('chunk') ?: config('document-vault.backfill.chunk', 100)));
        $limit = $this->option('limit') !== null ? max(0, (int) $this->option('limit')) : null;
        $processed = 0;
        $dispatched = 0;

        $query->orderBy((new $modelClass)->getQualifiedKeyName())->chunkById($chunkSize, function ($models) use (
            &$processed,
            &$dispatched,
            $limit,
            $modelClass,
            $documentType,
            $resolverClass,
        ): bool {
            foreach ($models as $model) {
                if ($limit !== null && $processed >= $limit) {
                    return false;
                }

                $processed++;

                if ($this->option('dry-run')) {
                    $this->line("DRY RUN: {$modelClass} #{$model->getKey()}");

                    continue;
                }

                $job = new BackfillArchivedDocument(
                    modelClass: $modelClass,
                    modelId: $model->getKey(),
                    documentType: $documentType,
                    resolverClass: $resolverClass,
                    force: (bool) $this->option('force'),
                );

                if ($this->option('sync')) {
                    dispatch_sync($job);
                } else {
                    if ($this->option('queue')) {
                        $job->onQueue((string) $this->option('queue'));
                    } elseif ($queue = config('document-vault.backfill.queue')) {
                        $job->onQueue((string) $queue);
                    }

                    dispatch($job);
                }

                $dispatched++;
            }

            return $limit === null || $processed < $limit;
        }, (new $modelClass)->getKeyName());

        if ($limit !== null && $limit === 0) {
            $this->warn('The backfill limit is zero. No records were processed.');

            return self::SUCCESS;
        }

        $this->info("Document backfill complete: {$processed} matched, {$dispatched} dispatched.");

        return self::SUCCESS;
    }
}
