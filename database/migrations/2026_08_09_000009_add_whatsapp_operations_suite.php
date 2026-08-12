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
        Schema::table('users', function (Blueprint $table) {
            $table->string('availability_status', 20)->default('offline')->index();
            $table->unsignedSmallInteger('max_active_conversations')->default(15);
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('last_assigned_at')->nullable()->index();
            $table->boolean('two_factor_enabled')->default(false);
            $table->text('two_factor_secret')->nullable();
            $table->timestamp('two_factor_confirmed_at')->nullable();
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->string('country', 80)->nullable()->index();
            $table->string('language', 12)->default('ar')->index();
            $table->string('lifecycle_stage', 30)->default('new')->index();
            $table->json('tags')->nullable();
            $table->text('internal_notes')->nullable();
            $table->timestamp('last_contact_at')->nullable();
        });

        Schema::table('conversations', function (Blueprint $table) {
            $table->string('category', 40)->default('service')->index();
            $table->unsignedInteger('unread_count')->default(0);
            $table->boolean('is_pinned')->default(false)->index();
            $table->timestamp('archived_at')->nullable()->index();
            $table->foreignUuid('locked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('locked_at')->nullable();
            $table->string('handoff_reason', 255)->nullable();
        });

        Schema::table('assistant_settings', function (Blueprint $table) {
            $table->foreignUuid('company_id')->nullable()->constrained()->cascadeOnDelete()->index();
            $table->string('assistant_name', 100)->default('المساعد الذكي');
        });
        Schema::table('knowledge_articles', function (Blueprint $table) {
            $table->foreignUuid('company_id')->nullable()->constrained()->cascadeOnDelete()->index();
        });
        Schema::table('products', function (Blueprint $table) {
            $table->foreignUuid('company_id')->nullable()->constrained()->nullOnDelete()->index();
        });

        Schema::table('tickets', function (Blueprint $table) {
            $table->foreignUuid('company_id')->nullable()->constrained()->cascadeOnDelete()->index();
            $table->string('service_type', 100)->nullable();
            $table->json('status_history')->nullable();
        });

        $firstCompany = DB::table('companies')->value('id');
        if ($firstCompany) {
            DB::table('assistant_settings')->whereNull('company_id')->update(['company_id' => $firstCompany]);
            DB::table('tickets')->whereNull('company_id')->update(['company_id' => $firstCompany]);
            DB::table('knowledge_articles')->whereNull('company_id')->update(['company_id' => $firstCompany]);
            DB::table('products')->whereNull('company_id')->update(['company_id' => $firstCompany]);
            $source = DB::table('assistant_settings')->where('company_id', $firstCompany)->latest('created_at')->first();
            if ($source) {
                foreach (DB::table('companies')->where('id', '!=', $firstCompany)->pluck('id') as $companyId) {
                    $copy = (array) $source;
                    $copy['id'] = (string) Str::uuid();
                    $copy['company_id'] = $companyId;
                    $copy['created_at'] = now();
                    $copy['updated_at'] = now();
                    DB::table('assistant_settings')->insert($copy);
                }
            }
        }

        Schema::create('whatsapp_templates', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('whatsapp_account_id')->nullable()->constrained()->nullOnDelete();
            $table->string('meta_name', 512);
            $table->string('display_name', 160);
            $table->string('language', 12)->default('ar');
            $table->string('category', 30)->default('utility');
            $table->string('status', 30)->default('draft')->index();
            $table->text('body');
            $table->json('variables')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'meta_name', 'language']);
        });

        Schema::create('automation_flows', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained()->cascadeOnDelete();
            $table->string('name', 180);
            $table->string('trigger_type', 60)->default('message_received');
            $table->json('trigger_config')->nullable();
            $table->json('steps');
            $table->string('status', 20)->default('draft')->index();
            $table->unsignedInteger('runs_count')->default(0);
            $table->unsignedInteger('failures_count')->default(0);
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('campaigns', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('whatsapp_account_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('whatsapp_template_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 180);
            $table->string('status', 30)->default('draft')->index();
            $table->json('audience_filters')->nullable();
            $table->timestamp('scheduled_at')->nullable()->index();
            $table->unsignedSmallInteger('messages_per_minute')->default(20);
            $table->unsignedInteger('total_recipients')->default(0);
            $table->unsignedInteger('sent_count')->default(0);
            $table->unsignedInteger('delivered_count')->default(0);
            $table->unsignedInteger('read_count')->default(0);
            $table->unsignedInteger('reply_count')->default(0);
            $table->unsignedInteger('failed_count')->default(0);
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('campaign_recipients', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('campaign_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('customer_id')->constrained()->cascadeOnDelete();
            $table->string('status', 30)->default('queued')->index();
            $table->string('provider_message_id')->nullable()->index();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->text('failure_reason')->nullable();
            $table->timestamps();
            $table->unique(['campaign_id', 'customer_id']);
        });

        Schema::create('operational_alerts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('type', 60)->index();
            $table->string('severity', 20)->default('warning')->index();
            $table->string('title', 200);
            $table->text('message');
            $table->string('subject_type', 80)->nullable();
            $table->uuid('subject_id')->nullable();
            $table->timestamp('read_at')->nullable()->index();
            $table->timestamp('resolved_at')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('backup_runs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('scope', 40)->default('database');
            $table->string('status', 30)->default('pending')->index();
            $table->string('disk', 40)->default('local');
            $table->string('path', 500)->nullable();
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->string('sha256', 64)->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->text('failure_reason')->nullable();
            $table->timestamps();
        });

        $defaults = [
            ['automation', 'مسارات الرد الآلي', '⌘', 'automation:manage'],
            ['templates', 'قوالب واتساب', '▧', 'templates:manage'],
            ['campaigns', 'الحملات', '◈', 'campaigns:manage'],
            ['alerts', 'التنبيهات والرقابة', '⚠', 'alerts:read'],
            ['security', 'الحماية والنسخ الاحتياطي', '⬡', 'security:manage'],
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
        Schema::dropIfExists('backup_runs');
        Schema::dropIfExists('operational_alerts');
        Schema::dropIfExists('campaign_recipients');
        Schema::dropIfExists('campaigns');
        Schema::dropIfExists('automation_flows');
        Schema::dropIfExists('whatsapp_templates');
        Schema::table('tickets', fn (Blueprint $t) => $t->dropColumn(['company_id', 'service_type', 'status_history']));
        Schema::table('assistant_settings', fn (Blueprint $t) => $t->dropColumn(['company_id', 'assistant_name']));
        Schema::table('knowledge_articles', fn (Blueprint $t) => $t->dropColumn('company_id'));
        Schema::table('products', fn (Blueprint $t) => $t->dropColumn('company_id'));
        Schema::table('conversations', fn (Blueprint $t) => $t->dropColumn(['category', 'unread_count', 'is_pinned', 'archived_at', 'locked_by', 'locked_at', 'handoff_reason']));
        Schema::table('customers', fn (Blueprint $t) => $t->dropColumn(['country', 'language', 'lifecycle_stage', 'tags', 'internal_notes', 'last_contact_at']));
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['availability_status', 'max_active_conversations', 'last_seen_at', 'last_assigned_at', 'two_factor_enabled', 'two_factor_secret', 'two_factor_confirmed_at']));
    }
};
