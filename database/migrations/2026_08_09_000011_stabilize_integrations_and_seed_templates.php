<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        $templates = [
            ['welcome_ar', 'رسالة الترحيب', 'utility', 'مرحبًا {{1}}، أهلًا بك في {{2}}. كيف يمكننا خدمتك اليوم؟', ['اسم العميل', 'اسم الشركة']],
            ['order_received_ar', 'استلام الطلب', 'utility', 'تم استلام طلبك رقم {{1}} بنجاح، وسيتم مراجعته من فريقنا.', ['رقم الطلب']],
            ['quote_ready_ar', 'عرض السعر جاهز', 'utility', 'مرحبًا {{1}}، أصبح عرض السعر رقم {{2}} جاهزًا بقيمة {{3}} ريال. للمراجعة: {{4}}', ['الاسم', 'رقم العرض', 'القيمة', 'الرابط']],
            ['payment_link_ar', 'رابط الدفع', 'utility', 'لإكمال طلبك رقم {{1}}، يمكنك الدفع الآمن بقيمة {{2}} ريال عبر الرابط: {{3}}', ['رقم الطلب', 'القيمة', 'رابط الدفع']],
            ['payment_success_ar', 'تأكيد الدفع', 'utility', 'تم استلام دفعتك بنجاح للطلب رقم {{1}}. رقم الفاتورة: {{2}}. شكرًا لثقتك بنا.', ['رقم الطلب', 'رقم الفاتورة']],
            ['payment_reminder_ar', 'تذكير بالدفع', 'utility', 'تذكير لطيف: ما زال رابط دفع الطلب رقم {{1}} متاحًا حتى {{2}}: {{3}}', ['رقم الطلب', 'تاريخ الانتهاء', 'الرابط']],
            ['booking_confirmed_ar', 'تأكيد الموعد', 'utility', 'تم تأكيد طلب {{1}} باسم {{2}} بتاريخ {{3}}. سنرسل لك تحديثات التنفيذ تلقائيًا.', ['الخدمة', 'الاسم', 'التاريخ']],
            ['service_started_ar', 'بدء التنفيذ', 'utility', 'بدأ تنفيذ طلبك رقم {{1}} الآن. يمكنك متابعة الحالة من خلال: {{2}}', ['رقم الطلب', 'رابط المتابعة']],
            ['umrah_certificate_ar', 'شهادة إتمام عمرة البدل', 'utility', 'بحمد الله تم إتمام عمرة البدل عن {{1}}. شهادة الإتمام: {{2}}', ['اسم المتوكل عنه', 'رابط الشهادة']],
            ['customer_review_ar', 'طلب التقييم', 'utility', 'سعدنا بخدمتك في الطلب رقم {{1}}. نقدر تقييم تجربتك عبر الرابط: {{2}}', ['رقم الطلب', 'رابط التقييم']],
            ['agent_handoff_ar', 'التحويل إلى موظف', 'utility', 'تم تحويل محادثتك إلى أحد المختصين. رقم المتابعة {{1}}، وسيتم الرد عليك في أقرب وقت.', ['رقم المتابعة']],
            ['incomplete_order_ar', 'استكمال الطلب', 'marketing', 'مرحبًا {{1}}، لاحظنا أن طلبك لم يكتمل. يسعدنا مساعدتك لإتمامه من هنا: {{2}}', ['اسم العميل', 'رابط الاستكمال']],
            ['special_offer_ar', 'عرض تسويقي', 'marketing', 'عرض خاص من {{1}}: {{2}}. صالح حتى {{3}}. للتفاصيل والطلب: {{4}}', ['اسم الشركة', 'العرض', 'تاريخ الانتهاء', 'الرابط']],
        ];

        foreach (DB::table('companies')->pluck('id') as $companyId) {
            foreach ($templates as [$metaName, $displayName, $category, $body, $variables]) {
                $identity = ['company_id' => $companyId, 'meta_name' => $metaName, 'language' => 'ar'];
                $values = ['display_name' => $displayName, 'category' => $category, 'body' => $body, 'variables' => json_encode($variables, JSON_UNESCAPED_UNICODE), 'updated_at' => now()];
                if (DB::table('whatsapp_templates')->where($identity)->exists()) {
                    DB::table('whatsapp_templates')->where($identity)->update($values);
                } else {
                    DB::table('whatsapp_templates')->insert(array_merge($identity, $values, ['id' => (string) Str::uuid(), 'status' => 'draft', 'created_at' => now()]));
                }
            }
        }
    }

    public function down(): void
    {
        DB::table('whatsapp_templates')->whereIn('meta_name', [
            'welcome_ar', 'order_received_ar', 'quote_ready_ar', 'payment_link_ar', 'payment_success_ar',
            'payment_reminder_ar', 'booking_confirmed_ar', 'service_started_ar', 'umrah_certificate_ar',
            'customer_review_ar', 'agent_handoff_ar', 'incomplete_order_ar', 'special_offer_ar',
        ])->delete();
    }
};
