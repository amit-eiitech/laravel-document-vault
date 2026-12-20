<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Archive Storage Disk
    |--------------------------------------------------------------------------
    |
    | Filesystem disk used to store encrypted or unencrypted document revisions.
    | This disk must be private and must not be exposed through a public
    | symlink. The default is the application's "local" disk.
    |
    */
    'disk' => env('DOCUMENT_VAULT_DISK', 'local'),

    /*
    |--------------------------------------------------------------------------
    | Archive Storage Path
    |--------------------------------------------------------------------------
    |
    | Root-relative directory on the configured disk where vault archives are
    | written. Each document type and archive receive a subdirectory beneath
    | this path.
    |
    */
    'path' => env('DOCUMENT_VAULT_PATH', 'document-vault'),

    /*
    |--------------------------------------------------------------------------
    | Encrypt Stored Documents
    |--------------------------------------------------------------------------
    |
    | Enables authenticated encryption for document contents at rest. Keep this
    | enabled in production. Disabling it stores the original file contents
    | without encryption and should only be used for development or migration.
    |
    */
    'encrypt' => env('DOCUMENT_VAULT_ENCRYPT', true),

    /*
    |--------------------------------------------------------------------------
    | Document Encryption Key
    |--------------------------------------------------------------------------
    |
    | Base64-encoded 32-byte key used by AES-256-GCM. Generate it once with:
    |
    | php -r "echo base64_encode(random_bytes(32)), PHP_EOL;"
    |
    | Use a stable, dedicated key that is backed up securely. Do not use
    | APP_KEY or another key that may change between deployments. Losing this
    | key makes all encrypted document revisions unrecoverable.
    |
    */
    'encryption_key' => env('DOCUMENT_VAULT_KEY'),

    /*
    |--------------------------------------------------------------------------
    | Encryption Cipher
    |--------------------------------------------------------------------------
    |
    | Authenticated encryption cipher used for document contents. The package
    | currently implements AES-256-GCM and this value should not be changed
    | after encrypted revisions have been created.
    |
    */
    'cipher' => 'aes-256-gcm',

    /*
    |--------------------------------------------------------------------------
    | Public Share Route Prefix
    |--------------------------------------------------------------------------
    |
    | URL prefix for public or password-protected document share routes.
    | Change this before deployment if a custom public URL structure is needed.
    |
    */
    'share_route_prefix' => 'vault/share',

    /*
    |--------------------------------------------------------------------------
    | Public Share Middleware
    |--------------------------------------------------------------------------
    |
    | Middleware applied to share routes. The default web middleware is required
    | because password unlock state is stored in the Laravel session. Rate
    | limiting helps protect bearer tokens and password guessing attempts.
    |
    */
    'share_middleware' => ['web', 'throttle:30,1'],

    /*
    |--------------------------------------------------------------------------
    | Password Share Attempt Limit
    |--------------------------------------------------------------------------
    |
    | Maximum number of incorrect password attempts allowed by the rate limiter
    | before a password-protected share is temporarily blocked.
    |
    */
    'share_password_max_attempts' => 8,

    /*
    |--------------------------------------------------------------------------
    | Share Page Views and Branding
    |--------------------------------------------------------------------------
    |
    | View names may point to package views or views provided by the host
    | application. Branding paths may be relative to the public directory or
    | absolute URLs. The theme may be "light" or "dark".
    |
    */
    'share_views' => [
        'shared' => 'document-vault::shared',
        'password' => 'document-vault::password',
    ],
    'share_brand_name' => 'Document Vault',
    'share_favicon' => null,
    'share_logo' => null,
    'share_theme' => 'dark',

    /*
    |--------------------------------------------------------------------------
    | Existing Record Backfill
    |--------------------------------------------------------------------------
    |
    | Settings used by the document-vault:backfill Artisan command.
    |
    | "chunk" controls how many model IDs are loaded into one bounded batch.
    | "queue" selects the queue used for each backfill job. When null, Laravel's
    | configured default queue is used. The command derives the matching
    | App\Services\{ModelBasename}DocumentService class for each model.
    |
    */
    'backfill' => [
        'chunk' => (int) env('DOCUMENT_VAULT_BACKFILL_CHUNK', 100),
        'queue' => env('DOCUMENT_VAULT_BACKFILL_QUEUE'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Vault Model Classes
    |--------------------------------------------------------------------------
    |
    | These model classes are used by the package for archives, revisions,
    | share links and access logs. Override them only when the host application
    | intentionally customizes a model or needs to add application relations.
    |
    */
    'models' => [
        'archive' => Eii\DocumentVault\Models\DocumentArchive::class,
        'version' => Eii\DocumentVault\Models\DocumentVersion::class,
        'share' => Eii\DocumentVault\Models\DocumentShare::class,
        'access_log' => Eii\DocumentVault\Models\DocumentAccessLog::class,
    ],
];
