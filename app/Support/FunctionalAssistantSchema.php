<?php

namespace App\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

final class FunctionalAssistantSchema
{
    public static function repair(): void
    {
        self::ensureAssistantTable();
        foreach (['whatsapp_groups', 'ai_message_events', 'ai_conversation_threads', 'ai_knowledge_files', 'ai_knowledge_stores'] as $tableName) {
            self::addNullableUuid($tableName, 'ai_assistant_id');
        }

        if (Schema::hasTable('ai_message_events') && ! Schema::hasColumn('ai_message_events', 'routing_reason')) {
            Schema::table('ai_message_events', fn (Blueprint $table) => $table->string('routing_reason', 500)->nullable());
        }
        if (Schema::hasTable('ai_conversation_threads') && ! Schema::hasColumn('ai_conversation_threads', 'context_type')) {
            Schema::table('ai_conversation_threads', fn (Blueprint $table) => $table->string('context_type', 40)->nullable());
        }
        if (Schema::hasTable('ai_conversation_threads') && ! Schema::hasColumn('ai_conversation_threads', 'context_id')) {
            Schema::table('ai_conversation_threads', fn (Blueprint $table) => $table->uuid('context_id')->nullable());
        }

        self::seedAssistantsAndMapLegacyRows();
        self::repairKnowledgeStoreIndexes();
        self::addMysqlForeignKeys();
    }

    private static function ensureAssistantTable(): void
    {
        if (Schema::hasTable('ai_function_assistants')) {
            return;
        }

        Schema::create('ai_function_assistants', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('company_id')->nullable()->index('ai_func_company_idx');
            $table->string('scope_type', 20)->default('company')->index();
            $table->json('allowed_company_ids')->nullable();
            $table->string('code', 80);
            $table->string('name', 180);
            $table->string('category', 40)->default('customer_service')->index();
            $table->text('description')->nullable();
            $table->longText('instructions')->nullable();
            $table->json('routing_keywords')->nullable();
            $table->json('supported_intents')->nullable();
            $table->string('model', 100)->nullable();
            $table->string('tone', 40)->default('friendly_professional');
            $table->decimal('confidence_threshold', 5, 4)->default(0.6500);
            $table->unsignedSmallInteger('priority')->default(100);
            $table->boolean('auto_reply_enabled')->default(true);
            $table->boolean('allow_media_analysis')->default(false);
            $table->boolean('allow_create_tasks')->default(false);
            $table->boolean('allow_create_tickets')->default(false);
            $table->boolean('allow_progress_updates')->default(false);
            $table->boolean('human_approval_required')->default(true);
            $table->string('status', 20)->default('active')->index();
            $table->timestamps();
            $table->unique(['company_id', 'code'], 'ai_func_company_code_unique');
            $table->index(['company_id', 'status', 'priority'], 'ai_func_company_status_priority_idx');
        });
    }

    private static function addNullableUuid(string $tableName, string $column): void
    {
        if (! Schema::hasTable($tableName) || Schema::hasColumn($tableName, $column)) {
            return;
        }
        Schema::table($tableName, fn (Blueprint $table) => $table->uuid($column)->nullable());
    }

    private static function seedAssistantsAndMapLegacyRows(): void
    {
        if (! Schema::hasTable('companies')) {
            return;
        }

        foreach (DB::table('companies')->get(['id', 'code']) as $company) {
            foreach (self::defaults((string) $company->code) as $assistant) {
                $exists = DB::table('ai_function_assistants')->where('company_id', $company->id)->where('code', $assistant['code'])->exists();
                if (! $exists) {
                    DB::table('ai_function_assistants')->insert($assistant + [
                        'id' => (string) Str::uuid(), 'company_id' => $company->id, 'scope_type' => 'company',
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
            }

            $general = DB::table('ai_function_assistants')->where('company_id', $company->id)
                ->where('status', 'active')->orderBy('priority')->value('id');
            foreach (['ai_knowledge_files', 'ai_knowledge_stores'] as $tableName) {
                if ($general && Schema::hasTable($tableName) && Schema::hasColumn($tableName, 'ai_assistant_id')) {
                    DB::table($tableName)->where('company_id', $company->id)->whereNull('ai_assistant_id')
                        ->update(['ai_assistant_id' => $general]);
                }
            }
        }

        $executive = DB::table('ai_function_assistants')->whereNull('company_id')->where('code', 'executive_management')->first();
        $executiveData = [
            'scope_type' => 'executive', 'allowed_company_ids' => json_encode(DB::table('companies')->pluck('id')->all()),
            'name' => 'مساعد الإدارة العليا', 'category' => 'internal',
            'description' => 'مؤشرات الشركات والمشاريع والمبيعات والأعطال والتحصيلات والموافقات وأداء الأقسام والتقارير الموحدة.',
            'instructions' => 'أنت مساعد خاص للمدير العام. لخّص فقط البيانات التي تسمح بها صلاحيات المستخدم، وافصل مؤشرات كل شركة، ولا تعرض بيانات شخصية أو سرية بلا حاجة، ولا تنفذ اعتمادًا أو دفعًا أو قيدًا أو مراسلة دون موافقة صريحة.',
            'routing_keywords' => json_encode(['ملخص الشركات', 'تقرير الإدارة', 'مؤشرات الشركات', 'التقرير اليومي', 'التقرير الأسبوعي'], JSON_UNESCAPED_UNICODE),
            'supported_intents' => json_encode(['executive_summary', 'pending_approvals', 'critical_alerts', 'cash_collection', 'performance']),
            'tone' => 'formal', 'confidence_threshold' => 0.7500, 'priority' => 1, 'auto_reply_enabled' => false,
            'allow_media_analysis' => false, 'allow_create_tasks' => false, 'allow_create_tickets' => false,
            'allow_progress_updates' => false, 'human_approval_required' => true, 'status' => 'active', 'updated_at' => now(),
        ];
        if ($executive) {
            DB::table('ai_function_assistants')->where('id', $executive->id)->update([
                'allowed_company_ids' => $executiveData['allowed_company_ids'], 'updated_at' => now(),
            ]);
        } else {
            DB::table('ai_function_assistants')->insert($executiveData + [
                'id' => (string) Str::uuid(), 'company_id' => null, 'code' => 'executive_management', 'created_at' => now(),
            ]);
        }

        if (Schema::hasTable('whatsapp_groups') && Schema::hasColumn('whatsapp_groups', 'assistant_type')) {
            foreach (['project_followup', 'maintenance'] as $code) {
                DB::table('whatsapp_groups')->where('assistant_type', $code)->whereNull('ai_assistant_id')->orderBy('id')
                    ->eachById(function ($group) use ($code) {
                        $assistantId = DB::table('ai_function_assistants')->where('company_id', $group->company_id)->where('code', $code)->value('id');
                        if ($assistantId) {
                            DB::table('whatsapp_groups')->where('id', $group->id)->update(['ai_assistant_id' => $assistantId]);
                        }
                    }, 100, 'id');
            }
        }
    }

    private static function repairKnowledgeStoreIndexes(): void
    {
        if (! Schema::hasTable('ai_knowledge_stores') || ! Schema::hasColumn('ai_knowledge_stores', 'ai_assistant_id')) {
            return;
        }
        $oldIndex = 'ai_knowledge_stores_company_id_provider_unique';
        $newIndex = 'ai_store_company_assistant_provider_unique';

        if (DB::getDriverName() === 'mysql') {
            if (! self::mysqlIndexExists('ai_knowledge_stores', 'ai_store_company_idx_v165')) {
                DB::statement('ALTER TABLE `ai_knowledge_stores` ADD INDEX `ai_store_company_idx_v165` (`company_id`)');
            }
            if (self::mysqlIndexExists('ai_knowledge_stores', $oldIndex)) {
                DB::statement('ALTER TABLE `ai_knowledge_stores` DROP INDEX `'.$oldIndex.'`');
            }
            if (! self::mysqlIndexExists('ai_knowledge_stores', $newIndex)) {
                DB::statement('ALTER TABLE `ai_knowledge_stores` ADD UNIQUE INDEX `'.$newIndex.'` (`company_id`, `ai_assistant_id`, `provider`)');
            }

            return;
        }

        if (Schema::hasIndex('ai_knowledge_stores', $oldIndex)) {
            Schema::table('ai_knowledge_stores', fn (Blueprint $table) => $table->dropUnique($oldIndex));
        }
        if (! Schema::hasIndex('ai_knowledge_stores', $newIndex)) {
            Schema::table('ai_knowledge_stores', fn (Blueprint $table) => $table->unique(
                ['company_id', 'ai_assistant_id', 'provider'], $newIndex
            ));
        }
    }

    private static function addMysqlForeignKeys(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }
        $definitions = [
            ['whatsapp_groups', 'fk_wag_ai_assistant_v165', 'SET NULL'],
            ['ai_message_events', 'fk_ame_ai_assistant_v165', 'SET NULL'],
            ['ai_conversation_threads', 'fk_act_ai_assistant_v165', 'SET NULL'],
            ['ai_knowledge_files', 'fk_akf_ai_assistant_v165', 'SET NULL'],
            ['ai_knowledge_stores', 'fk_aks_ai_assistant_v165', 'CASCADE'],
        ];
        foreach ($definitions as [$tableName, $constraint, $onDelete]) {
            if (! Schema::hasTable($tableName) || ! Schema::hasColumn($tableName, 'ai_assistant_id') || self::mysqlForeignKeyOnColumn($tableName, 'ai_assistant_id')) {
                continue;
            }
            DB::statement(sprintf(
                'ALTER TABLE `%s` ADD CONSTRAINT `%s` FOREIGN KEY (`ai_assistant_id`) REFERENCES `ai_function_assistants` (`id`) ON DELETE %s',
                $tableName, $constraint, $onDelete
            ));
        }
    }

    private static function mysqlIndexExists(string $tableName, string $indexName): bool
    {
        return DB::table('information_schema.statistics')->where('table_schema', DB::getDatabaseName())
            ->where('table_name', $tableName)->where('index_name', $indexName)->exists();
    }

    private static function mysqlForeignKeyOnColumn(string $tableName, string $column): bool
    {
        return DB::table('information_schema.key_column_usage')->where('constraint_schema', DB::getDatabaseName())
            ->where('table_name', $tableName)->where('column_name', $column)->whereNotNull('referenced_table_name')->exists();
    }

    private static function defaults(string $companyCode): array
    {
        $rows = match ($companyCode) {
            'sawaed' => [
                ['project_followup', 'AI متابعة المشاريع', 'operations', 'الإنجاز والاحتياجات والمعوقات والمهام والتأخير', ['مشروع', 'انجاز', 'إنجاز', 'احتياج', 'معوق', 'تأخير', 'موقع', 'project', 'progress'], true, false, true],
                ['maintenance', 'AI صيانة المعدات', 'operations', 'الأعطال والتشخيص المبدئي والكتالوجات وبلاغات الصيانة', ['معدة', 'معدات', 'عطل', 'صيانة', 'كمبروسر', 'حفار', 'شوتكريت', 'جراوت', 'maintenance', 'breakdown'], false, true, false],
                ['hr', 'AI الموارد البشرية', 'internal', 'الموظفون والحضور والإجازات والعقود والتايم شيت', ['موظف', 'حضور', 'انصراف', 'اجازة', 'إجازة', 'راتب', 'عقد موظف', 'تايم شيت'], false, false, false],
                ['finance', 'AI المالي والمحاسبي', 'internal', 'القيود والمصروفات والتحصيل والتدفقات والتنبيهات المالية', ['قيد', 'فاتورة', 'سداد', 'تحصيل', 'مصروف', 'ميزانية', 'ضريبة', 'مالي'], false, false, false],
                ['contracts', 'AI العقود والمناقصات', 'internal', 'العقود والمخاطر والمطالبات والمناقصات والخطابات', ['عقد', 'مناقصة', 'مطالبة', 'خطاب', 'تمديد', 'ضمان', 'fidic'], false, false, false],
                ['procurement_warehouse', 'AI المشتريات والمستودعات', 'internal', 'طلبات الشراء والموردون والمخزون وحركة المواد', ['شراء', 'مورد', 'مخزون', 'مستودع', 'توريد', 'طلب مواد', 'صنف'], false, false, false],
                ['hseq', 'AI السلامة والجودة', 'operations', 'السلامة والجودة والحوادث والمخالفات والفحوصات', ['سلامة', 'جودة', 'حادث', 'خطر', 'مخالفة', 'فحص', 'hse', 'qa/qc'], false, false, false],
            ],
            'almoatamer' => [
                ['customer_service', 'AI خدمة العملاء', 'customer_service', 'الأسئلة العامة وخدمة العميل', ['استفسار', 'مساعدة', 'خدمة العملاء', 'تحدث مع موظف'], false, false, false],
                ['sales_booking', 'AI المبيعات والحجوزات', 'customer_service', 'الأسعار والطلب والدفع والحجوزات', ['سعر', 'أسعار', 'احجز', 'طلب عمرة', 'دفع', 'رابط الدفع', 'booking'], false, false, false],
                ['operations', 'AI العمليات', 'operations', 'توزيع الطلبات ومتابعة المؤدين والتنفيذ', ['مؤدي', 'تنفيذ الطلب', 'توزيع الطلب', 'تأخر التنفيذ', 'العمليات'], false, false, true],
                ['sharia_guidance', 'AI الإرشاد الشرعي', 'customer_service', 'إجابات من الفتاوى والملفات الشرعية المعتمدة فقط', ['فتوى', 'حكم', 'يجوز', 'شرعي', 'نية', 'نسك'], false, false, false],
                ['certificates', 'AI الشهادات والمتابعة', 'customer_service', 'شهادات الإتمام وحالة التنفيذ', ['شهادة', 'تمت العمرة', 'حالة الطلب', 'الإتمام'], false, false, false],
                ['complaints_quality', 'AI الشكاوى والجودة', 'customer_service', 'الشكاوى والتقييم والتصعيد', ['شكوى', 'غير راضي', 'تأخير', 'استرجاع', 'تقييم'], false, false, false],
                ['marketing', 'AI التسويق', 'internal', 'الحملات والعملاء المحتملون وتحليل المبيعات', ['حملة', 'إعلان', 'عميل محتمل', 'تسويق', 'تحويلات'], false, false, false],
            ],
            'alqafila' => [
                ['tourism_booking', 'AI الحجوزات السياحية', 'customer_service', 'الفنادق والطيران والنقل والحجز', ['فندق', 'طيران', 'رحلة', 'حجز', 'نقل', 'تذكرة'], false, false, false],
                ['itinerary', 'AI تصميم البرامج', 'customer_service', 'الباقات والجداول والبرامج السياحية', ['برنامج سياحي', 'باقة', 'جدول الرحلة', 'وجهة'], false, false, false],
                ['customer_service', 'AI خدمة العملاء', 'customer_service', 'الاستفسارات والتعديلات والإلغاءات', ['استفسار', 'تعديل', 'إلغاء', 'خدمة العملاء'], false, false, false],
                ['visa_documents', 'AI التأشيرات والوثائق', 'customer_service', 'المستندات والتأشيرات وحالة الطلب', ['تأشيرة', 'جواز', 'وثيقة', 'مستندات'], false, false, false],
                ['sales', 'AI المبيعات', 'customer_service', 'عروض الأفراد والشركات والوكلاء', ['عرض', 'سعر', 'شركة', 'وكيل', 'خصم'], false, false, false],
                ['travel_operations', 'AI العمليات السياحية', 'operations', 'متابعة الرحلات والسائقين والفنادق', ['سائق', 'وصول', 'مغادرة', 'تسكين', 'العمليات'], false, false, true],
                ['complaints_emergency', 'AI الشكاوى والطوارئ', 'operations', 'الشكاوى ودعم المسافر والتصعيد العاجل', ['طوارئ', 'مشكلة', 'شكوى', 'ضائع', 'حادث', 'عاجل'], false, false, false],
            ],
            default => [['customer_service', 'AI خدمة العملاء', 'customer_service', 'المساعد العام للشركة', ['استفسار', 'مساعدة'], false, false, false]],
        };

        return array_map(function (array $row, int $index) {
            [$code, $name, $category, $description, $keywords, $progress, $tickets, $tasks] = $row;

            return [
                'code' => $code, 'name' => $name, 'category' => $category, 'description' => $description,
                'instructions' => 'التزم بهذه الوظيفة فقط: '.$description.'. لا تصل إلى بيانات مساعد آخر ولا تنفذ إجراءً حساسًا دون موافقة بشرية.',
                'routing_keywords' => json_encode($keywords, JSON_UNESCAPED_UNICODE), 'supported_intents' => json_encode([]),
                'tone' => 'friendly_professional', 'confidence_threshold' => 0.6500, 'priority' => ($index + 1) * 10,
                'auto_reply_enabled' => true, 'allow_media_analysis' => in_array($code, ['maintenance', 'hseq', 'complaints_emergency'], true),
                'allow_create_tasks' => $tasks, 'allow_create_tickets' => $tickets, 'allow_progress_updates' => $progress,
                'human_approval_required' => true, 'status' => 'active',
            ];
        }, $rows, array_keys($rows));
    }
}
