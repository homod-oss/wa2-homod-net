<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Conversation;
use App\Models\WhatsappAccount;
use App\Models\WhatsappGroup;
use App\Services\AuditService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\Rule;

class WhatsappGroupController extends Controller
{
    public function index(Request $request)
    {
        $companyId = (string) ($request->query('companyId') ?: $request->user()->company_id);
        abort_unless($request->user()->canAccessCompany($companyId), 403);
        $query = WhatsappGroup::query()->with(['whatsappAccount', 'functionalAssistant'])
            ->where('company_id', $companyId)
            ->when($request->filled('whatsappAccountId'), fn ($q) => $q->where('whatsapp_account_id', $request->query('whatsappAccountId')));

        return ['ok' => true, 'groups' => $query->orderBy('name')->get()->map(fn ($group) => $this->row($group))];
    }

    public function sync(Request $request, WhatsappAccount $whatsappNumber, AuditService $audit)
    {
        abort_unless($request->user()->canAccessCompany($whatsappNumber->company_id), 403);
        abort_unless($whatsappNumber->provider === 'wasender', 422, 'مزامنة القروبات متاحة لقناة WaSenderAPI فقط');
        $token = (string) ($whatsappNumber->api_key ?: config('services.wasender.api_key'));
        abort_if($token === '', 422, 'مفتاح WaSenderAPI غير مهيأ');
        $synced = 0;
        $page = 1;
        do {
            $remote = Http::timeout(30)->withToken($token)->get(rtrim((string) config('services.wasender.base_url'), '/').'/api/groups', ['page' => $page, 'limit' => 100])->throw()->json();
            $items = data_get($remote, 'data.groups', data_get($remote, 'groups', data_get($remote, 'data', [])));
            foreach (is_array($items) ? $items : [] as $item) {
                if (! is_array($item)) {
                    continue;
                }
                $jid = $this->normalizeJid((string) ($item['jid'] ?? $item['id'] ?? $item['groupId'] ?? ''));
                if ($jid === '') {
                    continue;
                }
                $name = mb_substr(trim((string) ($item['name'] ?? $item['subject'] ?? '')) ?: 'مجموعة واتساب '.substr($jid, 0, 12), 0, 180);
                $group = WhatsappGroup::query()->updateOrCreate(
                    ['whatsapp_account_id' => $whatsappNumber->id, 'group_jid' => $jid],
                    ['company_id' => $whatsappNumber->company_id, 'name' => $name, 'status' => 'active']
                );
                Conversation::query()->where('whatsapp_account_id', $whatsappNumber->id)->where('conversation_type', 'group')->whereHas('whatsappGroup', fn ($q) => $q->where('group_jid', $jid))->update(['whatsapp_group_id' => $group->id]);
                $synced++;
            }
            $hasMore = (bool) (data_get($remote, 'data.hasMore') ?? data_get($remote, 'hasMore') ?? false);
            $next = data_get($remote, 'data.nextPage') ?? data_get($remote, 'nextPage');
            $page = $next ? (int) $next : $page + 1;
        } while (($hasMore || $next) && $page <= 100);
        $audit->record($request, 'whatsapp_groups.synced', 'whatsapp_account', $whatsappNumber, ['synced' => $synced]);

        return ['ok' => true, 'synced' => $synced];
    }

    public function update(Request $request, WhatsappGroup $whatsappGroup, AuditService $audit)
    {
        abort_unless($request->user()->canAccessCompany($whatsappGroup->company_id), 403);
        $data = $request->validate([
            'assistantEnabled' => ['sometimes', 'boolean'], 'groupType' => ['sometimes', 'in:project,maintenance,management,warehouse,procurement,other'],
            'assistantType' => ['sometimes', 'in:project_followup,maintenance,mixed'], 'projectId' => ['nullable', 'uuid', Rule::exists('ai_projects', 'id')->where('company_id', $whatsappGroup->company_id)],
            'assistantId' => ['nullable', 'uuid', Rule::exists('ai_function_assistants', 'id')->where('company_id', $whatsappGroup->company_id)->where('status', 'active')],
            'autoReplyEnabled' => ['sometimes', 'boolean'], 'privateFollowupEnabled' => ['sometimes', 'boolean'], 'allowCreateTasks' => ['sometimes', 'boolean'],
            'allowCreateTickets' => ['sometimes', 'boolean'], 'allowProgressUpdates' => ['sometimes', 'boolean'], 'allowMediaAnalysis' => ['sometimes', 'boolean'],
            'vectorStoreId' => ['nullable', 'string', 'max:160'],
        ]);
        $mapped = ['assistant_enabled' => 'assistantEnabled', 'group_type' => 'groupType', 'assistant_type' => 'assistantType', 'ai_assistant_id' => 'assistantId', 'project_id' => 'projectId', 'auto_reply_enabled' => 'autoReplyEnabled', 'private_followup_enabled' => 'privateFollowupEnabled', 'allow_create_tasks' => 'allowCreateTasks', 'allow_create_tickets' => 'allowCreateTickets', 'allow_progress_updates' => 'allowProgressUpdates', 'allow_media_analysis' => 'allowMediaAnalysis', 'vector_store_id' => 'vectorStoreId'];
        $updates = [];
        foreach ($mapped as $column => $key) {
            if (array_key_exists($key, $data)) {
                $updates[$column] = $data[$key];
            }
        }
        $whatsappGroup->update($updates);
        $audit->record($request, 'whatsapp_group.assistant_updated', 'whatsapp_group', $whatsappGroup, $data);

        return ['ok' => true, 'group' => $this->row($whatsappGroup->fresh(['whatsappAccount', 'functionalAssistant']))];
    }

    private function row(WhatsappGroup $group): array
    {
        return ['id' => $group->id, 'companyId' => $group->company_id, 'whatsappAccountId' => $group->whatsapp_account_id, 'whatsappAccountName' => $group->whatsappAccount?->name, 'groupJid' => $group->group_jid, 'name' => $group->name ?: $group->group_jid, 'assistantEnabled' => $group->assistant_enabled, 'groupType' => $group->group_type, 'assistantType' => $group->assistant_type, 'assistantId' => $group->ai_assistant_id, 'assistantName' => $group->functionalAssistant?->name, 'projectId' => $group->project_id, 'autoReplyEnabled' => $group->auto_reply_enabled, 'privateFollowupEnabled' => $group->private_followup_enabled, 'allowCreateTasks' => $group->allow_create_tasks, 'allowCreateTickets' => $group->allow_create_tickets, 'allowProgressUpdates' => $group->allow_progress_updates, 'allowMediaAnalysis' => $group->allow_media_analysis, 'vectorStoreId' => $group->vector_store_id, 'status' => $group->status, 'lastMessageAt' => $group->last_message_at?->toIso8601String()];
    }

    private function normalizeJid(string $jid): string
    {
        $jid = trim($jid);
        if (str_starts_with($jid, 'g.us@')) {
            $jid = substr($jid, 5).'@g.us';
        }

        return preg_match('/^[0-9-]+@g\.us$/', $jid) ? $jid : '';
    }
}
