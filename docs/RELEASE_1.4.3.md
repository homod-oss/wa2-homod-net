# Almoatamer Laravel v1.4.3

## WasenderAPI inbox continuity

- A dedicated webhook rate limit now allows short event bursts without sharing the public API's 60-request limit.
- Valid WasenderAPI webhooks receive a successful acknowledgement once the event is safely stored; a storage outage returns a retryable error instead of losing the event.
- Processing failures are persisted with exponential retry timing instead of repeatedly returning HTTP 500 to WasenderAPI.
- Failed webhook events are retried every minute by Laravel Scheduler and can also be retried manually.
- Integration health now reports failed WasenderAPI webhook events.
- Each stored WasenderAPI event is linked to its WhatsApp channel for safe replay.
- Active WasenderAPI sessions are checked every five minutes without disabling inbound routing during a temporary provider outage.
- The `session.status` webhook updates connection telemetry so a disconnected session is visible.

## Deployment

Run:

```bash
php artisan optimize:clear
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan almoatamer:retry-wasender-webhooks
php artisan almoatamer:monitor-wasender
php artisan almoatamer:doctor
php artisan optimize
php artisan queue:restart
```

Ensure Laravel Scheduler is running once per minute:

```cron
* * * * * cd /almoatamer.sawaedarab.com && php artisan schedule:run >> /dev/null 2>&1
```
