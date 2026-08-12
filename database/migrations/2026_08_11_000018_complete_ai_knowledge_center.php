<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_knowledge_files', function (Blueprint $table) {
            $table->string('original_filename', 255)->nullable()->after('title');
            $table->string('mime_type', 160)->nullable()->after('original_filename');
            $table->unsignedBigInteger('file_size')->nullable()->after('mime_type');
            $table->text('error_message')->nullable()->after('status');
            $table->timestamp('indexed_at')->nullable()->after('error_message');
        });
    }

    public function down(): void
    {
        Schema::table('ai_knowledge_files', fn (Blueprint $table) => $table->dropColumn([
            'original_filename', 'mime_type', 'file_size', 'error_message', 'indexed_at',
        ]));
    }
};
