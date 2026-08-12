<?php

namespace App\Console\Commands;

use App\Jobs\SendWhatsAppMessage;
use App\Models\AiConversationThread;
use App\Models\MaintenanceTicket;
use App\Models\ProjectTask;
use App\Models\User;
use App\Models\WhatsappAccount;
use App\Models\WhatsappGroup;
use App\Services\WhatsAppService;
use Illuminate\Console\Command;

class RunAiOperationsFollowups extends Command
{
    protected $signature = 'ai-operations:followups {--limit=100}';

    protected $description = 'Send deduplicated private WhatsApp follow-ups for open AI Operations tasks and maintenance tickets';

    public function handle(WhatsAppService $whatsapp): int
    {
        $limit = max(1, min(500, (int) $this->option('limit')));
        $sent = 0;
        ProjectTask::query()->withoutGlobalScopes()->whereNotNull('assigned_user_id')->whereNotNull('next_followup_at')->where('next_followup_at', '<=', now())->whereColumn('followup_count', '<', 'max_followups')->whereNotIn('status', ['completed', 'cancelled'])->limit($limit)->each(function (ProjectTask $task) use ($whatsapp, &$sent) {
            $user = User::query()->find($task->assigned_user_id);
            if (blank($user?->whatsapp_phone)) {
                return;
            }
            $group = WhatsappGroup::query()->withoutGlobalScopes()->where('company_id', $task->company_id)->where('project_id', $task->project_id)->where('private_followup_enabled', true)->first();
            $account = $this->account($task->company_id, $group?->whatsapp_account_id);
            if (! $account) {
                return;
            }
            AiConversationThread::query()->withoutGlobalScopes()->updateOrCreate(
                ['company_id' => $task->company_id, 'context_type' => 'task', 'context_id' => $task->id, 'sender_phone' => $user->whatsapp_phone],
                ['group_id' => $group?->id, 'user_id' => $user->id, 'open_task_id' => $task->id, 'open_ticket_id' => null, 'last_message_at' => now(), 'status' => 'open']
            );
            $outbox = $whatsapp->queue(['to' => $user->whatsapp_phone, 'body' => 'متابعة مهمة مشروع: '.$task->title.'. الحالة الحالية: '.$task->status.'. الرجاء تحديث الحالة.', 'purpose' => 'service', 'senderType' => 'assistant', 'whatsappAccountId' => $account->id, 'dedupeKey' => 'ai-task-followup:'.$task->id.':'.($task->followup_count + 1)]);
            SendWhatsAppMessage::dispatch($outbox->id);
            $task->update(['last_followup_at' => now(), 'next_followup_at' => now()->addHours(6), 'followup_count' => $task->followup_count + 1]);
            $sent++;
        });
        MaintenanceTicket::query()->withoutGlobalScopes()->whereNotNull('assigned_to')->whereNotNull('next_followup_at')->where('next_followup_at', '<=', now())->whereColumn('followup_count', '<', 'max_followups')->whereNotIn('status', ['closed'])->limit(max(0, $limit - $sent))->each(function (MaintenanceTicket $ticket) use ($whatsapp, &$sent) {
            $user = User::query()->find($ticket->assigned_to);
            if (blank($user?->whatsapp_phone)) {
                return;
            }
            $group = $ticket->source_group_id ? WhatsappGroup::query()->withoutGlobalScopes()->whereKey($ticket->source_group_id)->where('private_followup_enabled', true)->first() : null;
            $account = $this->account($ticket->company_id, $group?->whatsapp_account_id);
            if (! $account) {
                return;
            }
            AiConversationThread::query()->withoutGlobalScopes()->updateOrCreate(
                ['company_id' => $ticket->company_id, 'context_type' => 'maintenance_ticket', 'context_id' => $ticket->id, 'sender_phone' => $user->whatsapp_phone],
                ['group_id' => $group?->id, 'user_id' => $user->id, 'open_ticket_id' => $ticket->id, 'open_task_id' => null, 'last_message_at' => now(), 'status' => 'open']
            );
            $outbox = $whatsapp->queue(['to' => $user->whatsapp_phone, 'body' => 'متابعة البلاغ '.$ticket->ticket_number.': '.$ticket->fault_description.'. الحالة: '.$ticket->status.'. الرجاء إرسال آخر تحديث وصور أو قراءات عند الحاجة.', 'purpose' => 'service', 'senderType' => 'assistant', 'whatsappAccountId' => $account->id, 'dedupeKey' => 'ai-ticket-followup:'.$ticket->id.':'.($ticket->followup_count + 1)]);
            SendWhatsAppMessage::dispatch($outbox->id);
            $ticket->update(['last_followup_at' => now(), 'next_followup_at' => now()->addHours(3), 'followup_count' => $ticket->followup_count + 1]);
            $sent++;
        });
        $this->info('Queued private follow-ups: '.$sent);

        return self::SUCCESS;
    }

    private function account(string $companyId, ?string $preferred): ?WhatsappAccount
    {
        return WhatsappAccount::query()->withoutGlobalScopes()->where('company_id', $companyId)->where('status', 'active')->when($preferred, fn ($q) => $q->orderByRaw('id = ? desc', [$preferred]))->orderByDesc('is_default')->first();
    }
}
