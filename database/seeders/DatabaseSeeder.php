<?php

namespace Database\Seeders;

use App\Models\AssistantSetting;
use App\Models\Company;
use App\Models\KnowledgeArticle;
use App\Models\Product;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $password = env('ADMIN_PASSWORD');
        if (blank($password)) {
            throw new \RuntimeException('ADMIN_PASSWORD مطلوب قبل تشغيل Seeder.');
        }
        $company = Company::query()->where('code', 'sawaed')->firstOrFail();
        $admin = User::query()->firstOrCreate(['email' => env('ADMIN_EMAIL', 'admin@example.com')], [
            'company_id' => $company->id, 'name' => env('ADMIN_NAME', 'مدير النظام'), 'password' => Hash::make($password), 'role' => 'admin', 'department' => 'management', 'status' => 'active', 'is_super_admin' => true,
        ]);
        Product::query()->firstOrCreate(['company_id' => $company->id, 'code' => 'umrah-badal'], [
            'name' => 'عمرة البدل', 'category' => 'service', 'description' => 'تنفيذ عمرة البدل مع المتابعة وشهادة الإتمام', 'price_halalas' => 30000, 'currency' => 'SAR', 'daily_capacity' => 35, 'status' => 'active',
        ]);
        AssistantSetting::query()->firstOrCreate(['company_id' => $company->id, 'display_name' => 'مساعد المعتمر'], [
            'tone' => 'friendly_professional', 'max_words' => 90, 'max_sentences' => 5, 'allowed_topics' => ['الحجز', 'الدفع', 'حالة الطلب', 'الشهادة', 'الخدمات', 'الأسئلة الشائعة المعتمدة'], 'blocked_topics' => ['الفتاوى غير المعتمدة', 'السياسة', 'الطائفية', 'الطب', 'الاستثمار'], 'handoff_enabled' => true, 'confidence_threshold' => 75, 'fallback_message' => 'أحب أتأكد أن المعلومة دقيقة. سأحوّلك الآن إلى أحد الزملاء لخدمتك.', 'status' => 'active', 'updated_by' => $admin->id,
        ]);
        KnowledgeArticle::query()->firstOrCreate(['company_id' => $company->id, 'slug' => 'umrah-badal-ruling-draft'], [
            'title' => 'حكم عمرة البدل — مسودة غير منشورة', 'category' => 'fatwa', 'content' => 'تُستبدل هذه المسودة بالنص المعتمد من الجهة الشرعية قبل النشر.', 'source' => 'غير معتمد — مطلوب مصدر رسمي ومراجع ثانٍ', 'status' => 'draft', 'version' => 1, 'created_by' => $admin->id,
        ]);
    }
}
