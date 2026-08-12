<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_knowledge_stores', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 30)->default('openai');
            $table->string('provider_store_id', 160)->nullable()->unique();
            $table->string('name', 220);
            $table->string('status', 30)->default('creating')->index();
            $table->json('file_counts')->nullable();
            $table->unsignedBigInteger('usage_bytes')->default(0);
            $table->text('last_error')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'provider']);
        });

        Schema::table('ai_knowledge_files', function (Blueprint $table) {
            $table->foreignUuid('knowledge_store_id')->nullable()->after('company_id')->constrained('ai_knowledge_stores')->nullOnDelete();
            $table->string('checksum_sha256', 64)->nullable()->after('file_size');
            $table->string('request_id', 100)->nullable()->after('status')->index();
            $table->unsignedSmallInteger('processing_attempts')->default(0)->after('request_id');
            $table->timestamp('queued_at')->nullable()->after('processing_attempts');
            $table->timestamp('processing_started_at')->nullable()->after('queued_at');
            $table->timestamp('last_synced_at')->nullable()->after('indexed_at');
            $table->timestamp('failed_at')->nullable()->after('last_synced_at');
            $table->json('provider_metadata')->nullable()->after('failed_at');
            $table->index(['company_id', 'status']);
            $table->index(['knowledge_store_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::table('ai_knowledge_files', function (Blueprint $table) {
            $table->dropIndex(['company_id', 'status']);
            $table->dropIndex(['knowledge_store_id', 'status']);
            $table->dropConstrainedForeignId('knowledge_store_id');
            $table->dropColumn([
                'checksum_sha256', 'request_id', 'processing_attempts', 'queued_at',
                'processing_started_at', 'last_synced_at', 'failed_at', 'provider_metadata',
            ]);
        });
        Schema::dropIfExists('ai_knowledge_stores');
    }
};
