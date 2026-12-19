<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('document_access_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('share_id')->constrained('document_shares')->cascadeOnDelete();
            $table->string('event', 50);
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->json('metadata')->nullable();
            $table->timestampTz('created_at');
            $table->index(['share_id', 'created_at']);
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('document_access_logs');
    }
};
