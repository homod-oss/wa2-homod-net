<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AiFunctionAssistant;
use App\Models\Company;
use App\Services\IntegrationSettingsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

class AiExecutiveAssistantController extends Controller
{
    public function index(Request $request): array
    {
        $this->authorizeExecutive($request);
        $assistant = AiFunctionAssistant::query()->withoutGlobalScopes()->whereNull('company_id')->where('code', 'executive_management')->firstOrFail();

        return ['ok' => true, 'assistant' => $assistant, 'companies' => $this->snapshot()];
    }

    public function ask(Request $request, IntegrationSettingsService $integrations)
    {
        $this->authorizeExecutive($request);
        $data = $request->validate(['question' => ['required', 'string', 'max:2000']]);
        $assistant = AiFunctionAssistant::query()->withoutGlobalScopes()->whereNull('company_id')->where('code', 'executive_management')->firstOrFail();
        $openai = $integrations->openAi($request->user()->company_id);
        abort_if(blank($openai['key']), 422, 'OpenAI غير مربوط بحساب شركة المدير العام');
        $response = Http::timeout(45)->retry(2, 500)->withToken($openai['key'])->acceptJson()
            ->post(rtrim($openai['base_url'], '/').'/responses', [
                'model' => $assistant->model ?: $openai['model'], 'store' => false,
                'instructions' => $assistant->instructions."\nاعتمد حصريًا على لقطة المؤشرات المرسلة. لا تنفذ أي إجراء ولا تعرض بيانات شخصية.",
                'input' => 'لقطة المؤشرات: '.json_encode($this->snapshot(), JSON_UNESCAPED_UNICODE)."\n\nسؤال المدير العام: ".$data['question'],
                'max_output_tokens' => 900,
            ])->throw()->json();

        return ['ok' => true, 'answer' => $this->extractText($response), 'usage' => $response['usage'] ?? null];
    }

    private function snapshot(): array
    {
        return Company::query()->orderBy('name')->get(['id', 'name'])->map(fn ($company) => [
            'companyId' => $company->id, 'company' => $company->name,
            'activeProjects' => $this->count('ai_projects', $company->id, fn ($q) => $q->where('status', 'active')),
            'openMaintenance' => $this->count('maintenance_tickets', $company->id, fn ($q) => $q->whereNotIn('status', ['closed', 'cancelled'])),
            'criticalMaintenance' => $this->count('maintenance_tickets', $company->id, fn ($q) => $q->where('priority', 'critical')->whereNotIn('status', ['closed', 'cancelled'])),
            'pendingApprovals' => $this->count('ai_action_approvals', $company->id, fn ($q) => $q->where('status', 'pending')),
            'openConversations' => $this->count('conversations', $company->id, fn ($q) => $q->whereIn('status', ['open', 'pending', 'waiting_agent'])),
            'bookings' => $this->count('bookings', $company->id),
        ])->all();
    }

    private function count(string $table, string $companyId, ?callable $scope = null): int
    {
        if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'company_id')) {
            return 0;
        }
        $query = DB::table($table)->where('company_id', $companyId);
        if ($scope) {
            $scope($query);
        }

        return $query->count();
    }

    private function authorizeExecutive(Request $request): void
    {
        abort_unless($request->user()?->is_super_admin, 403, 'مساعد الإدارة العليا متاح للمدير العام فقط');
    }

    private function extractText(array $response): string
    {
        foreach ($response['output'] ?? [] as $item) {
            foreach ($item['content'] ?? [] as $content) {
                if (($content['type'] ?? null) === 'output_text') {
                    return trim((string) ($content['text'] ?? ''));
                }
            }
        }
        throw new \RuntimeException('لم تصل إجابة من مساعد الإدارة العليا');
    }
}
