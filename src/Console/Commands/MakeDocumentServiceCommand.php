<?php

namespace Eii\DocumentVault\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Str;

class MakeDocumentServiceCommand extends Command
{
    protected $signature = 'document-vault:make-service
        {model : Fully qualified Eloquent model class}
        {--force : Overwrite the service file if it already exists}';

    protected $description = 'Create a starting DocumentService for an Eloquent model';

    public function __construct(private readonly Filesystem $files)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $modelClass = ltrim((string) $this->argument('model'), '\\');

        if (! class_exists($modelClass) || ! is_subclass_of($modelClass, Model::class)) {
            $this->error("{$modelClass} is not an available Eloquent model.");

            return self::FAILURE;
        }

        $modelName = class_basename($modelClass);
        $servicePath = app()->basePath("app/Services/{$modelName}DocumentService.php");

        if ($this->files->exists($servicePath) && ! $this->option('force')) {
            $this->error("DocumentService already exists: {$servicePath}");
            $this->line('Use --force to overwrite it.');

            return self::FAILURE;
        }

        $this->files->ensureDirectoryExists(dirname($servicePath));
        $this->files->put($servicePath, $this->serviceStub($modelClass, $modelName));
        $this->info("Created {$servicePath}");
        $this->line("Backfill it with: php artisan document-vault:backfill \"{$modelClass}\" ".Str::snake($modelName));

        return self::SUCCESS;
    }

    private function serviceStub(string $modelClass, string $modelName): string
    {
        $documentType = Str::snake($modelName);

        return <<<PHP
<?php

namespace App\\Services;

use {$modelClass};
use Eii\\DocumentVault\\Models\\DocumentVersion;
use LogicException;

class {$modelName}DocumentService
{
    /**
     * Generate and return the document's raw contents.
     */
    public function contents({$modelName} \$model): string
    {
        throw new LogicException('Implement document generation for {$modelName}.');
    }

    /**
     * Return the original filename stored with the archived revision.
     */
    public function filename({$modelName} \$model): string
    {
        return \$model->getKey().'.pdf';
    }

    /**
     * Return point-in-time data stored with the revision.
     */
    public function snapshot({$modelName} \$model): array
    {
        return \$model->toArray();
    }

    /**
     * Return application-specific archive metadata.
     */
    public function metadata({$modelName} \$model): array
    {
        return [];
    }

    /**
     * Generate and archive a revision through the model's HasDocumentArchive trait.
     */
    public function archive({$modelName} \$model, bool \$forceRevision = false): DocumentVersion
    {
        return \$model->archive(
            contents: \$this->contents(\$model),
            type: '{$documentType}',
            filename: \$this->filename(\$model),
            snapshot: \$this->snapshot(\$model),
            metadata: \$this->metadata(\$model),
            forceRevision: \$forceRevision,
        );
    }
}
PHP;
    }
}
