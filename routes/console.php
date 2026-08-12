<?php

use App\Models\AssistantSetting;
use App\Models\IntegrationConnection;
use App\Models\Product;
use App\Models\WhatsappAccount;
use App\Services\SystemHealthService;
use App\Services\WhatsAppService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Str;

Artisan::command('almoatamer:health', function () {
    $this->info('Application booted successfully.');
})->purpose('Basic application health check');

Artisan::command('almoatamer:repair-runtime-data', function () {
    $created = [];

    DB::transaction(function () use (&$created) {
        if (! Product::query()->where('code', 'umrah-badal')->exists()) {
            Product::query()->create([
                'code' => 'umrah-badal',
                'name' => 'عمرة البدل',
                'category' => 'service',
                'description' => 'تنفيذ عمرة البدل مع المتابعة وشهادة الإتمام',
                'price_halalas' => 30000,
                'currency' => 'SAR',
                'daily_capacity' => 35,
                'status' => 'active',
            ]);
            $created[] = 'product:umrah-badal';
        }

        if (! AssistantSetting::query()->exists()) {
            AssistantSetting::query()->create([
                'display_name' => 'مساعد المعتمر',
                'tone' => 'friendly_professional',
                'max_words' => 90,
                'max_sentences' => 5,
                'allowed_topics' => ['الحجز', 'الدفع', 'حالة الطلب', 'الشهادة', 'الخدمات', 'الأسئلة الشائعة المعتمدة'],
                'blocked_topics' => ['الفتاوى غير المعتمدة', 'السياسة', 'الطائفية', 'الطب', 'الاستثمار'],
                'handoff_enabled' => true,
                'confidence_threshold' => 75,
                'fallback_message' => 'أحب أتأكد أن المعلومة دقيقة. سأحوّلك الآن إلى أحد الزملاء لخدمتك.',
                'status' => 'active',
            ]);
            $created[] = 'assistant-settings';
        }
    });

    $this->info($created === [] ? 'Core runtime data already exists.' : 'Created: '.implode(', ', $created));

    return 0;
})->purpose('Idempotently restore required product and assistant settings after an incomplete upgrade');

Artisan::command('almoatamer:verify-release', function () {
    $errors = [];
    $warnings = [];
    $health = app(SystemHealthService::class)->snapshot();

    if (($health['database']['status'] ?? 'critical') !== 'healthy') {
        $errors[] = 'Database schema is incomplete.';
    }
    if (! Product::query()->where('code', 'umrah-badal')->where('status', 'active')->exists()) {
        $errors[] = 'The active umrah-badal product is missing.';
    }
    if ((string) config('app.version') !== '1.6.7') {
        $errors[] = 'APP_VERSION is not 1.6.7.';
    }
    if (blank(config('services.openai.key')) && ! IntegrationConnection::query()->withoutGlobalScopes()->where('provider', 'openai')->where('status', 'active')->exists()) {
        $warnings[] = 'OpenAI is not configured in .env or the encrypted integration center.';
    }
    if (! WhatsappAccount::query()->where('provider', 'wasender')->where('status', '!=', 'disabled')->exists()) {
        $warnings[] = 'No enabled WasenderAPI channel is configured.';
    }
    if (($health['queue']['workerLikelyStopped'] ?? false) === true) {
        $warnings[] = 'The queue worker appears to be stopped.';
    }
    if (app()->environment('production') && config('queue.default') === 'sync') {
        $errors[] = 'QUEUE_CONNECTION=sync is not allowed for production AI media and knowledge processing.';
    }

    foreach ($errors as $error) {
        $this->error($error);
    }
    foreach ($warnings as $warning) {
        $this->warn($warning);
    }
    if ($errors === [] && $warnings === []) {
        $this->info('Release 1.6.7 is ready.');
    }

    return $errors !== [] ? 2 : ($warnings !== [] ? 1 : 0);
})->purpose('Verify the installed release, core data, OpenAI, WasenderAPI, and queue readiness');

Artisan::command('almoatamer:doctor', function () {
    $snapshot = app(SystemHealthService::class)->snapshot();
    $database = $snapshot['database'];
    $queue = $snapshot['queue'];

    $this->info('Overall: '.$snapshot['status']);
    $this->line('Database: '.$database['status'].' ('.$database['driver'].')');
    $this->line('Missing tables: '.implode(', ', $database['missingTables'] ?? []));
    $this->line('Missing columns: '.json_encode($database['missingColumns'] ?? [], JSON_UNESCAPED_UNICODE));
    $this->line('Queue jobs: '.($queue['pendingJobs'] ?? 'unknown'));
    $this->line('Failed jobs: '.($queue['failedJobs'] ?? 'unknown'));
    $this->line('Pending messages: '.($queue['pendingMessages'] ?? 'unknown'));
    $this->line('Failed messages: '.($queue['failedMessages'] ?? 'unknown'));
    $this->line('Failed Wasender webhooks: '.($queue['failedWebhooks'] ?? 'unknown'));
    $this->line('Worker likely stopped: '.(($queue['workerLikelyStopped'] ?? null) === true ? 'yes' : 'no'));

    return $snapshot['status'] === 'critical' ? 2 : ($snapshot['status'] === 'warning' ? 1 : 0);
})->purpose('Check database schema, queue backlog, failed jobs, and integration telemetry');

Artisan::command('almoatamer:retry-wasender-webhooks {--limit=100}', function (WhatsAppService $service) {
    $result = $service->retryFailedWasender((int) $this->option('limit'));
    $this->info('Retried: '.$result['retried']);
    $this->line('Processed: '.$result['processed']);
    $this->line('Still failed: '.$result['failed']);

    return $result['failed'] > 0 ? 1 : 0;
})->purpose('Retry saved WasenderAPI webhook events that failed during inbox processing');

Artisan::command('almoatamer:monitor-wasender', function () {
    $accounts = WhatsappAccount::query()
        ->where('provider', 'wasender')
        ->where('status', 'active')
        ->get();
    $errors = 0;

    foreach ($accounts as $account) {
        $token = (string) ($account->api_key ?: config('services.wasender.api_key'));
        try {
            if ($token === '') {
                throw new RuntimeException('WasenderAPI key is missing');
            }
            $response = Http::timeout(12)
                ->withToken($token)
                ->get(rtrim((string) config('services.wasender.base_url'), '/').'/api/status')
                ->throw()
                ->json();
            $status = strtolower((string) ($response['status'] ?? data_get($response, 'data.status', 'unknown')));
            if ($status !== 'connected') {
                throw new RuntimeException('Wasender session status: '.$status);
            }
            $account->update([
                'last_test_status' => 'success',
                'last_test_error' => null,
                'last_test_at' => now(),
            ]);
            $this->line($account->name.': connected');
        } catch (Throwable $exception) {
            $errors++;
            $account->update([
                'last_test_status' => 'error',
                'last_test_error' => Str::limit($exception->getMessage(), 1000, ''),
                'last_test_at' => now(),
            ]);
            $this->error($account->name.': disconnected or unavailable');
        }
    }

    return $errors > 0 ? 1 : 0;
})->purpose('Check active WasenderAPI sessions without disabling inbound webhook routing');

Schedule::command('almoatamer:retry-wasender-webhooks --limit=100')
    ->everyMinute()
    ->withoutOverlapping();
Schedule::command('almoatamer:monitor-wasender')
    ->everyFiveMinutes()
    ->withoutOverlapping();
Schedule::command('operations:alerts')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('operations:campaigns')->everyMinute()->withoutOverlapping();
// معطّل مؤقتًا: الكلاس ProjectTask مفقود من التسليم - Schedule::command('ai-operations:followups --limit=100')->everyTenMinutes()->withoutOverlapping();
Schedule::command('ai-knowledge:recover --limit=100')->everyMinute()->withoutOverlapping();

Artisan::command('sales:follow-ups', function () {
    $rows = DB::table('sales_follow_ups as f')->join('sales_opportunities as o', 'o.id', '=', 'f.opportunity_id')->join('customers as c', 'c.id', '=', 'o.customer_id')->whereNull('c.whatsapp_service_opt_out_at')->whereNull('c.whatsapp_opt_out_at')->where('f.status', 'scheduled')->where('f.scheduled_at', '<=', now())->select('f.*', 'c.phone', 'o.conversation_id')->limit(100)->get();
    foreach ($rows as $row) {
        $account = WhatsappAccount::query()->withoutGlobalScopes()->where('company_id', $row->company_id)->where('status', 'active')->orderByDesc('is_default')->first();
        if (! $account) {
            DB::table('sales_follow_ups')->where('id', $row->id)->update(['status' => 'failed', 'failure_reason' => 'لا توجد قناة واتساب نشطة', 'updated_at' => now()]);

            continue;
        }
        DB::table('outbox_messages')->insertOrIgnore(['id' => (string) Str::uuid(), 'dedupe_key' => 'sales-follow-up:'.$row->id, 'conversation_id' => $row->conversation_id, 'whatsapp_account_id' => $account->id, 'recipient' => $row->phone, 'kind' => 'text', 'purpose' => 'service', 'body' => $row->message, 'status' => 'pending', 'attempts' => 0, 'available_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('sales_follow_ups')->where('id', $row->id)->update(['status' => 'queued', 'sent_at' => now(), 'updated_at' => now()]);
    }
    $this->info('Queued: '.$rows->count());

    return 0;
})->purpose('Queue due consent-safe sales follow-ups');
Schedule::command('sales:follow-ups')->everyMinute()->withoutOverlapping();

Artisan::command('almoatamer:configure-wasender
    {--account= : UUID of an existing WhatsApp channel}
    {--phone= : International phone number used only when a channel must be created}
    {--name=WasenderAPI : Channel name used only when a channel must be created}
    {--no-test : Save the credentials without calling WasenderAPI}', function () {
    $accounts = WhatsappAccount::query()->where('provider', 'wasender')->orderByDesc('is_default')->orderBy('name')->get();
    $accountId = (string) $this->option('account');

    if ($accountId !== '') {
        $account = WhatsappAccount::query()->find($accountId);
        if (! $account) {
            $this->error('The selected WhatsApp account was not found.');

            return 2;
        }
    } elseif ($accounts->count() === 1) {
        $account = $accounts->first();
    } elseif ($accounts->count() > 1) {
        $labels = $accounts->mapWithKeys(fn (WhatsappAccount $item) => [
            $item->id => $item->name.' — '.$item->phone_number,
        ])->all();
        $selectedLabel = $this->choice('Select the WasenderAPI channel', array_values($labels));
        $selectedId = array_search($selectedLabel, $labels, true);
        $account = WhatsappAccount::query()->findOrFail($selectedId);
    } else {
        $phone = trim((string) ($this->option('phone') ?: $this->ask('WhatsApp number in international format, for example +9665XXXXXXXX')));
        if (! preg_match('/^\+?[1-9]\d{8,14}$/', $phone)) {
            $this->error('Invalid international phone number.');

            return 2;
        }
        $account = new WhatsappAccount([
            'name' => (string) $this->option('name'),
            'department' => 'customer_service',
            'phone_number' => $phone,
            'phone_number_id' => 'wasender-'.Str::uuid(),
        ]);
    }

    $apiKey = (string) $this->secret('WasenderAPI Key');
    $webhookSecret = (string) $this->secret('Webhook Secret');
    if (strlen($apiKey) < 32 || strlen($apiKey) > 255 || strlen($webhookSecret) < 16 || strlen($webhookSecret) > 255) {
        $this->error('The API key or webhook secret length is invalid.');

        return 2;
    }

    DB::transaction(function () use ($account, $apiKey, $webhookSecret) {
        $otherAccounts = WhatsappAccount::query();
        if ($account->exists) {
            $otherAccounts->whereKeyNot($account->getKey());
        }
        $otherAccounts->update(['is_default' => false]);
        $account->forceFill([
            'provider' => 'wasender',
            'api_key' => $apiKey,
            'webhook_secret' => $webhookSecret,
            'status' => 'draft',
            'is_default' => true,
            'last_test_status' => null,
            'last_test_error' => null,
        ])->save();
    });

    $this->info('WasenderAPI credentials were encrypted and saved.');
    $webhookUrl = url('/api/whatsapp/wasender/webhook').'?account='.$account->id;

    if (! $this->option('no-test')) {
        try {
            $response = Http::timeout(12)
                ->withToken($apiKey)
                ->get(rtrim((string) config('services.wasender.base_url'), '/').'/api/status')
                ->throw()
                ->json();
            $status = (string) ($response['status'] ?? data_get($response, 'data.status', 'unknown'));
            if ($status !== 'connected') {
                throw new RuntimeException('Wasender session status: '.$status);
            }
            $account->update([
                'status' => 'active',
                'last_test_status' => 'success',
                'last_test_error' => null,
                'last_test_at' => now(),
            ]);
            $this->info('WasenderAPI session status: connected.');
        } catch (Throwable $exception) {
            $account->update([
                'last_test_status' => 'error',
                'last_test_error' => Str::limit($exception->getMessage(), 1000, ''),
                'last_test_at' => now(),
            ]);
            $this->error('Credentials were saved, but the session test failed. Check the session status in WasenderAPI.');
            $this->line('Webhook URL: '.$webhookUrl);

            return 1;
        }
    }

    $this->line('Webhook URL: '.$webhookUrl);
    $this->line('Enable events: messages.received, messages.upsert, messages.update, session.status');
    $this->warn('The credentials were not printed or written to application logs.');

    return 0;
})->purpose('Securely configure, activate, and test the default WasenderAPI channel');
