# مرجع API المختصر

كل استجابات API بصيغة JSON. مسارات لوحة التحكم تعتمد جلسة الموظف وCSRF، وتُطبق الصلاحية على الخادم.

## العميل

| الطريقة | المسار | الغرض |
|---|---|---|
| GET | `/api/products` | الخدمات المنشورة والأسعار من الخادم |
| GET | `/api/availability?productId=&month=YYYY-MM` | السعة اليومية للتقويم الشهري |
| POST | `/api/bookings` | إنشاء حجز وموافقة الإشعارات |
| GET | `/api/bookings/status/{token}` | متابعة آمنة للطلب |
| POST | `/api/payments/create` | إنشاء جلسة دفع بقيمة الحجز الخادمية |
| POST | `/api/chat` | المساعد وقاعدة المعرفة والتحويل للموظف |
| POST | `/api/csat` | تقييم مرتبط بالحجز ورمز المتابعة |
| GET | `/certificate/{token}` | شهادة الإتمام |
| GET | `/certificate/{token}/pdf` | شهادة PDF |

## Webhooks

| الطريقة | المسار | الحماية |
|---|---|---|
| GET/POST | `/api/whatsapp/webhook` | Verify Token وHMAC `X-Hub-Signature-256` |
| POST | `/api/whatsapp/wasender/webhook?account={UUID}` | مطابقة `X-Webhook-Signature` مع السر المشفّر للقناة |
| POST | `/api/payments/webhook` | HMAC وتسجيل idempotent للحدث |

## لوحة التحكم

| الوحدة | المسارات الأساسية | الصلاحية |
|---|---|---|
| الحساب | `/api/admin/me`, `/api/admin/employees` | جلسة نشطة / `employees:manage` |
| المحادثات | `/api/admin/conversations/*`, `/api/whatsapp/send` | `messages:*` أو `marketing:send` حسب نوع الرسالة |
| خدمة العملاء | `/api/admin/tickets`, `/api/admin/csat` | `tickets:*`, `csat:read` |
| المبيعات | `/api/admin/leads` | `leads:*` مع نطاق المالك |
| العملاء | `/api/admin/customers/{id}` | `customers:read` مع نطاق الإسناد |
| التسويق | `/api/admin/marketing/audience` | `marketing:read` والموافقة الفعلية |
| الحجوزات | `/api/bookings`, `/api/admin/bookings/{id}/complete` | `bookings:read/write` |
| المنتجات | `/api/products` | `products:write` للكتابة |
| المعرفة | `/api/admin/knowledge` | `knowledge:read/write/approve` |
| المساعد | `/api/admin/assistant-settings` | `assistant:manage` |
| معرفة المساعد | `/api/admin/assistant-knowledge/*` | `assistant:manage` |
| أرقام واتساب | `/api/admin/whatsapp-numbers` | `integrations:manage` |
| عرض بيانات Meta الحساسة | `POST /api/admin/integrations/whatsapp-meta/reveal` | مدير النظام + كلمة المرور الحالية + تحديد معدل |
| التقارير | `/api/admin/reports?section=&range=&format=` | `reports:read` ونطاق الدور |

تحديث قناة واتساب يقبل `appKey` وهو App ID الرقمي لدى Meta، ويقبل `appSecret` كحقل كتابة فقط. الاستجابة تعيد `appSecretConfigured=true|false` ولا تعيد قيمة السر مطلقًا.

لقنوات WasenderAPI يقبل التحديث `provider=wasender` و`wasenderApiKey` و`wasenderWebhookSecret` كحقول كتابة فقط. لا تعيد الاستجابة القيم، بل `apiKeyConfigured` و`webhookSecretConfigured`. اختبار القناة يستدعي `GET /api/status`، والإرسال يستدعي `POST /api/send-message`.

يعيد `GET /api/integrations/status` للمدير كائن `health` يتضمن سلامة مخطط قاعدة البيانات، تراكم Queue والرسائل، وآخر إرسال وWebhook لكل قناة. لا يتضمن أي مفتاح أو سر.

القيم المدعومة للتقرير: `section=all|support|sales|marketing`، و`range=7d|30d|90d`، و`format=json|csv|pdf`.

## Backend معرفة المساعد

| الطريقة | المسار | الغرض |
|---|---|---|
| GET | `/api/admin/assistant-knowledge?companyId=` | الملفات وحالتها وصحة الربط |
| POST | `/api/admin/assistant-knowledge` | حفظ ملفات متعدد وإعادتها بحالة `queued` مع HTTP 202 |
| POST | `/api/admin/assistant-knowledge/test` | سؤال فعلي عبر Responses API وFile Search |
| POST | `/api/admin/assistant-knowledge/probe` | فحص قاعدة البيانات والتخزين والـQueue وOpenAI وVector Store |
| POST | `/api/admin/assistant-knowledge/{id}/retry` | إعادة فهرسة ملف متعثر |
| DELETE | `/api/admin/assistant-knowledge/{id}` | حذف المرجع من OpenAI والتخزين المحلي |

الحالات التشغيلية: `queued → uploading → processing → ready`، أو `error` مع رسالة قابلة لإعادة المحاولة. لا تعتبر الواجهة الملف جاهزًا حتى يعيد OpenAI حالة `completed`.
