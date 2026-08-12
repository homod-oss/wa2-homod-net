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
        Schema::create('companies', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name', 180);
            $table->string('code', 60)->unique();
            $table->string('commercial_registration', 40)->nullable();
            $table->string('tax_number', 40)->nullable();
            $table->string('status', 20)->default('active')->index();
            $table->json('settings')->nullable();
            $table->timestamps();
        });

        $companyId = (string) Str::uuid();
        DB::table('companies')->insert([
            'id' => $companyId, 'name' => 'شركة سواعد', 'code' => 'sawaed',
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);

        Schema::table('users', function (Blueprint $table) {
            $table->foreignUuid('company_id')->nullable()->after('id')->constrained('companies')->nullOnDelete()->index();
            $table->boolean('is_super_admin')->default(false)->after('status')->index();
        });
        Schema::table('whatsapp_accounts', function (Blueprint $table) {
            $table->foreignUuid('company_id')->nullable()->after('id')->constrained('companies')->cascadeOnDelete()->index();
            $table->unique(['company_id', 'phone_number'], 'wa_company_phone_unique');
        });
        Schema::table('customers', function (Blueprint $table) {
            $table->foreignUuid('company_id')->nullable()->after('id')->constrained('companies')->nullOnDelete()->index();
            $table->dropUnique('customers_phone_unique');
            $table->unique(['company_id', 'phone'], 'customers_company_phone_unique');
        });
        Schema::table('conversations', function (Blueprint $table) {
            $table->foreignUuid('company_id')->nullable()->after('id')->constrained('companies')->nullOnDelete()->index();
        });

        DB::table('users')->update(['company_id' => $companyId]);
        DB::table('users')->where('role', 'admin')->update(['is_super_admin' => true]);
        DB::table('whatsapp_accounts')->update(['company_id' => $companyId]);
        DB::table('customers')->update(['company_id' => $companyId]);
        DB::table('conversations')->update(['company_id' => $companyId]);

        foreach ([
            ['name' => 'شركة المعتمر لعمرة البدل', 'code' => 'almoatamer'],
            ['name' => 'شركة القافلة السياحية', 'code' => 'alqafila'],
        ] as $company) {
            DB::table('companies')->insert($company + ['id' => (string) Str::uuid(), 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        Schema::table('conversations', fn (Blueprint $table) => $table->dropConstrainedForeignId('company_id'));
        Schema::table('customers', function (Blueprint $table) {
            $table->dropUnique('customers_company_phone_unique');
            $table->unique('phone');
            $table->dropConstrainedForeignId('company_id');
        });
        Schema::table('whatsapp_accounts', function (Blueprint $table) {
            $table->dropUnique('wa_company_phone_unique');
            $table->dropConstrainedForeignId('company_id');
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('company_id');
            $table->dropColumn('is_super_admin');
        });
        Schema::dropIfExists('companies');
    }
};
