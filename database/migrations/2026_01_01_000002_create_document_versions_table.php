<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('document_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('archive_id')->constrained('document_archives')->cascadeOnDelete();
            $table->unsignedInteger('revision');
            $table->string('disk');
            $table->text('file_path');
            $table->string('original_filename');
            $table->string('mime_type', 150);
            $table->unsignedBigInteger('file_size');
            $table->char('checksum', 64);
            $table->boolean('encrypted')->default(false);
            $table->json('encryption_metadata')->nullable();
            $table->json('snapshot')->nullable();
            $table->json('metadata')->nullable();
            $table->unsignedBigInteger('generated_by')->nullable();
            $table->timestampTz('generated_at');
            $table->timestamps();
            $table->softDeletes();
            $table->index('deleted_at');
            $table->unique(['archive_id', 'revision'], 'dv_archive_revision_unique');
        });
        Schema::table('document_archives', function (Blueprint $table) {
            $table->foreign('latest_version_id')->references('id')->on('document_versions')->nullOnDelete();
        });
    }
    public function down(): void
    {
        Schema::table('document_archives', fn(Blueprint $table) => $table->dropForeign(['latest_version_id']));
        Schema::dropIfExists('document_versions');
    }
};
