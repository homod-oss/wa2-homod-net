<?php

namespace App\Console\Commands;

use App\Models\Conversation;
use App\Models\OperationalAlert;
use App\Models\Ticket;
use App\Models\WhatsappAccount;
use Illuminate\Console\Command;

class GenerateOperationalAlerts extends Command
{
    protected $signature = 'operations:alerts';

    protected $description = 'Generate deduplicated operational alerts';

    public function handle(): int
    {
        Conversation::query()->whereNull('first_response_at')->where('first_response_due_at', '<', now())->whereNotIn('status', ['closed', 'resolved'])->each(fn ($c) => $this->recordAlert($c->company_id, 'response_overdue', 'critical', 'تأخر الرد على العميل', 'تجاوزت المحادثة زمن أول رد', 'conversation', $c->id));
        Ticket::query()->where('due_at', '<', now())->whereNotIn('status', ['closed', 'resolved'])->each(fn ($t) => $this->recordAlert($t->company_id, 'ticket_overdue', 'warning', 'تذكرة متأخرة', 'تجاوزت التذكرة موعد الإنجاز', 'ticket', $t->id));
        WhatsappAccount::query()->where('status', '!=', 'active')->each(fn ($a) => $this->recordAlert($a->company_id, 'channel_inactive', 'critical', 'قناة واتساب متوقفة', 'تحتاج القناة إلى فحص الاتصال', 'whatsapp_account', $a->id));

        return self::SUCCESS;
    }

    private function recordAlert(?string $company, string $type, string $severity, string $title, string $message, string $subject, string $id): void
    {
        OperationalAlert::query()->firstOrCreate(['company_id' => $company, 'type' => $type, 'subject_type' => $subject, 'subject_id' => $id, 'resolved_at' => null], ['severity' => $severity, 'title' => $title, 'message' => $message]);
    }
}
