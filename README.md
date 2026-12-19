# Eii Document Vault

Secure document archiving for Laravel with immutable revisions, SHA-256 content checksums, encryption at rest and controlled share links.

## Requirements

- PHP 8.2+
- Laravel 11, 12 or 13
- OpenSSL
- A private Laravel filesystem disk

## Installation

```bash
composer require eii/laravel-document-vault
php artisan vendor:publish --tag=document-vault-config
php artisan migrate
```

Create a dedicated 32-byte encryption key and set it in the application environment:

```bash
php -r "echo base64_encode(random_bytes(32)), PHP_EOL;"
```

```dotenv
DOCUMENT_VAULT_DISK=local
DOCUMENT_VAULT_ENCRYPT=true
DOCUMENT_VAULT_KEY=BASE64_ENCODED_32_BYTE_KEY
DOCUMENT_VAULT_BACKFILL_CHUNK=100
```

Keep the disk private and do not expose it through a public symlink. Back up `DOCUMENT_VAULT_KEY`; losing it makes encrypted archives unrecoverable.

## DocumentService

Create an application service that can generate the document and supply archive data:

```php
namespace App\Services;

use App\Models\Invoice;
use Eii\DocumentVault\Models\DocumentVersion;

class InvoiceDocumentService
{
    public function contents(Invoice $invoice): string
    {
        // Generate and return the raw PDF or other document bytes.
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
        return ['invoice_number' => $invoice->invoice_number];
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

The package does not generate PDF files itself. Preserve these public methods on existing services: `contents()`, `filename()`, `snapshot()` and `metadata()`.

The default backfill service convention is:

```text
App\Models\Invoice  -> App\Services\InvoiceDocumentService
```

Use `--service=Vendor\Namespace\CustomDocumentService` to override the convention.

Generate a starter service for an existing model:

```bash
php artisan document-vault:make-service "App\Models\Invoice"
```

This creates `app/Services/InvoiceDocumentService.php` with `contents()`,
`filename()`, `snapshot()`, `metadata()` and `archive()` methods. The
`contents()` method intentionally throws until you implement your own document
generation. Existing files are not overwritten unless you explicitly pass
`--force`.

## Model integration

```php
use Eii\DocumentVault\Concerns\HasDocumentArchive;
use Illuminate\Database\Eloquent\Model;

class Invoice extends Model
{
    use HasDocumentArchive;
}
```

## Normal archival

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

### Duplicate detection

Before creating a revision, the package calculates `hash('sha256', $contents)` from the original unencrypted bytes and compares it with the latest revision using `hash_equals()`. Identical content returns the existing latest revision without writing another file or changing its timestamp or metadata.

Different content creates R1, R2, and subsequent revisions. This applies to normal application archival and backfill.

```php
$newRevision = $invoice->archive(
    contents: $pdfBinary,
    type: 'invoice',
    filename: 'INV-2026-001.pdf',
    forceRevision: true,
);
```

Use `forceRevision: true` only when an identical document must deliberately become a new revision. The default is `false`.

PDF generators can produce binary-different files for unchanged business data because of embedded timestamps or metadata. The package compares actual binary content; it does not normalize PDFs or replace binary comparison with snapshot or metadata comparison.

## Retrieving documents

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

Retrieved encrypted content is checked against the independently stored SHA-256 checksum. A missing file or corrupted/decrypted content causes integrity verification to fail.

Download filenames retain the revision and generated timestamp:

```text
INV-2026-001_R0_20261219-204458.pdf
```

## Backfill existing records

No resolver class or resolver configuration is required. The command resolves the model's application `DocumentService` and reuses its existing generation methods.

```bash
php artisan document-vault:backfill "App\Models\Invoice" invoice
```

Dry run:

```bash
php artisan document-vault:backfill "App\Models\Invoice" invoice --dry-run
```

One model:

```bash
php artisan document-vault:backfill "App\Models\Invoice" invoice --id=123
```

Limit and chunk size:

```bash
php artisan document-vault:backfill "App\Models\Invoice" invoice --limit=500 --chunk=100
```

Synchronous processing:

```bash
php artisan document-vault:backfill "App\Models\Invoice" invoice --sync
```

Queue processing:

```bash
php artisan document-vault:backfill "App\Models\Invoice" invoice --queue=document-vault
```

By default, backfill uses duplicate detection and does not create revisions for identical content. `--force` or `--force-revision` forces a revision.

Running backfill repeatedly is safe: R0 is created once, unchanged content is skipped, and changed content creates R1, R2, and subsequent revisions.

The command reports:

- Total records found
- Successfully archived
- Identical content skipped
- Failed
- Dispatched to queue

## Encryption

AES-256-GCM encrypts document bytes at rest. The checksum is calculated before encryption and stored independently from the encrypted payload. `DocumentVersion::contents()` decrypts the payload and verifies it against the checksum.

This package is suitable for ordinary PDFs and modest documents. Very large files require streaming encryption and are outside the initial implementation.

## Sharing revisions

```php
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

Revocation:

```php
$share->revoke();
```

Shares are pinned to an exact revision. Public routes use `/vault/share/{token}` by default. Configure `share_route_prefix`, `share_middleware` and password attempt limits in `config/document-vault.php`.

## Soft deletion and cleanup

```php
$invoice->softDeleteArchive('invoice');
$invoice->softDeleteArchiveRevision('invoice', 1);

DocumentVault::purgeDeletedVersions(30);
```

Soft deletion retains files and database records until a purge is run. Permanent deletion is available through `forceDeleteArchive()`, `forceDeleteArchiveRevision()`, and their queued variants.

## Production notes

- Add application authorization for archive creation, history and sharing.
- Share URLs are bearer credentials; password and download protections are additional controls.
- Database transactions do not roll back filesystem writes. Unexpected storage/database failures may require compensating cleanup.
- Concurrent archival is protected by document-specific database transactions and archive/revision unique constraints. Advisory locks are not assumed, so behavior depends on the host database's transaction/locking support.
