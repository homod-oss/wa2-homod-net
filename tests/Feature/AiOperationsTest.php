<?php

namespace Tests\Feature;

use App\Jobs\IndexAiKnowledgeFile;
use App\Jobs\SyncAiKnowledgeFileStatus;
use App\Models\AiFunctionAssistant;
use App\Models\AiKnowledgeFile;
use App\Models\AiProject;
use App\Models\Company;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Models\WhatsappAccount;
use App\Models\WhatsappGroup;
use App\Services\AiKnowledgeService;
use App\Services\AiOperationsService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AiOperationsTest extends TestCase
{
    public function test_ai_operations_schema_matches_the_approved_word_specification(): void
    {
        foreach (['ai_function_assistants', 'ai_projects', 'ai_equipment', 'ai_message_events', 'project_daily_progress', 'project_requirements', 'project_issues', 'project_tasks', 'maintenance_tickets', 'maintenance_ticket_media', 'ai_knowledge_stores', 'ai_knowledge_files', 'ai_conversation_threads', 'ai_action_approvals'] as $table) {
            $this->assertTrue(Schema::hasTable($table), $table.' is missing');
        }
        $this->assertTrue(Schema::hasColumns('ai_message_events', ['transcript', 'detected_language', 'detected_dialect', 'detected_tone', 'language_confidence', 'dialect_confidence', 'tone_confidence', 'raw_ai_response']));
        $this->assertTrue(Schema::hasColumns('whatsapp_groups', ['group_type', 'assistant_type', 'project_id', 'auto_reply_enabled', 'private_followup_enabled', 'allow_media_analysis', 'vector_store_id']));
        $this->assertTrue(Schema::hasColumns('ai_knowledge_files', ['knowledge_store_id', 'original_filename', 'mime_type', 'file_size', 'checksum_sha256', 'request_id', 'processing_attempts', 'error_message', 'indexed_at', 'last_synced_at']));
        $this->assertTrue(Schema::hasColumns('ai_knowledge_files', ['ai_assistant_id']));
        $this->assertTrue(Schema::hasColumns('whatsapp_groups', ['ai_assistant_id']));
    }

    public function test_assistant_settings_can_upload_and_automatically_attach_a_knowledge_file(): void
    {
        Storage::fake('local');
        Queue::fake();
        config(['services.openai.key' => 'test-key', 'services.openai.model' => 'gpt-5-mini', 'services.openai.base_url' => 'https://api.openai.com/v1']);
        $attached = false;
        Http::fake(function ($request) use (&$attached) {
            if (str_ends_with($request->url(), '/vector_stores')) {
                return Http::response(['id' => 'vs_company_1']);
            }
            if ($request->method() === 'GET' && str_contains($request->url(), '/vector_stores/vs_company_1/files/')) {
                return $attached ? Http::response(['id' => 'file_manual_1', 'status' => 'in_progress']) : Http::response([], 404);
            }
            if ($request->method() === 'POST' && str_contains($request->url(), '/vector_stores/vs_company_1/files')) {
                $attached = true;

                return Http::response(['id' => 'file_manual_1', 'status' => 'in_progress']);
            }
            if (str_ends_with($request->url(), '/files')) {
                return Http::response(['id' => 'file_manual_1']);
            }

            return Http::response([], 404);
        });
        $admin = User::factory()->admin()->create();
        $assistant = AiFunctionAssistant::query()->where('company_id', $admin->company_id)->where('code', 'maintenance')->firstOrFail();
        $response = $this->actingAs($admin)->post('/api/admin/assistant-knowledge', [
            'companyId' => $admin->company_id,
            'assistantId' => $assistant->id,
            'documentType' => 'service_manual',
            'files' => [UploadedFile::fake()->create('compressor-manual.pdf', 120, 'application/pdf')],
        ]);
        $response->assertStatus(202)->assertJsonPath('files.0.status', 'queued')->assertJsonPath('health.backendOperational', true);
        $row = AiKnowledgeFile::query()->where('company_id', $admin->company_id)->firstOrFail();
        $this->assertDatabaseHas('ai_knowledge_files', ['id' => $row->id, 'company_id' => $admin->company_id, 'ai_assistant_id' => $assistant->id, 'status' => 'queued']);
        Queue::assertPushed(IndexAiKnowledgeFile::class, fn ($job) => $job->knowledgeFileId === $row->id);
        Http::assertNothingSent();

        app(AiKnowledgeService::class)->index($row);
        $this->assertDatabaseHas('ai_knowledge_stores', ['company_id' => $admin->company_id, 'provider_store_id' => 'vs_company_1']);
        $this->assertDatabaseHas('ai_knowledge_files', ['id' => $row->id, 'openai_file_id' => 'file_manual_1', 'vector_store_id' => 'vs_company_1', 'status' => 'processing']);
        Http::assertSent(fn ($request) => str_contains($request->url(), '/vector_stores/vs_company_1/files'));
        Queue::assertPushed(SyncAiKnowledgeFileStatus::class, fn ($job) => $job->knowledgeFileId === $row->id);
    }

    public function test_assistant_settings_rejects_an_openai_unsupported_file_before_storing_it(): void
    {
        Storage::fake('local');
        Queue::fake();
        $admin = User::factory()->admin()->create();
        $assistant = AiFunctionAssistant::query()
            ->where('company_id', $admin->company_id)
            ->where('code', 'maintenance')
            ->firstOrFail();

        $this->actingAs($admin)->post('/api/admin/assistant-knowledge', [
            'companyId' => $admin->company_id,
            'assistantId' => $assistant->id,
            'documentType' => 'service_manual',
            'files' => [UploadedFile::fake()->create('project.code-workspace', 2, 'application/json')],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['files.0']);

        $this->assertDatabaseCount('ai_knowledge_files', 0);
        Queue::assertNotPushed(IndexAiKnowledgeFile::class);
    }

    public function test_backend_marks_file_ready_only_after_openai_reports_completed(): void
    {
        Storage::fake('local');
        Queue::fake();
        config(['services.openai.key' => 'test-key', 'services.openai.model' => 'gpt-5-mini', 'services.openai.base_url' => 'https://api.openai.com/v1']);
        $attached = false;
        Http::fake(function ($request) use (&$attached) {
            if (str_ends_with($request->url(), '/vector_stores')) {
                return Http::response(['id' => 'vs_ready', 'status' => 'completed']);
            }
            if ($request->method() === 'POST' && str_contains($request->url(), '/vector_stores/vs_ready/files')) {
                $attached = true;

                return Http::response(['id' => 'file_ready', 'status' => 'in_progress']);
            }
            if ($request->method() === 'GET' && str_contains($request->url(), '/vector_stores/vs_ready/files/file_ready')) {
                return $attached ? Http::response(['id' => 'file_ready', 'status' => 'completed', 'last_error' => null]) : Http::response([], 404);
            }
            if ($request->method() === 'GET' && str_ends_with($request->url(), '/vector_stores/vs_ready')) {
                return Http::response(['id' => 'vs_ready', 'status' => 'completed', 'file_counts' => ['completed' => 1], 'usage_bytes' => 1234]);
            }
            if (str_ends_with($request->url(), '/files')) {
                return Http::response(['id' => 'file_ready']);
            }

            return Http::response([], 404);
        });
        $admin = User::factory()->admin()->create();
        $assistant = AiFunctionAssistant::query()->where('company_id', $admin->company_id)->where('code', 'maintenance')->firstOrFail();
        $file = UploadedFile::fake()->create('manual.pdf', 20, 'application/pdf');
        $row = app(AiKnowledgeService::class)->store($admin->company_id, $file, ['assistantId' => $assistant->id, 'documentType' => 'service_manual', 'uploadedBy' => $admin->id]);
        app(AiKnowledgeService::class)->index($row);
        $this->assertSame('processing', $row->fresh()->status);
        app(AiKnowledgeService::class)->sync($row);
        $this->assertSame('ready', $row->fresh()->status);
        $this->assertNotNull($row->fresh()->indexed_at);
    }

    public function test_operations_user_can_open_center_but_cannot_approve_sensitive_action(): void
    {
        $operations = User::factory()->create(['role' => 'operations', 'department' => 'operations']);
        $this->actingAs($operations)->getJson('/api/admin/ai-operations')->assertOk()->assertJsonStructure(['kpis', 'projects', 'tickets', 'events', 'approvals']);
        $this->actingAs($operations)->postJson('/api/admin/ai-operations/approvals/00000000-0000-0000-0000-000000000000/decision', ['decision' => 'approved'])->assertForbidden();
    }

    public function test_group_context_can_be_mapped_without_enabling_automatic_reply(): void
    {
        $admin = User::factory()->admin()->create();
        $company = Company::query()->findOrFail($admin->company_id);
        $account = WhatsappAccount::query()->create(['company_id' => $company->id, 'name' => 'صيانة', 'department' => 'maintenance', 'provider' => 'wasender', 'phone_number' => '+966500000099', 'status' => 'active']);
        $group = WhatsappGroup::query()->create(['company_id' => $company->id, 'whatsapp_account_id' => $account->id, 'group_jid' => '120363000000000@g.us', 'name' => 'صيانة المعدات']);
        $project = AiProject::query()->create(['company_id' => $company->id, 'code' => 'QID-01', 'name' => 'مشروع القدية']);
        $this->actingAs($admin)->patchJson('/api/admin/whatsapp-groups/'.$group->id, ['assistantEnabled' => true, 'assistantType' => 'maintenance', 'groupType' => 'maintenance', 'projectId' => $project->id, 'autoReplyEnabled' => false, 'allowMediaAnalysis' => true])->assertOk()->assertJsonPath('group.projectId', $project->id)->assertJsonPath('group.autoReplyEnabled', false);
    }

    public function test_text_message_records_language_dialect_tone_and_confirmed_progress(): void
    {
        config(['services.openai.key' => 'test-key', 'services.openai.model' => 'gpt-5-mini', 'services.openai.base_url' => 'https://api.openai.com/v1']);
        Http::fake(['api.openai.com/v1/responses' => Http::response([
            'output' => [['type' => 'message', 'content' => [['type' => 'output_text', 'text' => json_encode([
                'intent' => 'project_progress', 'confidence' => 0.97, 'summary' => 'تنفيذ 620 متر شبك', 'detected_language' => 'ar', 'detected_dialect' => 'ar-saudi-hijazi', 'detected_tone' => 'normal', 'language_confidence' => 0.99, 'dialect_confidence' => 0.83, 'tone_confidence' => 0.88, 'priority' => 'medium', 'project_reference' => null, 'equipment_reference' => null, 'quantity' => 620, 'unit' => 'متر', 'requirement_type' => null, 'task_description' => null, 'equipment_symptoms' => null, 'recommended_action' => null, 'safety_risk' => null, 'requested_action' => 'none', 'requires_action' => true, 'recommended_reply' => 'تم تسجيل إنجاز 620 متر شبك وربطه بالمشروع.',
            ], JSON_UNESCAPED_UNICODE)]]]], 'usage' => ['input_tokens' => 100, 'output_tokens' => 80],
        ])]);
        $company = Company::query()->firstOrFail();
        $project = AiProject::query()->create(['company_id' => $company->id, 'code' => 'QID-02', 'name' => 'مشروع اختبار']);
        $account = WhatsappAccount::query()->create(['company_id' => $company->id, 'name' => 'المتابعة', 'department' => 'operations', 'provider' => 'wasender', 'phone_number' => '+966500000088', 'status' => 'active', 'assistant_enabled' => true]);
        $group = WhatsappGroup::query()->create(['company_id' => $company->id, 'whatsapp_account_id' => $account->id, 'group_jid' => '120363000000001@g.us', 'name' => 'متابعة المشروع', 'assistant_enabled' => true, 'assistant_type' => 'project_followup', 'group_type' => 'project', 'project_id' => $project->id, 'auto_reply_enabled' => true]);
        $conversation = Conversation::query()->create(['company_id' => $company->id, 'channel' => 'whatsapp', 'status' => 'open', 'mode' => 'bot', 'conversation_type' => 'group', 'whatsapp_account_id' => $account->id, 'whatsapp_group_id' => $group->id]);
        $message = Message::query()->create(['conversation_id' => $conversation->id, 'direction' => 'inbound', 'sender_type' => 'customer', 'body' => 'اليوم نفذنا 620 متر شبك', 'provider_message_id' => 'wamid-aiops-1', 'sender_phone' => '+966500000001', 'delivery_status' => 'received', 'created_at' => now()]);
        $result = app(AiOperationsService::class)->process($message);
        $this->assertSame('تم تسجيل إنجاز 620 متر شبك وربطه بالمشروع.', $result['reply']);
        $this->assertDatabaseHas('ai_message_events', ['message_id' => $message->id, 'detected_language' => 'ar', 'detected_dialect' => 'ar-saudi-hijazi', 'detected_tone' => 'normal', 'ai_intent' => 'project_progress', 'processing_status' => 'completed']);
        $this->assertDatabaseHas('project_daily_progress', ['source_message_id' => $message->id, 'actual_quantity' => 620, 'unit' => 'متر']);
    }

    public function test_low_dialect_confidence_is_saved_as_general_arabic(): void
    {
        config(['services.openai.key' => 'test-key', 'services.openai.base_url' => 'https://api.openai.com/v1']);
        Http::fake(['api.openai.com/v1/responses' => Http::response(['output' => [['content' => [['type' => 'output_text', 'text' => json_encode(['intent' => 'general_message', 'confidence' => .9, 'summary' => 'رسالة عامة', 'detected_language' => 'ar', 'detected_dialect' => 'ar-yemeni', 'detected_tone' => 'normal', 'language_confidence' => .99, 'dialect_confidence' => .3, 'tone_confidence' => .8, 'priority' => 'low', 'project_reference' => null, 'equipment_reference' => null, 'quantity' => null, 'unit' => null, 'requirement_type' => null, 'task_description' => null, 'equipment_symptoms' => null, 'recommended_action' => null, 'safety_risk' => null, 'requested_action' => 'none', 'requires_action' => false, 'recommended_reply' => 'تم الاستلام.'], JSON_UNESCAPED_UNICODE)]]]]])]);
        $company = Company::query()->firstOrFail();
        $account = WhatsappAccount::query()->create(['company_id' => $company->id, 'name' => 'AI', 'department' => 'operations', 'provider' => 'wasender', 'phone_number' => '+966500000077', 'status' => 'active', 'assistant_enabled' => true]);
        $group = WhatsappGroup::query()->create(['company_id' => $company->id, 'whatsapp_account_id' => $account->id, 'group_jid' => '120363000000002@g.us', 'name' => 'عام', 'assistant_enabled' => true, 'assistant_type' => 'mixed', 'auto_reply_enabled' => true]);
        $conversation = Conversation::query()->create(['company_id' => $company->id, 'channel' => 'whatsapp', 'status' => 'open', 'mode' => 'bot', 'conversation_type' => 'group', 'whatsapp_account_id' => $account->id, 'whatsapp_group_id' => $group->id]);
        $message = Message::query()->create(['conversation_id' => $conversation->id, 'direction' => 'inbound', 'sender_type' => 'customer', 'body' => 'تم', 'provider_message_id' => 'wamid-aiops-2', 'delivery_status' => 'received', 'created_at' => now()]);
        app(AiOperationsService::class)->process($message);
        $this->assertDatabaseHas('ai_message_events', ['message_id' => $message->id, 'detected_dialect' => 'ar-general']);
    }

    public function test_one_whatsapp_message_can_create_progress_requirement_and_issue(): void
    {
        config(['services.openai.key' => 'test-key', 'services.openai.model' => 'gpt-5-mini', 'services.openai.base_url' => 'https://api.openai.com/v1']);
        $base = ['priority' => 'medium', 'project_reference' => null, 'equipment_reference' => null, 'quantity' => null, 'unit' => null, 'requirement_type' => null, 'task_description' => null, 'equipment_symptoms' => null, 'recommended_action' => null, 'safety_risk' => null, 'requested_action' => 'none', 'requires_action' => true];
        Http::fake(['api.openai.com/v1/responses' => Http::response(['output' => [['content' => [['type' => 'output_text', 'text' => json_encode($base + [
            'intent' => 'project_update', 'confidence' => .98, 'summary' => 'تحديث يومي متعدد', 'detected_language' => 'ar', 'detected_dialect' => 'ar-saudi-hijazi', 'detected_tone' => 'normal', 'language_confidence' => .99, 'dialect_confidence' => .8, 'tone_confidence' => .9, 'recommended_reply' => 'تم تسجيل الإنجاز والاحتياج والمعوق.',
            'actions' => [
                $base + ['intent' => 'project_progress', 'summary' => 'تنفيذ 620 متر شبك', 'quantity' => 620, 'unit' => 'متر'],
                $base + ['intent' => 'project_requirement', 'summary' => 'الحاجة إلى 12 رول شبك', 'quantity' => 12, 'unit' => 'رول', 'requirement_type' => 'material', 'priority' => 'high'],
                $base + ['intent' => 'project_issue', 'summary' => 'تعطل الكمبروسر', 'safety_risk' => 'توقف العمل', 'priority' => 'high'],
            ],
        ], JSON_UNESCAPED_UNICODE)]]]]])]);
        $company = Company::query()->firstOrFail();
        $project = AiProject::query()->create(['company_id' => $company->id, 'code' => 'QID-MULTI', 'name' => 'مشروع متعدد']);
        $account = WhatsappAccount::query()->create(['company_id' => $company->id, 'name' => 'متابعة', 'department' => 'operations', 'provider' => 'wasender', 'phone_number' => '+966500000066', 'status' => 'active', 'assistant_enabled' => true]);
        $group = WhatsappGroup::query()->create(['company_id' => $company->id, 'whatsapp_account_id' => $account->id, 'group_jid' => '120363000000003@g.us', 'name' => 'متابعة المشروع', 'assistant_enabled' => true, 'assistant_type' => 'project_followup', 'group_type' => 'project', 'project_id' => $project->id, 'auto_reply_enabled' => true]);
        $conversation = Conversation::query()->create(['company_id' => $company->id, 'channel' => 'whatsapp', 'status' => 'open', 'mode' => 'bot', 'conversation_type' => 'group', 'whatsapp_account_id' => $account->id, 'whatsapp_group_id' => $group->id]);
        $message = Message::query()->create(['conversation_id' => $conversation->id, 'direction' => 'inbound', 'sender_type' => 'customer', 'body' => 'اليوم نفذنا 620 متر شبك، تعطل الكمبروسر ونحتاج 12 رول شبك', 'provider_message_id' => 'wamid-aiops-multi', 'delivery_status' => 'received', 'created_at' => now()]);
        app(AiOperationsService::class)->process($message);
        $this->assertDatabaseHas('project_daily_progress', ['source_message_id' => $message->id, 'actual_quantity' => 620]);
        $this->assertDatabaseHas('project_requirements', ['source_message_id' => $message->id, 'quantity' => 12, 'unit' => 'رول']);
        $this->assertDatabaseHas('project_issues', ['source_message_id' => $message->id, 'description' => 'تعطل الكمبروسر']);
        $this->assertDatabaseHas('ai_message_events', ['message_id' => $message->id, 'action_type' => 'multiple', 'action_status' => 'completed']);
    }
}
