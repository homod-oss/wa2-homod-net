<?php

namespace App\Console\Commands;

use App\Jobs\ProcessCampaignBatch;
use App\Models\Campaign;
use Illuminate\Console\Command;

class DispatchCampaigns extends Command
{
    protected $signature = 'operations:campaigns';

    protected $description = 'Dispatch due consent-based WhatsApp campaign batches';

    public function handle(): int
    {
        Campaign::query()->withoutGlobalScopes()->where('status', 'scheduled')->where('scheduled_at', '<=', now())->update(['status' => 'running']);
        Campaign::query()->withoutGlobalScopes()->where('status', 'running')->pluck('id')->each(fn ($id) => ProcessCampaignBatch::dispatch($id));

        return self::SUCCESS;
    }
}
