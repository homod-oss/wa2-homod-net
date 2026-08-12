<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assistant_settings', function (Blueprint $table) {
            $table->boolean('whatsapp_enabled')->default(false)->index();
            $table->boolean('groups_enabled')->default(false);
        });

        Schema::table('whatsapp_accounts', function (Blueprint $table) {
            $table->boolean('assistant_enabled')->default(false)->index();
        });

        Schema::create('whatsapp_groups', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('whatsapp_account_id')->constrained()->cascadeOnDelete();
            $table->string('group_jid', 160);
            $table->string('name', 180)->nullable();
            $table->boolean('assistant_enabled')->default(false)->index();
            $table->string('status', 20)->default('active')->index();
            $table->timestamp('last_message_at')->nullable();
            $table->timestamps();
            $table->unique(['whatsapp_account_id', 'group_jid']);
        });

        Schema::table('conversations', function (Blueprint $table) {
            $table->string('conversation_type', 20)->default('personal')->index();
            $table->foreignUuid('whatsapp_group_id')->nullable()->constrained('whatsapp_groups')->nullOnDelete();
        });

        Schema::table('messages', function (Blueprint $table) {
            $table->string('media_type', 30)->nullable()->index();
            $table->string('media_path', 500)->nullable();
            $table->string('media_mime', 120)->nullable();
            $table->string('media_name', 255)->nullable();
            $table->unsignedBigInteger('media_size')->nullable();
            $table->string('sender_phone', 40)->nullable();
            $table->string('sender_name', 160)->nullable();
        });

        Schema::table('outbox_messages', function (Blueprint $table) {
            $table->string('media_type', 30)->nullable();
            $table->string('media_path', 500)->nullable();
            $table->string('media_mime', 120)->nullable();
            $table->string('media_name', 255)->nullable();
        });

        // The agreed initial rollout is Sawaed Arabia only. Other companies
        // remain configured but disabled until an administrator enables them.
        $sawaedIds = DB::table('companies')
            ->where('name', 'like', '%سواعد%')
            ->pluck('id');
        DB::table('assistant_settings')->update([
            'whatsapp_enabled' => false,
            'groups_enabled' => false,
        ]);
        DB::table('whatsapp_accounts')->update(['assistant_enabled' => false]);
        if ($sawaedIds->isNotEmpty()) {
            DB::table('assistant_settings')->whereIn('company_id', $sawaedIds)->update([
                'whatsapp_enabled' => true,
                'status' => 'active',
            ]);
            DB::table('whatsapp_accounts')
                ->whereIn('company_id', $sawaedIds)
                ->where('provider', 'wasender')
                ->update(['assistant_enabled' => true]);
        }
    }

    public function down(): void
    {
        Schema::table('outbox_messages', fn (Blueprint $table) => $table->dropColumn(['media_type', 'media_path', 'media_mime', 'media_name']));
        Schema::table('messages', fn (Blueprint $table) => $table->dropColumn(['media_type', 'media_path', 'media_mime', 'media_name', 'media_size', 'sender_phone', 'sender_name']));
        Schema::table('conversations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('whatsapp_group_id');
            $table->dropColumn('conversation_type');
        });
        Schema::dropIfExists('whatsapp_groups');
        Schema::table('whatsapp_accounts', fn (Blueprint $table) => $table->dropColumn('assistant_enabled'));
        Schema::table('assistant_settings', fn (Blueprint $table) => $table->dropColumn(['whatsapp_enabled', 'groups_enabled']));
    }
};
