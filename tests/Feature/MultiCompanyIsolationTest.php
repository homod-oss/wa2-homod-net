<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Conversation;
use App\Models\Customer;
use App\Models\User;
use App\Models\WhatsappAccount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MultiCompanyIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_company_manager_only_sees_own_employees_and_channels(): void
    {
        $first = Company::query()->where('code', 'sawaed')->firstOrFail();
        $second = Company::query()->where('code', 'almoatamer')->firstOrFail();
        $manager = User::factory()->create(['company_id' => $first->id, 'role' => 'manager']);
        User::factory()->create(['company_id' => $first->id]);
        User::factory()->create(['company_id' => $second->id]);
        WhatsappAccount::query()->create($this->channel($first->id, '111'));
        WhatsappAccount::query()->create($this->channel($second->id, '222'));

        $this->actingAs($manager)->getJson('/api/admin/employees')
            ->assertOk()->assertJsonCount(2, 'employees');
        $this->actingAs($manager)->getJson('/api/admin/whatsapp-numbers')
            ->assertOk()->assertJsonCount(1, 'numbers');
    }

    public function test_employee_cannot_open_another_company_conversation(): void
    {
        $first = Company::query()->where('code', 'sawaed')->firstOrFail();
        $second = Company::query()->where('code', 'almoatamer')->firstOrFail();
        $employee = User::factory()->create(['company_id' => $first->id, 'role' => 'customer_service']);
        $customer = Customer::query()->withoutGlobalScopes()->create(['company_id' => $second->id, 'name' => 'عميل', 'phone' => '+966500000001']);
        $conversation = Conversation::query()->withoutGlobalScopes()->create(['company_id' => $second->id, 'customer_id' => $customer->id, 'channel' => 'whatsapp', 'status' => 'open', 'department' => 'customer_service']);

        $this->actingAs($employee)->getJson('/api/admin/conversations/'.$conversation->id.'/messages')->assertNotFound();
    }

    private function channel(string $companyId, string $suffix): array
    {
        return ['company_id' => $companyId, 'name' => 'قناة '.$suffix, 'department' => 'customer_service', 'provider' => 'wasender', 'phone_number' => '+966500000'.$suffix, 'phone_number_id' => 'wasender-'.$suffix, 'status' => 'active'];
    }
}
