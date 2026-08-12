<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Str;
use Tests\TestCase;

class ReportsAndSecurityTest extends TestCase
{
    private function booking(): void
    {
        $p = Product::query()->create(['code' => 'umrah-badal', 'name' => 'عمرة البدل', 'category' => 'service', 'price_halalas' => 30000, 'currency' => 'SAR', 'daily_capacity' => 10, 'status' => 'active']);
        $c = Customer::query()->create(['name' => 'عميل', 'phone' => '+966500000001']);
        Booking::query()->create(['public_reference' => 'UMR-RPT-001', 'customer_id' => $c->id, 'product_id' => $p->id, 'beneficiary_name' => 'محمد', 'scheduled_date' => now()->addDay(), 'slot_number' => 1, 'status' => 'paid', 'amount_halalas' => 30000, 'currency' => 'SAR', 'public_access_token' => Str::random(64)]);
    }

    public function test_admin_can_download_json_csv_and_pdf_reports(): void
    {
        $this->booking();
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->getJson('/api/admin/reports?section=all&range=30d&format=json')->assertOk()->assertJsonPath('summary.bookings', 1)->assertJsonStructure(['columns', 'rows', 'generatedAt']);
        $this->actingAs($admin)->get('/api/admin/reports?section=all&range=30d&format=csv')->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $this->actingAs($admin)->get('/api/admin/reports?section=all&range=30d&format=pdf')->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_marketing_audience_excludes_nonconsenting_and_opted_out_customers(): void
    {
        $marketing = User::factory()->create(['role' => 'marketing', 'department' => 'marketing']);
        Customer::query()->create(['name' => 'موافق', 'phone' => '+966500000001', 'marketing_consent' => true]);
        Customer::query()->create(['name' => 'غير موافق', 'phone' => '+966500000002', 'marketing_consent' => false]);
        Customer::query()->create(['name' => 'منسحب', 'phone' => '+966500000003', 'marketing_consent' => true, 'whatsapp_marketing_opt_out_at' => now()]);
        $this->actingAs($marketing)->getJson('/api/admin/marketing/audience')->assertOk()->assertJsonCount(1, 'audience')->assertJsonPath('audience.0.name', 'موافق');
    }

    public function test_security_headers_are_present(): void
    {
        $this->get('/')->assertOk()->assertHeader('x-content-type-options', 'nosniff')->assertHeader('x-frame-options', 'SAMEORIGIN')->assertHeader('referrer-policy', 'strict-origin-when-cross-origin')->assertHeader('content-security-policy');
    }

    public function test_health_endpoint_is_available(): void
    {
        $this->get('/up')->assertOk();
    }

    public function test_sales_report_only_contains_owned_or_unassigned_leads(): void
    {
        $sales = User::factory()->create(['role' => 'sales', 'department' => 'sales']);
        $other = User::factory()->create(['role' => 'sales', 'department' => 'sales']);
        Lead::query()->create(['title' => 'فرصتي', 'stage' => 'new', 'owner_user_id' => $sales->id]);
        Lead::query()->create(['title' => 'فرصة موظف آخر', 'stage' => 'new', 'owner_user_id' => $other->id]);
        Lead::query()->create(['title' => 'غير مسندة', 'stage' => 'new']);

        $this->actingAs($sales)->getJson('/api/admin/reports?section=sales&range=30d&format=json')->assertOk()->assertJsonCount(2, 'rows');
    }
}
