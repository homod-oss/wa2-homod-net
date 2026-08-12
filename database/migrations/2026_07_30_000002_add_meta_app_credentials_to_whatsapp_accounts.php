<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('whatsapp_accounts', function (Blueprint $table) {
            if (! Schema::hasColumn('whatsapp_accounts', 'app_id')) {
                $table->string('app_id', 40)->nullable()->after('business_account_id');
            }

            if (! Schema::hasColumn('whatsapp_accounts', 'app_secret')) {
                $table->text('app_secret')->nullable()->after('app_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('whatsapp_accounts', function (Blueprint $table) {
            $columns = array_values(array_filter(
                ['app_id', 'app_secret'],
                fn (string $column) => Schema::hasColumn('whatsapp_accounts', $column)
            ));

            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });
    }
};
