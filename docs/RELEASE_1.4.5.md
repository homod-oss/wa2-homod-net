# Almoatamer Laravel v1.4.5

## ربط المساعد الذكي بواتساب

- تمرير الرسائل النصية الواردة من WasenderAPI إلى مساعد OpenAI في مهمة خلفية.
- إرسال رد المساعد إلى نفس العميل ونفس محادثة واتساب.
- الاحتفاظ بآخر 20 رسالة خلال 24 ساعة كسياق للمحادثة.
- منع تكرار الرد عند وصول الحدث نفسه بصيغتي `messages.received` و`messages.upsert`.
- إيقاف الرد الآلي فور تحويل المحادثة إلى موظف.
- تحويل الأسئلة المحظورة أو غير المعتمدة إلى موظف مع رسالة التحويل المحددة في إعدادات المساعد.
- تحويل الرسائل غير النصية إلى موظف وعدم إرسالها إلى النموذج.
- تخزين ردود المساعد في الصندوق بنوع مرسل `assistant` لتمييزها عن ردود الموظفين.
- إرسال طلبات Responses API مع `store: false` والاعتماد فقط على قاعدة المعرفة المعتمدة.

## متطلبات التشغيل

أضف إلى ملف `.env` في الخادم:

```dotenv
OPENAI_API_KEY=
OPENAI_MODEL=gpt-5-mini
OPENAI_BASE_URL=https://api.openai.com/v1
WHATSAPP_AI_AUTO_REPLY=true
```

لا تضع المفتاح داخل المستودع أو ملف النسخة المضغوط.

## أوامر التحديث

```bash
php artisan optimize:clear
composer install --no-dev --optimize-autoloader
php artisan migrate --force
npm ci
npm run build
php artisan optimize
php artisan queue:restart
php artisan test
```

يجب أن يعمل عامل الطابور باستمرار لأن رد OpenAI وإرسال واتساب ينفذان في الخلفية:

```bash
php artisan queue:work --sleep=1 --tries=5 --timeout=90
```
