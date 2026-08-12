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
        Schema::create('branches', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained()->cascadeOnDelete();
            $table->string('name', 180);
            $table->string('code', 60);
            $table->string('city', 120)->nullable();
            $table->text('address')->nullable();
            $table->string('status', 20)->default('active')->index();
            $table->timestamps();
            $table->unique(['company_id', 'code']);
        });

        Schema::create('departments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->string('name', 180);
            $table->string('code', 80);
            $table->text('description')->nullable();
            $table->string('status', 20)->default('active')->index();
            $table->timestamps();
            $table->unique(['company_id', 'code']);
        });

        Schema::create('navigation_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained()->cascadeOnDelete();
            $table->string('section_key', 80);
            $table->string('label', 120);
            $table->string('icon', 20)->nullable();
            $table->string('permission', 120)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_visible')->default(true);
            $table->timestamps();
            $table->unique(['company_id', 'section_key']);
        });

        Schema::create('managed_files', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignUuid('department_id')->nullable()->constrained('departments')->nullOnDelete();
            $table->foreignUuid('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title', 200);
            $table->string('original_name', 255);
            $table->string('disk', 40)->default('local');
            $table->string('path', 500);
            $table->string('mime_type', 160)->nullable();
            $table->string('extension', 30)->nullable();
            $table->unsignedBigInteger('size_bytes');
            $table->string('sha256', 64);
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->index(['company_id', 'created_at']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignUuid('branch_id')->nullable()->after('company_id')->constrained('branches')->nullOnDelete()->index();
            $table->foreignUuid('department_id')->nullable()->after('branch_id')->constrained('departments')->nullOnDelete()->index();
        });

        $defaults = [
            ['dashboard', 'مركز العمليات', '⌂', 'dashboard:read'], ['whatsapp', 'واتساب', '◉', 'messages:read'],
            ['support', 'خدمة العملاء', '☏', 'tickets:read'], ['sales', 'المبيعات', '↗', 'leads:read'],
            ['marketing', 'التسويق والجمهور', '◎', 'marketing:read'], ['business', 'تطوير الأعمال', '◫', 'leads:read'],
            ['crm', 'CRM والعملاء', '◎', 'customers:read'], ['experience', 'تجربة العميل', '♡', 'csat:read'],
            ['bookings', 'الحجوزات', '□', 'bookings:read'], ['products', 'المنتجات', '◇', 'products:write'],
            ['companies', 'الشركات', '▦', 'employees:manage'], ['organization', 'الأقسام والفروع', '▤', 'employees:manage'],
            ['team', 'الفريق والصلاحيات', '♙', 'employees:manage'], ['files', 'مركز الملفات', '▣', 'files:read'],
            ['knowledge', 'المعرفة والفتاوى', '≡', 'knowledge:read'], ['assistant', 'إعدادات المساعد', '✦', 'assistant:manage'],
            ['whatsappNumbers', 'أرقام واتساب', '◉', 'integrations:manage'], ['reports', 'جميع التقارير', '▥', 'reports:read'],
            ['integrations', 'التكاملات', '⚙', 'integrations:manage'],
        ];
        foreach (DB::table('companies')->pluck('id') as $companyId) {
            foreach ($defaults as $order => [$key, $label, $icon, $permission]) {
                DB::table('navigation_items')->insert([
                    'id' => (string) Str::uuid(), 'company_id' => $companyId, 'section_key' => $key,
                    'label' => $label, 'icon' => $icon, 'permission' => $permission, 'sort_order' => $order + 1,
                    'is_visible' => true, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('department_id');
            $table->dropConstrainedForeignId('branch_id');
        });
        Schema::dropIfExists('managed_files');
        Schema::dropIfExists('navigation_items');
        Schema::dropIfExists('departments');
        Schema::dropIfExists('branches');
    }
};
