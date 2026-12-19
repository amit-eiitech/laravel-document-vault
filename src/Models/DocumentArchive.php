<?php

namespace Eii\DocumentVault\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class DocumentArchive extends Model
{
    use SoftDeletes;

    protected $guarded = [];
    protected $casts = ['metadata' => 'array', 'deleted_at' => 'immutable_datetime'];

    public function document(): MorphTo { return $this->morphTo(); }
    public function versions(): HasMany { return $this->hasMany(config('document-vault.models.version'), 'archive_id'); }
    public function latestVersion(): BelongsTo { return $this->belongsTo(config('document-vault.models.version'), 'latest_version_id'); }
    public function shares(): HasMany { return $this->hasMany(config('document-vault.models.share')); }
}
