<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropUnique('products_code_unique');
            $table->string('sku', 80)->nullable()->index();
            $table->unsignedBigInteger('cost_halalas')->default(0);
            $table->decimal('tax_rate', 5, 2)->default(15);
            $table->boolean('is_tax_inclusive')->default(false);
            $table->json('metadata')->nullable();
            $table->unique(['company_id', 'code']);
        });

        Schema::table('campaigns', function (Blueprint $table) {
            $table->unsignedBigInteger('budget_halalas')->default(0);
            $table->unsignedBigInteger('spend_halalas')->default(0);
        });

        $almoatamerId = DB::table('companies')->where('code', 'almoatamer')->value('id');
        $umrah = DB::table('products')->where('code', 'umrah-badal')->first();
        if ($almoatamerId && $umrah && ! DB::table('products')->where('company_id', $almoatamerId)->where('code', 'umrah-badal')->exists()) {
            $copy = (array) $umrah;
            $copy['id'] = (string) Str::uuid();
            $copy['company_id'] = $almoatamerId;
            $copy['created_at'] = now();
            $copy['updated_at'] = now();
            DB::table('products')->insert($copy);
        }

        Schema::create('integration_connections', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 60);
            $table->string('name', 160);
            $table->string('category', 40)->index();
            $table->string('status', 30)->default('draft')->index();
            $table->text('encrypted_config')->nullable();
            $table->string('webhook_secret_ref')->nullable();
            $table->timestamp('last_tested_at')->nullable();
            $table->string('last_test_status', 30)->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'provider', 'name']);
        });

        Schema::create('sales_opportunities', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('conversation_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reference', 40)->unique();
            $table->string('title', 180);
            $table->string('stage', 30)->default('new')->index();
            $table->unsignedBigInteger('expected_value_halalas')->default(0);
            $table->unsignedTinyInteger('probability')->default(10);
            $table->string('currency', 3)->default('SAR');
            $table->string('source', 80)->nullable()->index();
            $table->string('utm_campaign')->nullable()->index();
            $table->timestamp('next_follow_up_at')->nullable()->index();
            $table->timestamp('won_at')->nullable();
            $table->timestamp('lost_at')->nullable();
            $table->string('loss_reason')->nullable();
            $table->json('ai_insights')->nullable();
            $table->timestamps();
        });

        Schema::create('sales_quotes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('opportunity_id')->constrained('sales_opportunities')->cascadeOnDelete();
            $table->foreignUuid('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reference', 40)->unique();
            $table->string('status', 30)->default('draft')->index();
            $table->string('currency', 3)->default('SAR');
            $table->unsignedBigInteger('subtotal_halalas')->default(0);
            $table->unsignedBigInteger('discount_halalas')->default(0);
            $table->unsignedBigInteger('tax_halalas')->default(0);
            $table->unsignedBigInteger('total_halalas')->default(0);
            $table->timestamp('valid_until')->nullable();
            $table->text('terms')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->foreignUuid('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('sales_quote_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('sales_quote_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('product_id')->nullable()->constrained()->nullOnDelete();
            $table->string('description', 255);
            $table->decimal('quantity', 12, 3)->default(1);
            $table->unsignedBigInteger('unit_price_halalas');
            $table->decimal('tax_rate', 5, 2)->default(15);
            $table->unsignedBigInteger('line_total_halalas');
            $table->timestamps();
        });

        Schema::create('sales_orders', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('sales_quote_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('opportunity_id')->constrained('sales_opportunities')->cascadeOnDelete();
            $table->foreignUuid('customer_id')->constrained()->cascadeOnDelete();
            $table->string('reference', 40)->unique();
            $table->string('status', 30)->default('pending_payment')->index();
            $table->unsignedBigInteger('total_halalas');
            $table->unsignedBigInteger('paid_halalas')->default(0);
            $table->string('currency', 3)->default('SAR');
            $table->string('service_type', 80)->nullable()->index();
            $table->timestamp('due_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('sales_invoices', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('sales_order_id')->constrained()->cascadeOnDelete();
            $table->string('reference', 40)->unique();
            $table->string('status', 30)->default('unpaid')->index();
            $table->unsignedBigInteger('amount_halalas');
            $table->string('currency', 3)->default('SAR');
            $table->string('payment_provider', 60)->nullable();
            $table->string('provider_payment_id')->nullable()->index();
            $table->text('checkout_url')->nullable();
            $table->timestamp('due_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });

        Schema::create('approval_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained()->cascadeOnDelete();
            $table->string('type', 50)->index();
            $table->string('subject_type', 80);
            $table->uuid('subject_id');
            $table->string('status', 30)->default('pending')->index();
            $table->json('payload');
            $table->text('reason')->nullable();
            $table->foreignUuid('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
        });

        Schema::create('sales_follow_ups', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('opportunity_id')->constrained('sales_opportunities')->cascadeOnDelete();
            $table->string('type', 40)->default('whatsapp');
            $table->text('message');
            $table->timestamp('scheduled_at')->index();
            $table->string('status', 30)->default('scheduled')->index();
            $table->timestamp('sent_at')->nullable();
            $table->text('failure_reason')->nullable();
            $table->timestamps();
        });

        Schema::create('webhook_deliveries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->nullable()->constrained()->nullOnDelete();
            $table->string('provider', 60)->index();
            $table->string('event_type', 100)->index();
            $table->string('external_id')->nullable()->index();
            $table->string('status', 30)->default('received')->index();
            $table->json('payload');
            $table->timestamp('processed_at')->nullable();
            $table->text('failure_reason')->nullable();
            $table->timestamps();
        });

        $defaults = [
            ['sales_hub', 'المبيعات والفرص', '◆', 'sales:manage'],
            ['quotes_orders', 'العروض والطلبات', '▤', 'sales:manage'],
            ['payments_finance', 'التحصيل والموافقات', '◉', 'finance:manage'],
            ['integration_center', 'مركز التكاملات', '⌁', 'integrations:manage'],
        ];
        foreach (DB::table('companies')->pluck('id') as $companyId) {
            $start = (int) DB::table('navigation_items')->where('company_id', $companyId)->max('sort_order');
            foreach ($defaults as $offset => [$key, $label, $icon, $permission]) {
                DB::table('navigation_items')->updateOrInsert(
                    ['company_id' => $companyId, 'section_key' => $key],
                    ['id' => (string) Str::uuid(), 'label' => $label, 'icon' => $icon, 'permission' => $permission, 'sort_order' => $start + $offset + 1, 'is_visible' => true, 'created_at' => now(), 'updated_at' => now()]
                );
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_deliveries');
        Schema::dropIfExists('sales_follow_ups');
        Schema::dropIfExists('approval_requests');
        Schema::dropIfExists('sales_invoices');
        Schema::dropIfExists('sales_orders');
        Schema::dropIfExists('sales_quote_items');
        Schema::dropIfExists('sales_quotes');
        Schema::dropIfExists('sales_opportunities');
        Schema::dropIfExists('integration_connections');
        Schema::table('campaigns', fn (Blueprint $table) => $table->dropColumn(['budget_halalas', 'spend_halalas']));
        Schema::table('products', function (Blueprint $table) {
            $table->dropUnique('products_company_id_code_unique');
            $table->dropColumn(['sku', 'cost_halalas', 'tax_rate', 'is_tax_inclusive', 'metadata']);
            $table->unique('code');
        });
    }
};
