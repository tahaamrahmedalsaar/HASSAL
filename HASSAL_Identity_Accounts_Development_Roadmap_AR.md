# HASSAL — خطة تنفيذ Identity & Accounts خطوة بخطوة
## دليل التطوير العملي، هيكل الملفات، قاعدة البيانات، الفهارس والاختبارات

**الإصدار:** 1.0 | **التاريخ:** 5 ديسمبر 2026  
**النطاق:** Backend فقط — Laravel Modular Monolith + MySQL 8 / InnoDB + JSON API  
**مرجع البيانات:** `HASSAL_Database_Dictionary_V2.1_AR.md`  
**مرجع البنية:** `HASSAL_Identity_Accounts_Architecture_AI_Database_Guide_AR.md`

---

# 0. كيف تستخدم هذا الدليل؟

هذا الدليل يحول نظام **Identity & Accounts** إلى مهام صغيرة. لا تنتقل إلى المهمة التالية لمجرد أنك كتبت الكود؛ انتقل بعد تنفيذ شروط القبول والاختبارات.

## ما الذي ستبنيه؟

1. إنشاء حساب شخص طبيعي.
2. التحقق من وسيلة اتصال واحدة على الأقل وفق قناة الإطلاق.
3. تسجيل الدخول وإصدار Sanctum Personal Access Token.
4. استخدام الرمز للوصول إلى مسار محمي يعرض الحساب الحالي.
5. تسجيل الخروج وإبطال الرمز على الخادم.
6. استعادة كلمة المرور وتغييرها.
7. عرض الملف الشخصي وتحديث الحقول المسموحة.
8. إضافة/تغيير وسيلة اتصال وفق سياسة تحقق.

**خارج النطاق الآن:** المنشآت، العضويات، أدوار المنشآت، صلاحيات الأعضاء، توثيق المنشأة، المنتجات، العروض والمطابقة.

## تعريف الإنجاز النهائي

```text
Register
  -> Contact Verification
  -> Login
  -> Receive Sanctum Token
  -> GET /me باستخدام Bearer Token
  -> PATCH /me/profile
  -> Logout
  -> إعادة استخدام الرمز الملغى تفشل
```

ويجب أن تنجح اختبارات كلمة المرور، انتهاء التحقق، تكرار الطلبات، الحساب المعلق ومحاولات تجاوز الصلاحيات.

# 1. قواعد ملزمة أثناء التنفيذ

1. قاموس V2.1 هو مرجع أسماء جداول المجال ومسؤولياتها. لا تغير اسم جدول أو تضف/تحذف عمودًا دون توثيق واعتماد.
2. القاموس يصف نفسه بأنه مواصفة منطقية مقترحة قبل DDL/Migrations؛ لذلك الأنواع والقيود غير المحسومة تحتاج اعتمادًا قبل تثبيتها.
3. جداول الهوية الأصلية في القاموس: `users`, `user_contacts`, `idempotency_keys`.
4. `idempotency_keys` بنية مشتركة Shared Infrastructure، وليس ملكًا حصريًا لـ Identity.
5. `personal_access_tokens` جدول تقني تنشئه Migration Sanctum الرسمية، وليس جدول مجال في قاموس V2.1.
6. `user_auth_challenges` إضافة مقترحة في دليل Identity وليست من الجداول الثلاثة الأصلية. لا تنشئه قبل اعتماد OTP/Challenge مخصص.
7. لا تنشئ `sessions` لمجرد أن تطبيق Flutter موجود. مصادقة Flutter في MVP عبر Sanctum PAT.
8. لا تستخدم JWT في MVP. يرسل Flutter الرمز في `Authorization: Bearer <token>`.
9. لا تخزن كلمة مرور أو OTP أو Token خامًا في قاعدة البيانات أو Logs.
10. لا تضع قواعد المجال في Controllers.
11. لا تنشئ Trigger لمجرد أن MySQL يسمح بذلك. لا يوجد Trigger مخصص مطلوب حاليًا لجداول Identity.
12. نفذ Issue واحدة في كل مرة، وراجع كل Diff واختبار.

# 2. المرحلة صفر — قرارات ما قبل الكود

## المهمة 0.1 — تثبيت إصدارات الأدوات

نفذ داخل مجلد المشروع:

```bash
php -v
composer -V
php artisan --version
```

ومن MySQL:

```sql
SELECT VERSION();
```

سجل النتائج في `docs/architecture/stack.md`. استخدم وثائق Laravel المطابقة للإصدار الفعلي، لا تفترض أن أمثلة إصدار آخر تنطبق تلقائيًا.

**القبول:** الإصدارات موثقة، والتطبيق يعمل، و`php artisan about` لا يعرض أخطاء حرجة.

## المهمة 0.2 — Git وفروع العمل

1. تأكد أن `.env` غير متعقب.
2. راجع `.gitignore` للأسرار وLogs وCache.
3. أنشئ فرعًا:
   ```bash
   git switch -c chore/identity-foundation
   ```
4. لا تعمل مباشرة على `main`.
5. أنشئ Commit أولًا للتوثيق والهيكل فقط.

**القبول:** لا يظهر `.env` ضمن الملفات المعدة للإضافة، وكل مهمة لها Issue/Branch واضح.

## المهمة 0.3 — ADR-001 للمصادقة

**الملف:** `docs/architecture/ADR-001-authentication-mechanism.md`

وثق:
- Flutter يتصل بـ Laravel JSON API.
- القرار: Sanctum Personal Access Tokens.
- الإرسال: Bearer Token في Authorization Header.
- التخزين في Flutter: Secure Storage / Android Keystore.
- لا JWT في MVP.
- لا Session/Cookie لمصادقة Flutter.
- Session/Cookie يمكن بحثها لاحقًا لواجهة ويب SPA مع Sanctum Stateful Authentication.
- Passport لا يضاف إلا عند حاجة OAuth2 حقيقية.
- سياسة إبطال Token عند Logout وتعليق الحساب وتغيير كلمة المرور.
- مدة صلاحية Token والسبب وراء اختيارها.

**القبول:** يستطيع مطور Flutter فهم المصادقة من ADR وحده.

## المهمة 0.4 — حسم قناة التحقق

اختر قناة قابلة للتشغيل فعلًا في سوق الإطلاق: بريد أو هاتف/SMS أو قناة أخرى معتمدة. لا تفترض توافر SMS أو تكلفتها قبل اختبار المزود والتغطية.

وثق القرار في `docs/architecture/ADR-002-contact-verification.md`.

اختر مسار استعادة كلمة المرور:
- Password Broker للبريد فقط؛ أو
- `user_auth_challenges` للتحقق/الاستعادة المخصصة؛ أو
- الفصل بين الاثنين بمسؤوليات موثقة.

لا تنشئ نظامي استعادة متداخلين دون سبب.

**القبول:** القناة ومزود الإرسال أو بديل التطوير المحلي محددان، ولا توجد أسرار مزود في Git.

# 3. المرحلة الأولى — إعداد Laravel وقاعدة البيانات

## المهمة 1.1 — التحقق من تطبيق Laravel

إذا كان Backend موجودًا، افحصه ولا تنشئ مشروعًا جديدًا:

```bash
php artisan --version
php artisan route:list
php artisan migrate:status
```

تأكد من إعدادات البيئة المحلية ومن وجود APP_KEY. لا تترك `APP_DEBUG=true` في الإنتاج.

**القبول:** التطبيق يعمل محليًا ولا توجد أخطاء إعداد.

## المهمة 1.2 — إعداد MySQL

المعيار في قاموس V2.1: MySQL 8.0.16+ / InnoDB / utf8mb4.

اضبط إعدادات `.env` محليًا، ولا تضع بيانات الاتصال في Git. تحقق من اتصال Laravel باستخدام `php artisan migrate:status`.

**القبول:** Laravel يتصل بقاعدة تطوير منفصلة عن أي قاعدة إنتاج.

## المهمة 1.3 — تثبيت Sanctum

1. اقرأ وثائق Sanctum للإصدار المثبت.
2. ثبت الحزمة/نفذ أمر التثبيت الموصى به.
3. انشر Migration الرسمية إذا لم ينشئها أمر التثبيت.
4. راجع Migration قبل تشغيلها.
5. لا تنشئ `personal_access_tokens` يدويًا.
6. فعّل إعدادات API المطلوبة في إصدار Laravel لديك.

**القبول:** Migration Sanctum الرسمية موجودة، وتعمل دون Migration مكررة.

# 4. المرحلة الثانية — هيكل الملفات

## 4.1 الهيكل المستهدف

```text
app/
├── Modules/
│   └── Identity/
│       ├── Domain/
│       │   ├── Models/
│       │   │   ├── User.php
│       │   │   ├── UserContact.php
│       │   │   └── UserAuthChallenge.php        # عند اعتماد Challenge
│       │   ├── Enums/
│       │   │   ├── UserStatus.php
│       │   │   ├── UserContactType.php
│       │   │   └── AuthChallengePurpose.php     # عند اعتماد Challenge
│       │   ├── Events/
│       │   │   ├── UserRegistered.php
│       │   │   └── UserContactVerified.php
│       │   ├── Exceptions/
│       │   │   └── InvalidAuthChallenge.php
│       │   └── Contracts/
│       │       └── ContactVerificationSender.php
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
│       │   │   ├── RegisterUserData.php
│       │   │   ├── LoginUserData.php
│       │   │   └── UpdateProfileData.php
│       │   └── Services/
│       │       ├── ContactNormalizer.php
│       │       └── AuthChallengeService.php
│       ├── Infrastructure/
│       │   ├── Notifications/
│       │   │   ├── LaravelContactVerificationSender.php
│       │   │   └── Notifications/VerifyContactNotification.php
│       │   ├── Tokens/SanctumTokenIssuer.php
│       │   └── Persistence/EloquentUserRepository.php
│       ├── Presentation/
│       │   └── Http/
│       │       ├── Controllers/
│       │       │   ├── AuthController.php
│       │       │   └── ProfileController.php
│       │       ├── Requests/
│       │       │   ├── RegisterRequest.php
│       │       │   ├── VerifyContactRequest.php
│       │       │   ├── ResendChallengeRequest.php
│       │       │   ├── LoginRequest.php
│       │       │   ├── ForgotPasswordRequest.php
│       │       │   ├── ResetPasswordRequest.php
│       │       │   ├── ChangePasswordRequest.php
│       │       │   └── UpdateProfileRequest.php
│       │       ├── Resources/UserResource.php
│       │       └── Routes/api.php
│       ├── Database/
│       │   ├── Migrations/
│       │   │   ├── create_users_table.php
│       │   │   └── create_user_contacts_table.php
│       │   └── Seeders/IdentityDemoSeeder.php
│       ├── Tests/
│       │   ├── Unit/
│       │   │   ├── ContactNormalizerTest.php
│       │   │   └── AuthChallengeServiceTest.php
│       │   ├── Feature/
│       │   │   ├── RegistrationTest.php
│       │   │   ├── ContactVerificationTest.php
│       │   │   ├── LoginTest.php
│       │   │   ├── LogoutTest.php
│       │   │   ├── PasswordLifecycleTest.php
│       │   │   └── ProfileTest.php
│       │   ├── Security/
│       │   │   ├── AuthenticationAbuseTest.php
│       │   │   └── ProfileMassAssignmentTest.php
│       │   └── Architecture/IdentityBoundariesTest.php
│       └── IdentityServiceProvider.php
└── Shared/
    ├── Application/Idempotency/ExecuteIdempotentRequest.php
    ├── Domain/Idempotency/IdempotencyResult.php
    └── Infrastructure/Persistence/Migrations/create_idempotency_keys_table.php

routes/api.php

docs/
├── architecture/
│   ├── ADR-001-authentication-mechanism.md
│   ├── ADR-002-contact-verification.md
│   ├── stack.md
│   └── identity-erd.md
├── api/identity-openapi.yaml
└── learning/identity-issue-XXX.md
```

**لا تنشئ كل الملفات الفارغة من البداية.** أنشئ الملف عندما تصل إلى المهمة التي تحتاجه. `EloquentUserRepository` أو Events أو Interfaces اختيارية إذا لم توجد فائدة فعلية.

## 4.2 ماذا تكتب في كل مجلد وملف؟

### Domain
- `Models/User.php`: نموذج الشخص وعلاقاته، إعدادات Hash وSanctum، وإخفاء الحقول الحساسة. لا يرسل SMS ولا يعرف HTTP.
- `Models/UserContact.php`: قناة اتصال المستخدم، نوعها وقيمتها وحالة تحققها وهل هي أساسية.
- `Models/UserAuthChallenge.php`: نموذج Challenge فقط إذا اعتمدت الجدول.
- `Enums/UserStatus.php`: حالات الحساب المعتمدة مثل PENDING_VERIFICATION وACTIVE وSUSPENDED وCLOSED إذا اعتمدتها.
- `Enums/UserContactType.php`: PHONE وEMAIL أو القيم المعتمدة.
- `Enums/AuthChallengePurpose.php`: VERIFY_CONTACT وPASSWORD_RESET وCHANGE_CONTACT عند اعتماد Challenge.
- `Events/UserRegistered.php`: حدث داخلي بعد التسجيل الناجح إذا احتجت مستهلكًا له.
- `Events/UserContactVerified.php`: حدث داخلي بعد نجاح التحقق.
- `Exceptions/InvalidAuthChallenge.php`: خطأ Challenge غير صالح/منتهي/مستهلك، يحول لاستجابة آمنة.
- `Contracts/ContactVerificationSender.php`: عقد إرسال تحقق لا يعرف مزود SMS/Email.

### Application
- `Actions/RegisterUser.php`: إنشاء User وContact وطلب التحقق.
- `Actions/VerifyUserContact.php`: التحقق واستهلاك Challenge وتحديث الحالة.
- `Actions/ResendAuthChallenge.php`: إعادة الإرسال مع Rate Limit.
- `Actions/LoginUser.php`: التحقق من كلمة المرور والحالة وإصدار Token.
- `Actions/LogoutUser.php`: إبطال Token الحالي.
- `Actions/RequestPasswordReset.php`: طلب استعادة دون كشف وجود الحساب.
- `Actions/ResetPassword.php`: إعادة تعيين كلمة المرور بإثبات صالح.
- `Actions/ChangePassword.php`: تغيير كلمة المرور بعد التحقق من الحالية.
- `Actions/UpdateProfile.php`: تحديث الحقول المسموح بها.
- `Actions/RevokeUserTokens.php`: إبطال Tokens وفق السياسة.
- `DTOs/*`: بيانات نظيفة تمر إلى Actions، وليست نسخة من HTTP Request.
- `Services/ContactNormalizer.php`: تطبيع البريد والهاتف قبل التخزين والمقارنة.
- `Services/AuthChallengeService.php`: توليد الرمز وHash والانتهاء والمحاولات.

### Infrastructure
- `Notifications/LaravelContactVerificationSender.php`: تنفيذ عقد الإرسال باستخدام Laravel Notifications أو مزود معتمد.
- `Notifications/VerifyContactNotification.php`: محتوى رسالة/رابط التحقق؛ لا تطبع OTP في Logs الإنتاج.
- `Tokens/SanctumTokenIssuer.php`: إصدار Sanctum Token وتحديد اسمه وAbilities ومدة صلاحيته.
- `Persistence/EloquentUserRepository.php`: أضفه فقط إذا كان فصل الوصول للبيانات مفيدًا؛ لا تنشئ Repository شكليًا يكرر Eloquent.

### Presentation
- `Controllers/AuthController.php`: يستقبل HTTP Requests ويستدعي Actions.
- `Controllers/ProfileController.php`: GET/PATCH لملف المستخدم الحالي.
- `Requests/*`: Validation وAllow-list للمدخلات. امنع تمرير status وverified_at وlast_login_at وpassword_hash.
- `Resources/UserResource.php`: يحدد JSON المسموح إرجاعه؛ يخفي Hash وبيانات الاعتماد.
- `Routes/api.php`: مسارات Identity بإصدار API مثل `/api/v1`.

### Database
- `Migrations/create_users_table.php`: جدول الشخص.
- `Migrations/create_user_contacts_table.php`: قنوات اتصال الشخص.
- Migration Sanctum تبقى في موقعها الرسمي الذي تنشئه الحزمة.
- Migration `idempotency_keys` ضمن Shared وليس Identity.
- `Seeders/IdentityDemoSeeder.php`: بيانات وهمية محلية فقط.

### Tests
- `Unit`: دوال مستقلة مثل التطبيع والتحقق من Challenge.
- `Feature`: تدفق HTTP كامل حتى قاعدة البيانات.
- `Security`: إساءة الاستخدام وMass Assignment وReplay وBrute Force.
- `Architecture`: حدود Modules ومنع الاعتماد الدائري.

### `IdentityServiceProvider.php`
يسجل Routes/Bindings/Events الخاصة بالوحدة إذا كانت بنية Laravel تحتاج ذلك. اتبع آلية التسجيل الفعلية لإصدار Laravel المثبت.

### Shared
- `ExecuteIdempotentRequest.php`: تنفيذ Idempotency المشترك.
- `IdempotencyResult.php`: نتيجة موحدة عند الحاجة.
- `create_idempotency_keys_table.php`: Migration جدول Idempotency.
لا تجعل Shared يعتمد على Identity.


# 5. المرحلة الثالثة — تصميم قاعدة البيانات

## 5.1 الجداول الداخلة في النطاق

| الجدول | التصنيف | التنفيذ | المصدر |
|---|---|---|---|
| `users` | مجال Identity | نعم | قاموس V2.1 |
| `user_contacts` | مجال Identity | نعم | قاموس V2.1 |
| `idempotency_keys` | Shared Infrastructure | عند اعتماد العمليات الحساسة | قاموس V2.1 |
| `personal_access_tokens` | جدول Sanctum تقني | نعم مع Sanctum | Migration الحزمة |
| `user_auth_challenges` | إضافة مقترحة | فقط إذا اعتمدت OTP مخصصًا | دليل Identity وليس من جداول القاموس الأصلية |
| `password_reset_tokens` | تقني اختياري | حسب Password Broker | Laravel |
| `sessions` | تقني اختياري | لا لمصادقة Flutter PAT | Laravel Session |

## 5.2 `users`

**المسؤولية في القاموس:** حساب الشخص.  
**أعمدة القاموس:** `public_id, name, email?, phone_e164?, password_hash, status, verified_at?, last_login_at?`  
ويضاف وفق المعيار العام: `id`, `created_at`, `updated_at`.

| الحقل | النوع المقترح | NULL | الغرض |
|---|---|---:|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT | لا | PK داخلي؛ لا تعرضه كمعرف عام. |
| `public_id` | CHAR(26) | لا | ULID عام؛ UNIQUE. |
| `name` | VARCHAR(150) | لا | اسم الشخص. |
| `email` | VARCHAR(254) | نعم | بريد الدخول إن كان ضمن قناة الإطلاق. |
| `phone_e164` | VARCHAR(20) | نعم | هاتف بصيغة E.164 إن كان ضمن قناة الإطلاق. |
| `password_hash` | VARCHAR(255) | لا | Hash تنتجه Laravel Hash، لا كلمة المرور الخام. |
| `status` | VARCHAR(30) | لا | حالة الحساب؛ قيم Allow-list بعد اعتمادها. |
| `verified_at` | DATETIME(6) | نعم | وقت تحقق وسيلة الدخول الأساسية وفق السياسة. |
| `last_login_at` | DATETIME(6) | نعم | آخر دخول ناجح. |
| `created_at` | DATETIME(6) | لا | وقت الإنشاء UTC. |
| `updated_at` | DATETIME(6) | لا | آخر تحديث UTC. |

**ملاحظات:**
- القاموس يضع `email?` و`phone_e164?` في `users` ويضيف `user_contacts`. لا تتركهما مصدرين متنافسين.
- دليل Identity السابق يقترح في MVP اعتبار بيانات الدخول الأساسية في `users` مع مزامنتها مع `user_contacts`. وثق ذلك في ADR.
- لا تضف `role`, `organization_id`, `is_seller`, `is_buyer` إلى `users`.
- لا تسمح للعميل بتعديل `status`, `verified_at`, `last_login_at`, `password_hash`.
- لا تحذف مستخدمًا له بيانات تجارية حذفًا صلبًا.

## 5.3 `user_contacts`

**المسؤولية:** قنوات اتصال المستخدم.  
**أعمدة القاموس:** `user_id FK, type, value, is_primary, verified_at?`  
ويضاف: `id`, `created_at`, `updated_at`.

| الحقل | النوع المقترح | NULL | الغرض |
|---|---|---:|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT | لا | PK. |
| `user_id` | BIGINT UNSIGNED | لا | FK إلى `users.id`. |
| `type` | VARCHAR(20) | لا | PHONE أو EMAIL وفق Allow-list. |
| `value` | VARCHAR(254) | لا | القيمة بعد التطبيع؛ الهاتف E.164 والبريد وفق سياسة موحدة. |
| `is_primary` | BOOLEAN | لا | هل هذه قناة المستخدم الأساسية؟ |
| `verified_at` | DATETIME(6) | نعم | وقت تحقق هذه القناة. |
| `created_at` | DATETIME(6) | لا | وقت الإضافة UTC. |
| `updated_at` | DATETIME(6) | لا | آخر تحديث UTC. |

**قيود المجال:**
- FK إلى `users`.
- لا تسمح بتكرار وسيلة اتصال بين حسابين إذا كانت هذه سياسة المنتج.
- تغيير `value` يبطل `verified_at` السابق.
- لا تجعل قناة غير موثقة وسيلة دخول أساسية.
- قناة أساسية فعالة واحدة لكل مستخدم وفق السياسة المعتمدة.

## 5.4 `idempotency_keys` — Shared Infrastructure

**أعمدة القاموس:**  
`scope_type, scope_id, operation, key, request_hash, status, response_code?, response_json?, expires_at`  
ويضاف: `id`, `created_at`, `updated_at`.

| الحقل | النوع المقترح | NULL | الغرض |
|---|---|---:|---|
| `id` | BIGINT UNSIGNED | لا | PK. |
| `scope_type` | VARCHAR(50) | لا | USER / ORGANIZATION / SYSTEM وفق Allow-list. |
| `scope_id` | BIGINT UNSIGNED | لا | معرف النطاق؛ polymorphic وليس FK ثابتًا. |
| `operation` | VARCHAR(100) | لا | اسم العملية المنطقية. |
| `key` | VARCHAR(100) | لا | مفتاح العملية الذي يولده العميل، وليس سر مصادقة. |
| `request_hash` | CHAR(64) | لا | SHA-256 للطلب المعياري. |
| `status` | VARCHAR(20) | لا | PROCESSING / COMPLETED / FAILED وفق سياسة التنفيذ. |
| `response_code` | SMALLINT UNSIGNED | نعم | HTTP status الأصلي. |
| `response_json` | JSON | نعم | النتيجة المعادة عند تكرار الطلب؛ لا تخزن أسرارًا. |
| `expires_at` | DATETIME(6) | لا | نهاية الاحتفاظ بالمفتاح. |
| `created_at` | DATETIME(6) | لا | وقت الإنشاء. |
| `updated_at` | DATETIME(6) | لا | آخر تحديث. |

**Unique المقترح في القاموس:**  
`UNIQUE(scope_type, scope_id, operation, key)`

قواعد التنفيذ:
- نفس المفتاح + نفس `request_hash`: أعد النتيجة الأصلية.
- نفس المفتاح + Payload مختلف: ارفض.
- Idempotency لا تستبدل Unique Constraints أو Transactions أو Row Locks.
- لا تحتاج كل GET إلى مفتاح.
- لا تربط `scope_id` بجدول users فقط؛ لأنه polymorphic.

## 5.5 `personal_access_tokens`

استخدم Migration Sanctum الرسمية، ولا تنشئ جدولًا يدويًا. راجع Migration الفعلية للإصدار المثبت. غالبًا تتضمن `id`, `tokenable_type`, `tokenable_id`, `name`, `token`, `abilities`, `last_used_at`, `expires_at` عند دعمها، وtimestamps.

العلاقة Polymorphic؛ لا تضف FK زائفًا إلى `tokenable_id`. لا تعرض Hash المخزن أو Token الخام في Logs. الرمز الخام يعاد للعميل مرة واحدة عند الإصدار.

## 5.6 `user_auth_challenges` — جدول اختياري مشروط بالاعتماد

هذا الجدول إضافة مقترحة وليس من جداول الهوية الثلاثة الأصلية في القاموس.

| الحقل | النوع المقترح | NULL | الغرض |
|---|---|---:|---|
| `id` | BIGINT UNSIGNED | لا | PK. |
| `user_id` | BIGINT UNSIGNED | لا | FK إلى users. |
| `user_contact_id` | BIGINT UNSIGNED | نعم | FK إلى user_contacts؛ يفضل ربطه بالقناة. |
| `purpose` | VARCHAR(30) | لا | VERIFY_CONTACT / PASSWORD_RESET / CHANGE_CONTACT. |
| `token_hash` | CHAR(64) | لا | Hash للرمز، لا OTP الخام. |
| `expires_at` | DATETIME(6) | لا | انتهاء الصلاحية. |
| `consumed_at` | DATETIME(6) | نعم | وقت الاستهلاك. |
| `attempts` | SMALLINT UNSIGNED | لا | عدد المحاولات. |
| `max_attempts` | SMALLINT UNSIGNED | لا | الحد الأعلى. |
| `created_at` | DATETIME(6) | لا | وقت الإنشاء. |

الضوابط: مولد عشوائي تشفيري، Hash فقط، انتهاء واستخدام مرة واحدة، محاولات محدودة، ربط بالمستخدم والقناة والغرض، وعدم تسجيل الرمز في Logs.

---

# 6. الفهارس والقيود

> القاموس يحدد قيود المجال ولا يسرد كل أسماء الفهارس التنفيذية. ما يلي تحويل تنفيذي مقترح يحتاج مراجعة SQL النهائي مع MySQL الفعلي.

## 6.1 `users`

| الاسم | النوع | الأعمدة | السبب |
|---|---|---|---|
| PRIMARY | PK | `id` | المفتاح الداخلي. |
| `users_public_id_unique` | UNIQUE | `public_id` | تفرد ULID العام. |
| `users_email_unique` | UNIQUE | `email` | منع تكرار البريد عند استخدامه. |
| `users_phone_e164_unique` | UNIQUE | `phone_e164` | منع تكرار الهاتف عند استخدامه. |
| `users_status_index` | INDEX اختياري | `status` | أضفه إذا وجدت استعلامات تشغيلية فعلية عليه. |

MySQL يسمح بعدة NULL في UNIQUE؛ وهذا مناسب للبريد/الهاتف الاختياريين. لكن يجب تطبيع القيمة قبل التخزين حتى لا توجد صيغ مختلفة للوسيلة نفسها.

## 6.2 `user_contacts`

| الاسم | النوع | الأعمدة | السبب |
|---|---|---|---|
| PRIMARY | PK | `id` | المفتاح الأساسي. |
| `user_contacts_user_id_index` | INDEX | `user_id` | جلب قنوات المستخدم. |
| `user_contacts_type_value_unique` | UNIQUE | `type, value` | منع تكرار وسيلة الاتصال وفق سياسة التفرد. |
| `user_contacts_user_primary_index` | INDEX | `user_id, is_primary` | استعلام القناة الأساسية. |
| `user_contacts_verified_index` | INDEX اختياري | `verified_at` | فقط إذا توجد استعلامات فعلية على التحقق. |

**قيد قناة أساسية واحدة:** لا تستخدم `UNIQUE(user_id, is_primary)` مباشرة؛ لأنه سيمنع وجود أكثر من قناة غير أساسية أيضًا. اختر:
1. Generated nullable column مثل `primary_user_id = IF(is_primary = 1, user_id, NULL)` مع UNIQUE عليه؛ أو
2. Transaction تقفل صف المستخدم وتبدل القناة الأساسية القديمة والجديدة في عملية واحدة.

الخيار الثاني أبسط في البداية إذا كانت كل التغييرات تمر عبر Action واحدة ومختبرة بالتزامن. إذا اخترت Generated Column، وثقها واختبرها على إصدار MySQL الفعلي.

## 6.3 `idempotency_keys`

| الاسم | النوع | الأعمدة | السبب |
|---|---|---|---|
| PRIMARY | PK | `id` | المفتاح الأساسي. |
| `idempotency_scope_operation_key_unique` | UNIQUE | `scope_type, scope_id, operation, key` | القيد المركب في القاموس. |
| `idempotency_expires_at_index` | INDEX | `expires_at` | تنظيف السجلات المنتهية. |
| `idempotency_status_created_index` | INDEX اختياري | `status, created_at` | رصد PROCESSING العالق عند الحاجة. |

## 6.4 `user_auth_challenges` إذا اعتمدته

| الاسم | النوع | الأعمدة | السبب |
|---|---|---|---|
| PRIMARY | PK | `id` | المفتاح الأساسي. |
| `auth_challenges_token_hash_unique` | UNIQUE | `token_hash` | تفرد Hash التحدي. |
| `auth_challenges_user_purpose_created_index` | INDEX | `user_id, purpose, created_at` | أحدث تحديات المستخدم. |
| `auth_challenges_contact_index` | INDEX | `user_contact_id` | تحديات قناة الاتصال. |
| `auth_challenges_expiry_index` | INDEX | `expires_at` | التنظيف ومراجعة المنتهي. |

الفهارس لا تستبدل فحص الصلاحية في التطبيق: تحقق من purpose وuser/contact وexpires_at وconsumed_at وattempts.

## 6.5 فهارس Sanctum

اعتمد الفهارس التي تنشئها Migration Sanctum الرسمية في إصدارك. تحقق من وجود فهرس `tokenable_type, tokenable_id`، ولا تضف فهرسًا مكررًا دون حاجة مثبتة.

---

# 7. Triggers — القرار

## لا تنشئ Triggers مخصصة في Identity MVP

قاموس V2.1 لا يطلب Trigger لجدول `users` أو `user_contacts` أو `idempotency_keys`.

| القاعدة | مكان التنفيذ |
|---|---|
| تفرد البريد والهاتف | UNIQUE + تطبيع |
| وجود وسيلة دخول صالحة | Validation + Application Rule |
| علاقة Contact بالمستخدم | Foreign Key |
| قناة أساسية واحدة | Transaction + Lock أو Generated Column + UNIQUE |
| إبطال verified_at عند تغيير value | Action/Service + اختبار |
| منع إعادة استخدام Challenge | Transaction + قفل السجل + consumed_at |
| منع تكرار API command | Idempotency Service + UNIQUE مركب |
| Logout وإبطال Token | Sanctum Action |
| منع حساب معلق من الدخول | Authentication Action/Middleware |

**السبب:** Trigger قد ينفذ أثرًا جانبيًا غير ظاهر في Action أو Feature Test. قواعد العلاقات والتفرد مكانها Constraints؛ أما سير العمل في مكانه Application Layer.

لا تخلط هذا مع `inventory_movements` في Module المخزون؛ القاموس يذكر منع UPDATE/DELETE بعد الترحيل هناك، وهذه قاعدة تخص Inventory وليست مبررًا لإنشاء Trigger في Identity.

---

# 8. المرحلة الرابعة — Migrations

## المهمة 8.1 — إنشاء Migration `users`

**الملف:** `app/Modules/Identity/Database/Migrations/create_users_table.php`

نفذ أعمدة القسم 5.2 والقيود المعتمدة:
- `id` BIGINT UNSIGNED.
- `public_id` CHAR(26) + UNIQUE.
- `name`.
- `email` و`phone_e164` nullable إذا اعتمدتهما.
- `password_hash`.
- `status`.
- `verified_at`, `last_login_at`.
- `created_at`, `updated_at`.
- لا تضف `deleted_at` تلقائيًا.
- لا تضف أعمدة غير القاموس دون ADR.

**اختبارات:** Migration من قاعدة فارغة، إدخال User صحيح، فشل public_id المكرر، فشل البريد/الهاتف المكرر، وعدم قبول password_hash فارغ.

## المهمة 8.2 — إنشاء Migration `user_contacts`

**الملف:** `app/Modules/Identity/Database/Migrations/create_user_contacts_table.php`

أنشئ:
- `user_id` FK إلى `users.id`.
- `type`, `value`, `is_primary`, `verified_at`.
- `id`, `created_at`, `updated_at`.
- Index على `user_id`.
- Unique `(type, value)` إذا اعتمدت التفرد.
- سياسة حذف تمنع فقدان سجل اتصال لمستخدم مرتبط ببيانات مهمة؛ لا تستخدم CASCADE تلقائيًا.

**اختبارات:** إنشاء Contact صحيح، رفض User غير موجود، اختبار التكرار، واختبار سياسة الحذف.

## المهمة 8.3 — Migration `idempotency_keys`

**الملف:** `app/Shared/Infrastructure/Persistence/Migrations/create_idempotency_keys_table.php`

لا تنفذها قبل تحديد أول عملية تستفيد منها. عند اعتمادها:
- أنشئ الحقول وفق 5.4.
- أضف Unique المركب.
- أضف Index على expires_at.
- لا تنشئ FK لـ scope_id.
- لا تضع Migration داخل Identity.

**اختبارات:** المفتاح نفسه في النطاق/العملية نفسها لا يتكرر؛ ونفس المفتاح مع Payload مختلف يرفض في Service.

## المهمة 8.4 — Migration Sanctum

استخدم Migration الرسمية. راجع الحقول والفهارس الفعلية ولا تنشئ جدولًا موازيًا.

## المهمة 8.5 — إعادة بناء DB من الصفر

```bash
php artisan migrate:fresh
php artisan migrate:status
```

**تحذير:** `migrate:fresh` يحذف كل الجداول في قاعدة البيانات المحددة؛ لا تستخدمه على قاعدة تحتوي بيانات مهمة.

**القبول:** تنشأ الجداول بالترتيب، وكل FK صحيح، ولا توجد خطوة يدوية مخفية، ويمكن لمطور آخر بناء DB من ملفات Git فقط.

---

# 9. المرحلة الخامسة — Models والعلاقات

## المهمة 9.1 — `User.php`

**الملف:** `app/Modules/Identity/Domain/Models/User.php`

المطلوب:
- يرث من Authenticatable المناسب لإصدار Laravel.
- يستخدم Trait Sanctum لإصدار Tokens.
- يحدد `fillable`/`guarded` بأمان.
- يخفي `password_hash` من Serialization.
- علاقة `contacts()`.
- علاقة Challenges إذا أنشأت الجدول.
- Cast مناسب للتواريخ والحالة.
- استخدام Laravel Hash.
- لا يحتوي منطق Organizations أو Memberships.

**اختبارات:** علاقة Contacts، Hash كلمة المرور، عدم ظهور Hash في JSON، وعدم قدرة Mass Assignment على تغيير status/verified_at.

## المهمة 9.2 — `UserContact.php`

**الملف:** `app/Modules/Identity/Domain/Models/UserContact.php`

المطلوب: علاقة `user()`، Cast لـ `is_primary` و`verified_at`، وعدم إظهار بيانات داخلية. إبطال التحقق عند تغيير value يجب أن يكون واضحًا في Action/Service وليس Model Event مبهمًا فقط.

## المهمة 9.3 — Enums

أنشئ `UserStatus`, `UserContactType`, و`AuthChallengePurpose` عند اعتماد Challenge. اختبر القيم غير المسموحة. Enum لا يستبدل Validation أو DB Constraints.

---

# 10. المرحلة السادسة — التسجيل والتحقق

## المهمة 10.1 — `ContactNormalizer`

**الملف:** `Application/Services/ContactNormalizer.php`

- يحدد نوع القيمة: بريد أو هاتف.
- يزيل المسافات غير المؤثرة.
- يوحد البريد وفق سياسة واضحة.
- يوحد الهاتف إلى E.164 باستخدام مكتبة موثوقة/قواعد مدروسة.
- لا يخمن مفتاح الدولة.
- يرفض القيمة غير الصالحة.

**Unit Tests:** بريد بأحرف مختلفة، هاتف بصيغ مختلفة لنفس الرقم، مسافات، قيمة فارغة، رقم ناقص، والتأكد من عدم دمج رقمين مختلفين.

## المهمة 10.2 — `RegisterRequest`

**الملف:** `Presentation/Http/Requests/RegisterRequest.php`

يتحقق من الاسم ووسيلة الدخول وكلمة المرور. لا يقبل من العميل `status`, `verified_at`, `last_login_at`, `password_hash` أو `public_id` إذا كان الخادم يولده.

## المهمة 10.3 — `RegisterUserData`

**الملف:** `Application/DTOs/RegisterUserData.php`

يحمل البيانات النظيفة اللازمة للتسجيل فقط. لا تمرر HTTP Request كاملًا إلى Action.

## المهمة 10.4 — `RegisterUser`

**الملف:** `Application/Actions/RegisterUser.php`

التسلسل:
1. استقبال DTO.
2. تطبيع وسيلة الاتصال.
3. التأكد من عدم وجود حساب بها.
4. بدء DB Transaction.
5. إنشاء User بحالة PENDING_VERIFICATION.
6. إنشاء UserContact.
7. إنشاء Challenge Hash إذا اعتمد.
8. جدولة الإشعار بعد نجاح Transaction.
9. إرجاع استجابة لا تكشف وجود الحساب إذا كان ذلك يسبب Account Enumeration.

لا تصدر Token كامل الصلاحيات قبل التحقق إلا إذا صممت وضعًا محدودًا وموثقًا.

## المهمة 10.5 — `AuthController`

**الملف:** `Presentation/Http/Controllers/AuthController.php`

يستقبل RegisterRequest، ينشئ DTO، يستدعي Action، ويعيد JSON. لا ينشئ User مباشرة.

## المهمة 10.6 — إرسال Challenge (إذا اعتمد)

- `AuthChallengeService`: توليد عشوائي تشفيري، Hash، انتهاء ومحاولات.
- `ContactVerificationSender`: عقد الإرسال.
- `LaravelContactVerificationSender`: Adapter الإرسال.
- `VerifyContactNotification`: قالب الرسالة.
- استخدم Fake في الاختبارات.
- لا تسجل OTP في Logs.

## المهمة 10.7 — `VerifyUserContact`

**الملف:** `Application/Actions/VerifyUserContact.php`

التسلسل:
1. تحديد Challenge.
2. فحص الغرض والمستخدم والقناة.
3. فحص الانتهاء والاستهلاك والمحاولات.
4. مقارنة الرمز مع Hash.
5. قفل Challenge داخل Transaction عند الحاجة لمنع الاستخدام المتزامن.
6. وضع `consumed_at`.
7. تحديث `user_contacts.verified_at`.
8. تحديث `users.verified_at` وتفعيل الحساب فقط بعد تحقق شروطه.

**اختبارات:** رمز صحيح/خاطئ/منتهي/مستهلك، عدد محاولات متجاوز، غرض مختلف، مستخدم آخر، وطلبان متزامنان (ينجح واحد فقط).

## المهمة 10.8 — `ResendAuthChallenge`

يطبق Rate Limit، لا يعيد OTP السابق، ويقرر سياسة إبطال السابق. لا يكشف وجود الحساب في الاستجابة.

---

# 11. المرحلة السابعة — Login وSanctum

## المهمة 11.1 — `LoginRequest`

يتحقق من identifier وكلمة المرور والصيغة والطول. لا يكشف هل البريد موجود وكلمة المرور خطأ برسائل مختلفة.

## المهمة 11.2 — `LoginUser`

**الملف:** `Application/Actions/LoginUser.php`

1. تطبيع identifier.
2. البحث عن المستخدم.
3. `Hash::check`.
4. التحقق من status والتحقق المطلوب.
5. تحديث `last_login_at` بعد نجاح الدخول.
6. إصدار Sanctum Token عبر Service.
7. إرجاع Token الخام مرة واحدة وبيانات User المسموحة.

## المهمة 11.3 — `SanctumTokenIssuer`

**الملف:** `Infrastructure/Tokens/SanctumTokenIssuer.php`

مسؤوليته استخدام API Sanctum الرسمية، تسمية الرمز، تحديد abilities ومدة الصلاحية. Abilities ليست بديلًا عن صلاحيات المنشأة.

## المهمة 11.4 — Middleware وGET `/me`

احمِ المسارات باستخدام `auth:sanctum` أو المقابل في إصدارك.

اختبر:
- دون Token → 401.
- Token غير صالح → 401.
- Token صالح → 200.
- Token منتهي → رفض.
- حساب معلق → رفض وفق السياسة.

`GET /me` يستخرج المستخدم من المصادقة ولا يقبل `user_id` لتحديد صاحب الحساب.

---

# 12. المرحلة الثامنة — Logout وإبطال Tokens

## المهمة 12.1 — `LogoutUser`

يبطل Token الحالي فقط. لا يحذف جميع Tokens إلا في مسار «تسجيل الخروج من كل الأجهزة».

## المهمة 12.2 — `RevokeUserTokens`

يستخدم عند تعليق الحساب أو تغيير كلمة المرور وفق السياسة أو طلب الخروج من جميع الأجهزة أو حادث أمني.

**اختبار حاسم:**
1. Login واحصل على Token.
2. Logout.
3. أعد GET `/me` بالرمز القديم.
4. يجب أن تحصل على 401.

---

# 13. المرحلة التاسعة — كلمة المرور

## المهمة 13.1 — Forgot Password

`RequestPasswordReset.php`: يستقبل وسيلة الاتصال، يطبق Rate Limit، ويعيد استجابة عامة لا تكشف وجود الحساب، وينشئ Reset Token/Challenge وفق القرار.

## المهمة 13.2 — Reset Password

`ResetPassword.php`: يتحقق من الإثبات والانتهاء وعدم الاستهلاك، يحفظ Hash عبر Laravel، يبطل Challenge، ويرسل إشعارًا، ويبطل Tokens القديمة وفق السياسة.

## المهمة 13.3 — Change Password

`ChangePassword.php`: يتطلب مصادقة، ويتحقق من كلمة المرور الحالية والجديدة، ويحدث Hash، ويبطل الرموز وفق ADR.

**اختبارات:** كلمة مرور حالية خاطئة، Reset Token خاطئ/منتهي/مستهلك، حساب غير موجود مع استجابة عامة، تغيير ناجح، Token قديم بعد التغيير، Rate Limit.

---

# 14. المرحلة العاشرة — Profile وContacts

## المهمة 14.1 — `UserResource`

يعيد فقط الحقول التي يحتاجها العميل مثل public_id والاسم ووسيلة الاتصال المسموح عرضها والحالة/التوثيق عند الحاجة. لا يعيد password_hash أو Token Hash أو Challenge Hash.

## المهمة 14.2 — GET `/me`

يعتمد على المستخدم المصادق عليه ولا يقبل `user_id`.

## المهمة 14.3 — تحديث Profile

الملفات: `UpdateProfileRequest`, `UpdateProfileData`, `UpdateProfile`, `ProfileController`.

اسمح بتحديث الاسم مثلًا. امنع تعديل:
`status`, `verified_at`, `last_login_at`, `password_hash`, `public_id`.

اختبر إرسال هذه الحقول عمدًا؛ يجب ألا تتغير قاعدة البيانات.

## المهمة 14.4 — إضافة/تغيير Contact

- تطبيع القيمة.
- التأكد من عدم ارتباطها بحساب آخر.
- حفظها غير موثقة.
- إرسال Challenge.
- بعد التحقق تصبح صالحة.
- تبديل القناة الأساسية داخل Transaction.
- تغيير value يبطل verified_at السابق.
- لا تحذف القناة الأساسية الوحيدة قبل وجود بديل موثق.

---

# 15. المرحلة الحادية عشرة — Idempotency

لا تطبقها على كل Endpoint. ابدأ بالعمليات التي قد تسبب أثرًا مكررًا عند إعادة المحاولة بعد Timeout.

**الملف:** `app/Shared/Application/Idempotency/ExecuteIdempotentRequest.php`

1. قراءة Header مثل `Idempotency-Key`.
2. التحقق من الصيغة والطول.
3. حساب Request Hash معياري.
4. إنشاء سجل تحت Unique المركب.
5. إذا كان جديدًا، نفذ العملية.
6. إذا كان موجودًا والـ Hash نفسه والعملية مكتملة، أعد النتيجة المحفوظة.
7. إذا كان المفتاح نفسه مع Hash مختلف، ارفض.
8. عالج PROCESSING والفشل بسياسة موثقة.
9. لا تحفظ أسرارًا في `response_json`.

**تنبيه التسجيل:** إذا لم يوجد User بعد، لا تفرض scope USER. صمم نطاقًا مناسبًا مثل SYSTEM أو لا تطبق Idempotency على Register حتى تحسمه. لا تحرف معنى القاموس لمجرد وضع Header.

**اختبارات:** نفس المفتاح ونفس Payload لا يكرر الأثر؛ Payload مختلف يرفض؛ مفتاح جديد ينفذ؛ طلبان متزامنان لا ينشئان أثرين.

---

# 16. المرحلة الثانية عشرة — API Contract

| Method | Endpoint | Auth | الغرض |
|---|---|---|---|
| POST | `/api/v1/auth/register` | Guest | إنشاء حساب |
| POST | `/api/v1/auth/verify-contact` | Challenge | التحقق |
| POST | `/api/v1/auth/resend-challenge` | Guest | إعادة الإرسال |
| POST | `/api/v1/auth/login` | Guest | إصدار Token |
| POST | `/api/v1/auth/logout` | Sanctum | إبطال الرمز الحالي |
| POST | `/api/v1/auth/forgot-password` | Guest | طلب الاستعادة |
| POST | `/api/v1/auth/reset-password` | Challenge | إعادة تعيين كلمة المرور |
| POST | `/api/v1/auth/change-password` | Sanctum | تغيير كلمة المرور |
| GET | `/api/v1/me` | Sanctum | الحساب الحالي |
| PATCH | `/api/v1/me/profile` | Sanctum | تحديث الملف |
| POST | `/api/v1/me/contacts` | Sanctum | إضافة قناة |
| POST | `/api/v1/me/contacts/{contact}/verify` | Challenge | تحقق قناة |
| POST | `/api/v1/me/contacts/{contact}/make-primary` | Sanctum | تعيين أساسية بعد تحققها |
| DELETE | `/api/v1/me/contacts/{contact}` | Sanctum | حذف قناة غير أساسية |

هذه عقود مقترحة. لا تنفذ كل المسارات قبل اعتماد قناة التحقق وسياسة الاستعادة. وثق Request/Response وأكواد HTTP والأخطاء في OpenAPI.

---

# 17. كيف تتأكد أن النظام يعمل؟

## 17.1 قاعدة البيانات

- شغل `migrate:fresh` على قاعدة اختبار فارغة.
- افحص الأعمدة والأنواع وFK وUNIQUE وIndexes.
- جرّب إدخال بيانات مكررة يجب منعها.
- جرّب FK غير موجود يجب أن يفشل.
- افحص تطبيع البريد والهاتف.
- لا تعتبر نجاح Migration وحده دليلًا على صحة القيود.

أوامر MySQL:

```sql
SHOW CREATE TABLE users;
SHOW CREATE TABLE user_contacts;
SHOW INDEX FROM users;
SHOW INDEX FROM user_contacts;
```

وعند إنشاء Idempotency:

```sql
SHOW CREATE TABLE idempotency_keys;
SHOW INDEX FROM idempotency_keys;
```

## 17.2 Laravel Tests

```bash
php artisan test
php artisan test --filter=RegistrationTest
```

إذا كان Pint مثبتًا:

```bash
./vendor/bin/pint --test
```

وإذا أضفت PHPStan:

```bash
./vendor/bin/phpstan analyse
```

لا تقل إن الاختبارات نجحت إلا بعد تشغيلها ورؤية النتيجة.

## 17.3 Postman

أنشئ Collection باسم `HASSAL Identity API` ورتب:
1. Register.
2. Verify Contact.
3. Login.
4. Get Me.
5. Update Profile.
6. Change Password.
7. Logout.
8. Get Me بالـ Token القديم (يجب أن يفشل).

احفظ Token في Postman Environment محليًا فقط، ولا تضع Token حقيقيًا في Git.

### حالات الاختبار

**Register:** بيانات صحيحة، بريد/هاتف غير صالح، كلمة مرور ضعيفة، إرسال status من العميل، تكرار وسيلة اتصال.

**Verify:** رمز صحيح، خاطئ، منتهي، مستهلك، طلبان متزامنان.

**Login:** بيانات صحيحة، كلمة مرور خاطئة، حساب Pending، حساب Suspended، محاولات كثيرة.

**Protected Route:** دون Token، Token غير صالح، Token صالح، Token ملغى.

**Profile:** تحديث الاسم، إرسال status، verified_at، password_hash، والتأكد من عدم تغييرها.

## 17.4 اختبارات الأمان

| الخطر | الاختبار | النتيجة |
|---|---|---|
| Account Enumeration | Forgot Password لحساب موجود وغير موجود | استجابة عامة لا تكشف وجوده |
| Brute Force | تكرار Login | Rate Limit و429 |
| OTP Replay | استخدام Challenge مرتين | الثانية تفشل |
| OTP Guessing | محاولات خاطئة | إيقاف بعد الحد |
| Token Replay after Logout | إعادة Token ملغى | 401 |
| Mass Assignment | إرسال status/verified_at | لا تتغير |
| IDOR | تحديد مستخدم آخر في `/me` | لا يصل إليه |
| Secret Leakage | فحص Logs/Responses | لا أسرار |
| Duplicate Contact | إدخال قناة مستخدمة | رفض |
| Concurrent Verification | طلبان متزامنان | استهلاك واحد |

## 17.5 اختبار قاعدة نظيفة

1. أنشئ DB اختبار فارغة.
2. شغل جميع Migrations.
3. شغل Seeders التطويرية.
4. شغل Tests.
5. احذف DB الاختبار وأعد العملية.
6. تأكد أن النتيجة متطابقة دون خطوات يدوية.

---

# 18. GitHub Issues جاهزة للتقسيم

أنشئ Issue مستقلة لكل مهمة؛ لا تجعل Issue عنوانها «بناء نظام الهوية كاملًا».

| ID | Issue | المخرجات | معيار الإغلاق |
|---|---|---|---|
| ID-001 | تثبيت Stack Versions | `stack.md` | الإصدارات موثقة |
| ID-002 | ADR المصادقة | ADR-001 | Sanctum PAT قرار موثق |
| ID-003 | ADR قناة التحقق | ADR-002 | قناة الإطلاق محددة |
| ID-004 | تجهيز Sanctum | Package + Migration | لا جدول يدوي مكرر |
| ID-005 | إنشاء مجلد Identity | هيكل أولي | Autoload/Provider يعمل |
| ID-006 | Migration users | جدول users | قيود واختبارات ناجحة |
| ID-007 | Migration user_contacts | جدول contacts | FK/Unique ناجحة |
| ID-008 | User Model | User.php | علاقات وHash وSanctum |
| ID-009 | UserContact Model | UserContact.php | علاقة وCasts |
| ID-010 | User Status Enum | UserStatus.php | قيم معتمدة |
| ID-011 | Contact Type Enum | UserContactType.php | قيم معتمدة |
| ID-012 | Contact Normalizer | Service + Tests | تطبيع صحيح |
| ID-013 | Register Request/DTO | Request + DTO | Validation صحيح |
| ID-014 | Register Action | Action + Feature Test | إنشاء User وContact ذريًا |
| ID-015 | Challenge Schema | ADR + Migration | إذا اعتمد |
| ID-016 | Challenge Service | Service + Tests | Hash/expiry/attempts |
| ID-017 | Verification Sender | Contract + Adapter | Fake/Provider يعمل |
| ID-018 | Verify Contact Action | Action + Tests | استهلاك مرة واحدة |
| ID-019 | Resend Challenge | Action + Tests | Rate Limit وتجديد صحيح |
| ID-020 | Login Request/Action | Action + Tests | دخول وحالات حساب صحيحة |
| ID-021 | Sanctum Token Issuer | Service + Tests | Token يصدر رسميًا |
| ID-022 | Auth Middleware | Routes + Tests | حماية المسارات |
| ID-023 | GET /me | Controller + Resource | يعرض الحالي فقط |
| ID-024 | Logout | Action + Tests | إبطال Token الحالي |
| ID-025 | Revoke All Tokens | Action + Tests | إبطال كل الرموز |
| ID-026 | Forgot Password | Action + Tests | لا يكشف الحساب |
| ID-027 | Reset Password | Action + Tests | Token صالح مرة واحدة |
| ID-028 | Change Password | Action + Tests | يتطلب الحالية |
| ID-029 | Update Profile | Request/DTO/Action | منع الحقول المحمية |
| ID-030 | Contact Management | Actions + Tests | إضافة/تغيير/أساسية |
| ID-031 | Idempotency Schema | Shared Migration | Unique + Index |
| ID-032 | Idempotency Service | Shared Action + Tests | لا تكرار أثر |
| ID-033 | Rate Limiting | Middleware/Routes | المسارات الحساسة محمية |
| ID-034 | OpenAPI Contract | YAML | العقود موثقة |
| ID-035 | Security Test Pass | Security Tests | لا ثغرات حرجة مفتوحة |
| ID-036 | CI Pipeline | Workflow | Tests + Pint + Analysis |
| ID-037 | Production Review | Checklist | إعدادات آمنة |
| ID-038 | Identity DoD | PR + Report | كل المعايير مكتملة |

---

# 19. Definition of Done

## قاعدة البيانات
- [ ] `users` و`user_contacts` مطابقان لأسماء ومسؤوليات V2.1.
- [ ] `idempotency_keys` في Shared إذا اعتمد.
- [ ] `personal_access_tokens` من Migration Sanctum الرسمية.
- [ ] `user_auth_challenges` فقط بقرار موثق.
- [ ] FK متطابقة الأنواع.
- [ ] كل Unique اختبر عمليًا.
- [ ] كل Index له سبب.
- [ ] لا Triggers غير موثقة.
- [ ] DB يمكن بناؤها من الصفر.

## التسجيل والتحقق
- [ ] التسجيل يعمل.
- [ ] وسيلة الاتصال تطبع قبل التخزين.
- [ ] الحساب لا يصبح ACTIVE قبل التحقق.
- [ ] Challenge Hash فقط.
- [ ] Challenge ينتهي ويستهلك مرة واحدة.
- [ ] Rate Limit يعمل.

## المصادقة
- [ ] Login عبر Sanctum PAT.
- [ ] لا JWT في MVP.
- [ ] Bearer Token يعمل.
- [ ] Logout يبطل الرمز.
- [ ] الحساب المعلق ممنوع.
- [ ] مدة Token موثقة.

## كلمة المرور والملف الشخصي
- [ ] Forgot Password لا يكشف الحساب.
- [ ] Reset Token لا يعاد استخدامه.
- [ ] Change Password يتطلب الحالية.
- [ ] Profile API لا يعدل حقول النظام.
- [ ] لا أسرار في JSON.

## جودة التنفيذ
- [ ] Unit/Feature/Security Tests ناجحة.
- [ ] Pint/Static Analysis ناجحان إذا اعتمدا.
- [ ] OpenAPI محدث.
- [ ] Git Diff تمت مراجعته.
- [ ] تستطيع شرح الملفات وتدفق البيانات بنفسك.

---

# 20. طريقة استخدام AI في كل Issue

```text
1. اقرأ Issue والمتطلبات.
2. اطلب تحليلًا دون كتابة كود.
3. راجع الملفات والجداول والقيود المتأثرة.
4. اعتمد الخطة.
5. اطلب تنفيذ الجزء المحدد فقط.
6. راجع Git Diff سطرًا بسطر.
7. شغل الاختبارات.
8. اطلب مراجعة أمنية مستقلة.
9. أصلح النتائج وأعد الاختبارات.
10. اشرح الكود لنفسك دون AI.
11. Commit ثم Pull Request ثم Merge.
```

## Prompt التخطيط

> أنت مهندس Laravel Backend تعمل على HASSAL. حلل Issue التالية فقط ولا تكتب كودًا. اقرأ قاموس HASSAL Database Dictionary V2.1 ودليل Identity. اذكر السلوك المطلوب والملفات والجداول والأعمدة والقيود المتأثرة والمخاطر والاختبارات. لا تضف جدولًا أو عمودًا أو Index أو Trigger غير موجود في القاموس دون توضيح وطلب موافقتي. إذا وجدت تعارضًا فتوقف واشرحه.

## Prompt التنفيذ

> نفذ Issue واحدة فقط. التزم بـ Laravel Modular Monolith وSanctum PAT. لا تغير Schema أو أسماء الجداول أو العلاقات دون موافقتي. اشرح وظيفة كل ملف تعدله ولماذا وضع الكود فيه وما الاختبارات التي أضفتها. لا تدّع نجاح اختبار لم تشغله. لا تضف Package أو Pattern بلا مبرر.

## Prompt مراجعة Diff

> راجع Git Diff كمراجع Backend وأمن تطبيقات. ابحث عن Authentication bypass, Mass Assignment, Account Enumeration, Brute Force, OTP Replay, Token Leakage, IDOR, Race Conditions, Missing Transactions, SQL Injection, unsafe logging, incorrect indexes, and schema drift from HASSAL Database Dictionary V2.1. اذكر الخطورة والملف والسطر والسيناريو والإصلاح. لا تعدل الكود.

## أسئلة قبل دمج كل Issue

1. ما المشكلة التي تحلها؟
2. ما الملفات التي تغيرت ولماذا؟
3. ما الجداول التي تقرأ أو تكتب؟
4. ماذا يحدث إذا فشلت العملية في منتصفها؟
5. كيف تمنع التكرار أو التزامن غير الصحيح؟
6. ما الاختبار الذي يثبت النجاح والرفض؟
7. هل أضفت Schema أو Index أو Trigger غير معتمد؟
8. هل أستطيع شرح الكود دون AI؟

إذا لم تستطع الإجابة، لا تدمج المهمة.

---

# 21. ما الذي لا تبنيه الآن؟

أجل: Social Login، MFA متقدم إن لم يكن مطلوبًا للإطلاق، Device Fingerprinting، Web Sessions، JWT، Passport/OAuth2، صلاحيات المنشآت، Organizations/Memberships، نظام إشعارات متعدد المزودين، وإدارة أجهزة متقدمة. ابدأ بالحد الأدنى الآمن ثم وسع عند ظهور حاجة حقيقية.

# 22. نقطة البداية الفعلية

لا تبدأ بكتابة `User.php` مباشرة.

1. أكمل المهام 0.1 إلى 0.4.
2. اعتمد إصدار Laravel وقناة التحقق.
3. أنشئ ADR-001 وADR-002.
4. ثبت Sanctum.
5. أنشئ GitHub Issues من القسم 18.
6. ابدأ بـ ID-005 ثم ID-006.

بعد ID-006، لا تنتقل إلى ID-007 قبل التأكد من أن Migration `users` تعمل من قاعدة فارغة وأن قيودها اختبرت.

**قاعدة الإغلاق:** كل Issue تنتهي بثلاثة أشياء: كود مفهوم، اختبار ناجح، وقرار موثق عند الحاجة.
