<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AiActionApproval;
use App\Models\AiEquipment;
use App\Models\AiFunctionAssistant;
use App\Models\AiKnowledgeFile;
use App\Models\AiMessageEvent;
use App\Models\AiProject;
use App\Models\MaintenanceTicket;
use App\Models\ProjectDailyProgress;
use App\Models\ProjectIssue;
use App\Models\ProjectRequirement;
use App\Models\ProjectTask;
use App\Services\AiKnowledgeService;
use App\Services\AuditService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AiOperationsController extends Controller
{
    public function index(Request $request, AiKnowledgeService $knowledge)
    {
        $companyId = $this->companyId($request);
        $knowledge->refreshCompany($companyId);
        $openTicketStatuses = ['new', 'assigned', 'inspection', 'diagnosed', 'waiting_parts', 'under_repair', 'testing', 'repaired', 'pending_approval'];

        return [
            'ok' => true,
            'kpis' => [
                'activeProjects' => AiProject::query()->where('company_id', $companyId)->where('status', 'active')->count(),
                'openTasks' => ProjectTask::query()->where('company_id', $companyId)->whereNotIn('status', ['completed', 'cancelled'])->count(),
                'overdueTasks' => ProjectTask::query()->where('company_id', $companyId)->whereNotIn('status', ['completed', 'cancelled'])->where('due_date', '<', now())->count(),
                'openRequirements' => ProjectRequirement::query()->where('company_id', $companyId)->where('status', 'open')->count(),
                'openIssues' => ProjectIssue::query()->where('company_id', $companyId)->where('status', 'open')->count(),
                'stoppedEquipment' => AiEquipment::query()->where('company_id', $companyId)->whereIn('status', ['stopped', 'maintenance'])->count(),
                'maintenanceTickets' => MaintenanceTicket::query()->where('company_id', $companyId)->whereIn('status', $openTicketStatuses)->count(),
                'criticalTickets' => MaintenanceTicket::query()->where('company_id', $companyId)->whereIn('status', $openTicketStatuses)->where('priority', 'critical')->count(),
                'pendingApprovals' => AiActionApproval::query()->where('company_id', $companyId)->where('status', 'pending')->count(),
            ],
            'projects' => AiProject::query()->where('company_id', $companyId)->orderBy('name')->get(),
            'equipment' => AiEquipment::query()->where('company_id', $companyId)->latest()->limit(100)->get(),
            'progress' => ProjectDailyProgress::query()->where('company_id', $companyId)->latest()->limit(100)->get(),
            'requirements' => ProjectRequirement::query()->where('company_id', $companyId)->latest()->limit(100)->get(),
            'issues' => ProjectIssue::query()->where('company_id', $companyId)->latest()->limit(100)->get(),
            'tasks' => ProjectTask::query()->where('company_id', $companyId)->latest()->limit(100)->get(),
            'tickets' => MaintenanceTicket::query()->with(['equipment', 'project'])->where('company_id', $companyId)->latest('opened_at')->limit(100)->get(),
            'events' => AiMessageEvent::query()->where('company_id', $companyId)->latest()->limit(100)->get(),
            'approvals' => AiActionApproval::query()->where('company_id', $companyId)->latest()->limit(100)->get(),
            'knowledgeFiles' => AiKnowledgeFile::query()->where('company_id', $companyId)->latest()->limit(100)->get(),
            'knowledgeHealth' => $knowledge->health($companyId),
            'assistants' => AiFunctionAssistant::query()->where('company_id', $companyId)->where('status', 'active')->orderBy('priority')->get(),
        ];
    }

    public function storeProject(Request $request, AuditService $audit)
    {
        $companyId = $this->companyId($request);
        $data = $request->validate(['code' => ['required', 'string', 'max:80', Rule::unique('ai_projects')->where('company_id', $companyId)], 'name' => ['required', 'string', 'max:200'], 'status' => ['nullable', 'in:active,on_hold,completed']]);
        $row = AiProject::query()->create($data + ['company_id' => $companyId]);
        $audit->record($request, 'ai_operations.project_created', 'ai_project', $row);

        return response()->json(['ok' => true, 'project' => $row], 201);
    }

    public function storeEquipment(Request $request, AuditService $audit)
    {
        $companyId = $this->companyId($request);
        $data = $request->validate(['projectId' => ['nullable', 'uuid', 'exists:ai_projects,id'], 'code' => ['required', 'string', 'max:80', Rule::unique('ai_equipment')->where('company_id', $companyId)], 'name' => ['required', 'string', 'max:180'], 'manufacturer' => ['nullable', 'string', 'max:160'], 'model' => ['nullable', 'string', 'max:160'], 'serialNumber' => ['nullable', 'string', 'max:160']]);
        $row = AiEquipment::query()->create(['company_id' => $companyId, 'project_id' => $data['projectId'] ?? null, 'code' => $data['code'], 'name' => $data['name'], 'manufacturer' => $data['manufacturer'] ?? null, 'model' => $data['model'] ?? null, 'serial_number' => $data['serialNumber'] ?? null]);
        $audit->record($request, 'ai_operations.equipment_created', 'ai_equipment', $row);

        return response()->json(['ok' => true, 'equipment' => $row], 201);
    }

    public function knowledge(Request $request, AiKnowledgeService $knowledge)
    {
        $companyId = $this->companyId($request);
        $knowledge->refreshCompany($companyId);
        $assistantId = $request->query('assistantId');

        return [
            'ok' => true,
            'health' => $knowledge->health($companyId, $assistantId),
            'files' => AiKnowledgeFile::query()->where('company_id', $companyId)->when($assistantId, fn ($q) => $q->where('ai_assistant_id', $assistantId))->latest()->limit(100)->get(),
            'assistants' => AiFunctionAssistant::query()->where('company_id', $companyId)->where('status', 'active')->orderBy('priority')->get(),
        ];
    }

    public function uploadKnowledge(Request $request, AiKnowledgeService $knowledge, AuditService $audit)
    {
        $companyId = $this->companyId($request);
        $supportedFile = function (string $attribute, mixed $value, \Closure $fail): void {
            if ($value && method_exists($value, 'getClientOriginalName')
                && ! AiKnowledgeService::supportsFilename($value->getClientOriginalName())) {
                $fail('نوع الملف غير مدعوم لبحث OpenAI. ارفع PDF أو Word أو نصًا أو أحد أنواع الكود المدعومة.');
            }
        };
        $data = $request->validate([
            'file' => ['nullable', 'file', 'max:51200', $supportedFile],
            'files' => ['nullable', 'array'], 'files.*' => ['file', 'max:51200', $supportedFile],
            'title' => ['nullable', 'string', 'max:220'],
            'assistantId' => ['required', 'uuid', Rule::exists('ai_function_assistants', 'id')->where('company_id', $companyId)->where('status', 'active')],
            'documentType' => ['required', 'in:project_document,operator_manual,service_manual,parts_manual,error_codes,sop,company_procedure,other'],
            'projectId' => ['nullable', 'uuid', Rule::exists('ai_projects', 'id')->where('company_id', $companyId)],
            'equipmentId' => ['nullable', 'uuid', Rule::exists('ai_equipment', 'id')->where('company_id', $companyId)],
            'manufacturer' => ['nullable', 'string', 'max:160'], 'equipmentModel' => ['nullable', 'string', 'max:160'],
        ]);
        $uploads = array_values(array_filter(array_merge($request->file('files', []), [$request->file('file')])));
        abort_if($uploads === [], 422, 'اختر ملفًا واحدًا على الأقل');
        $rows = [];
        foreach ($uploads as $file) {
            $row = $knowledge->store($companyId, $file, $data + ['uploadedBy' => $request->user()->id]);
            if ($row->wasRecentlyCreated) {
                $knowledge->dispatch($row);
            }
            $rows[] = $row;
            $audit->record($request, 'ai_operations.knowledge_uploaded', 'ai_knowledge_file', $row, ['document_type' => $row->document_type]);
        }

        return response()->json([
            'ok' => true,
            'message' => 'تم حفظ الملفات وإرسالها إلى طابور الفهرسة',
            'files' => collect($rows)->map(fn ($row) => $row->fresh()),
            'health' => $knowledge->health($companyId, $data['assistantId']),
        ], 202);
    }

    public function testKnowledge(Request $request, AiKnowledgeService $knowledge)
    {
        $companyId = $this->companyId($request);
        $data = $request->validate(['question' => ['required', 'string', 'max:2000'], 'assistantId' => ['required', 'uuid', Rule::exists('ai_function_assistants', 'id')->where('company_id', $companyId)->where('status', 'active')]]);
        try {
            return ['ok' => true] + $knowledge->test($companyId, $data['question'], $data['assistantId']);
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function probeKnowledge(Request $request, AiKnowledgeService $knowledge)
    {
        $companyId = $this->companyId($request);
        $assistantId = $request->input('assistantId');
        if ($assistantId) {
            validator(['assistantId' => $assistantId], ['assistantId' => ['uuid', Rule::exists('ai_function_assistants', 'id')->where('company_id', $companyId)->where('status', 'active')]])->validate();
        }
        $result = $knowledge->probe($companyId, $assistantId);

        return response()->json([
            'ok' => $result['operational'],
            'message' => $result['operational'] ? 'Backend وOpenAI وQueue والتخزين تعمل' : implode(' — ', $result['errors']),
        ] + $result, $result['operational'] ? 200 : 422);
    }

    public function deleteKnowledge(Request $request, AiKnowledgeFile $knowledgeFile, AiKnowledgeService $knowledge, AuditService $audit)
    {
        abort_unless($request->user()->canAccessCompany($knowledgeFile->company_id), 403);
        $audit->record($request, 'ai_operations.knowledge_deleted', 'ai_knowledge_file', $knowledgeFile, ['title' => $knowledgeFile->title]);
        $knowledge->delete($knowledgeFile);

        return ['ok' => true];
    }

    public function retryKnowledge(Request $request, AiKnowledgeFile $knowledgeFile, AiKnowledgeService $knowledge, AuditService $audit)
    {
        abort_unless($request->user()->canAccessCompany($knowledgeFile->company_id), 403);
        try {
            $row = $knowledge->retry($knowledgeFile);
            $audit->record($request, 'ai_operations.knowledge_retried', 'ai_knowledge_file', $row);

            return response()->json(['ok' => true, 'file' => $row, 'message' => 'أعيد إرسال الملف إلى طابور الفهرسة'], 202);
        } catch (\Throwable $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function decideApproval(Request $request, AiActionApproval $approval, AuditService $audit)
    {
        abort_unless($request->user()->canAccessCompany($approval->company_id), 403);
        $data = $request->validate(['decision' => ['required', 'in:approved,rejected'], 'note' => ['nullable', 'string', 'max:2000']]);
        $approval->update(['status' => $data['decision'], 'review_note' => $data['note'] ?? null, 'reviewed_by' => $request->user()->id, 'reviewed_at' => now()]);
        if ($data['decision'] === 'approved' && $approval->action_type === 'final_maintenance_approval' && filled(data_get($approval->payload, 'ticket_id'))) {
            MaintenanceTicket::query()->where('company_id', $approval->company_id)->whereKey(data_get($approval->payload, 'ticket_id'))->where('status', 'pending_approval')->update(['status' => 'closed', 'closed_at' => now()]);
        }
        $audit->record($request, 'ai_operations.approval_decided', 'ai_action_approval', $approval, ['decision' => $data['decision']]);

        return ['ok' => true, 'approval' => $approval->fresh()];
    }

    private function companyId(Request $request): string
    {
        $id = (string) ($request->input('companyId') ?: $request->query('companyId') ?: $request->user()->company_id);
        abort_if($id === '', 422, 'اختر الشركة');
        abort_unless($request->user()->canAccessCompany($id), 403);

        return $id;
    }
}
