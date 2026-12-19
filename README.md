# Eii Document Vault

Secure document archiving, immutable revisions, encrypted-at-rest storage and controlled share links for Laravel.

> Initial implementation scaffold. Review the security notes and run the test suite in your target application before production use. This release intentionally provides a small, framework-native core rather than a PDF generator or a Filament dependency.

## Requirements

- PHP 8.2+
- Laravel 11, 12 or 13
- OpenSSL extension
- A private Laravel filesystem disk

## Install

```bash
composer require eii/laravel-document-vault
php artisan vendor:publish --tag=document-vault-config
php artisan migrate
```

Generate a dedicated 32-byte encryption key:

```bash
php -r "echo base64_encode(random_bytes(32)), PHP_EOL;"
```

Set the result as `DOCUMENT_VAULT_KEY` in the application environment. Back it up securely. Losing this key makes encrypted archives unrecoverable. Do not commit it to source control and do not use a key that changes between deployments.

```dotenv
DOCUMENT_VAULT_DISK=local
DOCUMENT_VAULT_ENCRYPT=true
DOCUMENT_VAULT_KEY=BASE64_ENCODED_32_BYTE_KEY
```

Ensure the configured disk is private and not exposed through a public symlink.

## Optional model trait

```php
use Eii\DocumentVault\Concerns\HasDocumentArchive;

class Invoice extends Model
{
    use HasDocumentArchive;
}

$version = $invoice->archive($pdfBinary, 'invoice', 'INV-2026-001.pdf');
$latest = $invoice->latestArchive('invoice');
$history = $invoice->archiveHistory('invoice');
```

## Archive a document

The package accepts the generated file contents. It does not generate PDFs itself.

```php
use Eii\DocumentVault\Facades\DocumentVault;

$version = DocumentVault::archive(
    document: $invoice,             // Eloquent model
    contents: $pdfBinary,
    type: 'invoice',
    filename: 'INV-2026-001.pdf',
    snapshot: $invoiceSnapshot,
    metadata: ['currency' => 'JPY'],
);
```

The first stored revision is **R0**. Subsequent archives for the same model and document type become R1, R2, etc. Each revision is immutable. The archive operation is transaction-wrapped; applications should also use an idempotency strategy around business issuance events to prevent duplicate revisions from duplicate requests.

## Soft deletion and cleanup

The package soft-deletes `document_archives` and `document_versions`. Normal archive, history, revision and share queries exclude soft-deleted records.

```php
$invoice->softDeleteArchive('invoice');
$invoice->softDeleteArchiveRevision('invoice', 1);
```

Soft deletion keeps files and database records until the host application runs an explicit purge. The package provides a purge method:

```php
DocumentVault::purgeDeletedVersions(30);
```

The value is the retention period in days. Configure the schedule in the host application's `routes/console.php`:

```php
Schedule::call(fn () => DocumentVault::purgeDeletedVersions(30))
    ->daily()
    ->name('purge-document-vault')
    ->withoutOverlapping();
```

## Immediate and queued permanent deletion

Permanent deletion removes the stored files and vault database records. Use it
instead of soft deletion when records must never be retained.

```php
$invoice->forceDeleteArchive('invoice');
$invoice->forceDeleteArchiveRevision('invoice', 1);
```

Queue permanent deletion for larger archives or slower storage disks:

```php
$invoice->queueForceDeleteArchive('invoice');
$invoice->queueForceDeleteArchiveRevision('invoice', 1);
```

Choose between the deletion strategies explicitly:

- `softDelete...` retains files and records for later scheduled cleanup.
- `forceDelete...` deletes files and records immediately.
- `forceDelete...Queued` deletes files and records through the configured queue.

## Backfill existing records

The package provides a generic backfill command. It does not make assumptions
about model status fields or document generation.

Host applications must register a resolver for each model class:

```php
'backfill' => [
    'chunk' => 100,
    'queue' => 'document-vault',
    'resolvers' => [
        App\Models\Invoice::class => App\DocumentVault\InvoiceBackfillResolver::class,
        App\Models\Quotation::class => App\DocumentVault\QuotationBackfillResolver::class,
    ],
],
```

A resolver implements `DocumentBackfillResolver`:

```php
use Eii\DocumentVault\Contracts\DocumentBackfillResolver;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class InvoiceBackfillResolver implements DocumentBackfillResolver
{
    public function query(): Builder
    {
        return Invoice::query();
    }

    public function contents(Model $model): string
    {
        return Pdf::loadView('pdf.invoice', ['invoice' => $model])->output();
    }

    public function filename(Model $model): string
    {
        return $model->invoice_number.'.pdf';
    }

    public function snapshot(Model $model): array
    {
        return $model->toArray();
    }

    public function metadata(Model $model): array
    {
        return [
            'invoice_number' => $model->invoice_number,
        ];
    }
}
```

Run a backfill:

```bash
php artisan document-vault:backfill "App\Models\Invoice" invoice
php artisan document-vault:backfill "App\Models\Invoice" invoice --id=123
php artisan document-vault:backfill "App\Models\Invoice" invoice --chunk=100 --limit=500
php artisan document-vault:backfill "App\Models\Invoice" invoice --dry-run
php artisan document-vault:backfill "App\Models\Invoice" invoice --sync
```

Options:

- `--id` processes one model.
- `--chunk` controls each bounded database batch.
- `--limit` caps the number of dispatched records.
- `--queue` overrides the configured queue name.
- `--dry-run` lists matching records without generating PDFs or dispatching jobs.
- `--force` archives even if the PDF checksum matches the latest revision.
- `--sync` generates and archives immediately instead of dispatching jobs.

Backfills are queue-safe and checksum-safe. By default, a generated PDF is
skipped when its filename, snapshot and metadata match the latest active
revision. The generated SHA-256 checksum is still stored on every newly created
revision. Add `--force` only when a new revision is explicitly required.

## Generate a backfill resolver

Create the resolver and its matching document service skeleton:

```bash
php artisan document-vault:make-resolver "App\Models\Invoice"
```

Create only the resolver:

```bash
php artisan document-vault:make-resolver "App\Models\Invoice" --resolver-only
```

The command creates files beneath `app/DocumentVault/Resolvers` and
`app/Services`. It prints the `config/document-vault.php` resolver registration
line and does not overwrite files that already exist.

## Download / retrieve

```php
$latest = DocumentVault::latest($invoice, 'invoice');
$history = DocumentVault::history($invoice, 'invoice');
$r0 = DocumentVault::revision($invoice, 'invoice', 0);

return response($latest->contents(), 200, [
    'Content-Type' => $latest->mime_type,
    'Content-Disposition' => 'attachment; filename="'.$latest->downloadFilename().'"',
    'Cache-Control' => 'private, no-store',
]);
```

Download filenames use the archived timestamp, not the time of download: `INV-2026-001_R0_20261216-232900.pdf`.

## Share a specific revision

```php
[$share, $plainToken] = DocumentVault::share($version, [
    'password' => 'a-strong-client-password', // optional
    'expires_in_days' => 7,                   // optional
    'max_downloads' => 5,                     // optional
    'allow_preview' => true,
    'allow_download' => true,
    'recipient' => 'client@example.com',
]);

$url = $share->url($plainToken); // Store/send this URL now; only token hash is stored.
```

The share is pinned to the exact revision passed in. Revocation:

```php
$share->revoke();
```

Public routes are registered under `/vault/share/{token}` by default. Override `share_route_prefix` and `share_middleware` in config. The password gate uses the Laravel session, so the default `web` middleware is required.

## Security and production notes

- AES-256-GCM authenticated encryption is used for files at rest. The configured key is a single application-managed key in this starter release; production deployments should put key material in a KMS/secret manager and plan key rotation before storing valuable records.
- This initial version encrypts the complete file in memory. It is appropriate for ordinary PDFs and modest documents, not very large files. Add streaming authenticated chunk encryption before using it for large uploads.
- Share URLs are bearer credentials. Anyone possessing the URL can attempt access; protect them accordingly. Passwords are hashed. Tokens are stored only as SHA-256 hashes.
- Download limits are incremented atomically. Access logs record IP and user agent; update your privacy notice and retention policy accordingly.
- The sample share page is intentionally plain. Add branding, accessibility and localization in the host application.
- The package does not implement a browser PDF viewer. Preview serves the PDF inline; browser support varies.
- The current key configuration is not a full envelope-encryption/KMS implementation. Do not claim end-to-end encryption: the application decrypts files to serve them.
- Add application authorization policies around archive creation, history, share creation and revocation. Public share routes are separate from authenticated application routes.
- A database transaction cannot roll back a filesystem write. For high reliability, add compensating cleanup or an outbox/job workflow for failed DB commits.

## Extending

The archive and version models are configurable in `config/document-vault.php`. The package intentionally has no Filament dependency; a separate `eii/filament-document-vault` integration can provide history tables, share actions and administration UI.
