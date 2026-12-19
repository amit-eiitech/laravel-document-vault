<?php

namespace Eii\DocumentVault\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;

class MakeBackfillResolverCommand extends Command
{
    protected $signature = 'document-vault:make-resolver
        {model : Fully qualified Eloquent model class}
        {--resolver-only : Create the resolver without a document service skeleton}';

    protected $description = 'Create a document backfill resolver and optional document service';

    public function __construct(private readonly Filesystem $files)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $modelClass = (string) $this->argument('model');

        if (! class_exists($modelClass) || ! is_subclass_of($modelClass, \Illuminate\Database\Eloquent\Model::class)) {
            $this->error("{$modelClass} is not an available Eloquent model.");

            return self::FAILURE;
        }

        $modelName = class_basename($modelClass);
        $resolverPath = app()->basePath("app/DocumentVault/Resolvers/{$modelName}BackfillResolver.php");
        $servicePath = app()->basePath("app/Services/{$modelName}DocumentService.php");

        $this->createResolver($modelClass, $modelName, $resolverPath);

        if (! $this->option('resolver-only')) {
            $this->createService($modelClass, $modelName, $servicePath);
        }

        $this->line('');
        $this->info('Register the resolver in config/document-vault.php:');
        $this->line("        {$modelClass}::class => App\\DocumentVault\\Resolvers\\{$modelName}BackfillResolver::class,");

        return self::SUCCESS;
    }

    private function createResolver(string $modelClass, string $modelName, string $path): void
    {
        if ($this->files->exists($path)) {
            $this->warn("Resolver already exists: {$path}");

            return;
        }

        $this->files->ensureDirectoryExists(dirname($path));
        $this->files->put($path, $this->resolverStub($modelClass, $modelName));
        $this->info("Created {$path}");
    }

    private function createService(string $modelClass, string $modelName, string $path): void
    {
        if ($this->files->exists($path)) {
            $this->warn("Document service already exists: {$path}");

            return;
        }

        $this->files->ensureDirectoryExists(dirname($path));
        $this->files->put($path, $this->serviceStub($modelClass, $modelName));
        $this->info("Created {$path}");
    }

    private function resolverStub(string $modelClass, string $modelName): string
    {
        return <<<PHP
<?php

namespace App\DocumentVault\Resolvers;

use {$modelClass};
use App\Services\\{$modelName}DocumentService;
use Eii\DocumentVault\Contracts\DocumentBackfillResolver;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class {$modelName}BackfillResolver implements DocumentBackfillResolver
{
    public function __construct(private readonly {$modelName}DocumentService \$documents) {}

    /**
     * Select the model records included in a backfill.
     * Add status, date or other application filters here.
     */
    public function query(): Builder
    {
        return {$modelName}::query();
    }

    /**
     * Generate and return the document contents for one model.
     */
    public function contents(Model \$model): string
    {
        return \$this->documents->contents(\$model);
    }

    /**
     * Return the original filename stored with the archived revision.
     */
    public function filename(Model \$model): string
    {
        return \$this->documents->filename(\$model);
    }

    /**
     * Return point-in-time model data stored in the revision snapshot.
     */
    public function snapshot(Model \$model): array
    {
        return \$this->documents->snapshot(\$model);
    }

    /**
     * Return application-specific archive metadata.
     */
    public function metadata(Model \$model): array
    {
        return \$this->documents->metadata(\$model);
    }
}
PHP;
    }

    private function serviceStub(string $modelClass, string $modelName): string
    {
        $bladeName = str($modelName)->snake('-')->replace('-', '.');

        return <<<PHP
<?php

namespace App\Services;

use {$modelClass};
use Barryvdh\DomPDF\Facade\Pdf;
use Eii\DocumentVault\Models\DocumentVersion;

class {$modelName}DocumentService
{
    /**
     * Generate the PDF or other document contents for one model.
     */
    public function contents({$modelName} \$model): string
    {
        return Pdf::loadView('pdf.{$bladeName}', [
            '{$bladeName}' => \$model,
        ])->output();
    }

    /**
     * Return the original filename used for the archived document.
     */
    public function filename({$modelName} \$model): string
    {
        return \$model->getKey().'-'.now()->format('Ymd').'.pdf';
    }

    /**
     * Return point-in-time model data stored in the revision snapshot.
     */
    public function snapshot({$modelName} \$model): array
    {
        return \$model->toArray();
    }

    /**
     * Return application-specific metadata for the archive.
     */
    public function metadata({$modelName} \$model): array
    {
        return [];
    }

    /**
     * Generate and archive the document as an immutable revision.
     */
    public function archive({$modelName} \$model): DocumentVersion
    {
        return \$model->archive(
            \$this->contents(\$model),
            '{$bladeName}',
            \$this->filename(\$model),
            \$this->snapshot(\$model),
            \$this->metadata(\$model),
        );
    }
}
PHP;
    }
}
