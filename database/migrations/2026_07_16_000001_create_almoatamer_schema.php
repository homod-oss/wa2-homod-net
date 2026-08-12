<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->string('role')->index();
            $table->string('department')->index();
            $table->json('permissions')->nullable();
            $table->string('status')->default('active')->index();
            $table->timestamp('last_login_at')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });
        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });
        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignUuid('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
        Schema::create('cache', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->mediumText('value');
            $table->integer('expiration');
        });
        Schema::create('cache_locks', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->string('owner');
            $table->integer('expiration');
        });
        Schema::create('jobs', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('queue')->index();
            $table->longText('payload');
            $table->unsignedTinyInteger('attempts');
            $table->unsignedInteger('reserved_at')->nullable();
            $table->unsignedInteger('available_at');
            $table->unsignedInteger('created_at');
        });
        Schema::create('job_batches', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('name');
            $table->integer('total_jobs');
            $table->integer('pending_jobs');
            $table->integer('failed_jobs');
            $table->longText('failed_job_ids');
            $table->mediumText('options')->nullable();
            $table->integer('cancelled_at')->nullable();
            $table->integer('created_at');
            $table->integer('finished_at')->nullable();
        });
        Schema::create('failed_jobs', function (Blueprint $table) {
            $table->id();
            $table->string('uuid')->unique();
            $table->text('connection');
            $table->text('queue');
            $table->longText('payload');
            $table->longText('exception');
            $table->timestamp('failed_at')->useCurrent();
        });

        Schema::create('products', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code', 50)->unique();
            $table->string('name', 120);
            $table->string('category')->default('service');
            $table->text('description')->nullable();
            $table->unsignedBigInteger('price_halalas');
            $table->string('currency', 3)->default('SAR');
            $table->unsignedInteger('daily_capacity')->default(0);
            $table->string('status')->default('draft')->index();
            $table->timestamps();
        });
        Schema::create('customers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name', 160);
            $table->string('phone', 30)->unique();
            $table->string('email')->nullable();
            $table->string('locale', 10)->default('ar-SA');
            $table->boolean('marketing_consent')->default(false);
            $table->timestamp('whatsapp_opt_out_at')->nullable();
            $table->timestamp('whatsapp_marketing_opt_out_at')->nullable();
            $table->timestamp('whatsapp_service_opt_out_at')->nullable();
            $table->string('source')->nullable();
            $table->string('utm_source')->nullable();
            $table->string('utm_medium')->nullable();
            $table->string('utm_campaign')->nullable();
            $table->timestamps();
        });
        Schema::create('whatsapp_accounts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('department')->default('customer_service')->index();
            $table->string('phone_number', 30);
            // Required by Meta, but WaSender channels do not have this value.
            $table->string('phone_number_id')->nullable()->unique();
            $table->string('business_account_id')->nullable();
            $table->string('app_id', 40)->nullable();
            $table->text('app_secret')->nullable();
            $table->string('access_token_secret_ref')->nullable();
            $table->string('app_secret_secret_ref')->nullable();
            $table->string('verify_token_secret_ref')->nullable();
            $table->string('status')->default('draft');
            $table->boolean('is_default')->default(false);
            $table->string('graph_version')->default('v24.0');
            $table->string('template_language', 10)->default('ar');
            $table->string('certificate_template')->nullable();
            $table->string('last_test_status')->nullable();
            $table->text('last_test_error')->nullable();
            $table->timestamp('last_test_at')->nullable();
            $table->timestamps();
        });
        Schema::create('assistant_settings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('display_name')->default('مساعد المعتمر');
            $table->string('tone')->default('friendly_professional');
            $table->unsignedSmallInteger('max_words')->default(90);
            $table->unsignedSmallInteger('max_sentences')->default(5);
            $table->json('allowed_topics');
            $table->json('blocked_topics');
            $table->boolean('handoff_enabled')->default(true);
            $table->unsignedSmallInteger('confidence_threshold')->default(75);
            $table->text('fallback_message');
            $table->text('system_instructions')->nullable();
            $table->string('status')->default('active');
            $table->foreignUuid('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
        Schema::create('conversations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('channel', 30);
            $table->string('public_conversation_token', 100)->nullable()->unique();
            $table->string('status')->default('open')->index();
            $table->string('mode')->default('bot');
            $table->string('priority')->default('normal');
            $table->foreignUuid('assigned_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('whatsapp_account_id')->nullable()->constrained()->nullOnDelete();
            $table->string('department')->nullable()->index();
            $table->timestamp('first_response_due_at')->nullable();
            $table->timestamp('first_response_at')->nullable();
            $table->timestamp('resolution_due_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamp('whatsapp_window_expires_at')->nullable();
            $table->timestamp('last_customer_message_at')->nullable();
            $table->timestamp('opt_out_at')->nullable();
            $table->timestamp('last_message_at')->nullable();
            $table->timestamps();
        });
        Schema::create('messages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('conversation_id')->constrained()->cascadeOnDelete();
            $table->string('direction', 20);
            $table->string('sender_type', 30);
            $table->text('body');
            $table->string('provider_message_id')->nullable()->unique();
            $table->string('delivery_status')->default('accepted');
            $table->string('error_code')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index('conversation_id');
        });
        Schema::create('bookings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('public_reference', 40)->unique();
            $table->foreignUuid('customer_id')->constrained();
            $table->foreignUuid('product_id')->constrained();
            $table->string('beneficiary_name', 160);
            $table->date('scheduled_date')->index();
            $table->unsignedInteger('slot_number')->nullable();
            $table->string('status')->default('awaiting_payment')->index();
            $table->unsignedBigInteger('amount_halalas');
            $table->string('currency', 3)->default('SAR');
            $table->text('notes')->nullable();
            $table->string('certificate_url')->nullable();
            $table->string('certificate_token', 100)->nullable()->unique();
            $table->string('public_access_token', 100)->unique();
            $table->string('notification_status')->default('pending');
            $table->text('last_notification_error')->nullable();
            $table->string('certificate_notification_status')->default('pending');
            $table->unsignedSmallInteger('certificate_notification_attempts')->default(0);
            $table->text('certificate_notification_error')->nullable();
            $table->timestamp('certificate_notified_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->unique(['product_id', 'scheduled_date', 'slot_number']);
        });
        Schema::create('payments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('booking_id')->constrained()->cascadeOnDelete();
            $table->string('provider');
            $table->string('provider_payment_id')->nullable()->unique();
            $table->string('idempotency_key', 160)->nullable()->unique();
            $table->string('status')->default('pending');
            $table->unsignedBigInteger('amount_halalas');
            $table->string('currency', 3)->default('SAR');
            $table->text('checkout_url')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });
        Schema::create('leads', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title', 200);
            $table->string('stage')->default('new')->index();
            $table->string('source')->nullable();
            $table->string('utm_source')->nullable();
            $table->string('utm_medium')->nullable();
            $table->string('utm_campaign')->nullable();
            $table->foreignUuid('owner_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('expected_value_halalas')->default(0);
            $table->string('next_action', 500)->nullable();
            $table->timestamp('next_action_at')->nullable();
            $table->string('lost_reason', 500)->nullable();
            $table->timestamps();
        });
        Schema::create('lead_stage_history', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('lead_id')->constrained()->cascadeOnDelete();
            $table->string('from_stage')->nullable();
            $table->string('to_stage');
            $table->foreignUuid('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('note')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
        Schema::create('partners', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('type')->default('referral');
            $table->string('contact_name')->nullable();
            $table->string('contact_phone')->nullable();
            $table->string('contact_email')->nullable();
            $table->string('commission_type')->default('fixed');
            $table->unsignedInteger('commission_value')->default(0);
            $table->string('status')->default('active')->index();
            $table->timestamp('contract_starts_at')->nullable();
            $table->timestamp('contract_ends_at')->nullable();
            $table->json('sla')->nullable();
            $table->timestamps();
        });
        Schema::create('referrals', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('partner_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('lead_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('booking_id')->nullable()->constrained()->nullOnDelete();
            $table->string('referral_code');
            $table->string('status')->default('received');
            $table->unsignedBigInteger('commission_halalas')->default(0);
            $table->timestamp('attributed_at')->useCurrent();
            $table->timestamp('converted_at')->nullable();
            $table->timestamps();
        });
        Schema::create('knowledge_articles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('title');
            $table->string('slug')->unique();
            $table->string('category')->default('general');
            $table->longText('content');
            $table->string('status')->default('draft')->index();
            $table->text('source')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->foreignUuid('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
        Schema::create('tickets', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('reference', 50)->unique();
            $table->foreignUuid('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('conversation_id')->nullable()->constrained()->nullOnDelete();
            $table->string('category');
            $table->string('subject', 200);
            $table->text('description')->nullable();
            $table->string('status')->default('open')->index();
            $table->string('priority')->default('normal');
            $table->foreignUuid('assigned_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('due_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
        });
        Schema::create('csat_responses', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('conversation_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('booking_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->unsignedTinyInteger('score');
            $table->text('comment')->nullable();
            $table->string('channel')->default('web');
            $table->timestamp('created_at')->useCurrent();
        });
        Schema::create('business_events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('event_name')->index();
            $table->foreignUuid('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('entity_type')->nullable();
            $table->uuid('entity_id')->nullable();
            $table->string('source')->nullable();
            $table->json('properties')->nullable();
            $table->timestamp('occurred_at')->useCurrent()->index();
            $table->timestamp('created_at')->useCurrent();
        });
        Schema::create('outbox_messages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('dedupe_key')->unique();
            $table->foreignUuid('conversation_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('booking_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('whatsapp_account_id')->nullable()->constrained()->nullOnDelete();
            $table->string('recipient', 30);
            $table->string('kind');
            $table->string('purpose')->default('service');
            $table->string('campaign_name')->nullable();
            $table->text('body')->nullable();
            $table->string('template_name')->nullable();
            $table->json('template_parameters')->nullable();
            $table->string('status')->default('pending')->index();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('available_at')->useCurrent();
            $table->timestamp('leased_until')->nullable();
            $table->string('provider_message_id')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();
        });
        Schema::create('integration_events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('provider');
            $table->string('external_event_id');
            $table->string('event_type');
            $table->string('payload_hash', 64);
            $table->json('payload')->nullable();
            $table->string('status')->default('received')->index();
            $table->text('error_message')->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('next_attempt_at')->nullable();
            $table->timestamps();
            $table->timestamp('processed_at')->nullable();
            $table->unique(['provider', 'external_event_id']);
        });
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('actor_type');
            $table->uuid('actor_id')->nullable();
            $table->string('actor_email')->nullable();
            $table->string('action');
            $table->string('entity_type');
            $table->uuid('entity_id')->nullable();
            $table->string('request_id')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['entity_type', 'entity_id']);
            $table->index(['actor_email', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::disableForeignKeyConstraints();
        foreach (['audit_logs', 'integration_events', 'outbox_messages', 'business_events', 'csat_responses', 'tickets', 'knowledge_articles', 'referrals', 'partners', 'lead_stage_history', 'leads', 'payments', 'bookings', 'messages', 'conversations', 'assistant_settings', 'whatsapp_accounts', 'customers', 'products', 'failed_jobs', 'job_batches', 'jobs', 'cache_locks', 'cache', 'sessions', 'password_reset_tokens', 'users'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::enableForeignKeyConstraints();
    }
};
