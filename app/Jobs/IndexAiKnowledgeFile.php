<?php

namespace App\Jobs;

use App\Models\AiKnowledgeFile;
use App\Services\AiKnowledgeService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class IndexAiKnowledgeFile implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    public array $backoff = [30, 120, 300, 900];

    public int $timeout = 300;

    public int $uniqueFor = 600;

    public function __construct(public string $knowledgeFileId) {}

    public function uniqueId(): string
    {
        return $this->knowledgeFileId;
    }

    public function handle(AiKnowledgeService $knowledge): void
    {
        $row = AiKnowledgeFile::query()->withoutGlobalScopes()->find($this->knowledgeFileId);
        if (! $row || in_array($row->status, ['ready', 'deleting'], true)) {
            return;
        }
        $knowledge->index($row);
    }

    public function failed(?\Throwable $exception): void
    {
        $row = AiKnowledgeFile::query()->withoutGlobalScopes()->find($this->knowledgeFileId);
        if ($row && $exception) {
            app(AiKnowledgeService::class)->markFailed($row, $exception);
        }
    }
}
