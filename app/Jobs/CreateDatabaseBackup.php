<?php

namespace App\Jobs;

use App\Models\BackupRun;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;

class CreateDatabaseBackup implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 600;

    public function __construct(public string $backupRunId) {}

    public function handle(): void
    {
        $run = BackupRun::query()->findOrFail($this->backupRunId);
        $run->update(['status' => 'running']);
        $plainPath = 'backups/database-'.now()->format('Ymd-His').'.sql';
        $path = $plainPath.'.enc';
        $absolute = Storage::disk('local')->path($plainPath);
        @mkdir(dirname($absolute), 0750, true);
        try {
            $c = config('database.default');
            $db = config("database.connections.$c");
            if ($c === 'sqlite') {
                copy($db['database'], $absolute);
            } else {
                $args = ['mysqldump', '--single-transaction', '--quick', '--skip-lock-tables', '-h', (string) $db['host'], '-P', (string) $db['port'], '-u', (string) $db['username'], (string) $db['database']];
                $env = ['MYSQL_PWD' => (string) $db['password']];
                $p = new Process($args, null, $env, null, 540);
                $p->run();
                if (! $p->isSuccessful()) {
                    throw new \RuntimeException('تعذر إنشاء نسخة قاعدة البيانات');
                }file_put_contents($absolute, $p->getOutput());
            }
            chmod($absolute, 0640);
            $encrypted = Crypt::encryptString(file_get_contents($absolute));
            Storage::disk('local')->put($path, $encrypted);
            unlink($absolute);
            $encryptedPath = Storage::disk('local')->path($path);
            chmod($encryptedPath, 0640);
            $run->update(['status' => 'completed', 'path' => $path, 'size_bytes' => filesize($encryptedPath), 'sha256' => hash_file('sha256', $encryptedPath), 'completed_at' => now()]);
        } catch (\Throwable $e) {
            $run->update(['status' => 'failed', 'failure_reason' => mb_substr($e->getMessage(), 0, 1000)]);
            throw $e;
        }
    }
}
