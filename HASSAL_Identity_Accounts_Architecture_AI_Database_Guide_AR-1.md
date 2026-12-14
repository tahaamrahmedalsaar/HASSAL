# HASSAL — Identity & Accounts
## القرار المعماري، Backend، قاعدة البيانات، والتطوير بمساعدة الذكاء الاصطناعي

**الإصدار:** 2.0 | **التاريخ:** 4 ديسمبر 2026  
**التقنية:** Laravel Modular Monolith + MySQL/InnoDB + REST JSON API + Flutter

> مرجع البيانات: HASSAL Database Architecture V2 وHASSAL Database Dictionary V2.1. يعرّف القاموس `users` و`user_contacts` و`idempotency_keys`. أما جداول Sanctum التقنية وإضافة `user_auth_challenges` فتُوضح هنا بشكل منفصل ولا ندعي أنها موجودة أصلًا في قاموس المجال.

---

# 1. القرارات النهائية

| الموضوع | القرار |
|---|---|
| تطبيق العميل الحالي | Flutter |
| مصادقة Flutter في MVP | Laravel Sanctum Personal Access Tokens |
| شكل الرمز | Opaque Bearer Token، وليس JWT |
| إرسال الرمز | `Authorization: Bearer <token>` |
| تخزينه في Flutter | Secure Storage / Android Keystore |
| كلمة المرور | Laravel Hash |
| Session/Cookie | لا تستخدم لمصادقة Flutter |
| JWT | لا يستخدم في MVP |
| SPA/لوحة ويب مستقبلًا | Sanctum Stateful Cookie + Laravel Session |
| OAuth2 | Passport فقط عند وجود حاجة فعلية إلى OAuth2 |
| جدول الرمز | `personal_access_tokens` عبر Migration Sanctum |
| جدول الجلسات | `sessions` فقط إذا اعتمدت جلسات الويب |
| التحقق/الاستعادة المخصصان | `user_auth_challenges` إضافة مقترحة |
| Idempotency | بنية مشتركة، ليست ملكًا حصريًا لـ Identity |

**القرار التنفيذي:** ابدأ بـ Sanctum Tokens للـ Flutter. لا تنفذ JWT الآن. ابنِ Backend كاملًا، لكن فعّل خصائص MVP أولًا.

---

# 2. الفرق بين Session وCookie وBearer Token وJWT

هذه المصطلحات ليست بدائل متطابقة:

## 2.1 Session
حالة مصادقة يحتفظ بها الخادم. عند نجاح الدخول ينشئ الخادم Session ID ويربطه ببيانات الجلسة في DB أو Redis. يرسل العميل المعرف في الطلبات التالية، ويبحث الخادم عن الجلسة لتحديد المستخدم.

## 2.2 Cookie
وسيلة نقل يخزن المتصفح فيها قيمة ويرسلها تلقائيًا مع الطلبات المطابقة للنطاق والسياسات. في تطبيق ويب تقليدي:
- Session هي حالة المصادقة على الخادم.
- Cookie تحمل Session ID بين المتصفح والخادم.

خصائص Cookie الأمنية:
- `HttpOnly`: تمنع JavaScript من قراءة Cookie.
- `Secure`: لا ترسل إلا عبر HTTPS.
- `SameSite`: تساعد في تقليل CSRF ولا تغني عن CSRF protection.
- `Domain` و`Path`: يحددان نطاق إرسالها.
- يجب ضبط مدة صلاحية الجلسة على الخادم وإبطالها عند Logout.

## 2.3 Bearer Token
رمز يحمله العميل ويرسله في Header:

```http
Authorization: Bearer <access-token>
```

من يمتلك الرمز يستطيع استخدامه؛ لذلك لا تسجله في Logs، ولا تضعه في URL، ولا تخزنه مكشوفًا، واستخدم HTTPS وسياسة انتهاء وإبطال.

## 2.4 JWT
صيغة معيارية لتمثيل Claims داخل Token. غالبًا يحتوي Header وPayload وSignature. من Claims المعروفة:
- `sub`: معرف صاحب الرمز.
- `iss`: الجهة المصدرة.
- `aud`: الجهة المستقبلة.
- `iat`: وقت الإصدار.
- `exp`: وقت الانتهاء.
- `jti`: معرف فريد للرمز.

JWT الموقّع ليس مشفرًا تلقائيًا؛ يمكن قراءة Payload. التوقيع يثبت سلامة المحتوى ومصدره وفق إعداد المفتاح، لكنه لا يخفي المحتوى.

### لماذا لا نختار JWT تلقائيًا؟
إذا سُرق JWT صالح، يمكن استخدامه حتى انتهاء صلاحيته ما لم تطبق آلية إبطال أو denylist أو تدويرًا. عند إضافة قائمة إبطال لكل رمز، تعيد جزءًا من الحالة إلى الخادم. لذلك JWT ليس أكثر أمانًا تلقائيًا ولا شرطًا لبناء REST API.

---

# 3. لماذا Sanctum للـ Flutter؟

حصال حاليًا:
- Flutter هو العميل الأساسي.
- Laravel هو Backend واحد Modular Monolith.
- نحتاج إبطال Token عند Logout أو تعليق الحساب أو تغيير كلمة المرور.
- لا يوجد احتياج مثبت إلى OAuth2 Authorization Server أو تحقق مستقل من JWT عبر خدمات منفصلة.

Sanctum مناسب لأنه يصدر Personal Access Tokens ويخزنها في قاعدة البيانات ويمكن إبطالها، دون بناء منظومة JWT وإدارة مفاتيح وRefresh Tokens وقائمة إبطال مخصصة.

## تدفق المصادقة

1. Flutter يرسل بيانات الدخول إلى `POST /api/v1/auth/login`.
2. Laravel يتحقق من بيانات المستخدم وحالته والتحقق من وسيلة الاتصال.
3. ينشئ Sanctum Token.
4. يعيد الرمز الخام إلى Flutter مرة واحدة.
5. يخزنه Flutter في Secure Storage.
6. يرسل Flutter الرمز في `Authorization: Bearer ...`.
7. يتحقق Laravel من الرمز باستخدام `auth:sanctum`.
8. عند Logout يبطل الخادم الرمز الحالي.

**مهم:** Bearer لا يعني JWT. Sanctum يصدر Bearer Token عشوائيًا opaque وليس JWT.

## سياسة MVP المقترحة
- Token لكل تثبيت/جهاز، مع اسم وصفي فقط.
- عمر صلاحية محدد ومعلن، لا رمز طويل العمر بلا مبرر.
- إبطال الرمز عند Logout.
- إبطال كل الرموز عند تغيير كلمة المرور أو تعليق الحساب وفق السياسة.
- لا تضف Refresh Token مخصصًا قبل إثبات الحاجة إلى جلسات طويلة دون إعادة تسجيل الدخول.
- لا تعتمد على اسم الجهاز أو Device ID لإثبات هوية الجهاز.

## متى نستخدم Session + Cookie؟
إذا أضفت SPA أو لوحة ويب تعمل عبر المتصفح:
- Laravel Session لإدارة الجلسة.
- Cookie آمنة لحمل Session ID.
- Sanctum Stateful SPA Authentication.
- CSRF protection.
- إعداد CORS و`stateful` domains وSameSite وSecure وHttpOnly.
- لا تخزن Session ID في Local Storage.

يمكن للـ Backend نفسه دعم:
- Sanctum Bearer Tokens لتطبيق Flutter.
- Sanctum Stateful Cookie Sessions لواجهة ويب أولى.

حساب المستخدم واحد؛ آلية المصادقة تختلف حسب نوع العميل.

## متى نستخدم JWT أو Passport؟
أعد تقييم JWT إذا ظهر احتياج حقيقي مثل:
- خدمات مستقلة تحتاج التحقق محليًا من Claims.
- أطراف تكامل تحتاج Token موقّعًا بمفتاح عام وفق عقد محدد.
- متطلبات Federation أو توزيع لا يلبيها Sanctum.

حتى حينها تحتاج ضبط `iss`, `aud`, `exp`, `jti`, تدوير المفاتيح، خوارزمية مسموحة، وإبطالًا ومراقبة. JWT ليس بديلًا تلقائيًا عن OAuth2/OIDC.

استخدم Laravel Passport إذا احتجت فعلًا OAuth2 Authorization Server، مثل Authorization Code Flow وتفويض تطبيقات طرف ثالث. لا تستخدم Passport لمجرد أن لديك API.

| السيناريو | الخيار |
|---|---|
| Flutter → Laravel API | Sanctum Personal Access Token |
| Laravel Web التقليدي | Session + Cookie |
| SPA أولى تابعة لحصال | Sanctum Stateful Cookie + Session |
| OAuth2 لتطبيقات طرف ثالث | Passport / OAuth provider |
| خدمات مستقلة تحتاج Claims موقعة | تقييم JWT ضمن تصميم متكامل |
| MVP الحالي | Sanctum Token فقط |

---

# 4. متى نتخذ قرار المصادقة؟

قبل كتابة Login API، في مرحلة Architecture Decision Record.

أنشئ:
`docs/architecture/ADR-001-authentication-mechanism.md`

ويحتوي:
1. السياق: Flutter + Laravel JSON API.
2. الخيارات: Sanctum PAT، JWT، Session/Cookie، Passport.
3. المعايير: الإبطال، التعقيد، التخزين، تعدد العملاء، الحاجة إلى OAuth2.
4. القرار: Sanctum PAT للـ Flutter.
5. النتائج: `personal_access_tokens`، Bearer Header، Secure Storage، سياسة انتهاء وإبطال.
6. متى يعاد فتح القرار: إضافة SPA أو OAuth2 أو تكامل يتطلب JWT.

لا تغيّر آلية المصادقة بناءً على اقتراح AI داخل Feature. أي تغيير يحتاج ADR وتحليل أثر.

---

# 5. Backend كامل: ما يدخل في MVP وما يؤجل؟

## MVP
- Register.
- Verify contact.
- Resend challenge.
- Login وإصدار Sanctum Token.
- Auth middleware.
- Logout وإبطال الرمز.
- Get current user.
- Update profile بالحقول المسموحة.
- Forgot / Reset / Change Password.
- تغيير وسيلة اتصال عبر تحقق جديد.
- Account status.
- Rate Limiting.
- Security Events/Audit.
- API Resources وValidation.
- OpenAPI.
- Unit/Feature/Security Tests.
- CI checks وإعدادات إنتاج آمنة.

## Full Platform
- عرض الأجهزة والرموز النشطة وإبطال جهاز محدد.
- تنبيه تسجيل الدخول من جهاز جديد.
- MFA للحسابات الحساسة أو عند الحاجة.
- Passkeys.
- وسائل اتصال متعددة موثقة بالكامل.
- كشف مخاطر الدخول ومحاولات الاستيلاء.
- استرداد حساب بمراجعة بشرية.
- SSO للمؤسسات إذا ظهرت حاجة تجارية.
- OAuth2/Passport للتكاملات التي تتطلبه.
- سياسات جلسات مختلفة لكل نوع عميل.
- سجل أمني وتحليلات واحتفاظ متقدم.

**لا تؤجل من MVP:** Hashing، التحقق، إبطال Token، Rate Limits، عدم كشف وجود الحساب، HTTPS، إدارة الأسرار والاختبارات الأمنية.

---

# 6. مصدر تصميم قاعدة البيانات

قاموس HASSAL Database Dictionary V2.1 يعرّف ثلاثة جداول في قسم الهوية:
1. `users`: حساب الشخص.
2. `user_contacts`: قنوات اتصال المستخدم.
3. `idempotency_keys`: منع تكرار الأوامر.

ويحدد القاموس:
- المفاتيح الداخلية `BIGINT UNSIGNED`.
- المعرفات العامة `CHAR(26)` ULID.
- الأوقات `DATETIME(6)` UTC.
- الحقول العامة مثل `id`, `created_at`, `updated_at` تضاف وفق القواعد العامة.
- تصميم الحقول منطقي مقترح يحتاج اعتمادًا قبل DDL/Migrations.

## تصنيف الجداول

| الفئة | الجداول | المالك |
|---|---|---|
| مجال الهوية | `users`, `user_contacts` | Identity |
| بنية مشتركة | `idempotency_keys` | Shared Platform Infrastructure |
| تقنية Sanctum | `personal_access_tokens` | Laravel Sanctum |
| تقنية Session اختيارية | `sessions` | Laravel Session |
| إضافة مقترحة للتحقق | `user_auth_challenges` | Identity |

## ERD

```mermaid
erDiagram
    USERS ||--o{ USER_CONTACTS : owns
    USERS ||--o{ USER_AUTH_CHALLENGES : receives
    USER_CONTACTS ||--o{ USER_AUTH_CHALLENGES : challenge_for
    USERS ||--o{ PERSONAL_ACCESS_TOKENS : authenticates_with

    USERS {
        bigint id PK
        char26 public_id UK
        varchar name
        varchar email
        varchar phone_e164
        varchar password_hash
        varchar status
        datetime verified_at
        datetime last_login_at
    }
    USER_CONTACTS {
        bigint id PK
        bigint user_id FK
        varchar type
        varchar value
        boolean is_primary
        datetime verified_at
    }
    USER_AUTH_CHALLENGES {
        bigint id PK
        bigint user_id FK
        bigint user_contact_id FK
        varchar purpose
        char64 token_hash
        datetime expires_at
        datetime consumed_at
        smallint attempts
        smallint max_attempts
    }
    PERSONAL_ACCESS_TOKENS {
        bigint id PK
        varchar tokenable_type
        bigint tokenable_id
        varchar name
        varchar token
        text abilities
        datetime last_used_at
        datetime expires_at
    }
```

`idempotency_keys` لا ترتبط دائمًا بـ users عبر FK؛ نطاقها polymorphic حسب العملية والكيان.

---

# 7. قاموس الجداول والحقول

## 7.1 `users` — حساب الشخص

**المسؤولية:** يمثل الشخص الطبيعي. لا يمثل منشأة ولا يحدد صفة دائمة كبائع أو مشترٍ. قد يرتبط بعدة منشآت لاحقًا عبر `organization_memberships`.

**التصنيف:** MVP أساسي.

| الحقل | النوع المقترح | NULL | التعليق |
|---|---|---:|---|
| `id` | BIGINT UNSIGNED | لا | PK داخلي للعلاقات؛ لا تعرضه كمعرف عام. |
| `public_id` | CHAR(26) | لا | ULID عام فريد يستخدم في API. لا يغني عن Authorization. |
| `name` | VARCHAR(150) | لا | الاسم الظاهر للشخص، وليس معرفًا فريدًا. |
| `email` | VARCHAR(254) | نعم | البريد إن كان متوفرًا. Unique عند استخدامه كمعرف اتصال/دخول، مع تطبيع موحد. |
| `phone_e164` | VARCHAR(20) | نعم | الهاتف بصيغة E.164. Unique عند استخدامه كمعرف دخول. |
| `password_hash` | VARCHAR(255) | حسب سياسة الحساب | ناتج Laravel Hash، وليس كلمة المرور الأصلية. |
| `status` | VARCHAR(30) أو ENUM | لا | مثل PENDING_VERIFICATION / ACTIVE / SUSPENDED / CLOSED. الخادم وحده يغير الحالة. |
| `verified_at` | DATETIME(6) | نعم | وقت التحقق من وسيلة الدخول الأساسية؛ لا يمثل تحقق كل وسيلة اتصال إضافية. |
| `last_login_at` | DATETIME(6) | نعم | آخر دخول ناجح؛ ليس دليلًا على استمرار الجلسة. |
| `created_at` | DATETIME(6) | لا | وقت الإنشاء UTC. |
| `updated_at` | DATETIME(6) | لا | وقت آخر تحديث UTC. |

قواعد:
- يجب أن يملك الحساب وسيلة دخول أساسية صالحة على الأقل.
- لا تضف `role`, `organization_id`, `is_seller`, `is_buyer`.
- لا تسمح بتعديل `status`, `verified_at`, `last_login_at`, `password_hash` عبر Profile API.
- لا تحذف حسابًا له عضويات أو معاملات؛ استخدم سياسة إغلاق واحتفاظ.

## 7.2 `user_contacts` — قنوات الاتصال

**المسؤولية:** يحتفظ بوسائل اتصال الشخص ويميز القناة الأساسية وحالة تحقق كل قناة.

**التصنيف:** MVP ببنية بسيطة؛ الإدارة الكاملة لقنوات متعددة في Full Platform.

| الحقل | النوع المقترح | NULL | التعليق |
|---|---|---:|---|
| `id` | BIGINT UNSIGNED | لا | PK لسجل وسيلة الاتصال. |
| `user_id` | BIGINT UNSIGNED | لا | FK إلى `users.id`؛ مالك وسيلة الاتصال. |
| `type` | VARCHAR(20) | لا | PHONE أو EMAIL؛ قيم محددة وليست نصًا حرًا. |
| `value` | VARCHAR(254) | لا | القيمة بعد التطبيع؛ الهاتف E.164 والبريد وفق سياسة ثابتة. |
| `is_primary` | BOOLEAN | لا | هل هذه القناة الأساسية؟ يجب ضمان قناة أساسية واحدة فعالة. |
| `verified_at` | DATETIME(6) | نعم | وقت التحقق من هذه القناة تحديدًا. NULL تعني غير موثقة. |
| `created_at` | DATETIME(6) | لا | وقت إضافة القناة. |
| `updated_at` | DATETIME(6) | لا | وقت آخر تحديث. |

قيود:
- FK إلى users.
- Unique مناسب على `(type, normalized_value)` لمنع ربط وسيلة واحدة بحسابات متعددة، وفق سياسة المنتج.
- تغيير `value` يبطل `verified_at` القديم.
- لا تجعل قناة غير موثقة وسيلة دخول أساسية.
- لا تكرر مصدر الحقيقة بين `users` و`user_contacts` دون سياسة مزامنة.

**قرار مصدر الحقيقة:** قاموس V2.1 يحتوي `email?` و`phone_e164?` في `users` ويضيف `user_contacts`. في MVP اجعل حقل users وسيلة الدخول الأساسية المعتمدة، وسجل قنوات الاتصال في user_contacts مع ضمان التطابق. في Full Platform يمكن ترحيل مصدر الحقيقة إلى user_contacts، لكن ذلك يحتاج Migration وخطة ترحيل. لا تترك العمودين متنافسين.

## 7.3 `idempotency_keys` — منع تكرار الأثر

**المسؤولية:** يحفظ مفتاحًا فريدًا وبصمة الطلب والنتيجة حتى لا يؤدي إعادة إرسال طلب بسبب Timeout/انقطاع إلى تنفيذ الأثر مرتين.

**التصنيف:** Shared Infrastructure، وليس ملكًا حصريًا لـ Identity.

| الحقل | النوع المقترح | NULL | التعليق |
|---|---|---:|---|
| `id` | BIGINT UNSIGNED | لا | PK للسجل. |
| `scope_type` | VARCHAR(50) | لا | نوع النطاق: USER / ORGANIZATION / SYSTEM. |
| `scope_id` | BIGINT UNSIGNED | لا | معرف النطاق؛ polymorphic وليس FK إلى جدول واحد. |
| `operation` | VARCHAR(100) | لا | اسم العملية مثل register أو create-reservation. |
| `key` | VARCHAR(100) | لا | مفتاح يولده العميل لكل عملية منطقية؛ ليس سر مصادقة. |
| `request_hash` | CHAR(64) | لا | SHA-256 للطلب المعياري؛ يمنع استخدام المفتاح نفسه مع محتوى مختلف. |
| `status` | VARCHAR(20) | لا | PROCESSING / COMPLETED / FAILED حسب سياسة التطبيق. |
| `response_code` | SMALLINT UNSIGNED | نعم | HTTP status الأصلي. |
| `response_json` | JSON | نعم | نتيجة العملية التي تعاد للطلب المكرر؛ لا تخزن أسرارًا. |
| `expires_at` | DATETIME(6) | لا | نهاية الاحتفاظ بالسجل. |
| `created_at` | DATETIME(6) | لا | وقت الإنشاء. |
| `updated_at` | DATETIME(6) | لا | وقت تحديث الحالة/النتيجة. |

Unique مقترح:
`UNIQUE(scope_type, scope_id, operation, key)`

نفس المفتاح + نفس request_hash يعيد النتيجة الأصلية. نفس المفتاح + محتوى مختلف يرفض. لا تجعل idempotency بديلًا عن Unique Constraints أو Row Locks. لا تحتاج كل GET إلى مفتاح.

## 7.4 `user_auth_challenges` — إضافة مقترحة

**الحالة:** غير موجود في قائمة جداول الهوية الأصلية بقاموس V2.1. يضاف إذا اخترت OTP أو رابط تحقق مخصص للهاتف/البريد.

**المسؤولية:** حفظ تحديات قصيرة العمر للتحقق أو استعادة كلمة المرور، مع Hash للرمز.

| الحقل | النوع المقترح | NULL | التعليق |
|---|---|---:|---|
| `id` | BIGINT UNSIGNED | لا | PK للتحدي. |
| `user_id` | BIGINT UNSIGNED | لا | FK إلى users؛ الحساب صاحب التحدي. |
| `user_contact_id` | BIGINT UNSIGNED | نعم | FK إلى user_contacts؛ القناة المطلوب التحقق منها. الأفضل ربطه بها دائمًا. |
| `purpose` | VARCHAR(30) | لا | VERIFY_CONTACT / PASSWORD_RESET / CHANGE_CONTACT؛ غرض محدد Allow-list. |
| `token_hash` | CHAR(64) | لا | Hash للرمز؛ لا تخزن OTP الخام. |
| `expires_at` | DATETIME(6) | لا | وقت انتهاء الرمز. |
| `consumed_at` | DATETIME(6) | نعم | وقت استخدامه؛ يمنع إعادة الاستخدام. |
| `attempts` | SMALLINT UNSIGNED | لا | عدد المحاولات المسجلة. |
| `max_attempts` | SMALLINT UNSIGNED | لا | أقصى عدد للمحاولات. |
| `created_at` | DATETIME(6) | لا | وقت إنشاء التحدي. |

ضوابط:
- عشوائية تشفيرية.
- Hash فقط.
- انتهاء زمني واستخدام مرة واحدة.
- محاولات محدودة لكل تحدٍ وحساب/IP.
- ربط التحدي بالمستخدم والقناة والغرض.
- إبطال التحدي السابق وفق السياسة.
- لا تسجل الرمز في Logs.
- لا تكشف وجود الحساب في Forgot Password.

## 7.5 `personal_access_tokens` — جدول Sanctum

**الحالة:** جدول تقني تنشئه Migration الحزمة؛ خارج عدد جداول المجال.

| الحقل | النوع الشائع | NULL | التعليق |
|---|---|---:|---|
| `id` | BIGINT UNSIGNED | لا | PK لسجل الرمز. |
| `tokenable_type` | VARCHAR(255) | لا | نوع الكيان صاحب الرمز؛ غالبًا User Model. |
| `tokenable_id` | BIGINT UNSIGNED | لا | المفتاح الداخلي للكيان صاحب الرمز. |
| `name` | VARCHAR(255) | لا | اسم وصفي للرمز/الجهاز؛ لا يثبت هوية الجهاز. |
| `token` | VARCHAR(64) | لا | Hash الرمز؛ ليس النص الخام الذي يستلمه Flutter. |
| `abilities` | TEXT | نعم | Token abilities؛ لا تستبدل Authorization Policies للمنشأة. |
| `last_used_at` | TIMESTAMP | نعم | آخر استخدام. |
| `expires_at` | TIMESTAMP | نعم | انتهاء الرمز عند تفعيل هذه الخاصية. |
| `created_at` | TIMESTAMP | نعم | وقت الإصدار. |
| `updated_at` | TIMESTAMP | نعم | آخر تحديث. |

- راجع Migration الفعلية لإصدار Sanctum المثبت؛ لا تنشئ نسخة يدوية موازية.
- العلاقة Polymorphic عبر tokenable_type/tokenable_id.
- لا تعرض قيمة token المخزنة في API.
- الرمز الخام يعاد مرة واحدة عند الإصدار.
- إبطال الرمز يكون عبر Sanctum.
- Token abilities ليست صلاحيات المنشأة.

## 7.6 `sessions` — جدول تقني اختياري

**الحالة:** لا يلزم لمصادقة Flutter باستخدام Sanctum PAT. ينشأ إذا استخدمت Laravel Session Driver الذي يخزن الجلسات في DB.

| الحقل | النوع الشائع | NULL | التعليق |
|---|---|---:|---|
| `id` | VARCHAR(255) | لا | Session ID عشوائي وPK. |
| `user_id` | BIGINT UNSIGNED | نعم | المستخدم المصادق عليه؛ قد تكون الجلسة لزائر. |
| `ip_address` | VARCHAR(45) | نعم | IP لأغراض التشغيل/الأمن وفق الخصوصية. |
| `user_agent` | TEXT | نعم | معلومات العميل؛ لا تثبت هويته. |
| `payload` | LONGTEXT | لا | بيانات Session وفق Laravel؛ لا تعدلها يدويًا. |
| `last_activity` | INT UNSIGNED | لا | وقت آخر نشاط بصيغة Unix timestamp. |

## 7.7 `password_reset_tokens` — بديل اختياري
Laravel Password Broker قد يستخدم جدولًا تقنيًا بهذا الاسم للاستعادة القياسية بالبريد. لا تنشئه تلقائيًا مع `user_auth_challenges` ثم تكرر تدفقين متداخلين.

اختر:
- A: Password Broker للبريد فقط.
- B: `user_auth_challenges` للتحقق/الاستعادة المخصصة عبر الهاتف.
- C: Password Broker للبريد + Challenges للهاتف وتغيير الاتصال، مع توثيق فصل المسؤوليات.

اختر القناة التي يمكن تشغيلها فعليًا في سوق الإطلاق. لا تفرض SMS قبل اختبار المزود والتغطية والتكلفة.

---

# 8. العلاقات والقيود

| من | إلى | العلاقة | المعنى |
|---|---|---|---|
| users | user_contacts | 1:N | الشخص يملك عدة وسائل اتصال |
| users | user_auth_challenges | 1:N | تحديات متعددة عبر الزمن |
| user_contacts | user_auth_challenges | 1:N | تحديات تحقق للقناة |
| users | personal_access_tokens | 1:N | رموز متعددة للأجهزة/التثبيتات |
| users | sessions | 1:N | عند اعتماد Web Session |
| idempotency_keys | users | لا توجد FK ثابتة | النطاق polymorphic |

قيود مهمة:
- `users.public_id` UNIQUE.
- `users.email` و`users.phone_e164` UNIQUE إذا استخدما معرفين فريدين.
- FK `user_contacts.user_id`.
- منع تكرار القناة نفسها حسب سياسة التفرد.
- قناة أساسية فعالة واحدة فقط لكل مستخدم.
- لا حذف صلب للمستخدم ذي السجلات التجارية.
- Unique مركب لـ idempotency.
- لا تضف FK زائفًا إلى `scope_id` أو `tokenable_id`.
- لا تسمح بتغيير قناة الاتصال مع إبقاء verified_at القديم.

---

# 9. تدفقات Backend

## التسجيل
```text
Flutter -> POST /auth/register
  -> FormRequest
  -> Normalize identifier
  -> RegisterUser Action
  -> Create User (PENDING_VERIFICATION)
  -> Create UserContact
  -> Create challenge hash
  -> Queue notification
  -> Generic success response
```

لا تصدر Token كامل الصلاحيات قبل التحقق إلا إذا قررت حسابًا محدودًا جدًا.

## التحقق
```text
Flutter sends challenge + code
  -> validate purpose / user / contact / expiry / attempts
  -> compare hash
  -> consume challenge
  -> set user_contact.verified_at
  -> set users.verified_at if primary login contact
  -> activate account if rules pass
```

نفذ التحديثات في Transaction واحدة.

## تسجيل الدخول
```text
POST /auth/login
  -> Rate limit
  -> Normalize identifier
  -> Find user
  -> Check status + verified state
  -> Hash::check
  -> Create Sanctum Token
  -> Return token once
```

## طلب محمي
```http
GET /api/v1/me
Authorization: Bearer <sanctum-token>
Accept: application/json
```

المصادقة تثبت هوية الشخص فقط؛ لا تعني أن له صلاحية الوصول إلى منشأة معينة. Authorization Module يطبق سياسات المنشآت والعضويات.

## Logout
- Flutter يرسل طلبًا مصادقًا.
- Backend يبطل الرمز الحالي.
- Flutter يمسح الرمز محليًا.
- إعادة استخدام الرمز بعد Logout يجب أن تفشل.

## تعليق الحساب
- تغيير `users.status` إلى SUSPENDED.
- منع تسجيل الدخول الجديد.
- إبطال Tokens النشطة وفق السياسة.
- تسجيل الفاعل والسبب والوقت.
- عدم حذف العضويات أو المعاملات.

---

# 10. Rate Limiting

| العملية | مفتاح الحد | بداية تجريبية |
|---|---|---|
| Register | IP + معرف مطبع | 5 / 10 دقائق |
| Login | IP + Hash للمعرف | 5 / دقيقة مع تباطؤ |
| Verify | challenge + IP | 5 لكل تحدٍ |
| Resend | contact + IP | 3 / 15 دقيقة |
| Forgot password | contact hash + IP | 3 / 15 دقيقة |
| Reset | challenge + IP | 5 لكل تحدٍ |
| Change password | user ID + IP | 5 / 10 دقائق |

هذه حدود بدء وليست أرقامًا معيارية. راقب الاستخدام وعدلها.

- Redis في الإنتاج عند تعدد Backend instances.
- لا تضع الهاتف/البريد الخام في Cache Keys؛ استخدم Hash بعد التطبيع.
- Trusted Proxies مضبوط.
- أعد HTTP 429 و`Retry-After`.
- رسائل الدخول والاستعادة لا تكشف وجود الحساب.
- Rate Limiting ليس بديلًا عن مراقبة credential stuffing.

---

# 11. File Structure

```text
app/
├── Modules/
│   └── Identity/
│       ├── Domain/
│       │   ├── Models/User.php
│       │   ├── Models/UserContact.php
│       │   ├── Models/UserAuthChallenge.php
│       │   ├── Enums/
│       │   ├── Events/
│       │   ├── Exceptions/
│       │   └── Contracts/
│       ├── Application/
│       │   ├── Actions/
│       │   │   ├── RegisterUser.php
│       │   │   ├── VerifyUserContact.php
│       │   │   ├── ResendAuthChallenge.php
│       │   │   ├── LoginUser.php
│       │   │   ├── LogoutUser.php
│       │   │   ├── RequestPasswordReset.php
│       │   │   ├── ResetPassword.php
│       │   │   ├── ChangePassword.php
│       │   │   ├── UpdateProfile.php
│       │   │   └── RevokeUserTokens.php
│       │   ├── DTOs/
│       │   └── Services/
│       ├── Infrastructure/
│       │   ├── Notifications/
│       │   ├── Tokens/
│       │   └── Persistence/
│       ├── Presentation/Http/
│       │   ├── Controllers/
│       │   ├── Requests/
│       │   ├── Resources/
│       │   └── Routes/
│       ├── Database/Migrations/
│       ├── Tests/
│       │   ├── Unit/
│       │   ├── Feature/
│       │   ├── Security/
│       │   └── Architecture/
│       └── IdentityServiceProvider.php
└── Shared/
    ├── Application/
    ├── Domain/
    └── Infrastructure/
```

قواعد:
- Presentation → Application.
- Application → Domain + Contracts.
- Infrastructure ينفذ العقود.
- Domain لا يعرف HTTP أو Flutter أو مزود SMS.
- Identity لا يعتمد على Organizations أو Offers أو Transactions.
- لا تكرر User Model في Modules أخرى.
- لا تضع `idempotency_keys` داخل Identity؛ اجعلها Shared Infrastructure.
- لا تنشئ Interface لكل Class؛ أضف abstraction عند وجود حد خارجي أو بديل أو حاجة اختبار.

---

# 12. كيف تستخدم الذكاء الاصطناعي وتتعلم دون فقدان السيطرة؟

## الدور الصحيح
AI مساعد تحليل وتصميم وكتابة مسودات واختبارات ومراجعة. ليس مهندسًا مسؤولًا عن المنتج، ولا مصدر حقيقة وحيدًا، ولا بديلًا عن فهمك أو اختبارك.

**أنت صاحب القرار والمسؤول عن الدمج إلى main.**

## دورة العمل لكل Issue
```text
Understand
  -> Specify
  -> Design
  -> Ask AI for options / risks
  -> You approve decision
  -> AI drafts a small change
  -> Inspect every changed file
  -> Run tests / static analysis / security checks
  -> Ask AI to review the diff adversarially
  -> Fix findings and rerun
  -> Explain code in your own words
  -> Commit / Pull Request
```

لا تطلب من AI بناء Identity كاملًا في Prompt واحد.

## قبل كتابة الكود
كل Issue يجب أن تتضمن:
1. المشكلة.
2. السلوك المطلوب.
3. خارج النطاق.
4. Acceptance Criteria.
5. الجداول/العلاقات المتأثرة.
6. API Contract.
7. المخاطر الأمنية.
8. الاختبارات.
9. Dependencies.
10. ما لا يجب على AI تغييره.

## Prompt للتخطيط قبل التنفيذ
> أنت مراجع Backend Laravel لمشروع HASSAL. اقرأ الملفات التي سأحددها فقط. لا تكتب كودًا الآن. حلل المتطلبات وحدد الملفات المتوقع تعديلها، والجداول والعلاقات المتأثرة، والمخاطر الأمنية، والاختبارات المطلوبة، والقرارات التي تحتاج موافقتي. إذا وجدت تعارضًا مع المعمارية أو قاموس البيانات، أوقف التنفيذ واشرح التعارض. لا تفترض حقولًا أو جداول غير موجودة.

## Prompt لتنفيذ Issue صغيرة
> نفذ Issue [ID] فقط. لا تعدل ملفات خارج النطاق إلا إذا شرحت السبب أولًا. التزم بهيكل Modular Monolith وقرارات ADR. لا تضف Package أو Design Pattern دون مبرر. أضف اختبارات Unit/Feature/Security المناسبة. اشرح كل ملف تغير وكل قرار غير بديهي، ولا تدّع نجاح الاختبارات ما لم تشغلها وتعرض نتائجها.

## Prompt لمراجعة أمنية مستقلة
> راجع التغيير كمراجع أمني عدائي. لا تفترض صحة الكود. ابحث عن Authentication bypass, Authorization bypass, IDOR, Mass Assignment, Account Enumeration, Brute Force, OTP replay, Token leakage, Race Conditions, Missing transactions, SQL injection, unsafe logging, secret exposure. اذكر الملف والسطر والسيناريو والأثر والإصلاح. لا تعدل الكود قبل اعتمادي للنتائج.

## كيف تتعلم من كل تنفيذ؟
بعد إنهاء Feature، اطلب:
1. شرح Route → Request → Controller → Action → Model/DB.
2. لماذا وضع كل منطق في هذه الطبقة؟
3. ما البدائل ولماذا لم تختر؟
4. أخطر 3 أخطاء محتملة.
5. أسئلة اختبار لفهمك.
6. تمرين تعديل صغير دون عرض الحل مباشرة.

ثم أغلق المحادثة واشرح الكود بنفسك. إذا لم تستطع تفسير كل طبقة أو قيد أو اختبار، فلا تعتبر المهمة مكتملة.

## AI والاختبارات
اطلب اختبارات:
- Happy path.
- Invalid input.
- Boundary cases.
- Repeated/concurrent requests.
- Authorization failures.
- Expired/consumed challenge.
- Token revoked.
- Suspended account.
- Enumeration attempts.
- Rate limit exceeded.

راجع أن الاختبار يثبت القاعدة فعلاً، ولا يكرر افتراضًا خاطئًا من Implementation.

## ما لا ترسله إلى AI
- مفاتيح الإنتاج.
- كلمات مرور قواعد البيانات.
- OTP حقيقي أو Tokens حقيقية.
- بيانات مستخدمين حقيقية.
- `.env` الفعلي.
- نسخ احتياطية فيها بيانات شخصية.
- أسرار SMS/Email/Cloud.

استخدم بيانات وهمية ومفاتيح محلية مؤقتة، وراجع سياسة خصوصية الأداة.

## قرارات لا يغيرها AI دون موافقتك
- Migrations/Database schema.
- Authentication mechanism.
- Authorization model.
- API Contract.
- حالات الحساب.
- سياسة إبطال Tokens.
- Rate limits.
- Dependencies.
- حذف/إعادة تسمية جداول.
- إعدادات Production/CI/CD والأسرار.

## Git workflow
- Branch لكل Issue مثل `feature/identity-registration`.
- لا تعمل مباشرة على `main`.
- قبل التعديل راجع `git status`.
- بعد التعديل راجع `git diff` سطرًا بسطر.
- شغل الاختبارات والتحليل.
- اطلب من AI مراجعة Diff.
- افتح Pull Request حتى لو كنت المطور الوحيد.
- لا تدمج قبل CI ومراجعتك الشخصية.
- اكتب Commit Message واضحًا.

## سجل تعلم لكل Issue
أنشئ مثلًا `docs/learning/identity-issue-012.md` وسجل:
- ما المشكلة؟
- ما المفهوم الجديد؟
- ما الملفات التي تغيرت ولماذا؟
- ما الاختبار الذي يثبت السلوك؟
- ما الخطأ الذي اكتشفته؟
- ما اقتراح AI الذي رفضته ولماذا؟
- هل أستطيع إعادة تنفيذ جزء دون AI؟
- ما الذي لم أفهمه بعد؟

---

# 13. استراتيجية التعلم المتزامن مع الإنتاج

| نوع المهمة | دور AI | دورك |
|---|---|---|
| مفهوم جديد مثل Sanctum/Hashing | يشرح ويقارن ويعطي مثالًا صغيرًا | تفهم وتجرب المثال |
| Feature عادية | خطة ومسودة واختبارات | تراجع وتعدل وتختبر |
| Feature أمنية | بدائل ومخاطر واختبارات | تقرر التصميم وتراجع الحالات |
| Migration | مراجعة علاقات وقيود | تعتمد المخطط وتفحص SQL |
| Production Incident | تحليل Logs منزوعة الأسرار | تتحقق من الأدلة وتقرر |
| Refactoring | يقترح خيارات | تضمن عدم تغير السلوك |

نسبة الكود الذي كتبه الإنسان أو AI ليست معيار الجودة. المعيار: فهمك، الاختبارات، قدرتك على اكتشاف الخطأ وصيانة النظام.

قبل دمج PR يجب أن تجيب:
1. ما مسؤولية كل Class؟
2. لماذا وضعناه في هذه الطبقة؟
3. ما البيانات التي يقرأها ويكتبها؟
4. ماذا يحدث عند فشل العملية في منتصفها؟
5. ما الهجمات المحتملة؟
6. كيف يثبت الاختبار السلوك؟
7. كيف أصلح Migration أو بيانات خاطئة؟
8. كيف أراقب السلوك في Production؟

إذا لم تستطع، أوقف الدمج.

---

# 14. خطة التنفيذ المحددة

## المرحلة 0 — قرار المصادقة
- [ ] إنشاء ADR-001.
- [ ] اعتماد Sanctum PAT للـ Flutter.
- [ ] توثيق عدم استخدام JWT في MVP.
- [ ] توثيق Session/Cookie كمسار ويب مستقبلي.
- [ ] تحديد عمر Token وسياسة الإبطال.
- [ ] مراجعة users وuser_contacts.
- [ ] اعتماد user_auth_challenges أو Password Broker.

**القبول:** القرار موثق ومتفق عليه بين Backend وFlutter.

## المرحلة 1 — Database & Module Foundation
- [ ] تجهيز Identity Module.
- [ ] User وUserContact Models.
- [ ] Migrations والقيود والفهارس.
- [ ] إعداد Sanctum حسب Laravel version.
- [ ] Migration الرسمية لـ personal_access_tokens.
- [ ] Migration لـ user_auth_challenges إذا اعتمد.
- [ ] Factories/Seeders وهمية.
- [ ] اختبارات العلاقات والقيود.

**القبول:** يمكن إنشاء قاعدة فارغة من migrations دون خطوات مخفية.

## المرحلة 2 — Registration & Verification
- [ ] Register Request/DTO/Action.
- [ ] تطبيع الهاتف/البريد.
- [ ] منع التكرار.
- [ ] إنشاء الحساب Pending.
- [ ] إنشاء UserContact.
- [ ] إصدار Challenge Hash.
- [ ] إرسال الإشعار عبر Queue/Adapter.
- [ ] Verify Contact.
- [ ] Resend Challenge.
- [ ] Rate Limits.
- [ ] اختبارات OTP/Replay/Expiry/Enumeration.

**القبول:** لا يتفعل الحساب دون تحقق صحيح، ولا يستخدم التحدي مرتين.

## المرحلة 3 — Sanctum Authentication
- [ ] Login Request/Action.
- [ ] التحقق من status وverified state.
- [ ] إصدار Sanctum Token.
- [ ] إرجاع الرمز مرة واحدة.
- [ ] `auth:sanctum` على المسارات المحمية.
- [ ] Logout وإبطال الرمز.
- [ ] إبطال الرموز عند التعليق/تغيير كلمة المرور.
- [ ] سياسة انتهاء Token.
- [ ] اختبارات إعادة استخدام الرمز بعد الإبطال.

**القبول:** الرمز الملغى لا يعمل والحساب المعلق لا يصدر له رمز.

## المرحلة 4 — Password Lifecycle
- [ ] Forgot Password.
- [ ] Reset Password.
- [ ] Change Password.
- [ ] إعادة التحقق للعمليات الحساسة.
- [ ] إبطال الاعتمادات القديمة.
- [ ] إشعار نجاح التغيير.
- [ ] اختبارات Enumeration/Replay/Expiry.

**القبول:** لا تتغير كلمة المرور دون إثبات امتلاك قناة الاستعادة أو كلمة المرور الحالية.

## المرحلة 5 — Profile & Contact
- [ ] GET `/me`.
- [ ] PATCH `/me/profile`.
- [ ] بدء تغيير وسيلة الاتصال.
- [ ] تحقق الوسيلة الجديدة.
- [ ] تعيينها أساسية بعد التحقق.
- [ ] إبطال التحقق السابق عند تغيير القيمة.
- [ ] منع Mass Assignment.
- [ ] اختبارات الحقول المحمية.

**القبول:** لا يستطيع العميل تعديل status أو verified_at أو password_hash أو last_login_at.

## المرحلة 6 — Production Hardening
- [ ] Rate Limits على Redis.
- [ ] Trusted Proxies.
- [ ] HTTPS.
- [ ] Secure Storage في Flutter.
- [ ] Audit/Security Events.
- [ ] Logs منزوعة الأسرار.
- [ ] Monitoring لـ 401/403/429 وفشل التحقق.
- [ ] OpenAPI.
- [ ] CI: Tests + Pint + Static Analysis + Dependency Audit.
- [ ] اختبار migrations من قاعدة فارغة.
- [ ] مراجعة أمنية.
- [ ] اختبار النسخ الاحتياطي والاستعادة.

**القبول:** الوظائف الحرجة والاختبارات الأمنية وCI ناجحة ولا توجد أسرار مكشوفة.

---

# 15. API Contract

| Method | Endpoint | Auth | الوظيفة |
|---|---|---|---|
| POST | `/api/v1/auth/register` | Guest | إنشاء حساب |
| POST | `/api/v1/auth/verify-contact` | Challenge | التحقق |
| POST | `/api/v1/auth/resend-challenge` | Guest | إعادة الإرسال |
| POST | `/api/v1/auth/login` | Guest | إصدار Sanctum Token |
| POST | `/api/v1/auth/logout` | Sanctum | إبطال الرمز الحالي |
| POST | `/api/v1/auth/forgot-password` | Guest | طلب الاستعادة |
| POST | `/api/v1/auth/reset-password` | Challenge | إعادة تعيين كلمة المرور |
| POST | `/api/v1/auth/change-password` | Sanctum | تغيير كلمة المرور |
| GET | `/api/v1/me` | Sanctum | الحساب الحالي |
| PATCH | `/api/v1/me/profile` | Sanctum | تحديث المسموح |
| POST | `/api/v1/me/contacts` | Sanctum | إضافة وسيلة اتصال |
| POST | `/api/v1/me/contacts/{contact}/verify` | Challenge | التحقق |
| POST | `/api/v1/me/contacts/{contact}/make-primary` | Sanctum + Verified | تعيين أساسي |
| DELETE | `/api/v1/me/contacts/{contact}` | Sanctum | حذف قناة غير أساسية وفق السياسة |

لا تسمح للعميل بإرسال `user_id` لتحديد صاحب العملية؛ استخرج المستخدم من `$request->user()` بعد المصادقة.

---

# 16. Definition of Done

## البيانات
- [ ] users مطابق لقاموس V2.1.
- [ ] user_contacts بعلاقات وقيود صحيحة.
- [ ] مصدر حقيقة الاتصال موثق.
- [ ] user_auth_challenges موجود إذا كان مطلوبًا.
- [ ] idempotency_keys في Shared Infrastructure.
- [ ] personal_access_tokens من Migration Sanctum الرسمية.
- [ ] لا توجد أعمدة مكررة أو مصادر حقيقة متعارضة.

## المصادقة
- [ ] Sanctum PAT يعمل مع Flutter.
- [ ] لا يوجد JWT غير مطلوب.
- [ ] Logout يبطل Token على الخادم.
- [ ] التعليق يمنع المصادقة.
- [ ] تغيير كلمة المرور يبطل الرموز وفق السياسة.
- [ ] لا تستخدم Cookie لمصادقة Flutter.
- [ ] Session/Cookie للويب موثقة كمسار منفصل.

## الأمن
- [ ] Hash لكلمات المرور.
- [ ] Hash لرموز التحقق والاستعادة.
- [ ] انتهاء ومحاولات محدودة.
- [ ] Rate Limits موزعة في الإنتاج عند تعدد Instances.
- [ ] لا Account Enumeration.
- [ ] لا أسرار في Logs/Responses.
- [ ] HTTPS.
- [ ] Token محفوظ في Secure Storage.
- [ ] اختبارات IDOR/Mass Assignment/Replay/Brute Force.

## هندسة البرمجيات
- [ ] Controllers رفيعة.
- [ ] Use Cases واضحة.
- [ ] لا اعتماد دائري.
- [ ] Unit/Feature/Security tests.
- [ ] CI ناجح.
- [ ] OpenAPI محدث.
- [ ] ADRs للقرارات.
- [ ] كل Diff مراجع قبل الدمج.
- [ ] تستطيع شرح كل Feature بنفسك.

---

# 17. مراجع رسمية

- Laravel 13 Authentication: https://laravel.com/docs/13.x/authentication
- Laravel 13 Sanctum: https://laravel.com/docs/13.x/sanctum
- Laravel Rate Limiting: https://laravel.com/docs/13.x/rate-limiting
- Laravel Notifications: https://laravel.com/docs/13.x/notifications
- OWASP JWT Cheat Sheet: https://cheatsheetseries.owasp.org/cheatsheets/JSON_Web_Token_Cheat_Sheet.html
- OWASP Session Management: https://cheatsheetseries.owasp.org/cheatsheets/Session_Management_Cheat_Sheet.html
- OWASP Mobile Security: https://cheatsheetseries.owasp.org/cheatsheets/Mobile_Application_Security_Cheat_Sheet.html

راجع الوثائق المطابقة لإصدار Laravel المثبت، ولا تنسخ أمثلة إصدار قديم دون تحقق.

---

# 18. القرار التنفيذي النهائي

1. **المصادقة:** Sanctum Personal Access Tokens للـ Flutter في MVP. لا JWT الآن.
2. **Session/Cookie:** لا تحتاجها لمصادقة Flutter؛ استخدمها مستقبلًا لواجهة ويب SPA عبر Sanctum Stateful Authentication.
3. **Backend:** نفذ وظائف Identity API كاملة، مع تفعيل MVP أولًا.
4. **قاعدة البيانات:** ابدأ من `users` و`user_contacts` في V2.1. أضف `user_auth_challenges` عند اعتماد OTP مخصص. استخدم Migration Sanctum الرسمية لـ `personal_access_tokens`. لا تنشئ `sessions` لمجرد أن التطبيق Flutter.
5. **Idempotency:** بنية مشتركة وليست ملكًا حصريًا للهوية.
6. **AI:** مساعد تخطيط ومسودات واختبارات ومراجعة؛ ليس صاحب قرار. نفذ Issue صغيرة، راجع Diff، شغل الاختبارات، واشرح الكود قبل الدمج.
7. **الانتقال:** بعد Definition of Done انتقل إلى Geography ثم Organizations ثم Memberships ثم Authorization.

الهدف ليس كتابة كود بسرعة بمساعدة AI؛ الهدف بناء Backend إنتاجي تستطيع فهمه وتشغيله وتأمينه وصيانته وتطويره دون اعتماد دائم على الأداة التي ساعدتك في كتابته.
