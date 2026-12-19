<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('document_archives', function (Blueprint $table) {
            $table->id();
            $table->morphs('documentable');
            $table->string('document_type', 100);
            $table->unsignedBigInteger('latest_version_id')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index('deleted_at');
            $table->unique(['documentable_type', 'documentable_id', 'document_type'], 'dv_archive_document_unique');
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('document_archives');
    }
};
