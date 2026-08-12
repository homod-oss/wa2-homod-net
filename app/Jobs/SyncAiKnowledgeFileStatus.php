<?php

namespace App\Jobs;

use App\Models\AiKnowledgeFile;
use App\Services\AiKnowledgeService;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SyncAiKnowledgeFileStatus implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public array $backoff = [30, 90, 180, 300, 600];

    public int $timeout = 90;

    public int $uniqueFor = 90;

    public function __construct(public string $knowledgeFileId) {}

    public function uniqueId(): string
    {
        return $this->knowledgeFileId;
    }

    public function handle(AiKnowledgeService $knowledge): void
    {
        $row = AiKnowledgeFile::query()->withoutGlobalScopes()->find($this->knowledgeFileId);
        if (! $row || ! in_array($row->status, ['uploading', 'processing'], true)) {
            return;
        }
        $knowledge->sync($row);
    }

    public function failed(?\Throwable $exception): void
    {
        $row = AiKnowledgeFile::query()->withoutGlobalScopes()->find($this->knowledgeFileId);
        if ($row && $exception) {
            app(AiKnowledgeService::class)->markFailed($row, $exception);
        }
    }
}
