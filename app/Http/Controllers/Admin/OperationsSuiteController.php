<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AutomationFlow;
use App\Models\Campaign;
use App\Models\Customer;
use App\Models\OperationalAlert;
use App\Models\WhatsappAccount;
use App\Models\WhatsappTemplate;
use App\Services\AuditService;
use App\Services\WhatsAppService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class OperationsSuiteController extends Controller
{
    public function overview(Request $request)
    {
        return ['ok' => true,
            'templates' => WhatsappTemplate::query()->latest()->limit(500)->get(),
            'flows' => AutomationFlow::query()->latest()->limit(500)->get(),
            'campaigns' => Campaign::query()->with('template')->latest()->limit(500)->get(),
            'alerts' => OperationalAlert::query()->whereNull('resolved_at')->latest()->limit(500)->get(),
            'channels' => WhatsappAccount::query()->where('status', 'active')->get(['id', 'name', 'phone_number', 'provider']),
            'summary' => [
                'activeTemplates' => WhatsappTemplate::query()->where('status', 'approved')->count(),
                'activeFlows' => AutomationFlow::query()->where('status', 'active')->count(),
                'runningCampaigns' => Campaign::query()->whereIn('status', ['scheduled', 'running', 'paused'])->count(),
                'unresolvedAlerts' => OperationalAlert::query()->whereNull('resolved_at')->count(),
            ],
        ];
    }

    public function storeTemplate(Request $r, AuditService $audit)
    {
        $d = $r->validate(['displayName' => 'required|string|max:160', 'metaName' => 'required|regex:/^[a-z0-9_]+$/|max:512', 'language' => 'required|string|max:12', 'category' => ['required', Rule::in(['utility', 'marketing', 'authentication'])], 'body' => 'required|string|max:4096', 'variables' => 'array', 'whatsappAccountId' => 'nullable|uuid|exists:whatsapp_accounts,id']);
        $companyId = $this->company($r);
        if (isset($d['whatsappAccountId'])) {
            $account = WhatsappAccount::query()->withoutGlobalScopes()->findOrFail($d['whatsappAccountId']);
            abort_unless($account->company_id === $companyId, 422, 'القناة تابعة لشركة أخرى');
        }
        $m = WhatsappTemplate::query()->create(['company_id' => $companyId, 'display_name' => $d['displayName'], 'meta_name' => $d['metaName'], 'language' => $d['language'], 'category' => $d['category'], 'body' => $d['body'], 'variables' => $d['variables'] ?? [], 'whatsapp_account_id' => $d['whatsappAccountId'] ?? null, 'status' => 'draft']);
        $audit->record($r, 'whatsapp_template.created', 'whatsapp_template', $m);

        return response()->json(['ok' => true, 'template' => $m], 201);
    }

    public function syncTemplates(Request $r, WhatsAppService $wa, AuditService $audit)
    {
        $d = $r->validate(['whatsappAccountId' => 'required|uuid|exists:whatsapp_accounts,id']);
        $account = WhatsappAccount::query()->withoutGlobalScopes()->findOrFail($d['whatsappAccountId']);
        $this->authorizeCompany($r, $account->company_id);
        $result = $wa->syncMetaTemplates($account);
        $audit->record($r, 'whatsapp_templates.synced', 'whatsapp_account', $account, $result);

        return ['ok' => true] + $result;
    }

    public function updateTemplate(Request $r, WhatsappTemplate $template, AuditService $audit)
    {
        $this->authorizeCompany($r, $template->company_id);
        $d = $r->validate(['displayName' => 'sometimes|string|max:160', 'body' => 'sometimes|string|max:4096', 'variables' => 'sometimes|array', 'category' => ['sometimes', Rule::in(['utility', 'marketing', 'authentication'])], 'status' => ['sometimes', Rule::in(['draft', 'pending', 'approved', 'rejected', 'disabled'])]]);
        $template->update(['display_name' => $d['displayName'] ?? $template->display_name, 'body' => $d['body'] ?? $template->body, 'variables' => $d['variables'] ?? $template->variables, 'category' => $d['category'] ?? $template->category, 'status' => $d['status'] ?? $template->status]);
        $audit->record($r, 'whatsapp_template.updated', 'whatsapp_template', $template, $d);

        return ['ok' => true, 'template' => $template];
    }

    public function destroyTemplate(Request $r, WhatsappTemplate $template, AuditService $audit)
    {
        $this->authorizeCompany($r, $template->company_id);
        abort_if(Campaign::query()->where('whatsapp_template_id', $template->id)->whereIn('status', ['scheduled', 'running', 'paused'])->exists(), 409, 'القالب مرتبط بحملة نشطة');
        $audit->record($r, 'whatsapp_template.deleted', 'whatsapp_template', $template);
        $template->delete();

        return ['ok' => true];
    }

    public function storeFlow(Request $r, AuditService $audit)
    {
        $d = $r->validate(['name' => 'required|string|max:180', 'triggerType' => 'required|string|max:60', 'triggerConfig' => 'array', 'steps' => 'required|array|min:1|max:100', 'steps.*.type' => ['required', Rule::in(['message', 'question', 'condition', 'delay', 'assign', 'ticket', 'payment_link', 'file', 'handoff'])], 'status' => ['nullable', Rule::in(['draft', 'active', 'paused'])]]);
        $m = AutomationFlow::query()->create(['company_id' => $this->company($r), 'name' => $d['name'], 'trigger_type' => $d['triggerType'], 'trigger_config' => $d['triggerConfig'] ?? [], 'steps' => $d['steps'], 'status' => $d['status'] ?? 'draft', 'created_by' => $r->user()->id]);
        $audit->record($r, 'automation_flow.created', 'automation_flow', $m);

        return response()->json(['ok' => true, 'flow' => $m], 201);
    }

    public function updateFlow(Request $r, AutomationFlow $flow, AuditService $audit)
    {
        $this->authorizeCompany($r, $flow->company_id);
        $d = $r->validate(['name' => 'sometimes|string|max:180', 'steps' => 'sometimes|array|min:1|max:100', 'status' => ['sometimes', Rule::in(['draft', 'active', 'paused'])]]);
        $flow->update(['name' => $d['name'] ?? $flow->name, 'steps' => $d['steps'] ?? $flow->steps, 'status' => $d['status'] ?? $flow->status]);
        $audit->record($r, 'automation_flow.updated', 'automation_flow', $flow, $d);

        return ['ok' => true, 'flow' => $flow];
    }

    public function destroyFlow(Request $r, AutomationFlow $flow, AuditService $audit)
    {
        $this->authorizeCompany($r, $flow->company_id);
        abort_if($flow->status === 'active', 409, 'أوقف المسار قبل حذفه');
        $audit->record($r, 'automation_flow.deleted', 'automation_flow', $flow);
        $flow->delete();

        return ['ok' => true];
    }

    public function storeCampaign(Request $r, AuditService $audit)
    {
        $d = $r->validate(['name' => 'required|string|max:180', 'whatsappAccountId' => 'required|uuid|exists:whatsapp_accounts,id', 'whatsappTemplateId' => 'required|uuid|exists:whatsapp_templates,id', 'audienceFilters' => 'array', 'scheduledAt' => 'nullable|date|after_or_equal:now', 'messagesPerMinute' => 'integer|min:1|max:60']);
        $companyId = $this->company($r);
        $account = WhatsappAccount::query()->withoutGlobalScopes()->findOrFail($d['whatsappAccountId']);
        $template = WhatsappTemplate::query()->withoutGlobalScopes()->findOrFail($d['whatsappTemplateId']);
        abort_unless($account->company_id === $companyId && $template->company_id === $companyId, 422, 'القناة أو القالب تابع لشركة أخرى');
        abort_unless($template->status === 'approved', 422, 'يجب اختيار قالب معتمد');
        $filters = $d['audienceFilters'] ?? [];
        $audience = Customer::query()->where('company_id', $companyId)->where('marketing_consent', true)->whereNull('whatsapp_opt_out_at')->whereNull('whatsapp_marketing_opt_out_at')->when($filters['country'] ?? null, fn ($q, $v) => $q->where('country', $v))->when($filters['language'] ?? null, fn ($q, $v) => $q->where('language', $v));
        $m = Campaign::query()->create(['company_id' => $companyId, 'name' => $d['name'], 'whatsapp_account_id' => $d['whatsappAccountId'], 'whatsapp_template_id' => $d['whatsappTemplateId'], 'audience_filters' => $filters, 'scheduled_at' => $d['scheduledAt'] ?? null, 'messages_per_minute' => $d['messagesPerMinute'] ?? 20, 'total_recipients' => $audience->count(), 'status' => isset($d['scheduledAt']) ? 'scheduled' : 'draft', 'created_by' => $r->user()->id]);
        $audience->pluck('id')->chunk(1000)->each(fn ($ids) => DB::table('campaign_recipients')->insert($ids->map(fn ($id) => ['id' => (string) Str::uuid(), 'campaign_id' => $m->id, 'customer_id' => $id, 'status' => 'queued', 'created_at' => now(), 'updated_at' => now()])->all()));
        $audit->record($r, 'campaign.created', 'campaign', $m);

        return response()->json(['ok' => true, 'campaign' => $m], 201);
    }

    public function campaignAction(Request $r, Campaign $campaign, AuditService $audit)
    {
        $this->authorizeCompany($r, $campaign->company_id);
        $d = $r->validate(['action' => ['required', Rule::in(['start', 'pause', 'resume', 'cancel'])]]);
        $next = ['start' => 'running', 'pause' => 'paused', 'resume' => 'running', 'cancel' => 'cancelled'][$d['action']];
        abort_if(in_array($campaign->status, ['completed', 'cancelled'], true), 409, 'الحملة منتهية');
        $campaign->update(['status' => $next]);
        $audit->record($r, 'campaign.'.$d['action'], 'campaign', $campaign);

        return ['ok' => true, 'campaign' => $campaign];
    }

    public function resolveAlert(Request $r, OperationalAlert $alert, AuditService $audit)
    {
        $this->authorizeCompany($r, $alert->company_id);
        $alert->update(['read_at' => $alert->read_at ?: now(), 'resolved_at' => now()]);
        $audit->record($r, 'alert.resolved', 'operational_alert', $alert);

        return ['ok' => true];
    }

    private function company(Request $r): string
    {
        $id = $r->input('companyId', $r->user()->company_id);
        abort_unless($id && $r->user()->canAccessCompany($id), 403);

        return $id;
    }

    private function authorizeCompany(Request $r, ?string $id): void
    {
        abort_unless($r->user()->canAccessCompany($id), 403, 'السجل تابع لشركة أخرى');
    }
}
