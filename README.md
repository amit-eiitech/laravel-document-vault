<div align="center">
  <img src="docs/images/eii-document-vault-banner.png" alt="Eii Document Vault" width="100%">
</div>

<div align="center">

[![Latest Version](https://img.shields.io/packagist/v/eii/laravel-document-vault?style=flat-square&color=blue)](https://packagist.org/packages/eii/laravel-document-vault)
[![Total Downloads](https://img.shields.io/packagist/dt/eii/laravel-document-vault?style=flat-square&color=success)](https://packagist.org/packages/eii/laravel-document-vault)
[![License](https://img.shields.io/packagist/l/eii/laravel-document-vault?style=flat-square)](https://packagist.org/packages/eii/laravel-document-vault)
![PHP 8.2+](https://img.shields.io/badge/PHP-8.2%2B-777BB4?style=flat-square&logo=php&logoColor=white)
![Laravel 11-13](https://img.shields.io/badge/Laravel-11--13-FF2D20?style=flat-square&logo=laravel&logoColor=white)
[![GitHub Stars](https://img.shields.io/github/stars/amit-eiitech/laravel-document-vault?style=flat-square)](https://github.com/amit-eiitech/laravel-document-vault)

</div>

Secure, versioned document archiving for Laravel. The package:

- Creates immutable document revisions
- Detects unchanged content with SHA-256 checksums
- Encrypts document bytes at rest with AES-256-GCM
- Supports snapshots and application-specific metadata
- Provides password and download-limited share links
- Includes tools for backfilling and deleting existing archives

The package does not generate PDFs or other document formats. You can use it with invoices, contracts, quotations, certificates, reports, or any other document type your application produces.

## Requirements

- PHP 8.2 or newer
- Laravel 11, 12, or 13
- OpenSSL
- A private Laravel filesystem disk

## Installation

Install the package, publish its configuration, and run the migrations:

```bash
composer require eii/laravel-document-vault
php artisan vendor:publish --tag=document-vault-config
php artisan vendor:publish --tag=document-vault-assets
php artisan migrate
```

The share pages use the package's precompiled Tailwind stylesheet. Publishing the asset places it at `public/vendor/document-vault/document-vault.css`; the consuming application does not need Node.js, Vite, or Tailwind installed.

## Configuration

Create a dedicated 32-byte key. The following Bash command uses OpenSSL to generate a base64-encoded key:

```bash
openssl rand -base64 32
```

You can also generate the key with PHP:

```bash
php -r "echo base64_encode(random_bytes(32)), PHP_EOL;"
```

Add the key and storage settings to `.env`:

```dotenv
DOCUMENT_VAULT_DISK=local
DOCUMENT_VAULT_PATH=document-vault
DOCUMENT_VAULT_ENCRYPT=true
DOCUMENT_VAULT_KEY=<base64-encoded-32-byte-key>
DOCUMENT_VAULT_BACKFILL_CHUNK=100
DOCUMENT_VAULT_BACKFILL_QUEUE=
```

Keep the disk private and do not expose it through a public filesystem symlink. Back up `DOCUMENT_VAULT_KEY` securely.

Changing or losing this key makes existing encrypted revisions unreadable and unrecoverable. Use a stable, dedicated key rather than `APP_KEY`.

`DOCUMENT_VAULT_BACKFILL_QUEUE` optionally names the queue used by `document-vault:backfill`. If it is empty, Laravel's configured default queue is used.

## Integrate an Eloquent Model

Add `HasDocumentArchive` to each model whose documents should be archived:

```php
use Eii\DocumentVault\Concerns\HasDocumentArchive;
use Illuminate\Database\Eloquent\Model;

class Invoice extends Model
{
    use HasDocumentArchive;
}
```

The example below uses an invoice, but the package works in the same way for any Eloquent model and document type.

## Create a DocumentService

For a model named `Invoice`, run:

```bash
php artisan document-vault:make-service "App\Models\Invoice"
```

This creates `app/Services/InvoiceDocumentService.php`. The command:

- Generates a class based on the model name
- Adds `contents()`, `filename()`, `snapshot()`, `metadata()`, and `archive()` methods
- Uses the model's document type in snake-case form, such as `invoice`
- Leaves `contents()` as a deliberate `LogicException` until you implement generation

To generate a service for a contract, quotation, or another model, replace `Invoice` and the model class:

```bash
php artisan document-vault:make-service "App\Models\Contract"
```

If the service file already exists, the command stops instead of overwriting it. Use `--force` when you intentionally want to replace the generated file:

```bash
php artisan document-vault:make-service "App\Models\Invoice" --force
```

`--force` here overwrites only the generated `DocumentService`. It is separate from revision and permanent-deletion options described later.

### Implement Document Generation

A `DocumentService` must implement the package's public generation methods. Invoice is only an example:

```php
namespace App\Services;

use App\Models\Invoice;
use Eii\DocumentVault\Models\DocumentVersion;
use LogicException;

class InvoiceDocumentService
{
    public function contents(Invoice $invoice): string
    {
        // Generate PDF bytes with your existing PDF library or template engine.
        // return $pdfGenerator->generate(...);

        throw new LogicException('Implement document generation for Invoice.');
    }

    public function filename(Invoice $invoice): string
    {
        return $invoice->invoice_number.'.pdf';
    }

    public function snapshot(Invoice $invoice): array
    {
        return $invoice->toArray();
    }

    public function metadata(Invoice $invoice): array
    {
        return [
            'invoice_number' => $invoice->invoice_number,
            'currency' => $invoice->currency,
        ];
    }

    public function archive(Invoice $invoice, bool $forceRevision = false): DocumentVersion
    {
        return $invoice->archive(
            contents: $this->contents($invoice),
            type: 'invoice',
            filename: $this->filename($invoice),
            snapshot: $this->snapshot($invoice),
            metadata: $this->metadata($invoice),
            forceRevision: $forceRevision,
        );
    }
}
```

Method responsibilities:

- `contents()` returns the complete generated file as a string, including binary PDF bytes.
- `filename()` returns the original filename stored with the revision.
- `snapshot()` returns point-in-time model or application data.
- `metadata()` returns searchable application-specific archive metadata.
- `archive()` generates the document and creates the revision.

## Create Revisions

Archive a document normally:

```php
$version = $invoice->archive(
    contents: $pdfBinary,
    type: 'invoice',
    filename: 'INV-2026-001.pdf',
    snapshot: $invoice->toArray(),
    metadata: ['currency' => 'JPY'],
);
```

The first revision is R0. Later revisions are R1, R2, and so on.

### Duplicate Detection

Before creating a revision, the package hashes the original unencrypted bytes and compares the SHA-256 value with the latest revision. If the content is identical, the latest revision is returned without writing a new file or changing the revision's timestamp or metadata.

Use `forceRevision: true` only when you deliberately need to preserve an identical file as a new revision:

```php
$newRevision = $invoice->archive(
    contents: $pdfBinary,
    type: 'invoice',
    filename: 'INV-2026-001.pdf',
    forceRevision: true,
);
```

The default is `false`.

PDF generators can produce binary-different files for unchanged business data when they embed timestamps or other metadata. The package compares actual binary content; it does not normalize PDFs or compare snapshots instead.

## Retrieve Documents

Retrieve the latest revision or an exact revision:

```php
use Eii\DocumentVault\Facades\DocumentVault;

$latest = DocumentVault::latest($invoice, 'invoice');
$history = DocumentVault::history($invoice, 'invoice');
$r0 = DocumentVault::revision($invoice, 'invoice', 0);

return response($latest->contents(), 200, [
    'Content-Type' => $latest->mime_type,
    'Content-Disposition' => 'attachment; filename="'.$latest->downloadFilename().'"',
    'Cache-Control' => 'private, no-store',
]);
```

`contents()` decrypts the payload and verifies it against the stored SHA-256 checksum. A missing file or corrupted/decrypted content causes integrity verification to fail.

Download filenames retain the revision and generated timestamp:

```text
INV-2026-001_R0_20261219-204458.pdf
```

## Backfill Existing Records

Use `document-vault:backfill` after adding the package or a new document type to archive records that already exist in the database.

The command uses this convention by default:

```text
App\Models\Invoice       -> App\Services\InvoiceDocumentService
App\Models\Contract      -> App\Services\ContractDocumentService
```

Use `--service` when the service class does not follow that convention:

```bash
php artisan document-vault:backfill "App\Models\Invoice" invoice \
  --service="Vendor\Namespace\CustomInvoiceDocumentService"
```

### Backfill Invoice Records

Invoice is an example; replace the model and type for any other document:

```bash
php artisan document-vault:backfill "App\Models\Invoice" invoice
```

### Check the Result First

Use `--dry-run` to list matching records without generating or archiving documents:

```bash
php artisan document-vault:backfill "App\Models\Invoice" invoice --dry-run
```

Use it to confirm the model, document type, ID filter, and expected record count before a real run.

### Backfill One Record

Use `--id` to process a single model:

```bash
php artisan document-vault:backfill "App\Models\Invoice" invoice --id=123
```

### Limit the Number of Records

Use `--limit` to run a bounded batch and `--chunk` to control how many model IDs are loaded at once:

```bash
php artisan document-vault:backfill "App\Models\Invoice" invoice \
  --limit=500 \
  --chunk=100
```

### Process Synchronously

Use `--sync` to generate and archive documents immediately, in the Artisan process:

```bash
php artisan document-vault:backfill "App\Models\Invoice" invoice --sync
```

This is useful for small datasets, debugging, or environments where queued jobs are unavailable.

### Dispatch to a Queue

By default, backfill dispatches jobs to Laravel's default queue. Specify a named queue with `--queue`:

```bash
php artisan document-vault:backfill "App\Models\Invoice" invoice \
  --queue=document-vault
```

You can instead set `DOCUMENT_VAULT_BACKFILL_QUEUE=document-vault` in `.env`. Omit `--queue` and keep the environment setting empty to use Laravel's default queue.

### Force a Revision During Backfill

By default, identical content is skipped.

Use `--force` or `--force-revision` only when identical content should create a new revision:

```bash
php artisan document-vault:backfill "App\Models\Invoice" invoice \
  --force \
  --sync
```

Running backfill repeatedly is safe:

- R0 is created once for the first archived record
- Identical content is skipped unless forcing revisions
- Changed content creates R1, R2, and subsequent revisions

The command reports total records found, archived records, identical content skipped, failures, and jobs dispatched.

## Encryption

AES-256-GCM encrypts document bytes at rest. The SHA-256 checksum is calculated before encryption and stored separately from the encrypted payload.

The package is suitable for ordinary PDFs and modest documents. Very large files require streaming encryption and are outside the initial implementation.

## Share a Revision

```php
use Eii\DocumentVault\Facades\DocumentVault;

[$share, $plainToken] = DocumentVault::share($version, [
    'password' => 'a-strong-client-password',
    'expires_in_days' => 7,
    'max_downloads' => 5,
    'allow_preview' => true,
    'allow_download' => true,
    'recipient' => 'client@example.com',
]);

$url = $share->url($plainToken);
```

Revoke a share:

```php
$share->revoke();
```

Each share is pinned to an exact revision. Public routes use `/vault/share/{token}` by default. Configure `share_route_prefix`, `share_middleware`, and password attempt limits in `config/document-vault.php`.

### Customize Share Pages

The package provides standalone, responsive share and password pages, including their compiled CSS. Set page branding and theme in `config/document-vault.php`; these values are not environment-variable settings:

```php
'share_brand_name' => 'Acme Finance',
'share_logo' => 'images/company-logo.svg',
'share_favicon' => 'images/favicon.ico',
'share_theme' => 'dark',
```

The brand name appears in the header on both pages and defaults to `Eii Document Vault` if unset or empty. The optional logo appears alongside it. `share_theme` accepts `dark` or `light` and defaults to `dark`. The theme is explicitly configured and does not follow the visitor's system preference.

Logo and favicon paths are relative to the application's public directory, or can be absolute URLs. Set either value to `null` to omit it.

To edit the package pages, publish them into the application:

```bash
php artisan vendor:publish --tag=document-vault-views
```

Laravel places the views in `resources/views/vendor/document-vault/`, where they override the package defaults. The default published views continue to load the package stylesheet; edit the published markup and styles as needed.

To use completely custom Blade views instead, set the view names in `config/document-vault.php`:

```php
'share_views' => [
    'shared' => 'my-share-pages.shared',
    'password' => 'my-share-pages.password',
],
```

These are Laravel view names, so the example refers to `resources/views/my-share-pages/shared.blade.php` and `password.blade.php`. The shared view receives `$share` and `$token`; the password view receives `$token` and Laravel's `$errors` bag. A custom password form must POST to `route('document-vault.share.unlock', ['token' => $token])` and include `@csrf`. Custom views control their own CSS; include the published package stylesheet or your own styles if desired.

## Soft Deletion and Permanent Deletion

### Soft Delete

Soft deletion keeps files and database records available until a purge is run:

```php
$invoice->softDeleteArchive('invoice');
$invoice->softDeleteArchiveRevision('invoice', 1);

DocumentVault::purgeDeletedVersions(30);
```

`purgeDeletedVersions(30)` removes deleted versions older than 30 days. Configure the retention period based on your application's recovery policy.

### Permanent Deletion

Permanent deletion removes the stored file and vault database records. There are immediate and queued options for an entire archive or one revision:

```php
// Permanently delete the complete invoice archive and all revisions.
$invoice->forceDeleteArchive('invoice');

// Permanently delete only invoice revision R1.
$invoice->forceDeleteArchiveRevision('invoice', 1);

// Queue permanent deletion of the complete archive.
$invoice->queueForceDeleteArchive('invoice');

// Queue permanent deletion of only one revision.
$invoice->queueForceDeleteArchiveRevision('invoice', 1);
```

You can also use the facade for the same operations:

```php
DocumentVault::forceDeleteArchive($invoice, 'invoice');
DocumentVault::forceDeleteRevision($invoice, 'invoice', 1);
DocumentVault::queueForceDeleteArchive($invoice, 'invoice');
DocumentVault::queueForceDeleteRevision($invoice, 'invoice', 1);
```

The `forceDelete...()` methods run the deletion synchronously. The `queueForceDelete...()` methods dispatch a deletion job to Laravel's queue and return before the job completes.

Permanent deletion is irreversible. Use it only when the document and all applicable legal, audit, and retention requirements permit removal.

## Production Notes

- Add application authorization for archive creation, history, retrieval, sharing, and deletion.
- Share URLs are bearer credentials. Password and download protections provide additional controls.
- Database transactions do not roll back filesystem writes. Unexpected storage or database failures may require compensating cleanup.
- Concurrent archival is protected by document-specific database transactions and archive/revision unique constraints.

## Security

Please review [`SECURITY.md`](SECURITY.md) for vulnerability reporting.

## License

This package is open-sourced software licensed under the [MIT License](LICENSE).

---

<img src="https://github.com/amit-eiitech.png" alt="Alt text" width="56">

**Developed and maintained by [Amit Haldar](https://github.com/amit-eiitech)**

From [Eii Tech Solutions](https://eiitechsolutions.com)

If you find this package useful, consider giving it a ⭐ on [GitHub](https://github.com/amit-eiitech/laravel-document-vault)!