<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AssistantSetting;
use App\Models\Company;
use App\Services\AuditService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AssistantSettingsController extends Controller
{
    public function show(Request $request)
    {
        $companyId = $request->query('companyId', $request->user()->company_id);
        abort_unless($request->user()->canAccessCompany($companyId), 403);

        return ['ok' => true, 'companyId' => $companyId, 'isSuperAdmin' => $request->user()->is_super_admin, 'companies' => Company::query()->when(! $request->user()->is_super_admin, fn ($q) => $q->whereKey($request->user()->company_id))->orderBy('name')->get(['id', 'name', 'status']), 'settings' => $this->row(AssistantSetting::query()->where('company_id', $companyId)->latest()->first())];
    }

    public function update(Request $request, AuditService $audit)
    {
        $data = $request->validate(['tone' => ['required', Rule::in(['friendly_professional', 'warm_concise', 'formal'])], 'maxWords' => ['required', 'integer', 'between:20,300'], 'maxSentences' => ['required', 'integer', 'between:1,12'], 'confidenceThreshold' => ['required', 'integer', 'between:0,100'], 'allowedTopics' => ['required', 'array', 'max:100'], 'allowedTopics.*' => ['string', 'max:100'], 'blockedTopics' => ['required', 'array', 'max:100'], 'blockedTopics.*' => ['string', 'max:100'], 'fallbackMessage' => ['required', 'string', 'max:500'], 'handoffEnabled' => ['required', 'boolean'], 'whatsappEnabled' => ['required', 'boolean'], 'groupsEnabled' => ['required', 'boolean']]);
        $companyId = $request->input('companyId', $request->user()->company_id);
        abort_unless($request->user()->canAccessCompany($companyId), 403);
        $s = AssistantSetting::query()->where('company_id', $companyId)->latest()->first() ?: new AssistantSetting(['company_id' => $companyId, 'display_name' => 'المساعد الذكي', 'assistant_name' => 'المساعد الذكي', 'status' => 'active']);
        $s->fill(['tone' => $data['tone'], 'max_words' => $data['maxWords'], 'max_sentences' => $data['maxSentences'], 'confidence_threshold' => $data['confidenceThreshold'], 'allowed_topics' => $data['allowedTopics'], 'blocked_topics' => $data['blockedTopics'], 'fallback_message' => $data['fallbackMessage'], 'handoff_enabled' => $data['handoffEnabled'], 'whatsapp_enabled' => $data['whatsappEnabled'], 'groups_enabled' => $data['groupsEnabled'], 'status' => $data['whatsappEnabled'] ? 'active' : 'disabled', 'updated_by' => $request->user()->id])->save();
        $audit->record($request, 'assistant.settings_updated', 'assistant_setting', $s);

        return ['ok' => true, 'settings' => $this->row($s)];
    }

    private function row(?AssistantSetting $s): array
    {
        if (! $s) {
            return [];
        }

        return ['id' => $s->id, 'companyId' => $s->company_id, 'displayName' => $s->display_name, 'tone' => $s->tone, 'maxWords' => $s->max_words, 'maxSentences' => $s->max_sentences, 'allowedTopics' => $s->allowed_topics, 'blockedTopics' => $s->blocked_topics, 'handoffEnabled' => $s->handoff_enabled, 'whatsappEnabled' => $s->whatsapp_enabled, 'groupsEnabled' => $s->groups_enabled, 'confidenceThreshold' => $s->confidence_threshold, 'fallbackMessage' => $s->fallback_message, 'status' => $s->status, 'updatedAt' => $s->updated_at?->toIso8601String()];
    }
}
