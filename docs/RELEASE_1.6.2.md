# الإصدار 1.6.2 — Backend تشغيلي لمركز معرفة المساعد

هذا الإصدار يستبدل مسار الرفع المتزامن السابق بدورة Backend كاملة وقابلة للتدقيق.

## دورة العمل

1. يحفظ Laravel الملف في التخزين المحلي ويسجل صفًا بحالة `queued`.
2. يعيد طلب الرفع HTTP 202 مباشرة.
3. يتولى Queue Job إنشاء Vector Store دائم للشركة عند الحاجة.
4. يرفع الملف إلى OpenAI Files API ويربطه بقاعدة الشركة مع Metadata.
5. تتابع مهمة مستقلة حالة الفهرسة حتى `completed` فقط، ثم تتحول الحالة إلى `ready`.
6. تستخدم Responses API أداة `file_search` من قاعدة الشركة، وتحفظ المراجع المستخدمة.

## الاعتمادية والأمان

- عزل Vector Store مستقل لكل شركة.
- منع ربط مشروع أو معدة من شركة أخرى أثناء الرفع.
- SHA-256 لمنع تكرار الملف نفسه.
- طلبات فريدة وسجل محاولات وأوقات الانتظار والفشل.
- Retry من الشاشة واسترجاع آلي للمهام المفقودة عبر Scheduler.
- حذف متسق من Vector Store وFiles API والتخزين المحلي.
- لا يوجد مفتاح OpenAI داخل الحزمة.

## متطلبات التشغيل

يجب أن يكون Queue Worker وLaravel Scheduler عاملين دائمًا:

```bash
php artisan queue:work database --sleep=2 --tries=5 --timeout=300 --max-time=3600
* * * * * cd /path/to/project && php artisan schedule:run >/dev/null 2>&1
```

بعد الترقية شغّل:

```bash
php artisan almoatamer:verify-release
```
