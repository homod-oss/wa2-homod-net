<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_knowledge_files', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained()->cascadeOnDelete();
            $table->uuid('project_id')->nullable();
            $table->uuid('equipment_id')->nullable();
            $table->string('manufacturer', 160)->nullable();
            $table->string('equipment_model', 160)->nullable();
            $table->string('title', 220);
            $table->string('document_type', 60);
            $table->string('local_file_path', 500);
            $table->string('language', 20)->default('auto');
            $table->string('status', 30)->default('queued')->index();
            $table->unsignedInteger('revision')->default(1);
            $table->string('openai_file_id', 160)->nullable();
            $table->string('vector_store_id', 160)->nullable();
            $table->uuid('uploaded_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_knowledge_files');
    }
};
