# دليل النشر على السيرفر

## 1. تهيئة الخادم

ثبت PHP 8.3+ وPHP-FPM وMySQL وComposer وNode.js، واجعل جذر الموقع مجلد `public` فقط. أنشئ مستخدم قاعدة بيانات بصلاحيات على قاعدة المشروع وحدها.

```bash
git clone <repository> /var/www/almoatamer
cd /var/www/almoatamer
cp .env.example .env
composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction
npm ci
npm run build
php artisan key:generate
```

عدّل `.env` قبل متابعة النشر. القيم الإلزامية هي `APP_URL`, `DB_*`, `ADMIN_EMAIL`, `ADMIN_PASSWORD`, وإعدادات البريد. أضف أسرار بوابة الدفع وMeta وOpenAI حين تصبح جاهزة.

## 2. قاعدة البيانات والتهيئة

```bash
php artisan migrate --force
php artisan almoatamer:doctor
php artisan db:seed --force
php artisan storage:link
php artisan optimize
```

شغّل Seeder في أول نشر فقط لإنشاء المدير وخدمة عمرة البدل والإعدادات الأساسية. لا تعِد تشغيله لتغيير كلمة مرور مدير قائم؛ غيّرها بإجراء إداري مخصص.

## 3. Nginx

```nginx
server {
    listen 443 ssl http2;
    server_name example.com;
    root /var/www/almoatamer/public;
    index index.php;

    client_max_body_size 10m;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        fastcgi_param DOCUMENT_ROOT $realpath_root;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
    }

    location ~ /\. { deny all; }
}
```

فعّل TLS، واضبط مالك `storage` و`bootstrap/cache` لمستخدم PHP-FPM. لا تجعل `.env` أو جذر المشروع قابلين للعرض من الويب.

## 4. Queue عبر Supervisor

```ini
[program:almoatamer-worker]
process_name=%(program_name)s_%(process_num)02d
command=php /var/www/almoatamer/artisan queue:work database --sleep=2 --tries=5 --timeout=90 --max-time=3600
directory=/var/www/almoatamer
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
numprocs=2
user=www-data
redirect_stderr=true
stdout_logfile=/var/www/almoatamer/storage/logs/worker.log
stopwaitsecs=120
```

بعد كل نشر:

```bash
php artisan queue:restart
```

## 5. ربط التكاملات

### OpenAI

ضع `OPENAI_API_KEY` في أسرار السيرفر، ثم شغّل `php artisan config:cache`. لا يُدخل الموظف المفتاح في لوحة التحكم.

### واتساب متعدد الأرقام

لكل رقم أنشئ متغيرات بيئة في إعداد PHP-FPM/Supervisor، مثل:

```dotenv
WHATSAPP_SUPPORT_TOKEN=...
WHATSAPP_SUPPORT_APP_SECRET=...
WHATSAPP_SUPPORT_VERIFY_TOKEN=...
```

في لوحة «أرقام واتساب» أدخل **أسماء** هذه المتغيرات فقط. ويمكن للمدير إدخال **App ID / App Key** و**App Secret** من «مركز التكاملات ← واتساب Meta». يحفظ App Secret مشفّرًا باستخدام `APP_KEY` ولا يعاد إلى المتصفح بعد الحفظ. ويمكن بدلًا من ذلك ضبط القيم العامة:

```dotenv
WHATSAPP_APP_ID=...
WHATSAPP_APP_SECRET=...
```

لا تغيّر `APP_KEY` في خادم قائم دون خطة تدوير للأسرار المشفّرة. رابط webhook:

```text
https://example.com/api/whatsapp/webhook
```

للتحقق من رقم محدد أضف `?account=<UUID>` إلى Callback URL. فعّل قالب شهادة مثل `umrah_certificate_ar` بمعاملين: اسم المتوكل عنه ورابط الشهادة.

### WasenderAPI

من «مركز التكاملات ← WasenderAPI» اختر قناة واتساب، ثم أدخل **API Key** الخاص بالجلسة و**Webhook Secret** عشوائيًا لا يقل عن 16 حرفًا. يحفظهما النظام مشفّرين باستخدام `APP_KEY`. يمكن بدلًا من الإدخال في اللوحة ضبط:

```dotenv
WASENDERAPI_BASE_URL=https://www.wasenderapi.com
WASENDERAPI_API_KEY=...
WASENDERAPI_WEBHOOK_SECRET=...
```

انسخ رابط Webhook الظاهر في اللوحة إلى إعدادات جلسة WasenderAPI، ثم فعّل:

```text
messages.received
messages.update
```

ضع القيمة نفسها لـWebhook Secret في الطرفين، ثم اضغط «اختبار الاتصال». يجب أن ترجع الجلسة بحالة `connected`. رابط الاستقبال يتضمن UUID للقناة:

```text
https://example.com/api/whatsapp/wasender/webhook?account=<UUID>
```

لا تضع API Key في Git أو ZIP أو سجل الأوامر. بعد أي تسريب، ولّد مفتاحًا جديدًا من WasenderAPI واستبدله من اللوحة.

#### الربط المباشر الآمن

بعد تشغيل الترحيلات نفّذ الأمر التالي من داخل مجلد Laravel:

```bash
php artisan almoatamer:configure-wasender
```

سيطلب الأمر `WasenderAPI Key` و`Webhook Secret` بإدخال مخفي، ثم يشفّر
القيم في قاعدة البيانات، ويختار قناة WasenderAPI الحالية أو ينشئ قناة عند
عدم وجودها، ويجعلها افتراضية، ويختبر `/api/status` قبل تفعيلها. بعد النجاح
يعرض رابط Webhook الكامل مع `account=UUID`.

لا تمرر الأسرار كوسائط لسطر الأوامر حتى لا تبقى في سجل Terminal. ضع رابط
Webhook الناتج في جلسة WasenderAPI وفعّل الحدثين:

```text
messages.received
messages.update
```

### بوابة الدفع

محول الدفع الحالي عام ويحتاج مواءمة أسماء الحقول والتوقيع مع المزود المتعاقد معه. الإنتاج يرفض إنشاء الدفع إذا كانت `PAYMENT_API_URL` فارغة. رابط webhook:

```text
https://example.com/api/payments/webhook
```

## 6. فحص ما بعد النشر

```bash
php artisan about
php artisan route:list
php artisan almoatamer:doctor
curl -fsS https://example.com/up
curl -fsS https://example.com/api/products
```

اختبر دخول المدير، إنشاء حجز، دفع sandbox، وصول webhook، إتمام الطلب، تنزيل PDF، إرسال قالب الشهادة، رد موظف داخل نافذة واتساب، وتقرير PDF.

الأمر `almoatamer:doctor` يرجع 0 عند السلامة، و1 عند وجود تحذير مثل Queue قديم أو وظائف فاشلة، و2 عند خلل قاعدة البيانات أو نقص جدول/عمود أساسي.

## 7. النسخ الاحتياطي والمراقبة

- نسخة MySQL يومية مشفرة مع اختبار استعادة شهري.
- مراقبة `/up`، عامل Queue، failed jobs، أخطاء webhooks، ورسائل واتساب الفاشلة.
- تدوير `storage/logs` وعدم تسجيل رموز الوصول أو محتوى البطاقات.
- أخذ نسخة قاعدة بيانات قبل `php artisan migrate --force` في كل إصدار.
