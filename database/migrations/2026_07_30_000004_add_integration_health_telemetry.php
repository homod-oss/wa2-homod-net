<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('whatsapp_accounts', function (Blueprint $table) {
            if (! Schema::hasColumn('whatsapp_accounts', 'last_send_at')) {
                $table->timestamp('last_send_at')->nullable()->after('last_test_at');
            }
            if (! Schema::hasColumn('whatsapp_accounts', 'last_send_status')) {
                $table->string('last_send_status', 30)->nullable()->after('last_send_at');
            }
            if (! Schema::hasColumn('whatsapp_accounts', 'last_webhook_at')) {
                $table->timestamp('last_webhook_at')->nullable()->after('last_send_status');
            }
            if (! Schema::hasColumn('whatsapp_accounts', 'last_webhook_event')) {
                $table->string('last_webhook_event', 80)->nullable()->after('last_webhook_at');
            }
        });

        Schema::table('outbox_messages', function (Blueprint $table) {
            $table->index(['whatsapp_account_id', 'status', 'created_at'], 'outbox_account_status_created_idx');
            $table->index('provider_message_id', 'outbox_provider_message_idx');
        });

        Schema::table('integration_events', function (Blueprint $table) {
            $table->index(['provider', 'status', 'created_at'], 'integration_provider_status_created_idx');
        });
    }

    public function down(): void
    {
        Schema::table('integration_events', function (Blueprint $table) {
            $table->dropIndex('integration_provider_status_created_idx');
        });
        Schema::table('outbox_messages', function (Blueprint $table) {
            $table->dropIndex('outbox_account_status_created_idx');
            $table->dropIndex('outbox_provider_message_idx');
        });
        Schema::table('whatsapp_accounts', function (Blueprint $table) {
            $columns = array_values(array_filter(
                ['last_send_at', 'last_send_status', 'last_webhook_at', 'last_webhook_event'],
                fn (string $column) => Schema::hasColumn('whatsapp_accounts', $column)
            ));
            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });
    }
};
