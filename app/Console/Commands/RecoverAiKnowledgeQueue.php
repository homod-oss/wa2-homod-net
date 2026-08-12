<?php

namespace App\Console\Commands;

use App\Jobs\IndexAiKnowledgeFile;
use App\Jobs\SyncAiKnowledgeFileStatus;
use App\Models\AiKnowledgeFile;
use App\Services\AiKnowledgeService;
use Illuminate\Console\Command;

class RecoverAiKnowledgeQueue extends Command
{
    protected $signature = 'ai-knowledge:recover {--limit=100} {--retry-errors : Retry failed files whose extensions are supported}';

    protected $description = 'Re-dispatch queued or stale AI knowledge ingestion work';

    public function handle(): int
    {
        $limit = max(1, min(500, (int) $this->option('limit')));
        $queued = AiKnowledgeFile::query()->withoutGlobalScopes()
            ->where('status', 'queued')
            ->where(fn ($query) => $query->whereNull('queued_at')->orWhere('queued_at', '<', now()->subMinutes(2)))
            ->oldest()->limit($limit)->get();
        foreach ($queued as $row) {
            $row->update(['queued_at' => now()]);
            IndexAiKnowledgeFile::dispatch($row->id);
        }

        $remaining = max(0, $limit - $queued->count());
        $processing = AiKnowledgeFile::query()->withoutGlobalScopes()
            ->whereIn('status', ['uploading', 'processing'])
            ->where(fn ($query) => $query->whereNull('last_synced_at')->orWhere('last_synced_at', '<', now()->subMinutes(2)))
            ->oldest()->limit($remaining)->get();
        foreach ($processing as $row) {
            SyncAiKnowledgeFileStatus::dispatch($row->id);
        }

        $retried = 0;
        if ($this->option('retry-errors')) {
            $remaining = max(0, $limit - $queued->count() - $processing->count());
            $errors = AiKnowledgeFile::query()->withoutGlobalScopes()->where('status', 'error')->oldest()->limit($remaining)->get();
            foreach ($errors as $row) {
                if (! AiKnowledgeService::supportsFilename((string) $row->original_filename)) {
                    continue;
                }
                $row->update(['status' => 'queued', 'queued_at' => now(), 'failed_at' => null, 'error_message' => null]);
                IndexAiKnowledgeFile::dispatch($row->id);
                $retried++;
            }
        }

        $this->info('Knowledge jobs recovered: '.($queued->count() + $processing->count() + $retried));

        return self::SUCCESS;
    }
}
