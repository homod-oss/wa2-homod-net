<?php

namespace App\Providers;

use App\Jobs\SendWhatsAppMessage;
use App\Models\OutboxMessage;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        RateLimiter::for('public-api', fn (Request $request) => Limit::perMinute(60)->by($request->ip()));
        RateLimiter::for('webhooks', fn (Request $request) => Limit::perMinute(600)->by(
            hash('sha256', (string) ($request->header('X-Webhook-Signature') ?: $request->ip()))
        ));
        RateLimiter::for('chat', fn (Request $request) => Limit::perMinute(20)->by($request->ip()));
        RateLimiter::for('payments', fn (Request $request) => Limit::perMinute(10)->by($request->ip()));
        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(5)->by(strtolower((string) $request->input('email')).'|'.$request->ip()));
        RateLimiter::for('secret-reveal', fn (Request $request) => Limit::perMinute(5)->by((string) ($request->user()?->id ?: $request->ip())));
        RateLimiter::for('wasender-send', function (SendWhatsAppMessage $job) {
            $outbox = OutboxMessage::query()->find($job->outboxId);
            if (! $outbox || $outbox->whatsappAccount?->provider !== 'wasender') {
                return Limit::none();
            }

            return Limit::perSecond(1, 5)->by((string) $outbox->whatsapp_account_id);
        });
    }
}
