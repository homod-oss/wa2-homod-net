<?php

namespace Tests\Feature;

use App\Models\AssistantSetting;
use App\Models\OutboxMessage;
use App\Models\Product;
use App\Models\User;
use App\Models\WhatsappAccount;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SystemHealthTest extends TestCase
{
    public function test_repair_runtime_data_is_idempotent(): void
    {
        $this->artisan('almoatamer:repair-runtime-data')->assertSuccessful();
        $this->assertDatabaseHas('products', ['code' => 'umrah-badal', 'status' => 'active']);
        $this->assertDatabaseCount('assistant_settings', 1);

        $this->artisan('almoatamer:repair-runtime-data')->assertSuccessful();
        $this->assertSame(1, Product::query()->where('code', 'umrah-badal')->count());
        $this->assertSame(1, AssistantSetting::query()->count());
    }

    public function test_admin_integrations_status_checks_database_queue_and_channels(): void
    {
        $admin = User::factory()->admin()->create();
        $account = WhatsappAccount::query()->create([
            'name' => 'خدمة العملاء',
            'department' => 'customer_service',
            'provider' => 'wasender',
            'phone_number' => '+966500000000',
            'phone_number_id' => 'wasender-health',
            'api_key' => str_repeat('x', 64),
            'webhook_secret' => 'webhook-health-secret',
            'status' => 'active',
            'is_default' => true,
        ]);
        OutboxMessage::query()->create([
            'dedupe_key' => 'health-pending',
            'whatsapp_account_id' => $account->id,
            'recipient' => '+966500000001',
            'kind' => 'text',
            'purpose' => 'service',
            'body' => 'اختبار',
            'status' => 'pending',
        ]);

        $this->actingAs($admin)->getJson('/api/integrations/status')
            ->assertOk()
            ->assertJsonPath('health.status', 'healthy')
            ->assertJsonPath('health.database.status', 'healthy')
            ->assertJsonPath('health.queue.pendingMessages', 1)
            ->assertJsonPath('health.channels.0.provider', 'wasender')
            ->assertJsonPath('health.channels.0.pendingMessages', 1);
    }

    public function test_stale_database_queue_is_reported_as_warning(): void
    {
        $admin = User::factory()->admin()->create();
        DB::table('jobs')->insert([
            'queue' => 'default',
            'payload' => '{}',
            'attempts' => 0,
            'reserved_at' => null,
            'available_at' => now()->subMinutes(10)->timestamp,
            'created_at' => now()->subMinutes(10)->timestamp,
        ]);

        $this->actingAs($admin)->getJson('/api/integrations/status')
            ->assertOk()
            ->assertJsonPath('health.status', 'warning')
            ->assertJsonPath('health.queue.workerLikelyStopped', true)
            ->assertJsonPath('health.queue.pendingJobs', 1);
    }

    public function test_integrations_status_requires_manage_permission(): void
    {
        $employee = User::factory()->create(['role' => 'customer_service', 'department' => 'customer_service']);

        $this->actingAs($employee)->getJson('/api/integrations/status')->assertForbidden();
    }
}
