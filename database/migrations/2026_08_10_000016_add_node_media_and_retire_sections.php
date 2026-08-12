<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const SECTIONS = [
        'payments_finance', 'quotes_orders', 'sales_hub', 'security', 'alerts',
        'campaigns', 'knowledge', 'files', 'bookings', 'experience', 'crm',
        'business', 'marketing',
    ];

    public function up(): void
    {
        DB::table('navigation_items')->whereIn('section_key', self::SECTIONS)->update([
            'is_visible' => false,
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('navigation_items')->whereIn('section_key', self::SECTIONS)->update([
            'is_visible' => true,
            'updated_at' => now(),
        ]);
    }
};
