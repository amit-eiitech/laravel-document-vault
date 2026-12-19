<?php

namespace Eii\DocumentVault\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;
use Eii\DocumentVault\Services\EncryptionManager;
use RuntimeException;

class DocumentVersion extends Model
{
    use SoftDeletes;

    protected $guarded = [];
    protected $casts = ['snapshot' => 'array', 'metadata' => 'array', 'encryption_metadata' => 'array', 'generated_at' => 'immutable_datetime', 'deleted_at' => 'immutable_datetime'];

    public function archive(): BelongsTo { return $this->belongsTo(config('document-vault.models.archive')); }

    public function contents(): string
    {
        $stored = Storage::disk($this->disk)->get($this->file_path);
        if ($stored === false) throw new RuntimeException('Archived document file is missing.');
        $plain = $this->encrypted ? app(EncryptionManager::class)->decrypt($stored, $this->encryption_metadata) : $stored;
        if (! hash_equals($this->checksum, hash('sha256', $plain))) throw new RuntimeException('Document integrity verification failed.');
        return $plain;
    }

    public function verifyIntegrity(): bool
    {
        try { $this->contents(); return true; } catch (\Throwable) { return false; }
    }

    public function downloadFilename(): string
    {
        $base = pathinfo($this->original_filename, PATHINFO_FILENAME);
        $ext = pathinfo($this->original_filename, PATHINFO_EXTENSION) ?: 'pdf';
        return sprintf('%s_R%d_%s.%s', $base, $this->revision, $this->generated_at->format('Ymd-His'), $ext);
    }
}
