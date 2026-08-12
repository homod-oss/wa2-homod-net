<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AiFunctionAssistant;
use App\Services\AuditService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AiFunctionAssistantController extends Controller
{
    public function index(Request $request)
    {
        $companyId = $this->companyId($request);

        return ['ok' => true, 'assistants' => AiFunctionAssistant::query()->where('company_id', $companyId)->withCount(['groups', 'knowledgeFiles'])->orderBy('priority')->get()];
    }

    public function store(Request $request, AuditService $audit)
    {
        $companyId = $this->companyId($request);
        $data = $this->validated($request, $companyId);
        $row = AiFunctionAssistant::query()->create($this->map($data) + ['company_id' => $companyId]);
        $audit->record($request, 'ai_function_assistant.created', 'ai_function_assistant', $row);

        return response()->json(['ok' => true, 'assistant' => $row], 201);
    }

    public function update(Request $request, AiFunctionAssistant $assistant, AuditService $audit)
    {
        abort_unless($request->user()->canAccessCompany($assistant->company_id), 403);
        $data = $this->validated($request, $assistant->company_id, $assistant->id, true);
        $assistant->update($this->map($data));
        $audit->record($request, 'ai_function_assistant.updated', 'ai_function_assistant', $assistant);

        return ['ok' => true, 'assistant' => $assistant->fresh()];
    }

    private function validated(Request $request, string $companyId, ?string $ignore = null, bool $partial = false): array
    {
        $sometimes = $partial ? 'sometimes' : 'required';

        return $request->validate([
            'code' => [$sometimes, 'alpha_dash', 'max:80', Rule::unique('ai_function_assistants', 'code')->where('company_id', $companyId)->ignore($ignore)],
            'name' => [$sometimes, 'string', 'max:180'], 'category' => [$sometimes, Rule::in(['customer_service', 'operations', 'internal'])],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'], 'instructions' => ['sometimes', 'nullable', 'string', 'max:20000'],
            'routingKeywords' => ['sometimes', 'array', 'max:100'], 'routingKeywords.*' => ['string', 'max:100'],
            'tone' => ['sometimes', Rule::in(['friendly_professional', 'warm_concise', 'formal'])], 'confidenceThreshold' => ['sometimes', 'numeric', 'between:0,1'],
            'priority' => ['sometimes', 'integer', 'between:1,1000'], 'autoReplyEnabled' => ['sometimes', 'boolean'], 'allowMediaAnalysis' => ['sometimes', 'boolean'],
            'allowCreateTasks' => ['sometimes', 'boolean'], 'allowCreateTickets' => ['sometimes', 'boolean'], 'allowProgressUpdates' => ['sometimes', 'boolean'],
            'humanApprovalRequired' => ['sometimes', 'boolean'], 'status' => ['sometimes', Rule::in(['active', 'disabled', 'draft'])],
        ]);
    }

    private function map(array $data): array
    {
        $map = ['routing_keywords' => 'routingKeywords', 'confidence_threshold' => 'confidenceThreshold', 'auto_reply_enabled' => 'autoReplyEnabled', 'allow_media_analysis' => 'allowMediaAnalysis', 'allow_create_tasks' => 'allowCreateTasks', 'allow_create_tickets' => 'allowCreateTickets', 'allow_progress_updates' => 'allowProgressUpdates', 'human_approval_required' => 'humanApprovalRequired'];
        foreach ($map as $column => $key) {
            if (array_key_exists($key, $data)) {
                $data[$column] = $data[$key];
                unset($data[$key]);
            }
        }

        return $data;
    }

    private function companyId(Request $request): string
    {
        $id = (string) ($request->input('companyId') ?: $request->query('companyId') ?: $request->user()->company_id);
        abort_if($id === '', 422, 'اختر الشركة');
        abort_unless($request->user()->canAccessCompany($id), 403);

        return $id;
    }
}
