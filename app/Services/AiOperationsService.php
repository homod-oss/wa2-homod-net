<?php

namespace App\Services;

use App\Models\AiActionApproval;
use App\Models\AiConversationThread;
use App\Models\AiEquipment;
use App\Models\AiFunctionAssistant;
use App\Models\AiKnowledgeFile;
use App\Models\AiMessageEvent;
use App\Models\AiProject;
use App\Models\AssistantSetting;
use App\Models\Conversation;
use App\Models\MaintenanceTicket;
use App\Models\MaintenanceTicketMedia;
use App\Models\Message;
use App\Models\ProjectDailyProgress;
use App\Models\ProjectIssue;
use App\Models\ProjectRequirement;
use App\Models\ProjectTask;
use App\Models\WhatsappGroup;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

class AiOperationsService
{
    private const HIGH_RISK_ACTIONS = [
        'approve_purchase_order', 'approve_payment', 'delete_project', 'delete_equipment',
        'close_contract', 'issue_financial_entry', 'final_maintenance_approval',
    ];

    public function __construct(
        private readonly IntegrationSettingsService $integrations,
        private readonly AiKnowledgeService $knowledge,
        private readonly AiFunctionRouter $router,
        private readonly ReplyLimitService $replyLimit,
    ) {}

    /** @return array{reply:?string,event:AiMessageEvent,handoff:bool} */
    public function process(Message $message): array
    {
        $started = hrtime(true);
        $conversation = Conversation::query()->with(['whatsappGroup', 'whatsappAccount'])->findOrFail($message->conversation_id);
        $group = $conversation->whatsappGroup;
        $route = $this->router->resolve($conversation->company_id, (string) $message->body, $group, $message->sender_phone);
        $assistant = $route['assistant'];
        throw_unless($assistant && $assistant->category === 'operations', new \RuntimeException('لم يتم تحديد مساعد عمليات نشط لهذه الرسالة'));
        $event = AiMessageEvent::query()->firstOrCreate(
            ['whatsapp_message_id' => $message->provider_message_id ?: 'local-'.$message->id],
            [
                'company_id' => $conversation->company_id,
                'ai_assistant_id' => $assistant->id,
                'routing_reason' => $route['reason'],
                'whatsapp_group_id' => $group?->id,
                'project_id' => $group?->project_id,
                'message_id' => $message->id,
                'sender_phone' => $message->sender_phone,
                'message_type' => $message->media_type ?: 'text',
                'message_text' => $message->body,
                'processing_status' => 'processing',
            ]
        );
        if (! $event->wasRecentlyCreated && $event->processing_status === 'completed') {
            return ['reply' => null, 'event' => $event, 'handoff' => false];
        }

        try {
            $openai = $this->integrations->openAi($conversation->company_id);
            throw_if(blank($openai['key']), new \RuntimeException('OpenAI is not configured for this company'));

            $thread = $group ? null : $this->activeThread($conversation->company_id, $message->sender_phone);
            $mediaAllowed = $assistant->allow_media_analysis && (! $group || $group->allow_media_analysis);
            $media = $mediaAllowed ? $this->prepareMedia($message, $openai) : [];
            $analysis = $this->classify($message, $conversation, $group, $thread, $media, $openai, $assistant);
            if (($analysis['dialect_confidence'] ?? 0) < 0.65 && ($analysis['detected_language'] ?? '') === 'ar') {
                $analysis['detected_dialect'] = 'ar-general';
            }
            $action = DB::transaction(fn () => $this->executeAllowedActions($analysis, $message, $conversation, $group, $thread, $assistant));
            $analysis['_executed_actions'] = $action['all'] ?? [];
            $event->update([
                'project_id' => $action['projectId'] ?? $group?->project_id,
                'transcript' => $media['transcript'] ?? null,
                'detected_language' => $analysis['detected_language'] ?? null,
                'detected_dialect' => $analysis['detected_dialect'] ?? null,
                'detected_tone' => $analysis['detected_tone'] ?? null,
                'language_confidence' => $analysis['language_confidence'] ?? null,
                'dialect_confidence' => $analysis['dialect_confidence'] ?? null,
                'tone_confidence' => $analysis['tone_confidence'] ?? null,
                'ai_intent' => $analysis['intent'] ?? 'unknown',
                'ai_confidence' => $analysis['confidence'] ?? 0,
                'ai_summary' => $analysis['summary'] ?? null,
                'ai_model' => $assistant->model ?: $openai['model'],
                'processing_status' => 'completed',
                'action_type' => $action['type'] ?? null,
                'action_id' => $action['id'] ?? null,
                'action_status' => $action['status'] ?? 'no_action',
                'sources' => $analysis['_sources'] ?? [],
                'raw_ai_response' => $analysis,
                'duration_ms' => (int) ((hrtime(true) - $started) / 1_000_000),
                'token_usage' => $analysis['_usage'] ?? null,
                'processed_at' => now(),
                'error_message' => null,
            ]);
            foreach ($action['all'] ?? [$action] as $executed) {
                if (($executed['type'] ?? null) === 'approval' && filled($executed['id'] ?? null)) {
                    AiActionApproval::query()->whereKey($executed['id'])->update(['event_id' => $event->id]);
                }
            }
            $thread?->update([
                'last_message_at' => now(),
                'status' => ($action['threadClosed'] ?? false) ? 'closed' : 'open',
            ]);

            $replyAllowed = $assistant->auto_reply_enabled && (! $group || $group->auto_reply_enabled);
            $threshold = $this->confidenceThreshold($conversation->company_id, $assistant);
            $reply = $replyAllowed ? trim((string) ($analysis['recommended_reply'] ?? '')) : null;
            if ($replyAllowed && ($analysis['confidence'] ?? 0) < $threshold) {
                $reply = 'لم تتضح التفاصيل بما يكفي. فضلاً أرسل رقم المشروع أو كود المعدة ووصفًا أوضح، وسيتم تحويلها للمشرف للمراجعة.';
            }
            if ($reply !== null) {
                $settings = AssistantSetting::query()->withoutGlobalScopes()
                    ->where('company_id', $conversation->company_id)->where('status', 'active')->latest()->first();
                $reply = $this->replyLimit->limit($reply, $settings?->max_words ?: 90, $settings?->max_sentences ?: 5);
            }

            return ['reply' => $reply ?: null, 'event' => $event->fresh(), 'handoff' => ($analysis['confidence'] ?? 0) < $threshold];
        } catch (\Throwable $e) {
            $event->update([
                'processing_status' => 'failed',
                'retry_count' => $event->retry_count + 1,
                'error_message' => mb_substr($e->getMessage(), 0, 2000),
                'duration_ms' => (int) ((hrtime(true) - $started) / 1_000_000),
            ]);
            throw $e;
        }
    }

    private function confidenceThreshold(string $companyId, AiFunctionAssistant $assistant): float
    {
        $value = $assistant->confidence_threshold;
        if ($value === null) {
            $value = AssistantSetting::query()->withoutGlobalScopes()
                ->where('company_id', $companyId)->where('status', 'active')->latest()->value('confidence_threshold');
        }
        $threshold = (float) ($value ?? 55);

        return max(0.0, min(1.0, $threshold > 1 ? $threshold / 100 : $threshold));
    }

    private function prepareMedia(Message $message, array $openai): array
    {
        if (! $message->hasMedia() || $message->media_type === 'location') {
            return [];
        }
        $path = $this->resolveStoragePath((string) $message->media_path);
        if (! $path || ! is_file($path)) {
            throw new \RuntimeException('Media file is missing from storage');
        }
        if ($message->media_type === 'audio') {
            return ['transcript' => $this->transcribe($path, $message->media_mime, $openai)];
        }
        if ($message->media_type === 'image' || $message->media_type === 'sticker') {
            return ['images' => [$this->dataUrl($path, $message->media_mime ?: 'image/jpeg')]];
        }
        if ($message->media_type === 'video') {
            return $this->prepareVideo($path, $openai);
        }

        return [];
    }

    private function prepareVideo(string $path, array $openai): array
    {
        $directory = storage_path('app/private/ai-video/'.Str::uuid());
        if (! is_dir($directory) && ! mkdir($directory, 0750, true) && ! is_dir($directory)) {
            throw new \RuntimeException('Unable to create video analysis workspace');
        }
        try {
            $audio = $directory.'/audio.mp3';
            $frames = $directory.'/frame-%02d.jpg';
            (new Process(['ffmpeg', '-nostdin', '-y', '-i', $path, '-vn', '-ac', '1', '-ar', '16000', '-b:a', '48k', $audio]))->setTimeout(90)->mustRun();
            (new Process(['ffmpeg', '-nostdin', '-y', '-i', $path, '-vf', 'fps=1/8,scale=1280:-2', '-frames:v', '8', $frames]))->setTimeout(90)->mustRun();
            $images = collect(glob($directory.'/frame-*.jpg') ?: [])->take(8)->map(fn ($frame) => $this->dataUrl($frame, 'image/jpeg'))->all();

            return ['transcript' => is_file($audio) ? $this->transcribe($audio, 'audio/mpeg', $openai) : null, 'images' => $images];
        } finally {
            foreach (glob($directory.'/*') ?: [] as $file) {
                @unlink($file);
            }
            @rmdir($directory);
        }
    }

    private function transcribe(string $path, ?string $mime, array $openai): string
    {
        $stream = fopen($path, 'rb');
        throw_if($stream === false, new \RuntimeException('تعذر فتح الملف الصوتي'));
        try {
            $response = Http::timeout(120)->retry(2, 500)->withToken($openai['key'])
                ->attach('file', $stream, basename($path), ['Content-Type' => $mime ?: 'application/octet-stream'])
                ->post(rtrim($openai['base_url'] ?: 'https://api.openai.com/v1', '/').'/audio/transcriptions', [
                    'model' => config('services.openai.transcription_model', 'gpt-4o-mini-transcribe'),
                    'response_format' => 'json',
                    'prompt' => 'مشاريع ومعدات شركة سواعد عربية: كمبروسر، شوتكريت، جراوت، حفار، شبك، مسامير صخرية.',
                ])->throw()->json();
        } finally {
            fclose($stream);
        }

        return trim((string) ($response['text'] ?? ''));
    }

    private function classify(Message $message, Conversation $conversation, ?WhatsappGroup $group, ?AiConversationThread $thread, array $media, array $openai, AiFunctionAssistant $assistant): array
    {
        $project = $group?->project_id ? AiProject::query()->find($group->project_id) : null;
        $context = [
            'group_type' => $group?->group_type ?: 'personal',
            'assistant_type' => $group?->assistant_type ?: 'mixed',
            'functional_assistant' => ['id' => $assistant->id, 'code' => $assistant->code, 'name' => $assistant->name, 'category' => $assistant->category],
            'project' => $project ? ['id' => $project->id, 'code' => $project->code, 'name' => $project->name] : null,
            'sender_phone' => $message->sender_phone,
            'private_followup' => $thread ? [
                'context_type' => $thread->context_type,
                'task_id' => $thread->open_task_id,
                'ticket_id' => $thread->open_ticket_id,
            ] : null,
        ];
        $text = trim(($media['transcript'] ?? '')."\n".$message->body);
        $content = [['type' => 'input_text', 'text' => 'سياق الرسالة: '.json_encode($context, JSON_UNESCAPED_UNICODE)."\nالنص: {$text}"]];
        foreach ($media['images'] ?? [] as $image) {
            $content[] = ['type' => 'input_image', 'image_url' => $image, 'detail' => 'high'];
        }
        $payload = [
            'model' => $assistant->model ?: $openai['model'],
            'store' => false,
            'instructions' => $this->instructions($assistant),
            'input' => [['role' => 'user', 'content' => $content]],
            'text' => ['format' => ['type' => 'json_schema', 'name' => 'ai_operations_event', 'strict' => true, 'schema' => $this->schema()]],
            'max_output_tokens' => 1800,
        ];
        $vectorStoreId = $this->knowledge->resolveVectorStoreId($conversation->company_id, $assistant->id);
        if (filled($vectorStoreId) && AiKnowledgeFile::query()->where('company_id', $conversation->company_id)->where('ai_assistant_id', $assistant->id)->where('status', 'ready')->exists()) {
            $payload['tools'] = [['type' => 'file_search', 'vector_store_ids' => [$vectorStoreId], 'max_num_results' => 6]];
            $payload['include'] = ['file_search_call.results'];
        }
        $response = Http::timeout(90)->retry(2, 500)->withToken($openai['key'])->acceptJson()
            ->post(rtrim($openai['base_url'] ?: 'https://api.openai.com/v1', '/').'/responses', $payload)->throw()->json();
        $decoded = json_decode($this->extractText($response), true, 512, JSON_THROW_ON_ERROR);
        $decoded['_sources'] = $this->extractSources($response);
        $decoded['_usage'] = $response['usage'] ?? null;

        return $decoded;
    }

    private function executeAllowedAction(array $a, Message $message, Conversation $conversation, ?WhatsappGroup $group, AiFunctionAssistant $assistant): array
    {
        $requested = strtolower((string) ($a['requested_action'] ?? 'none'));
        if (in_array($requested, self::HIGH_RISK_ACTIONS, true)) {
            $approval = AiActionApproval::query()->create(['company_id' => $conversation->company_id, 'action_type' => $requested, 'payload' => $a, 'risk_level' => 'red', 'status' => 'pending']);

            return ['type' => 'approval', 'id' => $approval->id, 'status' => 'pending_human_review'];
        }

        $project = $this->resolveProject($conversation->company_id, $group, $a['project_reference'] ?? null);
        $common = ['company_id' => $conversation->company_id, 'project_id' => $project?->id, 'source_message_id' => $message->id];
        $intent = $a['intent'] ?? 'unknown';

        if ($intent === 'project_progress' && $project && $assistant->allow_progress_updates && ($group?->allow_progress_updates ?? true)) {
            $row = ProjectDailyProgress::query()->firstOrCreate(['source_message_id' => $message->id, 'description' => $a['summary']], $common + ['progress_date' => today(), 'actual_quantity' => $a['quantity'], 'unit' => $a['unit'], 'reported_by' => $message->sender_phone]);

            return ['type' => 'project_progress', 'id' => $row->id, 'status' => 'recorded', 'projectId' => $project->id];
        }
        if ($intent === 'project_requirement' && $project) {
            $row = ProjectRequirement::query()->firstOrCreate(['source_message_id' => $message->id, 'description' => $a['summary']], $common + ['requirement_type' => $a['requirement_type'] ?: 'other', 'quantity' => $a['quantity'], 'unit' => $a['unit'], 'priority' => $a['priority'], 'requested_by' => $message->sender_phone]);

            return ['type' => 'requirement', 'id' => $row->id, 'status' => 'open', 'projectId' => $project->id];
        }
        if (in_array($intent, ['project_issue', 'project_delay', 'safety_issue'], true) && $project) {
            $row = ProjectIssue::query()->firstOrCreate(['source_message_id' => $message->id, 'description' => $a['summary']], $common + ['issue_type' => $intent, 'impact' => $a['safety_risk'], 'priority' => $a['priority']]);

            return ['type' => 'project_issue', 'id' => $row->id, 'status' => 'open', 'projectId' => $project->id];
        }
        if ($intent === 'project_task' && $project && $assistant->allow_create_tasks && ($group?->allow_create_tasks ?? true)) {
            $title = Str::limit($a['summary'], 220, '');
            $row = ProjectTask::query()->firstOrCreate(['source_message_id' => $message->id, 'title' => $title], $common + ['description' => $a['task_description'], 'priority' => $a['priority'], 'next_followup_at' => now()->addHours(6)]);

            return ['type' => 'project_task', 'id' => $row->id, 'status' => 'open', 'projectId' => $project->id];
        }
        if (in_array($intent, ['equipment_fault', 'maintenance_update', 'maintenance_completed', 'spare_part_request'], true) && $assistant->allow_create_tickets && ($group?->allow_create_tickets ?? true)) {
            return $this->maintenanceAction($a, $message, $conversation, $group, $project);
        }

        return ['type' => null, 'id' => null, 'status' => 'no_action', 'projectId' => $project?->id];
    }

    private function executeAllowedActions(array $analysis, Message $message, Conversation $conversation, ?WhatsappGroup $group, ?AiConversationThread $thread, AiFunctionAssistant $assistant): array
    {
        if ($thread) {
            return $this->executeThreadUpdate($analysis, $message, $thread);
        }
        $items = is_array($analysis['actions'] ?? null) ? $analysis['actions'] : [];
        if ($items === []) {
            $items = [$analysis];
        }
        $executed = [];
        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }
            $candidate = array_merge($analysis, $item);
            unset($candidate['actions'], $candidate['_sources'], $candidate['_usage']);
            $result = $this->executeAllowedAction($candidate, $message, $conversation, $group, $assistant);
            if (($result['status'] ?? 'no_action') !== 'no_action') {
                $executed[] = $result;
            }
        }
        if ($executed === []) {
            return ['type' => null, 'id' => null, 'status' => 'no_action', 'projectId' => $group?->project_id, 'all' => []];
        }
        $primary = $executed[0];

        return [
            'type' => count($executed) > 1 ? 'multiple' : $primary['type'],
            'id' => count($executed) > 1 ? null : $primary['id'],
            'status' => count($executed) > 1 ? 'completed' : $primary['status'],
            'projectId' => $primary['projectId'] ?? $group?->project_id,
            'all' => $executed,
        ];
    }

    private function executeThreadUpdate(array $analysis, Message $message, AiConversationThread $thread): array
    {
        if ($thread->open_ticket_id) {
            $ticket = MaintenanceTicket::query()->withoutGlobalScopes()
                ->where('company_id', $thread->company_id)->whereKey($thread->open_ticket_id)->first();
            if (! $ticket || $ticket->status === 'closed') {
                return ['type' => null, 'id' => null, 'status' => 'no_action', 'projectId' => null, 'all' => [], 'threadClosed' => true];
            }
            $complete = ($analysis['intent'] ?? '') === 'maintenance_completed'
                || ($analysis['requested_action'] ?? '') === 'complete_maintenance';
            $status = $complete ? 'pending_approval' : (in_array($ticket->status, ['new', 'assigned'], true) ? 'inspection' : $ticket->status);
            $ticket->update([
                'symptoms' => trim((string) $ticket->symptoms."\n".($analysis['summary'] ?? $message->body)),
                'recommended_action' => $analysis['recommended_action'] ?? $ticket->recommended_action,
                'status' => $status,
                'last_followup_at' => now(),
                'next_followup_at' => $complete ? null : now()->addHours(3),
            ]);
            if ($complete && ! AiActionApproval::query()->withoutGlobalScopes()
                ->where('company_id', $thread->company_id)->where('action_type', 'final_maintenance_approval')
                ->where('status', 'pending')->whereJsonContains('payload->ticket_id', $ticket->id)->exists()) {
                AiActionApproval::query()->create(['company_id' => $thread->company_id, 'action_type' => 'final_maintenance_approval', 'status' => 'pending', 'payload' => ['ticket_id' => $ticket->id], 'risk_level' => 'red']);
            }

            return ['type' => 'maintenance_ticket', 'id' => $ticket->id, 'status' => $status, 'projectId' => $ticket->project_id, 'all' => [['type' => 'maintenance_ticket', 'id' => $ticket->id, 'status' => $status, 'projectId' => $ticket->project_id]], 'threadClosed' => $complete];
        }
        if ($thread->open_task_id) {
            $task = ProjectTask::query()->withoutGlobalScopes()
                ->where('company_id', $thread->company_id)->whereKey($thread->open_task_id)->first();
            if (! $task || in_array($task->status, ['completed', 'cancelled'], true)) {
                return ['type' => null, 'id' => null, 'status' => 'no_action', 'projectId' => null, 'all' => [], 'threadClosed' => true];
            }
            $complete = ($analysis['requested_action'] ?? '') === 'complete_task';
            $task->update([
                'description' => trim((string) $task->description."\nمتابعة: ".($analysis['summary'] ?? $message->body)),
                'status' => $complete ? 'completed' : 'in_progress',
                'completed_at' => $complete ? now() : null,
                'last_followup_at' => now(),
                'next_followup_at' => $complete ? null : now()->addHours(6),
            ]);

            return ['type' => 'project_task', 'id' => $task->id, 'status' => $task->status, 'projectId' => $task->project_id, 'all' => [['type' => 'project_task', 'id' => $task->id, 'status' => $task->status, 'projectId' => $task->project_id]], 'threadClosed' => $complete];
        }

        return ['type' => null, 'id' => null, 'status' => 'no_action', 'projectId' => null, 'all' => [], 'threadClosed' => true];
    }

    private function activeThread(string $companyId, ?string $phone): ?AiConversationThread
    {
        if (blank($phone)) {
            return null;
        }

        return AiConversationThread::query()->withoutGlobalScopes()
            ->where('company_id', $companyId)->where('sender_phone', $phone)->where('status', 'open')
            ->where('last_message_at', '>=', now()->subDays(7))
            ->where(fn ($query) => $query->whereNotNull('open_ticket_id')->orWhereNotNull('open_task_id'))
            ->latest('last_message_at')->first();
    }

    private function maintenanceAction(array $a, Message $message, Conversation $conversation, ?WhatsappGroup $group, ?AiProject $project): array
    {
        $equipment = $this->resolveEquipment($conversation->company_id, $a['equipment_reference'] ?? null, $project?->id);
        $openStatuses = ['new', 'assigned', 'inspection', 'diagnosed', 'waiting_parts', 'under_repair', 'testing', 'repaired', 'pending_approval'];
        $ticket = MaintenanceTicket::query()->where('company_id', $conversation->company_id)
            ->when(
                $equipment,
                fn ($query) => $query->where('equipment_id', $equipment->id),
                fn ($query) => $query->whereNull('equipment_id')
                    ->when($project?->id, fn ($projectQuery) => $projectQuery->where('project_id', $project->id))
                    ->where('reported_by', $message->sender_phone)
                    ->where('opened_at', '>=', now()->subDay())
            )
            ->whereIn('status', $openStatuses)->latest('opened_at')->first();
        if (! $ticket) {
            $ticket = MaintenanceTicket::query()->create([
                'ticket_number' => 'MT-'.now()->format('Ymd-His').'-'.strtoupper(Str::random(4)),
                'company_id' => $conversation->company_id,
                'project_id' => $project?->id,
                'equipment_id' => $equipment?->id,
                'reported_by' => $message->sender_phone,
                'fault_description' => $a['summary'],
                'symptoms' => $a['equipment_symptoms'],
                'priority' => $a['priority'],
                'source_group_id' => $group?->id,
                'source_message_id' => $message->id,
                'downtime_start' => now(),
                'next_followup_at' => now()->addHours(3),
            ]);
        } else {
            $status = ($a['intent'] ?? '') === 'maintenance_completed' ? 'pending_approval' : $ticket->status;
            $ticket->update(['symptoms' => trim($ticket->symptoms."\n".$a['equipment_symptoms']), 'recommended_action' => $a['recommended_action'], 'status' => $status]);
            if ($status === 'pending_approval') {
                if (! AiActionApproval::query()->where('company_id', $conversation->company_id)->where('action_type', 'final_maintenance_approval')->where('status', 'pending')->whereJsonContains('payload->ticket_id', $ticket->id)->exists()) {
                    AiActionApproval::query()->create(['company_id' => $conversation->company_id, 'action_type' => 'final_maintenance_approval', 'status' => 'pending', 'payload' => ['ticket_id' => $ticket->id], 'risk_level' => 'red']);
                }
            }
        }
        if ($message->hasMedia() && $message->media_type !== 'location') {
            MaintenanceTicketMedia::query()->firstOrCreate(['ticket_id' => $ticket->id, 'message_id' => $message->id], ['media_type' => $message->media_type, 'file_path' => $message->media_path, 'ai_description' => $a['summary'], 'ai_analysis' => $a]);
        }

        return ['type' => 'maintenance_ticket', 'id' => $ticket->id, 'status' => $ticket->status, 'projectId' => $project?->id];
    }

    private function resolveProject(string $companyId, ?WhatsappGroup $group, ?string $reference): ?AiProject
    {
        if ($group?->project_id) {
            return AiProject::query()->find($group->project_id);
        }
        if (! $reference) {
            return null;
        }

        return AiProject::query()->where('company_id', $companyId)->where(fn ($q) => $q->where('code', $reference)->orWhere('name', 'like', '%'.$reference.'%'))->first();
    }

    private function resolveEquipment(string $companyId, ?string $reference, ?string $projectId): ?AiEquipment
    {
        if (! $reference) {
            return null;
        }

        return AiEquipment::query()->where('company_id', $companyId)->when($projectId, fn ($q) => $q->where('project_id', $projectId))
            ->where(fn ($q) => $q->where('code', $reference)->orWhere('serial_number', $reference)->orWhere('name', 'like', '%'.$reference.'%')->orWhere('model', 'like', '%'.$reference.'%'))->first();
    }

    private function instructions(AiFunctionAssistant $assistant): string
    {
        $base = <<<'PROMPT'
أنت مركز العمليات الذكي لشركة سواعد عربية للمقاولات. صنّف رسائل قروبات المشاريع والصيانة بدقة، وافصل الحقيقة عن التوصية. قد تحتوي الرسالة الواحدة على أكثر من حقيقة؛ أعد عنصرًا مستقلًا داخل actions لكل إنجاز أو احتياج أو معوق أو مهمة أو بلاغ، ولا تسقط أي عنصر مؤكد. عند وجود private_followup في السياق، اعتبر الرد تحديثًا لنفس المهمة أو البلاغ؛ استخدم requested_action=complete_task فقط إذا صرّح المسؤول باكتمال المهمة، وcomplete_maintenance فقط إذا صرّح الفني بانتهاء الإصلاح والاختبار. لا تختلق كمية أو نسبة إنجاز أو كود عطل أو عزم أو ضغط أو رقم قطعة أو فترة صيانة. تحليل الصورة مساعد وليس تشخيصًا نهائيًا. عند الخطر أو الدخان أو التسرب أو الحركة غير الآمنة أو الكهرباء، اجعل الأولوية critical واطلب إيقاف المعدة وعزل مصدر الطاقة وفحص مختص. لا تنفذ ولا تقترح اعتماد شراء أو دفع أو قيد مالي أو حذف أو إغلاق عقد أو اعتماد صيانة نهائي. اكتشف لغة النص، واللهجة العربية فقط عند وجود أدلة لغوية كافية؛ اللهجة لا تثبت الجنسية. القيم العربية للهجة: ar-saudi-hijazi أو ar-saudi-najdi أو ar-saudi-gulf أو ar-egyptian أو ar-yemeni أو ar-general. اللغات الأخرى مثل ur وen وhi وغيرها. النبرة: normal أو urgent أو angry أو warning أو unclear. اجعل الرد المقترح بلغة المرسل، والتقارير الإدارية بالعربية. إذا كانت الأدلة ناقصة صرّح بذلك واطلب معلومة محددة. استخدم المراجع الفنية المسترجعة فقط عند توفرها واذكر اسم المرجع في الرد.
PROMPT;

        return $base."\n\nالمساعد الوظيفي المحدد: {$assistant->name} ({$assistant->code}). التزم بنطاقه فقط.\n".trim((string) $assistant->instructions);
    }

    private function schema(): array
    {
        $nullableString = ['type' => ['string', 'null']];
        $nullableNumber = ['type' => ['number', 'null']];
        $intent = ['type' => 'string', 'enum' => ['general_message', 'project_progress', 'project_requirement', 'project_issue', 'project_delay', 'project_task', 'project_update', 'equipment_fault', 'maintenance_update', 'maintenance_completed', 'spare_part_request', 'safety_issue', 'question', 'unknown']];
        $actionProperties = [
            'intent' => $intent,
            'summary' => ['type' => 'string'],
            'priority' => ['type' => 'string', 'enum' => ['low', 'medium', 'high', 'critical']],
            'project_reference' => $nullableString,
            'equipment_reference' => $nullableString,
            'quantity' => $nullableNumber,
            'unit' => $nullableString,
            'requirement_type' => $nullableString,
            'task_description' => $nullableString,
            'equipment_symptoms' => $nullableString,
            'recommended_action' => $nullableString,
            'safety_risk' => $nullableString,
            'requested_action' => ['type' => 'string'],
            'requires_action' => ['type' => 'boolean'],
        ];
        $actionRequired = array_keys($actionProperties);

        return [
            'type' => 'object', 'additionalProperties' => false,
            'properties' => [
                'intent' => $intent,
                'confidence' => ['type' => 'number', 'minimum' => 0, 'maximum' => 1],
                'summary' => ['type' => 'string'],
                'detected_language' => ['type' => 'string'], 'detected_dialect' => ['type' => 'string'], 'detected_tone' => ['type' => 'string', 'enum' => ['normal', 'urgent', 'angry', 'warning', 'unclear']],
                'language_confidence' => ['type' => 'number', 'minimum' => 0, 'maximum' => 1], 'dialect_confidence' => ['type' => 'number', 'minimum' => 0, 'maximum' => 1], 'tone_confidence' => ['type' => 'number', 'minimum' => 0, 'maximum' => 1],
                'priority' => ['type' => 'string', 'enum' => ['low', 'medium', 'high', 'critical']],
                'project_reference' => $nullableString, 'equipment_reference' => $nullableString,
                'quantity' => $nullableNumber, 'unit' => $nullableString, 'requirement_type' => $nullableString,
                'task_description' => $nullableString, 'equipment_symptoms' => $nullableString,
                'recommended_action' => $nullableString, 'safety_risk' => $nullableString,
                'requested_action' => ['type' => 'string'], 'requires_action' => ['type' => 'boolean'],
                'recommended_reply' => ['type' => 'string'],
                'actions' => [
                    'type' => 'array',
                    'maxItems' => 12,
                    'items' => [
                        'type' => 'object',
                        'additionalProperties' => false,
                        'properties' => $actionProperties,
                        'required' => $actionRequired,
                    ],
                ],
            ],
            'required' => ['intent', 'confidence', 'summary', 'detected_language', 'detected_dialect', 'detected_tone', 'language_confidence', 'dialect_confidence', 'tone_confidence', 'priority', 'project_reference', 'equipment_reference', 'quantity', 'unit', 'requirement_type', 'task_description', 'equipment_symptoms', 'recommended_action', 'safety_risk', 'requested_action', 'requires_action', 'recommended_reply', 'actions'],
        ];
    }

    private function extractText(array $response): string
    {
        foreach ($response['output'] ?? [] as $item) {
            foreach ($item['content'] ?? [] as $content) {
                if (($content['type'] ?? null) === 'output_text') {
                    return (string) ($content['text'] ?? '');
                }
            }
        }
        throw new \RuntimeException('OpenAI returned no structured output');
    }

    private function extractSources(array $response): array
    {
        $sources = [];
        foreach ($response['output'] ?? [] as $item) {
            foreach ($item['content'] ?? [] as $content) {
                foreach ($content['annotations'] ?? [] as $annotation) {
                    if (($annotation['type'] ?? null) === 'file_citation') {
                        $sources[] = ['file_id' => $annotation['file_id'] ?? null, 'filename' => $annotation['filename'] ?? null, 'index' => $annotation['index'] ?? null];
                    }
                }
            }
            if (($item['type'] ?? null) === 'file_search_call') {
                foreach ($item['results'] ?? [] as $result) {
                    $sources[] = ['file_id' => $result['file_id'] ?? null, 'filename' => $result['filename'] ?? null, 'score' => $result['score'] ?? null];
                }
            }
        }

        return array_values(array_unique($sources, SORT_REGULAR));
    }

    private function resolveStoragePath(string $path): ?string
    {
        $normalized = ltrim(preg_replace('#^(storage/|public/|private/)#', '', $path) ?: '', '/');
        foreach ([storage_path('app/private/'.$normalized), storage_path('app/public/'.$normalized), storage_path('app/'.$normalized)] as $candidate) {
            if (is_file($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    private function dataUrl(string $path, string $mime): string
    {
        throw_if(filesize($path) > 12 * 1024 * 1024, new \RuntimeException('Image exceeds the 12 MB analysis limit'));

        return 'data:'.strtok($mime, ';').';base64,'.base64_encode(file_get_contents($path));
    }
}
