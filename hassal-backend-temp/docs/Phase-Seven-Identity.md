# المرحلة السابعة - تسجيل الدخول وتكامل Sanctum في Identity

> يوثق هذا الملف تنفيذ المرحلة السابعة لوحدة Identity من عقد طلب الدخول إلى حماية واجهة المستخدم الحالي ومراجعة التكامل. الشرح بالعربية، وأسماء الملفات والمكونات تبقى مطابقة للشيفرة.

- **الحالة:** مكتملة برمجياً ومجتازة لاختبارات التكامل المستهدفة المسجلة في 13 ديسمبر 2026.
- **النطاق:** عقد الطلب ونقل المدخلات وتطبيع المعرف والتحقق من الحساب والأهلية وتحديث وقت الدخول وإصدار Sanctum PAT وواجهات HTTP وتحديد المعدل وواجهة `/me` ومراجعة التكامل.
- **حدود الحالة:** اكتمال وظائف المرحلة لا يعني اكتمال Logout أو استعادة كلمة المرور أو تفويض عضويات المنشآت أو تشغيل مجموعة الاختبارات الكاملة للمشروع.
- **مراجع التصميم:** خارطة تطوير Identity ودليل التنفيذ وسياسة ADR-001 وADR-012 للـ PAT ومقررات ADR-013 إلى ADR-020.

## 1. ملخص ما أُنجز

أصبحت وحدة Identity في المرحلة السابعة قادرة على استقبال معرف دخول من بريد إلكتروني أو هاتف يمني، تطبيعه بواسطة نفس خدمة التسجيل، التحقق من كلمة المرور وحالة الحساب والتحقق الأساسي، تحديث آخر دخول ناجح، وإصدار Sanctum Personal Access Token للحساب المؤهل.

واجهات HTTP المنفذة في المرحلة:

| الطريقة والمسار | الوظيفة | الاستجابة |
|---|---|---|
| `POST /api/v1/auth/login` | مصادقة حساب نشط ومتحقق وإصدار PAT | `200` عند النجاح، `401` فشل عام، `422` مدخل غير صالح، `429` عند تجاوز المعدل |
| `GET /api/v1/me` | استرجاع الحساب المرتبط برمز Sanctum الحالي | `200` للمستخدم المؤهل، `401` للرمز المفقود أو غير الصالح أو للحساب غير المؤهل |

تعريف المسارات يملكه Identity في `app/Modules/Identity/Presentation/Http/routes.php` ويحمّله ملف API العام. عقد المسارات منشور في `docs/api/identity-openapi.yaml`.

المسار لا يقبل `user_id` لتحديد صاحب الحساب، ولا يسمح بتمرير حالة الحساب أو بيانات الاعتماد من العميل.

## 2. مهام المرحلة

### المهمة 7.1 - عقد طلب الدخول

الملفات:

- `app/Modules/Identity/Presentation/Http/Requests/LoginRequest.php`
- `app/Modules/Identity/Application/DTOs/LoginUserData.php`
- `app/Modules/Identity/Tests/Feature/LoginRequestTest.php`

يقبل `LoginRequest` الحقلين المعتمدين فقط:

| الحقل | القاعدة |
|---|---|
| `identifier` | مطلوب، نص، أقصى طول 512 |
| `password` | مطلوب، نص، أقصى طول 72 |

يرفض Request حقولاً غير معتمدة مثل `user_id` و`status` و`device_name` باستخدام `FailOnUnknownFields`. لا يفرض حدًا أدنى لكلمة مرور تسجيل الدخول حتى لا تمنع السياسة الحسابات القائمة.

يقوم `LoginUserData` بنقل القيمتين فقط إلى Application ككائن `final readonly`. ولا يحتوي DTO على حقول هوية أو حالة حساب يحددها الخادم.

نتيجة الاختبار:

- نجحت المهمة المستهدفة بخمسة اختبارات و25 assertion.

التوثيق المقابل: `docs/architecture/ADR-013-identity-login-request-contract.md`.

### المهمة 7.2 - تطبيع معرف الدخول

الملف الأساسي:

- `app/Modules/Identity/Application/Services/ContactNormalizer.php`

يعيد الدخول استخدام الخدمة نفسها المستخدمة في التسجيل بدلاً من إنشاء قاعدة تطبيع منفصلة للدخول. تطبع الخدمة:

- البريد: إزالة المسافات الطرفية وتحويل الأحرف إلى lower case والتحقق من البنية والحد الأقصى.
- الهاتف: قبول الصيغ اليمنية المدعومة وتحويلها إلى E.164 بصيغة `+967`.
- الأرقام العربية والفارسية إلى أرقام ASCII.
- البادئات اليمنية المعتمدة `70`, `71`, `72`, `73`, `77`.

ترفض الخدمة مفاتيح الدول الأجنبية والأرقام الأرضية والامتدادات والحروف والأطوال غير المدعومة. يعيد الكائن `NormalizedContact` نوع القناة والقيمة المعيارية فقط.

نتيجة الاختبار:

- نجح `ContactNormalizerTest` بعشرة مجموعات بيانات ورسوم اختبارات معتمدة، بإجمالي 18 اختباراً و40 assertion.
- فحص Pint للملفات المعدلة ناجح.

التوثيق المقابل: `docs/architecture/ADR-014-identity-login-identifier-normalization.md`.

### المهمة 7.3 - التحقق من بيانات الحساب وأهليته

الملف:

- `app/Modules/Identity/Application/Actions/LoginUser.php`

ينفذ الإجراء سلسلة الفحص بالترتيب التالي:

1. تطبيع `identifier`.
2. البحث في `users.email` أو `users.phone_e164` بحسب نوع القناة المعيارية.
3. التحقق من كلمة المرور المخزنة في `password_hash` باستخدام Laravel `Hash::check`.
4. اشتراط أن تكون حالة المستخدم `ACTIVE`.
5. اشتراط أن يكون `verified_at` غير فارغ.

كل حالات الفشل تعيد `AuthenticationException` برسالة عامة ثابتة:

```text
The login credentials are invalid.
```

لا يميز الإجراء بين معرف مجهول وكلمة مرور خاطئة وحساب معلق أو موقوف أو مغلق أو غير متحقق.

نتيجة الاختبار:

- نجح الاختبار المستهدف بـ11 اختباراً و65 assertion عند مراجعة التكامل النهائية.

التوثيق المقابل: `docs/architecture/ADR-015-identity-login-account-eligibility.md`.

### المهمة 7.4 - تحديث وقت الدخول

يحدّث `LoginUser` عمود `users.last_login_at` فقط عند نجاح جميع شروط المصادقة والأهلية. يفشل التحديث في جميع مسارات الرفض ولا تغيّر كلمة المرور الخاطئة أو الحساب غير المؤهل قيمة الحقل السابقة.

يعتمد الإجراء على Cast الموجود في `User`:

```php
'last_login_at' => 'immutable_datetime'
```

يستخدم التنفيذ العمود الموجود ولا ينشئ Migration أو عموداً جديداً.

نتيجة الاختبار:

- اختبارات النجاح تؤكد بدء الحقل فارغاً ثم تحول إلى قيمة غير فارغة.
- اختبارات الفشل تؤكد بقاء الحقل السابق كما هو.

التوثيق المقابل: `docs/architecture/ADR-016-identity-last-login-timestamp.md`.

### المهمة 7.5 - إصدار Sanctum PAT

الملفات:

- `app/Modules/Identity/Infrastructure/Tokens/SanctumTokenIssuer.php`
- `app/Modules/Identity/Domain/Contracts/PersonalAccessTokenIssuer.php`
- `app/Modules/Identity/Application/DTOs/LoginUserResult.php`
- `app/Modules/Identity/IdentityServiceProvider.php`

يستخدم `SanctumTokenIssuer` `User::createToken()` مع القيم المعتمدة في ADR-012:

| الخاصية | القيمة |
|---|---|
| الاسم | `hassal-mobile` |
| Abilities | `['*']` |
| مدة الصلاحية | 30 يوماً وفق `config/sanctum.php` |

يحفظ Sanctum بصمة SHA-256 للجزء السري في `personal_access_tokens.token`. يعيد المستخرج النص الخام في `plainTextToken` عبر `LoginUserResult` مرة واحدة عند نجاح الدخول. لا يسجل الرمز الخام في السجلات ولا يعاد في `/me`.

يستخدم `LoginUser` عقداً من Domain/Application ولا يعتمد مباشرة على فئة Infrastructure. يربط Service Provider العقد بتنفيذ Sanctum.

ويجري تحديث `last_login_at` وإدراج PAT داخل معاملة واحدة كي لا يبقى توقيت دخول ناجح عند فشل إصدار الرمز.

نتيجة الاختبار:

- سجل PAT واحد عند النجاح.
- الاسم والـ abilities والانتهاء مطابقة للقرار.
- القيمة المخزنة لا تساوي النص الخام وتعادل digest البصمة.
- لا ظهور للنص الخام في الاستجابة المحمية أو السجلات.
- الرمز المنتهي يعاد رفضه.

التوثيق المقابل: `docs/architecture/ADR-017-identity-sanctum-token-issuance.md`.

### المهمة 7.6 - واجهة الدخول وتحديد المعدل

الملفات:

- `app/Modules/Identity/Presentation/Http/Controllers/AuthController.php`
- `app/Modules/Identity/Presentation/Http/routes.php`
- `app/Modules/Identity/IdentityServiceProvider.php`
- `docs/api/identity-openapi.yaml`

المسار:

```text
POST /api/v1/auth/login
```

يبني المتحكم `LoginUserData` حصراً من `$request->validated()` ثم ينفذ `LoginUser`.

استجابة النجاح:

```json
{
  "message": "Login successful.",
  "access_token": "plain-token-one-time",
  "token_type": "Bearer",
  "user": {}
}
```

استجابة الفشل العامة:

```json
{
  "message": "The login credentials are invalid."
}
```

تطبق حدود Laravel اثنين مستقلين لمدة دقيقة:

| الحد | المفتاح |
|---|---|
| بحسب المصدر | عنوان IP الموثوق |
| بحسب المعرف | معرف مطبع ثم مجزأ HMAC-SHA256 |

الحد لكل مفتاح خمسة طلبات في الدقيقة. عند تجاوز أحدهما يعاد `429` مع رأس `Retry-After`.

لا يوضع البريد أو الهاتف الخام أو كلمة المرور في Cache key. تطبع القيمة أولاً، ثم تُشتق بصمة HMAC بمفتاح `IDENTITY_CHALLENGE_HASH_KEY`. المدخل المشوه لا يدرج قيمته الخام في مفتاح المعدل.

نتيجة الاختبار:

- نجحت اختبارات HTTP بإجمالي 9 اختبارات و64 assertion في التشغيل المستهدف.
- أثبتت الاختبارات نجاح المسار ورفض البيانات غير الصالحة والحقول الزائدة والفشل العام وحدود المصدر والمعرف.

التوثيق المقابل: `docs/architecture/ADR-018-identity-login-http-and-rate-limits.md`.

### المهمة 7.7 - حماية `GET /api/v1/me`

الملفات:

- `app/Modules/Identity/Presentation/Http/Controllers/ProfileController.php`
- `app/Modules/Identity/Presentation/Http/Resources/UserResource.php`
- `app/Modules/Identity/Presentation/Http/Middleware/EnsureIdentityAccountEligible.php`
- `app/Modules/Identity/Presentation/Http/routes.php`

المسار محمي بترتيب middleware:

```text
auth:sanctum
EnsureIdentityAccountEligible
```

يحصل Controller على المستخدم حصراً من `$request->user()` ولا يقبل `user_id` لاختيار حساب آخر.

قائمة حقول `UserResource` العامة:

- `public_id`
- `name`
- `email`
- `phone_e164`
- `status`
- `verified_at`
- `last_login_at`

لا يعيد Resource:

- `id` الرقمي الداخلي
- `password_hash`
- `remember_token`
- النص الخام للرمز أو بصمته
- abilities
- علاقات عضويات المنشآت

فحص أهلية `/me` يشترط:

- `status === ACTIVE`
- `verified_at !== null`

إذا أصبح الحساب موقوفاً أو مغلقاً أو غير متحقق بعد إصدار الرمز، يعيد المسار `401` ويُبطل جميع سجلات PAT للحساب.

نتيجة الاختبار:

- نجحت 4 اختبارات و26 assertion.
- غياب الرمز والرمز العشوائي والمنتهي تعيد `401`.
- الرمز صالح يعيد صاحب الرمز فقط ويتجاهل `user_id`.
- تعليق الحساب بعد الدخول يبطل PAT ويمنع الوصول اللاحق.

التوثيق المقابل: `docs/architecture/ADR-019-identity-current-user-profile.md`.

### المهمة 7.8 - مراجعة التكامل ووحدة المرحلة

الملفات:

- `app/Modules/Identity/Tests/Feature/LoginTest.php`
- `app/Modules/Identity/Tests/Feature/IdentityAuthHttpTest.php`
- `app/Modules/Identity/Tests/Feature/MeTest.php`
- `docs/api/identity-openapi.yaml`

تغطي المراجعة سيناريوهات التكامل التالية:

- الدخول بالبريد وبالهاتف اليمني.
- كلمة المرور الخاطئة والمعرف المجهول والحسابات غير المؤهلة.
- تحديث `last_login_at` عند النجاح فقط.
- تسجيل PAT واحد وبصمة محفوظة ومدة 30 يوماً.
- `/me` مع رموز موجودة وغير صالحة ومنتهية وحالة حساب.
- منع إرسال `user_id` لاختيار مستخدم آخر.
- حدود المصدر والمعرف و`Retry-After`.
- عدم تسريب كلمة المرور أو الهاش أو الرمز أو حالة العضوية في JSON أو Logs.

تثبت المراجعة أن `['*']` هي ability تقنية للـ PAT، وليست تفويضاً لعضوية منشأة أو دور تجاري أو إذن عملية تجارية. تبقى Policies/Gates وعضويات المنشآت للنطاقات اللاحقة.

نتيجة التشغيل المشترك:

```text
docker compose exec -T app php artisan test
  app/Modules/Identity/Tests/Feature/LoginTest.php
  app/Modules/Identity/Tests/Feature/IdentityAuthHttpTest.php
  app/Modules/Identity/Tests/Feature/MeTest.php
```

- **25 اختباراً ناجحاً**
- **168 assertion ناجحة**
- فحص Pint للملفات الثلاثة المطلوبة ناجح

التوثيق المقابل: `docs/architecture/ADR-020-identity-phase-seven-integration-review.md`.

## 3. خصائص قاعدة البيانات وأثرها

لا توجد Migration جديدة في المرحلة السابعة ولا تغيير لأسماء الجداول أو الأعمدة أو العلاقات.

الجدول الوحيد الذي أُضيفت إليه سجلات عند نجاح الدخول هو `personal_access_tokens` الموجود بالفعل، وبأعمدته التالية:

| العمود | الاستخدام |
|---|---|
| `tokenable_type` | نوع نموذج المستخدم |
| `tokenable_id` | رقم المستخدم الداخلي |
| `name` | `hassal-mobile` |
| `token` | بصمة النص السري |
| `abilities` | `["*"]` |
| `expires_at` | تاريخ الانتهاء |
| `last_used_at` | آخر استخدام |
| `created_at` / `updated_at` | دورة السجل |

يقرأ تسجيل الدخول حقول `users` الموجودة:

- `email`
- `phone_e164`
- `password_hash`
- `status`
- `verified_at`
- `last_login_at`

لا ينشأ جدول جلسات جديد ولا جدول أجهزة ولا جدول صلاحيات عضوية. لا يغير Sanctum POLYMORPHIC relation أو يضيف Foreign Key.

## 4. قائمة الملفات المنفذة في المرحلة السابعة

### Application

- `app/Modules/Identity/Application/Actions/LoginUser.php`
- `app/Modules/Identity/Application/DTOs/LoginUserData.php`
- `app/Modules/Identity/Application/DTOs/LoginUserResult.php`

### Domain

- `app/Modules/Identity/Domain/Contracts/PersonalAccessTokenIssuer.php`

### Infrastructure

- `app/Modules/Identity/Infrastructure/Tokens/SanctumTokenIssuer.php`

### Presentation

- `app/Modules/Identity/Presentation/Http/Requests/LoginRequest.php`
- `app/Modules/Identity/Presentation/Http/Controllers/AuthController.php`
- `app/Modules/Identity/Presentation/Http/Controllers/ProfileController.php`
- `app/Modules/Identity/Presentation/Http/Resources/UserResource.php`
- `app/Modules/Identity/Presentation/Http/Middleware/EnsureIdentityAccountEligible.php`
- `app/Modules/Identity/Presentation/Http/routes.php`

### Tests

- `app/Modules/Identity/Tests/Feature/LoginRequestTest.php`
- `app/Modules/Identity/Tests/Feature/LoginTest.php`
- `app/Modules/Identity/Tests/Feature/IdentityAuthHttpTest.php`
- `app/Modules/Identity/Tests/Feature/MeTest.php`
- اختبارات `ContactNormalizerTest` المعززة ضمن الوحدة.

### Documentation

- `docs/architecture/ADR-013-identity-login-request-contract.md`
- `docs/architecture/ADR-014-identity-login-identifier-normalization.md`
- `docs/architecture/ADR-015-identity-login-account-eligibility.md`
- `docs/architecture/ADR-016-identity-last-login-timestamp.md`
- `docs/architecture/ADR-017-identity-sanctum-token-issuance.md`
- `docs/architecture/ADR-018-identity-login-http-and-rate-limits.md`
- `docs/architecture/ADR-019-identity-current-user-profile.md`
- `docs/architecture/ADR-020-identity-phase-seven-integration-review.md`
- `docs/api/identity-openapi.yaml`

## 5. الأمان وعدم التسرب

احتُفظت المبادئ الآتية:

1. لا تُعلن فشل كلمة المرور أو عدم وجود الحساب أو حالة الحساب برسائل مختلفة.
2. لا يُخزن Text plaintext للرمز في قاعدة بيانات PAT.
3. لا يطبع التطبيق كلمة المرور أو OTP أو PAT الخام في السجلات.
4. لا يقبل LoginRequest حقولاً يحددها الخادم مثل حساب المستخدم وحالته واسم الجهاز.
5. لا تعرض `/me` حقول secrets أو المفاتيح الرقمية الداخلية.
6. لا يعتمد التفويض التجاري على ability Sanctum وحدها.
7. يحدد المصدر الوكيل الموثوق ولا يستخدم IP يخمنه العميل دون تحقق.
8. مفاتيح Cache للمعرف مجزأة ولا تحتوي على البريد أو الهاتف الخام.
9. الحساب الموقوف أو المغلق يفقد أهليته ويُبطل PAT الموجودة، حتى لو وُجدت قبلاً.

## 6. نتائج الاختبارات النهائية

النتيجة الفعلية لمسارات التكامل التي اختبرت في نهاية المرحلة:

- Login Action واختباراته: نجح ضمن مجموعة التكامل.
- Login HTTP: نجح.
- `/me`: نجح.
- حدود المصدر والمعرف: نجحت في التشغيل المستهدف بعد عزل مفاتيح الاختبار.
- فحص PID: نجح فحص PHP syntax للملفات الإنتاجية والاختبارات المعدلة.
- فحص Pint للملفات المستهدفة: نجح.

تشغيل التكامل المشترك المسجل:

```text
25 اختباراً ناجحاً
168 assertion ناجحة
0 فشل في المجموعة المستهدفة
```

لم تُشغل Suite كاملة للمشروع في مهمة مراجعة المرحلة السابعة؛ لذلك لا يجوز وصف كل مشروع PHP أو جميع الاختبارات بأنه اجتاز CI الكامل.

## 7. الحدود والإجراءات قبل الإطلاق

قبل اعتبار النظام جاهزاً للإنتاج:

1. تشغيل المجموعة الكاملة للمشروع داخل Docker.
2. ضبط CI لبيئة MySQL وCache مشترك.
3. مراجعة تعارض الإعدادات في بيئات Laravel وSanctum.
4. التأكد من أن `TRUSTED_PROXIES` يحتوي عناوين/شبكات التحميل الفعلية فقط.
5. استخدام Cache مشترك وليس `array` أو `file` في الإنتاج.
6. تأمين وفرق مفاتيح `IDENTITY_CHALLENGE_HASH_KEY` و`IDEMPOTENCY_HASH_KEY` عبر Secret Manager.
7. تنفيذ ربط مزود SMS أو البريد المعتمد، إن كان التسجيل بالهاتف أو البريد يتطلب إرسالاً خارجياً.
8. تنفيذ Logout وإبطال الرمز الحالي ثم سياسة إبطال جميع الرموز عند الخروج من كل الأجهزة أو تغيير كلمة المرور أو التعليق.
9. تنفيذ Policies/Gates وعضويات المنشآت وسنابات تفويض العمليات التجارية؛ لا تستبدل بها abilities Sanctum.
10. مراجعة مدة التوكن الإنتاجية وتجديدها ومدة الجلسة وفق مراجعة أمنية واعتماد نهائي.

## 8. حالة المتطلبات المتبقية

المهام التالية لا تزال خارج المرحلة السابعة المنفذة:

| الميزة | الحالة |
|---|---|
| Logout وإبطال Token الحالي | المرحلة الثامنة |
| إبطال جميع الرموز عند التعليق أو تغيير كلمة المرور | المرحلة الثامنة |
| Password reset/change | مرحلة لاحقة |
| تحديث المستخدم | مرحلة ملف المستخدم |
| عضويات المنشآت والأدوار والصلاحيات | وحدات أعمال لاحقة |
| MFA/SSO/Passkeys/أجهزة موثوقة | خارج MVP الأولي |

## English summary

Phase 7 is complete for its defined Identity MVP scope. It implements strict login request validation, shared contact normalization for email and Yemeni mobile identifiers, account and password eligibility checks, successful-only `last_login_at` updates, Sanctum PAT issuance, a production login route with independent source and identifier throttles, and protected `GET /api/v1/me`.

The implementation creates no new database tables or columns. Login uses the existing `users` fields and Sanctum's existing `personal_access_tokens` table. Every authentication failure is intentionally generic. PATs are named `hassal-mobile`, use `['*']` abilities for the approved first-party MVP, expire after 30 days, and store only Sanctum's digest. Wildcard abilities are not organization or commercial authorization.

The targeted integration suites passed with 25 tests and 168 assertions on 13 December 2026. PHP syntax and Pint checks passed for the focused changed files. The full project suite was not run, and Logout, password lifecycle, organization memberships, and production provider setup remain separate future phases.
