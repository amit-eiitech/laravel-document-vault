<?php

namespace Eii\DocumentVault;

use Illuminate\Support\ServiceProvider;
use Eii\DocumentVault\Services\ArchiveManager;
use Eii\DocumentVault\Services\EncryptionManager;
use Eii\DocumentVault\Console\Commands\BackfillDocumentsCommand;
use Eii\DocumentVault\Console\Commands\MakeDocumentServiceCommand;

class DocumentVaultServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/document-vault.php', 'document-vault');
        $this->app->singleton(EncryptionManager::class);
        $this->app->singleton(ArchiveManager::class);
        $this->app->singleton('eii.document-vault', fn ($app) => $app->make(ArchiveManager::class));
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([
                BackfillDocumentsCommand::class,
                MakeDocumentServiceCommand::class,
            ]);
        }

        $this->publishes([__DIR__.'/../config/document-vault.php' => config_path('document-vault.php')], 'document-vault-config');
        $this->publishes([__DIR__.'/../resources/views' => resource_path('views/vendor/document-vault')], 'document-vault-views');
        $this->publishes([__DIR__.'/../resources/dist/document-vault.css' => public_path('vendor/document-vault/document-vault.css')], 'document-vault-assets');
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'document-vault');
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
    }
}
