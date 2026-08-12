<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ai_conversation_threads')) {
            Schema::create('ai_conversation_threads', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->foreignUuid('company_id')->constrained()->cascadeOnDelete()->name('fk_act_company');
                $table->string('sender_phone', 40)->index();
                $table->string('status', 30)->default('open')->index();
                $table->uuid('open_ticket_id')->nullable();
                $table->uuid('open_task_id')->nullable();
                $table->timestamp('last_message_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('ai_message_events')) {
            Schema::create('ai_message_events', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->foreignUuid('company_id')->constrained()->cascadeOnDelete()->name('fk_ame_company');
                $table->uuid('message_id')->nullable()->index();
                $table->longText('transcript')->nullable();
                $table->string('detected_language', 20)->nullable();
                $table->string('detected_dialect', 40)->nullable();
                $table->string('detected_tone', 40)->nullable();
                $table->string('processing_status', 30)->default('pending')->index();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_message_events');
        Schema::dropIfExists('ai_conversation_threads');
    }
};
