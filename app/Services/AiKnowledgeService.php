<?php

namespace App\Services;

use App\Jobs\IndexAiKnowledgeFile;
use App\Jobs\SyncAiKnowledgeFileStatus;
use App\Models\AiKnowledgeFile;
use App\Models\AiKnowledgeStore;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class AiKnowledgeService
{
    public const SUPPORTED_EXTENSIONS = [
        'c', 'cpp', 'cs', 'css', 'doc', 'docx', 'go', 'html', 'htm', 'java',
        'js', 'json', 'md', 'pdf', 'php', 'pptx', 'py', 'rb', 'sh', 'tex',
        'ts', 'txt',
    ];

    public function __construct(private readonly IntegrationSettingsService $integrations) {}

    public static function supportsFilename(string $filename): bool
    {
        return in_array(mb_strtolower((string) pathinfo($filename, PATHINFO_EXTENSION)), self::SUPPORTED_EXTENSIONS, true);
    }

    /** Save the upload locally and create the database record before any remote work. */
    public function store(string $companyId, UploadedFile $file, array $attributes): AiKnowledgeFile
    {
        throw_unless(
            self::supportsFilename($file->getClientOriginalName()),
            new \InvalidArgumentException('نوع الملف غير مدعوم في بحث ملفات OpenAI. الأنواع المسموحة: '.implode(', ', self::SUPPORTED_EXTENSIONS))
        );
        $assistantId = $attributes['assistantId'] ?? null;
        $path = $file->store('ai-knowledge/'.$companyId.'/'.($assistantId ?: 'legacy'), 'local');
        $absolute = Storage::disk('local')->path($path);
        $checksum = hash_file('sha256', $absolute) ?: null;
        // تعطيل مقصود لفحص التكرار: كل رفعة تُحفظ كسجل جديد مستقل دائمًا.

        return AiKnowledgeFile::query()->create([
            'company_id' => $companyId,
            'ai_assistant_id' => $assistantId,
            'project_id' => $attributes['projectId'] ?? null,
            'equipment_id' => $attributes['equipmentId'] ?? null,
            'manufacturer' => $attributes['manufacturer'] ?? null,
            'equipment_model' => $attributes['equipmentModel'] ?? null,
            'title' => filled($attributes['title'] ?? null)
                ? $attributes['title']
                : pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME),
            'document_type' => $attributes['documentType'],
            'local_file_path' => $path,
            'original_filename' => $file->getClientOriginalName(),
            'mime_type' => $file->getClientMimeType() ?: $file->getMimeType(),
            'file_size' => $file->getSize(),
            'checksum_sha256' => $checksum,
            'language' => 'auto',
            'status' => 'queued',
            'request_id' => (string) Str::uuid(),
            'queued_at' => now(),
            'uploaded_by' => $attributes['uploadedBy'] ?? null,
        ]);
    }

    public function dispatch(AiKnowledgeFile $row): void
    {
        if (in_array($row->status, ['ready', 'processing', 'uploading'], true)) {
            return;
        }
        $row->update([
            'status' => 'queued',
            'queued_at' => now(),
            'failed_at' => null,
            'error_message' => null,
        ]);
        IndexAiKnowledgeFile::dispatch($row->id)->afterCommit();
    }

    /** Execute the remote ingestion stage. Called only from the queue worker. */
    public function index(AiKnowledgeFile $row): AiKnowledgeFile
    {
        $row->refresh();
        if ($row->status === 'ready') {
            return $row;
        }

        throw_unless(
            self::supportsFilename((string) $row->original_filename),
            new \RuntimeException('تعذر رفع الملف إلى OpenAI: امتداد الملف غير مدعوم')
        );
        $openai = $this->credentials($row->company_id);
        $absolute = Storage::disk('local')->path($row->local_file_path);
        throw_unless(is_file($absolute), new \RuntimeException('ملف المعرفة غير موجود في التخزين المحلي'));

        throw_if(blank($row->ai_assistant_id), new \RuntimeException('يجب تحديد المساعد الوظيفي قبل فهرسة الملف'));
        $store = $this->ensureStore($row->company_id, $row->ai_assistant_id, $openai);
        $row->update([
            'knowledge_store_id' => $store->id,
            'vector_store_id' => $store->provider_store_id,
            'status' => 'uploading',
            'processing_started_at' => $row->processing_started_at ?: now(),
            'processing_attempts' => $row->processing_attempts + 1,
            'error_message' => null,
        ]);

        $fileId = $row->openai_file_id;
        if (blank($fileId)) {
            $stream = fopen($absolute, 'rb');
            throw_if($stream === false, new \RuntimeException('تعذر فتح ملف المعرفة للرفع'));
            try {
                $uploaded = $this->client($openai)->timeout(180)->retry(2, 750)
                    ->attach('file', $stream, $row->original_filename ?: basename($absolute), [
                        'Content-Type' => $row->mime_type ?: 'application/octet-stream',
                    ])
                    ->post($this->endpoint($openai, '/files'), ['purpose' => 'assistants'])
                    ->throw()->json();
            } finally {
                if (is_resource($stream)) {
                    fclose($stream);
                }
            }
            $fileId = $uploaded['id'] ?? null;
            throw_if(blank($fileId), new \RuntimeException('لم تُرجع OpenAI معرّف الملف'));
            $row->update(['openai_file_id' => $fileId, 'provider_metadata' => ['file' => $uploaded]]);
        }

        if (filled($row->openai_file_id)) {
            $existing = $this->client($openai)->timeout(30)
                ->get($this->endpoint($openai, '/vector_stores/'.$store->provider_store_id.'/files/'.$row->openai_file_id));
            if ($existing->successful()) {
                $state = $existing->json();
                $metadata = $row->provider_metadata ?: [];
                $metadata['vector_store_file'] = $state;
                $row->update([
                    'status' => ($state['status'] ?? null) === 'completed' ? 'ready' : 'processing',
                    'indexed_at' => ($state['status'] ?? null) === 'completed' ? now() : $row->indexed_at,
                    'last_synced_at' => now(),
                    'provider_metadata' => $metadata,
                ]);
                if (($state['status'] ?? null) !== 'completed') {
                    SyncAiKnowledgeFileStatus::dispatch($row->id)->delay(now()->addSeconds(10));
                }

                return $row->fresh();
            }
        }

        $attached = $this->client($openai)->timeout(90)->retry(2, 750)
            ->post($this->endpoint($openai, '/vector_stores/'.$store->provider_store_id.'/files'), [
                'file_id' => $fileId,
                'attributes' => array_filter([
                    'company_id' => $row->company_id,
                    'assistant_id' => $row->ai_assistant_id,
                    'project_id' => $row->project_id,
                    'equipment_id' => $row->equipment_id,
                    'manufacturer' => $row->manufacturer,
                    'equipment_model' => $row->equipment_model,
                    'document_type' => $row->document_type,
                    'revision' => (int) $row->revision,
                ], fn ($value) => $value !== null && $value !== ''),
                'chunking_strategy' => ['type' => 'auto'],
            ])->throw()->json();

        $status = $attached['status'] ?? 'in_progress';
        $metadata = $row->provider_metadata ?: [];
        $metadata['vector_store_file'] = $attached;
        $metadata['poll_count'] = 0;
        $row->update([
            'status' => $status === 'completed' ? 'ready' : 'processing',
            'indexed_at' => $status === 'completed' ? now() : null,
            'last_synced_at' => now(),
            'provider_metadata' => $metadata,
            'error_message' => null,
        ]);

        if ($status !== 'completed') {
            SyncAiKnowledgeFileStatus::dispatch($row->id)->delay(now()->addSeconds(10));
        }

        return $row->fresh();
    }

    /** Poll OpenAI until the vector-store file is actually searchable. */
    public function sync(AiKnowledgeFile $row): AiKnowledgeFile
    {
        $row->refresh();
        if (! in_array($row->status, ['processing', 'uploading'], true) || blank($row->openai_file_id) || blank($row->vector_store_id)) {
            return $row;
        }

        $openai = $this->credentials($row->company_id);
        $state = $this->client($openai)->timeout(30)->retry(2, 750)
            ->get($this->endpoint($openai, '/vector_stores/'.$row->vector_store_id.'/files/'.$row->openai_file_id))
            ->throw()->json();
        $status = $state['status'] ?? 'in_progress';
        $metadata = $row->provider_metadata ?: [];
        $metadata['vector_store_file'] = $state;
        $metadata['poll_count'] = ((int) ($metadata['poll_count'] ?? 0)) + 1;

        if ($status === 'completed') {
            $row->update([
                'status' => 'ready', 'indexed_at' => now(), 'last_synced_at' => now(),
                'failed_at' => null, 'error_message' => null, 'provider_metadata' => $metadata,
            ]);
            $this->syncStore($row->company_id, $row->ai_assistant_id, $openai);

            return $row->fresh();
        }

        if (in_array($status, ['failed', 'cancelled'], true)) {
            $message = data_get($state, 'last_error.message', 'فشلت فهرسة الملف لدى OpenAI');
            $row->update([
                'status' => 'error', 'failed_at' => now(), 'last_synced_at' => now(),
                'error_message' => Str::limit($message, 1900), 'provider_metadata' => $metadata,
            ]);

            return $row->fresh();
        }

        $row->update(['status' => 'processing', 'last_synced_at' => now(), 'provider_metadata' => $metadata]);
        if ($metadata['poll_count'] < 30) {
            SyncAiKnowledgeFileStatus::dispatch($row->id)->delay(now()->addSeconds(min(60, 10 + ($metadata['poll_count'] * 5))));
        } else {
            $row->update(['status' => 'error', 'failed_at' => now(), 'error_message' => 'انتهت مهلة انتظار فهرسة الملف؛ أعد المحاولة من الشاشة']);
        }

        return $row->fresh();
    }

    public function refreshCompany(string $companyId): void
    {
        AiKnowledgeFile::query()->where('company_id', $companyId)
            ->whereIn('status', ['processing', 'uploading'])
            ->where(fn ($query) => $query->whereNull('last_synced_at')->orWhere('last_synced_at', '<', now()->subSeconds(30)))
            ->latest()->limit(20)->get()
            ->each(fn (AiKnowledgeFile $row) => SyncAiKnowledgeFileStatus::dispatch($row->id));
    }

    public function resolveVectorStoreId(string $companyId, ?string $assistantId = null, ?array $openai = null, bool $create = false): ?string
    {
        $store = AiKnowledgeStore::query()->where('company_id', $companyId)->where('ai_assistant_id', $assistantId)->where('provider', 'openai')->first();
        if (filled($store?->provider_store_id)) {
            return $store->provider_store_id;
        }

        return $create && $assistantId ? $this->ensureStore($companyId, $assistantId, $openai ?: $this->credentials($companyId))->provider_store_id : null;
    }

    public function health(string $companyId, ?string $assistantId = null): array
    {
        $openai = $this->integrations->openAi($companyId);
        $store = AiKnowledgeStore::query()->where('company_id', $companyId)->where('ai_assistant_id', $assistantId)->where('provider', 'openai')->first();
        $query = AiKnowledgeFile::query()->where('company_id', $companyId)->when($assistantId, fn ($q) => $q->where('ai_assistant_id', $assistantId));
        $schemaReady = Schema::hasColumns('ai_knowledge_files', ['ai_assistant_id', 'openai_file_id', 'vector_store_id'])
            && Schema::hasColumns('ai_knowledge_stores', ['ai_assistant_id', 'provider_store_id']);
        $queueReady = ! (app()->environment('production') && config('queue.default') === 'sync');

        return [
            'backendOperational' => $schemaReady && $queueReady,
            'queueDriver' => config('queue.default'),
            'openaiConnected' => filled($openai['key']),
            'storeStatus' => $store?->status,
            'vectorStoreId' => $store?->provider_store_id,
            'totalFiles' => (clone $query)->count(),
            'readyFiles' => (clone $query)->where('status', 'ready')->count(),
            'processingFiles' => (clone $query)->whereIn('status', ['queued', 'uploading', 'processing'])->count(),
            'failedFiles' => (clone $query)->where('status', 'error')->count(),
            'knowledgeReady' => filled($store?->provider_store_id) && (clone $query)->where('status', 'ready')->exists(),
            'lastSyncedAt' => $store?->last_synced_at?->toIso8601String(),
            'lastError' => $store?->last_error,
        ];
    }

    public function test(string $companyId, string $question, ?string $assistantId = null): array
    {
        $openai = $this->credentials($companyId);
        $vectorStoreId = $this->resolveVectorStoreId($companyId, $assistantId);
        throw_if(blank($vectorStoreId), new \RuntimeException('ارفع ملف معرفة واحدًا على الأقل أولًا'));
        throw_unless(AiKnowledgeFile::query()->where('company_id', $companyId)->when($assistantId, fn ($q) => $q->where('ai_assistant_id', $assistantId))->where('status', 'ready')->exists(), new \RuntimeException('انتظر حتى تصبح حالة الملف «جاهز للمساعد»'));

        $response = $this->client($openai)->timeout(120)->retry(2, 750)
            ->post($this->endpoint($openai, '/responses'), [
                'model' => $openai['model'],
                'store' => false,
                'instructions' => 'أجب فقط من الملفات المرفوعة. إذا لم تجد الإجابة فقل: لم أجد الإجابة في الملفات المرفوعة. اذكر المرجع المستخدم ولا تخترع بيانات فنية.',
                'input' => $question,
                'tools' => [[
                    'type' => 'file_search',
                    'vector_store_ids' => [$vectorStoreId],
                    'max_num_results' => 8,
                ]],
                'include' => ['file_search_call.results'],
                'max_output_tokens' => 900,
            ])->throw()->json();

        return [
            'answer' => $this->extractText($response),
            'sources' => $this->extractSources($response),
            'usage' => $response['usage'] ?? null,
            'responseId' => $response['id'] ?? null,
        ];
    }

    public function probe(string $companyId, ?string $assistantId = null): array
    {
        $checks = ['database' => false, 'storage' => false, 'queue' => false, 'openai' => false, 'vectorStore' => null];
        $errors = [];
        try {
            DB::select('select 1');
            $checks['database'] = true;
        } catch (\Throwable $e) {
            $errors['database'] = 'تعذر الاتصال بقاعدة البيانات';
        }
        try {
            $probePath = 'ai-knowledge/.probe-'.Str::uuid();
            throw_unless(Storage::disk('local')->put($probePath, 'ok'), new \RuntimeException('write failed'));
            Storage::disk('local')->delete($probePath);
            $checks['storage'] = true;
        } catch (\Throwable $e) {
            $errors['storage'] = 'التخزين المحلي غير قابل للكتابة';
        }
        $checks['queue'] = ! (app()->environment('production') && config('queue.default') === 'sync');
        if (! $checks['queue']) {
            $errors['queue'] = 'يجب ضبط QUEUE_CONNECTION على database أو redis في الإنتاج';
        }
        try {
            $openai = $this->credentials($companyId);
            $this->client($openai)->timeout(20)
                ->get($this->endpoint($openai, '/models/'.$openai['model']))->throw();
            $checks['openai'] = true;
            $storeId = $this->resolveVectorStoreId($companyId, $assistantId);
            if ($storeId) {
                $this->client($openai)->timeout(20)
                    ->get($this->endpoint($openai, '/vector_stores/'.$storeId))->throw();
                $checks['vectorStore'] = true;
            }
        } catch (\Throwable $e) {
            $errors['openai'] = Str::limit($e->getMessage(), 500);
        }

        return [
            'operational' => $checks['database'] && $checks['storage'] && $checks['queue'] && $checks['openai'],
            'checks' => $checks,
            'errors' => $errors,
            'checkedAt' => now()->toIso8601String(),
        ];
    }

    public function retry(AiKnowledgeFile $row): AiKnowledgeFile
    {
        throw_if($row->status !== 'error', new \RuntimeException('يمكن إعادة محاولة الملفات المتعثرة فقط'));
        $row->update(['status' => 'queued', 'queued_at' => now(), 'failed_at' => null, 'error_message' => null]);
        IndexAiKnowledgeFile::dispatch($row->id)->afterCommit();

        return $row->fresh();
    }

    public function delete(AiKnowledgeFile $row): void
    {
        $row->update(['status' => 'deleting', 'error_message' => null]);
        $openai = $this->integrations->openAi($row->company_id);
        try {
            if (filled($openai['key']) && filled($row->openai_file_id)) {
                if (filled($row->vector_store_id)) {
                    $detached = $this->client($openai)->timeout(30)
                        ->delete($this->endpoint($openai, '/vector_stores/'.$row->vector_store_id.'/files/'.$row->openai_file_id));
                    if (! $detached->successful() && $detached->status() !== 404) {
                        $detached->throw();
                    }
                }
                $deleted = $this->client($openai)->timeout(30)
                    ->delete($this->endpoint($openai, '/files/'.$row->openai_file_id));
                if (! $deleted->successful() && $deleted->status() !== 404) {
                    $deleted->throw();
                }
            }
            Storage::disk('local')->delete($row->local_file_path);
            $row->delete();
        } catch (\Throwable $e) {
            $row->update(['status' => 'error', 'failed_at' => now(), 'error_message' => Str::limit($e->getMessage(), 1900)]);
            throw $e;
        }
    }

    public function markFailed(AiKnowledgeFile $row, \Throwable $e): void
    {
        $row->refresh()->update([
            'status' => 'error',
            'failed_at' => now(),
            'error_message' => Str::limit($e->getMessage(), 1900),
        ]);
    }

    private function ensureStore(string $companyId, string $assistantId, array $openai): AiKnowledgeStore
    {
        return Cache::lock('ai-knowledge-store-'.$companyId.'-'.$assistantId, 120)->block(15, function () use ($companyId, $assistantId, $openai) {
            $store = AiKnowledgeStore::query()->firstOrCreate(
                ['company_id' => $companyId, 'ai_assistant_id' => $assistantId, 'provider' => 'openai'],
                ['name' => 'assistant-knowledge-'.$companyId.'-'.$assistantId, 'status' => 'creating']
            );
            if (filled($store->provider_store_id)) {
                return $store;
            }
            try {
                $created = $this->client($openai)->timeout(60)->retry(2, 750)
                    ->post($this->endpoint($openai, '/vector_stores'), [
                        'name' => $store->name,
                        'metadata' => ['company_id' => $companyId, 'assistant_id' => $assistantId, 'source' => 'almoatamer-functional-ai'],
                    ])->throw()->json();
                $providerId = $created['id'] ?? null;
                throw_if(blank($providerId), new \RuntimeException('تعذر إنشاء قاعدة معرفة OpenAI'));
                $store->update([
                    'provider_store_id' => $providerId,
                    'status' => $created['status'] ?? 'completed',
                    'file_counts' => $created['file_counts'] ?? null,
                    'usage_bytes' => $created['usage_bytes'] ?? 0,
                    'last_synced_at' => now(),
                    'last_error' => null,
                ]);

                return $store->fresh();
            } catch (\Throwable $e) {
                $store->update(['status' => 'error', 'last_error' => Str::limit($e->getMessage(), 1900), 'last_synced_at' => now()]);
                throw $e;
            }
        });
    }

    private function syncStore(string $companyId, string $assistantId, array $openai): void
    {
        $store = AiKnowledgeStore::query()->where('company_id', $companyId)->where('ai_assistant_id', $assistantId)->where('provider', 'openai')->first();
        if (! $store?->provider_store_id) {
            return;
        }
        try {
            $state = $this->client($openai)->timeout(30)
                ->get($this->endpoint($openai, '/vector_stores/'.$store->provider_store_id))->throw()->json();
            $store->update([
                'status' => $state['status'] ?? $store->status,
                'file_counts' => $state['file_counts'] ?? $store->file_counts,
                'usage_bytes' => $state['usage_bytes'] ?? $store->usage_bytes,
                'last_synced_at' => now(), 'last_error' => null,
            ]);
        } catch (\Throwable $e) {
            report($e);
            $store->update(['last_error' => Str::limit($e->getMessage(), 1900), 'last_synced_at' => now()]);
        }
    }

    private function credentials(string $companyId): array
    {
        $openai = $this->integrations->openAi($companyId);
        throw_if(blank($openai['key']), new \RuntimeException('ربط OpenAI غير متصل لهذه الشركة'));
        throw_if(blank($openai['model']), new \RuntimeException('لم يتم اختيار نموذج OpenAI'));

        return $openai;
    }

    private function client(array $openai)
    {
        return Http::withToken($openai['key'])->acceptJson();
    }

    private function endpoint(array $openai, string $path): string
    {
        return rtrim($openai['base_url'] ?: 'https://api.openai.com/v1', '/').'/'.ltrim($path, '/');
    }

    private function extractText(array $response): string
    {
        if (filled($response['output_text'] ?? null)) {
            return trim($response['output_text']);
        }
        foreach ($response['output'] ?? [] as $item) {
            foreach ($item['content'] ?? [] as $content) {
                if (($content['type'] ?? null) === 'output_text' && filled($content['text'] ?? null)) {
                    return trim((string) $content['text']);
                }
            }
        }

        return 'لم تصل إجابة نصية من المساعد.';
    }

    private function extractSources(array $response): array
    {
        $sources = [];
        foreach ($response['output'] ?? [] as $item) {
            foreach ($item['content'] ?? [] as $content) {
                foreach ($content['annotations'] ?? [] as $annotation) {
                    if (($annotation['type'] ?? '') === 'file_citation') {
                        $sources[] = [
                            'fileId' => $annotation['file_id'] ?? null,
                            'filename' => $annotation['filename'] ?? 'مرجع مرفوع',
                            'index' => $annotation['index'] ?? null,
                        ];
                    }
                }
            }
            if (($item['type'] ?? '') === 'file_search_call') {
                foreach ($item['results'] ?? [] as $result) {
                    $sources[] = [
                        'fileId' => $result['file_id'] ?? null,
                        'filename' => $result['filename'] ?? 'مرجع مرفوع',
                        'score' => $result['score'] ?? null,
                    ];
                }
            }
        }

        return collect($sources)->unique(fn ($source) => ($source['fileId'] ?? '').'|'.($source['filename'] ?? ''))->values()->all();
    }
}
