<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $sawaedId = DB::table('companies')->where('code', 'sawaed')->value('id')
            ?: DB::table('companies')->where('name', 'like', '%سواعد%')->value('id');
        if (! $sawaedId) {
            return;
        }

        $linked = DB::table('whatsapp_accounts')
            ->where('company_id', $sawaedId)
            ->where('provider', 'wasender')
            ->exists();
        if (! $linked) {
            $wasenderIds = DB::table('whatsapp_accounts')->where('provider', 'wasender')->pluck('id');
            if ($wasenderIds->count() === 1) {
                DB::table('whatsapp_accounts')->where('id', $wasenderIds->first())->update([
                    'company_id' => $sawaedId,
                    'assistant_enabled' => true,
                    'is_default' => true,
                    'updated_at' => now(),
                ]);
            } elseif ($wasenderIds->isEmpty() && filled(config('services.wasender.api_key'))) {
                $allIds = DB::table('whatsapp_accounts')->pluck('id');
                if ($allIds->count() === 1) {
                    DB::table('whatsapp_accounts')->where('id', $allIds->first())->update([
                        'company_id' => $sawaedId,
                        'provider' => 'wasender',
                        'assistant_enabled' => true,
                        'is_default' => true,
                        'updated_at' => now(),
                    ]);
                }
            }
        }

        DB::table('assistant_settings')->where('company_id', $sawaedId)->update([
            'whatsapp_enabled' => true,
            'status' => 'active',
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        // Data ownership repair is intentionally not reversed.
    }
};
