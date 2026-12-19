<?php

namespace Eii\DocumentVault\Jobs;

use Eii\DocumentVault\Facades\DocumentVault;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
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
        private readonly string $serviceClass,
        private readonly bool $forceRevision = false,
    ) {}

    public function handle(): array
    {
        $model = $this->modelClass::query()->find($this->modelId);
        if (! $model) {
            throw new \RuntimeException("{$this->modelClass} record #{$this->modelId} was not found.");
        }

        $service = app($this->serviceClass);
        if (! method_exists($service, 'contents')) {
            throw new \RuntimeException("{$this->serviceClass} must expose a contents() method.");
        }

        $contents = $service->contents($model);
        if (! is_string($contents)) {
            throw new \RuntimeException("{$this->serviceClass}::contents() must return a string.");
        }

        $filename = method_exists($service, 'filename') ? $service->filename($model) : null;
        $snapshot = method_exists($service, 'snapshot') ? $service->snapshot($model) : [];
        $metadata = method_exists($service, 'metadata') ? $service->metadata($model) : [];
        $metadata = is_array($metadata) ? array_merge($metadata, ['backfill' => true]) : ['backfill' => true];

        $latestBefore = ! $this->forceRevision
            ? DocumentVault::latest($model, $this->documentType)
            : null;

        $version = DocumentVault::archive(
            document: $model,
            contents: $contents,
            type: $this->documentType,
            filename: is_string($filename) ? $filename : null,
            snapshot: is_array($snapshot) ? $snapshot : [],
            metadata: $metadata,
            forceRevision: $this->forceRevision,
        );

        $checksum = hash('sha256', $contents);
        if (! $this->forceRevision
            && $latestBefore
            && $latestBefore->getKey() === $version->getKey()
            && is_string($latestBefore->checksum)
            && hash_equals($latestBefore->checksum, $checksum)) {
            return ['status' => 'skipped', 'revision' => $version->revision];
        }

        return ['status' => 'archived', 'revision' => $version->revision];
    }
}
