<?php

namespace Tests\Feature;

use App\Models\AiFunctionAssistant;
use App\Models\Company;
use App\Models\User;
use App\Models\WhatsappAccount;
use App\Models\WhatsappGroup;
use App\Services\AiFunctionRouter;
use Tests\TestCase;

class FunctionalAssistantIsolationTest extends TestCase
{
    public function test_each_company_receives_the_approved_seven_functional_assistants(): void
    {
        foreach (['sawaed', 'almoatamer', 'alqafila'] as $code) {
            $company = Company::query()->where('code', $code)->firstOrFail();
            $this->assertSame(7, AiFunctionAssistant::query()->withoutGlobalScopes()->where('company_id', $company->id)->count(), $code);
        }
        $this->assertDatabaseHas('ai_function_assistants', ['company_id' => null, 'code' => 'executive_management', 'scope_type' => 'executive']);
    }

    public function test_internal_assistant_is_only_selected_when_explicitly_bound_to_a_group(): void
    {
        $company = Company::query()->where('code', 'sawaed')->firstOrFail();
        $hr = AiFunctionAssistant::query()->withoutGlobalScopes()->where('company_id', $company->id)->where('code', 'hr')->firstOrFail();
        $account = WhatsappAccount::query()->create(['company_id' => $company->id, 'name' => 'داخلي', 'department' => 'management', 'provider' => 'wasender', 'phone_number' => '+966500001111', 'status' => 'active']);
        $group = WhatsappGroup::query()->create(['company_id' => $company->id, 'whatsapp_account_id' => $account->id, 'group_jid' => '120363111111111@g.us', 'name' => 'الموارد البشرية', 'assistant_enabled' => true, 'ai_assistant_id' => $hr->id]);

        $router = app(AiFunctionRouter::class);
        $private = $router->resolve($company->id, 'كم راتب الموظف؟');
        $bound = $router->resolve($company->id, 'كم راتب الموظف؟', $group);

        $this->assertNotSame('hr', $private['assistant']?->code);
        $this->assertSame('hr', $bound['assistant']?->code);
        $this->assertSame('القروب مربوط بالمساعد مباشرة', $bound['reason']);
    }

    public function test_group_cannot_be_bound_to_an_assistant_from_another_company(): void
    {
        $sawaed = Company::query()->where('code', 'sawaed')->firstOrFail();
        $almoatamer = Company::query()->where('code', 'almoatamer')->firstOrFail();
        $manager = User::factory()->create(['company_id' => $sawaed->id, 'role' => 'manager']);
        $foreignAssistant = AiFunctionAssistant::query()->withoutGlobalScopes()->where('company_id', $almoatamer->id)->firstOrFail();
        $account = WhatsappAccount::query()->create(['company_id' => $sawaed->id, 'name' => 'سواعد', 'department' => 'operations', 'provider' => 'wasender', 'phone_number' => '+966500002222', 'status' => 'active']);
        $group = WhatsappGroup::query()->create(['company_id' => $sawaed->id, 'whatsapp_account_id' => $account->id, 'group_jid' => '120363222222222@g.us', 'name' => 'اختبار']);

        $this->actingAs($manager)->patchJson('/api/admin/whatsapp-groups/'.$group->id, ['assistantId' => $foreignAssistant->id])
            ->assertUnprocessable()->assertJsonValidationErrors('assistantId');
    }

    public function test_knowledge_upload_rejects_an_assistant_from_another_company(): void
    {
        $sawaed = Company::query()->where('code', 'sawaed')->firstOrFail();
        $almoatamer = Company::query()->where('code', 'almoatamer')->firstOrFail();
        $manager = User::factory()->create(['company_id' => $sawaed->id, 'role' => 'manager']);
        $foreignAssistant = AiFunctionAssistant::query()->withoutGlobalScopes()->where('company_id', $almoatamer->id)->firstOrFail();

        $this->actingAs($manager)->postJson('/api/admin/assistant-knowledge', [
            'companyId' => $sawaed->id,
            'assistantId' => $foreignAssistant->id,
            'documentType' => 'other',
        ])->assertUnprocessable()->assertJsonValidationErrors('assistantId');
    }

    public function test_executive_assistant_is_restricted_to_the_general_manager(): void
    {
        $company = Company::query()->where('code', 'sawaed')->firstOrFail();
        $manager = User::factory()->create(['company_id' => $company->id, 'role' => 'manager', 'is_super_admin' => false]);
        $generalManager = User::factory()->create(['company_id' => $company->id, 'role' => 'admin', 'is_super_admin' => true]);

        $this->actingAs($manager)->getJson('/api/admin/executive-assistant')->assertForbidden();
        $this->actingAs($generalManager)->getJson('/api/admin/executive-assistant')
            ->assertOk()->assertJsonPath('assistant.code', 'executive_management')->assertJsonCount(3, 'companies');
    }
}
