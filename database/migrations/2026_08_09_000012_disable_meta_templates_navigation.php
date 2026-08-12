<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('navigation_items')) {
            DB::table('navigation_items')
                ->where('section_key', 'templates')
                ->update(['is_visible' => false, 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('navigation_items')) {
            DB::table('navigation_items')
                ->where('section_key', 'templates')
                ->update(['is_visible' => true, 'updated_at' => now()]);
        }
    }
};
