# ADR-022: إبطال رمز Sanctum الحالي عند تسجيل الخروج

- **الحالة:** منفذ ضمن Issue 8.1 من المرحلة الثامنة.
- **التاريخ:** 13 ديسمبر 2026.
- **المالك:** وحدة Identity.
- **النطاق:** إبطال Personal Access Token المستخدم في طلب Logout فقط، وإعادة استخدامه كرمز غير صالح.
- **المراجع:** ADR-001 لآلية Sanctum، ADR-012 لسياسة PAT، ADR-017 لإصدار PAT، ADR-019 لحماية `/me`.

## القرار والسلوك

1. يعلن المسار الآتي المصادق عليه بـ Sanctum:

```text
POST /api/v1/auth/logout
```

ويستخدم middleware المصادقة وأهلية حساب Identity.

2. يقرأ `LogoutUser` PAT الحالي من المستخدم المصادق عليه عبر API الرسمي في Sanctum. لا يفترض معرف PAT من العميل ولا يقبل معرّف الرمز من Request.

3. يحذف الإجراء سجل `PersonalAccessToken` الحالي فقط. لا يحذف رموز PAT الأخرى لنفس المستخدم.

4. بعد الحذف تعود استعمالات الرمز السابق إلى `401` عبر middleware `auth:sanctum` و`GET /api/v1/me`.

5. لا ينشئ Logout Token جديداً ولا يغير حالة المستخدم ولا يحدث `last_login_at` ولا يضيف جدولاً أو عموداً.

6. نجاح Logout يعيد استجابة JSON عامة:

```json
{
  "message": "Logged out."
}
```

## مواضع التنفيذ

- `app/Modules/Identity/Application/Actions/LogoutUser.php`  
  ينفذ إبطال PAT الحالي ويمنع إبطال رموز عشوائية أو رموز ليست PAT للمستخدم المصادق عليه.
- `app/Modules/Identity/Presentation/Http/Controllers/AuthController.php`  
  يربط الطلب المصادق عليه بـ Logout Action ويرجع النتيجة بوضع HTTP مناسب.
- `app/Modules/Identity/Presentation/Http/routes.php`  
  يعلن مسار POST logout خلف `auth:sanctum` وفحص أهلية الحساب.
- `app/Modules/Identity/Tests/Feature/LogoutTest.php`  
  يغطي غياب المصادقة والرمز غير الصالح وإبقاء رمز ثانٍ صالحاً بعد إبطال الرمز الحالي.
- `docs/api/identity-openapi.yaml`  
  يوثق المسار وأخطاء المصادقة واستجابة النجاح.

## الاختبارات والنتائج

شُغل الاختبار المستهدف:

```text
docker compose exec -T app php artisan test app/Modules/Identity/Tests/Feature/LogoutTest.php
```

النتيجة: **2 اختبارات و11 assertion ناجحة**.

ثبّت الاختبار أن الرمز الحالي يُحذف وأن `/me` يرجع `401` به، بينما يظل PAT آخر لنفس المستخدم صالحاً ويصل إلى `/me`.

شُغلت أيضاً اختبارات تكامل الدخول و`/me` وLogout:

- **27 اختباراً و179 assertion ناجحة**.

شُغلت Suite المشروع الكاملة بعد التنفيذ:

- **86 اختباراً ناجحاً**
- **412 assertion ناجحة**
- **2 حالات غير مكتملة**: Password lifecycle وProfile في مراحل لاحقة
- **0 إخفاقات**

اجتازت الملفات المعدلة فحص Laravel Pint وفحص PHP syntax.

## حدود النطاق

لا تنفذ هذه المهمة الإبطال الشامل لجميع رموز المستخدم. نفذ الإبطال الشامل لاحقاً في Issue 8.2 عبر `RevokeUserTokens`، ويستخدمه middleware أهلية الحساب والتدفقات الأمنية اللاحقة. لا تغيّر هذه المهمة المخطط أو الاعتمادات.

## English summary

Issue 8.1 implements logout for the currently authenticated Sanctum PAT. `LogoutUser` reads only the token resolved for the request and deletes that `PersonalAccessToken` record. It does not revoke other devices or change account state or schema. The new protected POST route returns `Logged out.` and the revoked token fails `/me` with 401, while a second PAT remains valid. Focused logout tests passed 2 tests and 11 assertions; login/`/me`/logout integration passed 27 tests and 179 assertions. The full suite passed 86 tests and 412 assertions, with only password-lifecycle and profile placeholders incomplete and zero failures.
