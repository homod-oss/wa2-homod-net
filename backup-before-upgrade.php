<?php

use App\Jobs\CreateDatabaseBackup;
use App\Models\BackupRun;
use Illuminate\Contracts\Console\Kernel;

$target = $argv[1] ?? '';
if ($target === '' || ! is_file($target.'/vendor/autoload.php')) {
    fwrite(STDERR, "تعذر إنشاء نسخة قاعدة البيانات: vendor/autoload.php غير موجود\n");
    exit(10);
}

chdir($target);
require $target.'/vendor/autoload.php';
$app = require $target.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$run = BackupRun::query()->create(['scope' => 'database', 'status' => 'pending']);
(new CreateDatabaseBackup($run->id))->handle();
$run->refresh();
if ($run->status !== 'completed') {
    fwrite(STDERR, "تعذر إنشاء نسخة قاعدة البيانات المشفرة\n");
    exit(11);
}
fwrite(STDOUT, "تم إنشاء نسخة قاعدة بيانات مشفرة قبل التحديث.\n");
