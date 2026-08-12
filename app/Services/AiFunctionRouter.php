<?php

namespace App\Services;

use App\Models\AiConversationThread;
use App\Models\AiFunctionAssistant;
use App\Models\WhatsappGroup;
use Illuminate\Support\Str;

class AiFunctionRouter
{
    /** @return array{assistant:?AiFunctionAssistant,reason:string,score:int} */
    public function resolve(string $companyId, string $body, ?WhatsappGroup $group = null, ?string $senderPhone = null): array
    {
        if ($group?->ai_assistant_id) {
            $assistant = AiFunctionAssistant::query()->withoutGlobalScopes()->where('company_id', $companyId)->whereKey($group->ai_assistant_id)->where('status', 'active')->first();
            if ($assistant) {
                return ['assistant' => $assistant, 'reason' => 'القروب مربوط بالمساعد مباشرة', 'score' => 1000];
            }
        }
        if ($senderPhone) {
            $assistantId = AiConversationThread::query()->withoutGlobalScopes()->where('company_id', $companyId)->where('sender_phone', $senderPhone)
                ->where('status', 'open')->where('last_message_at', '>=', now()->subDays(7))->latest('last_message_at')->value('ai_assistant_id');
            if ($assistantId) {
                $assistant = AiFunctionAssistant::query()->withoutGlobalScopes()->where('company_id', $companyId)->whereKey($assistantId)->where('status', 'active')->first();
                if ($assistant) {
                    return ['assistant' => $assistant, 'reason' => 'استمرار نفس المحادثة الوظيفية', 'score' => 900];
                }
            }
        }
        $text = Str::lower(trim($body));
        $best = null;
        $bestScore = 0;
        $matches = [];
        // Internal assistants are never selected from a public/private chat by
        // keywords alone. They must be explicitly assigned to a trusted group.
        foreach (AiFunctionAssistant::query()->withoutGlobalScopes()->where('company_id', $companyId)->where('status', 'active')->where('category', '!=', 'internal')->orderBy('priority')->get() as $assistant) {
            $score = 0;
            $hit = [];
            foreach ((array) $assistant->routing_keywords as $keyword) {
                if ($keyword !== '' && Str::contains($text, Str::lower((string) $keyword))) {
                    $score += max(2, mb_strlen((string) $keyword));
                    $hit[] = $keyword;
                }
            }
            if ($score > $bestScore) {
                $best = $assistant;
                $bestScore = $score;
                $matches = $hit;
            }
        }
        if ($best) {
            return ['assistant' => $best, 'reason' => 'تطابق الكلمات: '.implode('، ', array_slice($matches, 0, 5)), 'score' => $bestScore];
        }
        $fallback = AiFunctionAssistant::query()->withoutGlobalScopes()->where('company_id', $companyId)->where('status', 'active')->where('category', '!=', 'internal')
            ->whereIn('code', ['customer_service', 'project_followup'])->orderByRaw("case when code='customer_service' then 0 else 1 end")->first()
            ?: AiFunctionAssistant::query()->withoutGlobalScopes()->where('company_id', $companyId)->where('status', 'active')->where('category', '!=', 'internal')->orderBy('priority')->first();

        return ['assistant' => $fallback, 'reason' => 'المساعد الافتراضي لعدم وجود تطابق واضح', 'score' => 0];
    }

    public function isOperations(?AiFunctionAssistant $assistant): bool
    {
        return $assistant?->category === 'operations';
    }
}
