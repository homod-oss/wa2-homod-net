<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Conversation;
use App\Models\Message;
use App\Services\AiFunctionRouter;
use App\Services\AssistantService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ChatController extends Controller
{
    public function __invoke(Request $request, AssistantService $assistant, AiFunctionRouter $router)
    {
        $data = $request->validate([
            'message' => ['required', 'string', 'max:2000'],
            'conversationId' => ['sometimes', 'nullable', 'uuid'],
            'conversationToken' => ['sometimes', 'nullable', 'string', 'max:100'],
            'companyCode' => ['sometimes', 'nullable', 'string', 'max:80'],
        ]);
        $conversation = null;
        if (! empty($data['conversationId']) && ! empty($data['conversationToken'])) {
            $conversation = Conversation::query()->where('id', $data['conversationId'])->where('public_conversation_token', $data['conversationToken'])->first();
        }
        if (! $conversation) {
            $company = Company::query()->where('status', 'active')
                ->when($data['companyCode'] ?? null, fn ($q, $code) => $q->where('code', $code))
                ->orderByRaw("code = 'almoatamer' desc")->oldest()->first();
            abort_unless($company, 422, 'لا توجد شركة نشطة لاستقبال المحادثة');
            $conversation = Conversation::query()->withoutGlobalScopes()->create([
                'company_id' => $company->id,
                'channel' => 'web',
                'public_conversation_token' => Str::random(64),
                'status' => 'open',
                'mode' => 'bot',
                'department' => 'customer_service',
                'last_customer_message_at' => now(),
                'last_message_at' => now(),
            ]);
        }
        $history = Message::query()
            ->where('conversation_id', $conversation->id)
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
        Message::query()->create(['conversation_id' => $conversation->id, 'direction' => 'inbound', 'sender_type' => 'customer', 'body' => $data['message'], 'delivery_status' => 'received']);
        $resolved = $router->resolve((string) $conversation->company_id, $data['message']);
        $answer = $assistant->answer($data['message'], $history, $conversation->company_id, $resolved['assistant']?->id);
        Message::query()->create(['conversation_id' => $conversation->id, 'direction' => 'outbound', 'sender_type' => 'assistant', 'body' => $answer['reply'], 'delivery_status' => 'sent']);
        $conversation->update(['mode' => $answer['handoff'] ? 'waiting_agent' : 'bot', 'status' => $answer['handoff'] ? 'waiting_agent' : 'open', 'last_customer_message_at' => now(), 'last_message_at' => now()]);

        return ['ok' => true, 'reply' => $answer['reply'], 'handoff' => $answer['handoff'], 'conversationId' => $conversation->id, 'conversationToken' => $conversation->public_conversation_token, 'source' => $answer['source'] ?? null];
    }
}
