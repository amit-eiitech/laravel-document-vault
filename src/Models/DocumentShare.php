<?php

namespace Eii\DocumentVault\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Support\Carbon;

class DocumentShare extends Model
{
    protected $guarded = [];
    protected $hidden = ['token_hash', 'password_hash'];
    protected $casts = ['expires_at' => 'immutable_datetime', 'revoked_at' => 'immutable_datetime', 'allow_preview' => 'boolean', 'allow_download' => 'boolean'];

    public function archive(): BelongsTo { return $this->belongsTo(config('document-vault.models.archive')); }
    public function version(): BelongsTo { return $this->belongsTo(config('document-vault.models.version'), 'version_id'); }

    public static function createForVersion(DocumentVersion $version, array $options = []): array
    {
        $token = Str::random(64);
        $share = static::create([
            'archive_id' => $version->archive_id,
            'version_id' => $version->id,
            'token_hash' => hash('sha256', $token),
            'password_hash' => filled($options['password'] ?? null) ? Hash::make($options['password']) : null,
            'expires_at' => isset($options['expires_at']) ? Carbon::parse($options['expires_at']) : (isset($options['expires_in_days']) ? now()->addDays((int) $options['expires_in_days']) : null),
            'max_downloads' => $options['max_downloads'] ?? null,
            'download_count' => 0,
            'allow_preview' => (bool) ($options['allow_preview'] ?? true),
            'allow_download' => (bool) ($options['allow_download'] ?? true),
            'recipient' => $options['recipient'] ?? null,
            'created_by' => $options['created_by'] ?? auth()->id(),
        ]);
        return [$share, $token];
    }

    public function isAccessible(): bool
    {
        return $this->archive !== null
            && $this->version !== null
            && ! $this->revoked_at
            && (! $this->expires_at || $this->expires_at->isFuture())
            && ($this->max_downloads === null || $this->download_count < $this->max_downloads);
    }

    public function url(string $token): string { return route('document-vault.share.show', ['token' => $token]); }
    public function revoke(): void { $this->forceFill(['revoked_at' => now()])->save(); }
}
