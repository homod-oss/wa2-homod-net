<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('integration_events', function (Blueprint $table) {
            if (! Schema::hasColumn('integration_events', 'whatsapp_account_id')) {
                $table->foreignUuid('whatsapp_account_id')
                    ->nullable()
                    ->after('provider')
                    ->constrained('whatsapp_accounts')
                    ->nullOnDelete();
                $table->index(
                    ['provider', 'whatsapp_account_id', 'status', 'next_attempt_at'],
                    'integration_webhook_recovery_idx'
                );
            }
        });
    }

    public function down(): void
    {
        Schema::table('integration_events', function (Blueprint $table) {
            if (Schema::hasColumn('integration_events', 'whatsapp_account_id')) {
                $table->dropIndex('integration_webhook_recovery_idx');
                $table->dropConstrainedForeignId('whatsapp_account_id');
            }
        });
    }
};
