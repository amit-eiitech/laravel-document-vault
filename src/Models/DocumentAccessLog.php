<?php

namespace Eii\DocumentVault\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DocumentAccessLog extends Model
{
    public $timestamps = false;
    protected $guarded = [];
    protected $casts = ['created_at' => 'immutable_datetime', 'metadata' => 'array'];
    public function share(): BelongsTo { return $this->belongsTo(config('document-vault.models.share')); }
}
