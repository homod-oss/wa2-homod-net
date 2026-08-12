<?php

namespace App\Jobs;

use App\Models\AiFunctionAssistant;
use App\Models\AssistantSetting;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\OutboxMessage;
use App\Services\AiFunctionRouter;
use App\Services\AssistantService;
use App\Services\IntegrationSettingsService;
use App\Services\WhatsAppService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ReplyToWhatsAppWithAssistant implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [15, 60, 180];

    public int $timeout = 45;

    public function __construct(public string $messageId, public ?string $assistantId = null) {}

    public function handle(AssistantService $assistant, WhatsAppService $whatsapp, IntegrationSettingsService $integrations, AiFunctionRouter $router): void
    {
        if (! config('services.openai.whatsapp_auto_reply')) {
            return;
        }

        $incoming = Message::query()->find($this->messageId);
        if (! $incoming || $incoming->direction !== 'inbound' || $incoming->sender_type !== 'customer') {
            return;
        }

        $conversation = Conversation::query()->with(['customer', 'whatsappAccount', 'whatsappGroup'])->find($incoming->conversation_id);
        $settings = $conversation ? AssistantSetting::query()->where('company_id', $conversation->company_id)->latest()->first() : null;
        if (! $settings?->whatsapp_enabled || $settings->status !== 'active' || ! $conversation?->whatsappAccount?->assistant_enabled) {
            return;
        }
        if ($conversation->conversation_type === 'group' && (
            ! $settings->groups_enabled
            || ! $conversation->whatsappGroup?->assistant_enabled
            || ! $conversation->whatsappGroup?->auto_reply_enabled
        )) {
            return;
        }
        if (blank($integrations->openAi($conversation?->company_id)['key'])) {
            return;
        }
        if (! $this->canReply($conversation) || $this->isMediaPlaceholder($incoming->body)) {
            if ($conversation && $this->isMediaPlaceholder($incoming->body) && $conversation->mode === 'bot') {
                $conversation->update(['mode' => 'waiting_agent', 'status' => 'waiting_agent']);
            }

            return;
        }

        $dedupeKey = 'assistant-inbound-'.$incoming->id;
        if (OutboxMessage::query()->where('dedupe_key', $dedupeKey)->exists()) {
            return;
        }

        $history = Message::query()
            ->where('conversation_id', $conversation->id)
            ->where('id', '!=', $incoming->id)
            ->where('created_at', '>=', now()->subDay())
            ->latest('created_at')
            ->limit(20)
            ->get()
            ->reverse()
            ->map(fn (Message $message) => [
                'role' => $message->direction === 'inbound' ? 'user' : 'assistant',
                'content' => mb_substr($message->body, 0, 2000),
            ])
            ->values()
            ->all();

        $resolved = $this->assistantId
            ? ['assistant' => AiFunctionAssistant::query()->withoutGlobalScopes()
                ->where('company_id', $conversation->company_id)->whereKey($this->assistantId)->where('status', 'active')->first()]
            : $router->resolve($conversation->company_id, (string) $incoming->body, $conversation->whatsappGroup, $incoming->sender_phone);
        $functional = $resolved['assistant'] ?? null;
        if (! $functional || ! $functional->auto_reply_enabled) {
            return;
        }

        $answer = $assistant->answer($incoming->body, $history, $conversation->company_id, $functional->id);
        $conversation->refresh();
        if (! $this->canReply($conversation) || blank($answer['reply'] ?? null)) {
            return;
        }

        $outbox = $whatsapp->queue([
            'to' => $conversation->conversation_type === 'group' ? $conversation->whatsappGroup->group_jid : $conversation->customer->phone,
            'body' => $answer['reply'],
            'purpose' => 'service',
            'senderType' => 'assistant',
            'conversationId' => $conversation->id,
            'whatsappAccountId' => $conversation->whatsapp_account_id,
            'dedupeKey' => $dedupeKey,
        ]);

        $handoff = (bool) ($answer['handoff'] ?? false);
        $conversation->update([
            'mode' => $handoff ? 'waiting_agent' : 'bot',
            'status' => $handoff ? 'waiting_agent' : 'open',
            'last_message_at' => now(),
            'handoff_reason' => $handoff ? ($answer['source'] ?? 'assistant_handoff') : null,
        ]);

        SendWhatsAppMessage::dispatch($outbox->id);
    }

    private function canReply(?Conversation $conversation): bool
    {
        return $conversation
            && $conversation->channel === 'whatsapp'
            && (! $conversation->last_human_reply_at || $conversation->last_human_reply_at->lt(now()->subMinutes(10)))
            && in_array($conversation->status, ['open', 'pending', 'waiting_agent'], true)
            && ($conversation->conversation_type === 'group' ? $conversation->whatsappGroup?->group_jid : $conversation->customer?->phone)
            && $conversation->whatsapp_account_id
            && ! $conversation->opt_out_at;
    }

    private function isMediaPlaceholder(string $body): bool
    {
        return str_starts_with($body, '[') && str_ends_with($body, ']');
    }
}
