<?php

namespace App\Console\Commands;

use App\Models\WhatsappAccount;
use App\Models\WhatsappGroup;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

class SyncWhatsappGroups extends Command
{
    protected $signature = 'almoatamer:sync-whatsapp-groups';

    protected $description = 'Sync real WhatsApp group names from WasenderAPI for all active accounts';

    public function handle(): int
    {
        $accounts = WhatsappAccount::query()
            ->where('provider', 'wasender')
            ->where('status', '!=', 'disabled')
            ->get();

        $totalSynced = 0;
        foreach ($accounts as $account) {
            $token = (string) ($account->api_key ?: config('services.wasender.api_key'));
            if ($token === '') {
                continue;
            }
            try {
                $remote = Http::timeout(30)->withToken($token)
                    ->get(rtrim((string) config('services.wasender.base_url'), '/').'/api/groups')
                    ->throw()->json();
            } catch (\Throwable $e) {
                report($e);

                continue;
            }
            $items = data_get($remote, 'data.groups', data_get($remote, 'groups', data_get($remote, 'data', [])));
            foreach (is_array($items) ? $items : [] as $item) {
                if (! is_array($item)) {
                    continue;
                }
                $jid = (string) ($item['jid'] ?? $item['id'] ?? $item['groupId'] ?? '');
                if (! str_ends_with($jid, '@g.us')) {
                    continue;
                }
                WhatsappGroup::query()->updateOrCreate(
                    ['whatsapp_account_id' => $account->id, 'group_jid' => $jid],
                    [
                        'company_id' => $account->company_id,
                        'name' => mb_substr((string) ($item['name'] ?? $item['subject'] ?? $jid), 0, 180),
                        'status' => 'active',
                    ]
                );
                $totalSynced++;
            }
        }
        $this->info("تمت مزامنة {$totalSynced} جروب");

        return self::SUCCESS;
    }
}
