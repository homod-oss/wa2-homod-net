<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Customer;
use App\Models\User;
use App\Models\WhatsappAccount;
use Tests\TestCase;

class AuthorizationTest extends TestCase
{
    public function test_unauthenticated_admin_api_is_rejected(): void
    {
        $this->getJson('/api/admin/me')->assertUnauthorized();
    }

    public function test_customer_service_cannot_open_sales_or_employee_modules(): void
    {
        $user = User::factory()->create(['role' => 'customer_service', 'department' => 'customer_service']);
        $this->actingAs($user)->getJson('/api/admin/leads')->assertForbidden();
        $this->actingAs($user)->getJson('/api/admin/employees')->assertForbidden();
    }

    public function test_sales_report_cannot_be_read_by_customer_service(): void
    {
        $user = User::factory()->create(['role' => 'customer_service', 'department' => 'customer_service']);
        $this->actingAs($user)->getJson('/api/admin/reports?section=sales&range=30d&format=json')->assertForbidden();
    }

    public function test_employee_only_sees_assigned_or_department_queue(): void
    {
        $one = User::factory()->create(['department' => 'customer_service']);
        $two = User::factory()->create(['department' => 'sales', 'role' => 'sales']);
        Conversation::query()->create(['channel' => 'web', 'status' => 'open', 'department' => 'customer_service', 'assigned_user_id' => $one->id]);
        Conversation::query()->create(['channel' => 'web', 'status' => 'open', 'department' => 'sales', 'assigned_user_id' => $two->id]);
        $this->actingAs($one)->getJson('/api/admin/conversations')->assertOk()->assertJsonCount(1, 'conversations')->assertJsonPath('conversations.0.assignedUserId', $one->id);
    }

    public function test_inactive_user_is_logged_out(): void
    {
        $user = User::factory()->admin()->create(['status' => 'inactive']);
        $this->actingAs($user)->get('/admin')->assertRedirect('/login');
    }

    public function test_message_type_is_authorized_by_employee_role(): void
    {
        $account = WhatsappAccount::query()->create(['name' => 'التسويق', 'department' => 'marketing', 'phone_number' => '+966500000000', 'phone_number_id' => '100001', 'status' => 'active', 'is_default' => true]);
        Customer::query()->create(['name' => 'عميل', 'phone' => '+966500000001', 'marketing_consent' => true]);
        $marketing = User::factory()->create(['role' => 'marketing', 'department' => 'marketing']);
        $support = User::factory()->create(['role' => 'customer_service', 'department' => 'customer_service']);

        $this->actingAs($marketing)->postJson('/api/whatsapp/send', ['to' => '+966500000001', 'purpose' => 'marketing', 'campaignName' => 'حملة', 'templateName' => 'offer_ar', 'whatsappAccountId' => $account->id])->assertAccepted();
        $this->actingAs($marketing)->postJson('/api/whatsapp/send', ['to' => '+966500000001', 'purpose' => 'service', 'templateName' => 'service_ar', 'whatsappAccountId' => $account->id])->assertForbidden();
        $this->actingAs($support)->postJson('/api/whatsapp/send', ['to' => '+966500000001', 'purpose' => 'marketing', 'campaignName' => 'حملة', 'templateName' => 'offer_ar', 'whatsappAccountId' => $account->id])->assertForbidden();
    }

    public function test_customer_profile_is_limited_to_assigned_scope(): void
    {
        $support = User::factory()->create(['role' => 'customer_service', 'department' => 'customer_service']);
        $other = Customer::query()->create(['name' => 'عميل خارج النطاق', 'phone' => '+966500000020']);
        $assigned = Customer::query()->create(['name' => 'عميل مسند', 'phone' => '+966500000021']);
        Conversation::query()->create(['customer_id' => $assigned->id, 'channel' => 'whatsapp', 'status' => 'open', 'department' => 'customer_service', 'assigned_user_id' => $support->id]);

        $this->actingAs($support)->getJson('/api/admin/customers/'.$other->id)->assertForbidden();
        $this->actingAs($support)->getJson('/api/admin/customers/'.$assigned->id)->assertOk()->assertJsonPath('customer.id', $assigned->id);
    }

    public function test_employee_cannot_assign_work_outside_department(): void
    {
        $support = User::factory()->create(['role' => 'customer_service', 'department' => 'customer_service']);
        $sales = User::factory()->create(['role' => 'sales', 'department' => 'sales']);

        $this->actingAs($support)->postJson('/api/admin/tickets', ['subject' => 'مساعدة', 'category' => 'general', 'description' => 'وصف الحالة', 'priority' => 'normal', 'assignedUserId' => $sales->id])->assertForbidden();
    }
}
