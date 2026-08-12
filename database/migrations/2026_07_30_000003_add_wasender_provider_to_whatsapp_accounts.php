<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('whatsapp_accounts', function (Blueprint $table) {
            $table->string('phone_number_id')->nullable()->change();
            if (! Schema::hasColumn('whatsapp_accounts', 'provider')) {
                $table->string('provider', 30)->default('meta')->after('department')->index();
            }
            if (! Schema::hasColumn('whatsapp_accounts', 'api_key')) {
                $table->text('api_key')->nullable()->after('app_secret');
            }
            if (! Schema::hasColumn('whatsapp_accounts', 'webhook_secret')) {
                $table->text('webhook_secret')->nullable()->after('api_key');
            }
        });
    }

    public function down(): void
    {
        Schema::table('whatsapp_accounts', function (Blueprint $table) {
            $columns = array_values(array_filter(
                ['provider', 'api_key', 'webhook_secret'],
                fn (string $column) => Schema::hasColumn('whatsapp_accounts', $column)
            ));
            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });
    }
};
