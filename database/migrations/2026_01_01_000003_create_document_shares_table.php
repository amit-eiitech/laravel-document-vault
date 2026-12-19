<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('document_shares', function (Blueprint $table) {
            $table->id();
            $table->foreignId('archive_id')->constrained('document_archives')->cascadeOnDelete();
            $table->foreignId('version_id')->constrained('document_versions')->cascadeOnDelete();
            $table->char('token_hash', 64)->unique();
            $table->string('password_hash')->nullable();
            $table->timestampTz('expires_at')->nullable();
            $table->unsignedInteger('max_downloads')->nullable();
            $table->unsignedInteger('download_count')->default(0);
            $table->boolean('allow_preview')->default(true);
            $table->boolean('allow_download')->default(true);
            $table->string('recipient')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestampTz('revoked_at')->nullable();
            $table->timestamps();
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('document_shares');
    }
};
