<?php

namespace App\Jobs;

use App\Models\AiConversationThread;
use App\Models\AssistantSetting;
use App\Models\Conversation;
use App\Models\Message;
use App\Services\AiFunctionRouter;
use App\Services\AiOperationsService;
use App\Services\WhatsAppService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ProcessAiOperationsMessage implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [30, 120, 300];

    public int $timeout = 240;

    public function __construct(public string $messageId) {}

    public function handle(AiOperationsService $operations, WhatsAppService $whatsapp, AiFunctionRouter $router): void
    {
        $message = Message::query()->find($this->messageId);
        if (! $message || $message->direction !== 'inbound') {
            return;
        }
        $conversation = Conversation::query()->with(['whatsappGroup', 'whatsappAccount', 'customer'])->find($message->conversation_id);
        if (! $conversation || ! $conversation->whatsappAccount?->assistant_enabled) {
            return;
        }
        $thread = $conversation->conversation_type === 'personal' ? AiConversationThread::query()->withoutGlobalScopes()
            ->where('company_id', $conversation->company_id)->where('sender_phone', $message->sender_phone)
            ->where('status', 'open')->where('last_message_at', '>=', now()->subDays(7))
            ->latest('last_message_at')->first() : null;
        if ($conversation->mode !== 'bot' && ! $thread) {
            return;
        }
        $settings = AssistantSetting::query()->where('company_id', $conversation->company_id)->latest()->first();
        if (! $settings?->whatsapp_enabled || ($conversation->conversation_type === 'group' && ! $settings->groups_enabled)) {
            return;
        }
        $group = $conversation->whatsappGroup;
        if ($conversation->conversation_type === 'group' && (! $group?->assistant_enabled || ! $group?->auto_reply_enabled)) {
            return;
        }

        $route = $router->resolve($conversation->company_id, (string) $message->body, $group, $message->sender_phone);
        if (! $router->isOperations($route['assistant'])) {
            ReplyToWhatsAppWithAssistant::dispatch($message->id, $route['assistant']?->id);

            return;
        }

        $result = $operations->process($message);
        if (blank($result['reply'] ?? null)) {
            return;
        }
        $dedupe = 'ai-operations-reply-'.$message->id;
        $outbox = $whatsapp->queue([
            'to' => $conversation->conversation_type === 'group' ? $group->group_jid : $conversation->customer?->phone,
            'body' => $result['reply'], 'purpose' => 'service', 'senderType' => 'assistant',
            'conversationId' => $conversation->id, 'whatsappAccountId' => $conversation->whatsapp_account_id,
            'dedupeKey' => $dedupe,
        ]);
        $conversation->update(['mode' => ($result['handoff'] ?? false) ? 'waiting_agent' : 'bot', 'status' => ($result['handoff'] ?? false) ? 'waiting_agent' : 'open', 'last_message_at' => now()]);
        SendWhatsAppMessage::dispatch($outbox->id);
    }
}
