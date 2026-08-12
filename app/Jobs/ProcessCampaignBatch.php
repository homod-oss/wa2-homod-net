<?php

namespace App\Jobs;

use App\Models\Campaign;
use App\Models\Customer;
use App\Models\WhatsappTemplate;
use App\Services\WhatsAppService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

class ProcessCampaignBatch implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public string $campaignId) {}

    public function handle(WhatsAppService $wa): void
    {
        $campaign = Campaign::query()->withoutGlobalScopes()->find($this->campaignId);
        if (! $campaign || $campaign->status !== 'running') {
            return;
        }$template = WhatsappTemplate::query()->withoutGlobalScopes()->find($campaign->whatsapp_template_id);
        if (! $template || $template->status !== 'approved') {
            $campaign->update(['status' => 'paused']);

            return;
        }
        $recipients = DB::table('campaign_recipients')->where('campaign_id', $campaign->id)->where('status', 'queued')->orderBy('created_at')->limit($campaign->messages_per_minute)->get();
        foreach ($recipients as $recipient) {
            $customer = Customer::query()->withoutGlobalScopes()->find($recipient->customer_id);
            if (! $customer || ! $customer->marketing_consent || $customer->whatsapp_opt_out_at || $customer->whatsapp_marketing_opt_out_at) {
                DB::table('campaign_recipients')->where('id', $recipient->id)->update(['status' => 'skipped', 'failure_reason' => 'لا توجد موافقة تسويقية سارية', 'updated_at' => now()]);

                continue;
            }
            try {
                $outbox = $wa->queue(['to' => $customer->phone, 'purpose' => 'marketing', 'campaignName' => $campaign->name, 'templateName' => $template->meta_name, 'templateParameters' => [], 'whatsappAccountId' => $campaign->whatsapp_account_id, 'dedupeKey' => 'campaign-'.$campaign->id.'-'.$customer->id]);
                DB::table('campaign_recipients')->where('id', $recipient->id)->update(['status' => 'sent', 'provider_message_id' => $outbox->id, 'sent_at' => now(), 'updated_at' => now()]);
                $campaign->increment('sent_count');
                SendWhatsAppMessage::dispatch($outbox->id);
            } catch (\Throwable $e) {
                DB::table('campaign_recipients')->where('id', $recipient->id)->update(['status' => 'failed', 'failure_reason' => mb_substr($e->getMessage(), 0, 500), 'updated_at' => now()]);
                $campaign->increment('failed_count');
            }
        }
        if (! DB::table('campaign_recipients')->where('campaign_id', $campaign->id)->where('status', 'queued')->exists()) {
            $campaign->update(['status' => 'completed']);
        }
    }
}
