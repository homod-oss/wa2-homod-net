<?php

namespace Tests\Feature;

use App\Models\WhatsappAccount;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ConfigureWasenderCommandTest extends TestCase
{
    public function test_it_securely_configures_and_activates_an_existing_channel(): void
    {
        Http::fake([
            'https://www.wasenderapi.com/api/status' => Http::response(['status' => 'connected']),
        ]);
        $account = WhatsappAccount::query()->create([
            'name' => 'خدمة العملاء',
            'department' => 'customer_service',
            'provider' => 'wasender',
            'phone_number' => '+966500000000',
            'phone_number_id' => 'wasender-command-test',
            'status' => 'draft',
            'is_default' => false,
        ]);
        $apiKey = str_repeat('a', 64);
        $webhookSecret = 'webhook-secret-for-tests';

        $this->artisan('almoatamer:configure-wasender', ['--account' => $account->id])
            ->expectsQuestion('WasenderAPI Key', $apiKey)
            ->expectsQuestion('Webhook Secret', $webhookSecret)
            ->expectsOutputToContain('credentials were encrypted and saved')
            ->expectsOutputToContain('session status: connected')
            ->assertSuccessful();

        $account->refresh();
        $this->assertSame('wasender', $account->provider);
        $this->assertSame($apiKey, $account->api_key);
        $this->assertSame($webhookSecret, $account->webhook_secret);
        $this->assertSame('active', $account->status);
        $this->assertTrue($account->is_default);

        Http::assertSent(fn ($request) => $request->url() === 'https://www.wasenderapi.com/api/status'
            && $request->hasHeader('Authorization', 'Bearer '.$apiKey));
    }
}
