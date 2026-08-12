<?php

namespace App\Services;

use App\Models\AiConversationThread;
use Illuminate\Support\Str;

class AiOperationsRouter
{
    public function __construct(private readonly AiFunctionRouter $functionalRouter) {}

    /**
     * Route only clear project/maintenance messages to AI Operations.
     * Generic customer-service and Umrah messages continue to the regular assistant.
     */
    public function shouldHandle(string $companyId, ?string $senderPhone, string $body, ?string $mediaType = null): bool
    {
        if ($senderPhone && $this->hasActiveThread($companyId, $senderPhone)) {
            return true;
        }

        $text = Str::lower(trim($body));
        if ($text === '' || $this->isMediaPlaceholder($text)) {
            return false;
        }

        $resolved = $this->functionalRouter->resolve($companyId, $body, null, $senderPhone);
        if ($resolved['assistant']) {
            return $this->functionalRouter->isOperations($resolved['assistant']);
        }

        return Str::contains($text, [
            'معدة', 'معدات', 'عطل', 'معطل', 'معطلة', 'اعطال', 'أعطال', 'صيانة',
            'كمبروسر', 'ضاغط', 'حفار', 'بوكلين', 'شوتكريت', 'جراوت', 'طرمبة',
            'مولد', 'رافعة', 'ونش', 'قطع غيار', 'بلاغ صيانة', 'توقف المعدة',
            'إنجاز المشروع', 'انجاز المشروع', 'احتياج المشروع', 'معوق المشروع',
            'تأخير المشروع', 'مشكلة بالموقع', 'خطر سلامة', 'حادث بالموقع',
            'equipment', 'machine breakdown', 'breakdown', 'maintenance',
            'spare part', 'project progress', 'project delay', 'site issue',
            'خرابی', 'مشین', 'مرمت', 'پرزے',
        ]);
    }

    private function hasActiveThread(string $companyId, string $senderPhone): bool
    {
        return AiConversationThread::query()->withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->where('sender_phone', $senderPhone)
            ->where('status', 'open')
            ->where('last_message_at', '>=', now()->subDays(7))
            ->where(fn ($query) => $query->whereNotNull('open_ticket_id')->orWhereNotNull('open_task_id'))
            ->exists();
    }

    private function isMediaPlaceholder(string $body): bool
    {
        return str_starts_with($body, '[') && str_ends_with($body, ']');
    }
}
