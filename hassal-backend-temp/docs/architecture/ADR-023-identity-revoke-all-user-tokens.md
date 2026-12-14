# ADR-023: إبطال جميع رموز Sanctum لحساب Identity

- **الحالة:** منفذ ضمن Issue 8.2 من المرحلة الثامنة.
- **التاريخ:** 13 ديسمبر 2026.
- **المالك:** وحدة Identity.
- **النطاق:** إبطال جميع PAT المملوكة لحساب واحد، مع إعادة استخدام الإجراء من سياسة عدم أهلية الحساب.
- **المراجع:** ADR-001 لآلية Sanctum، ADR-012 لسياسة PAT، ADR-022 لإبطال الرمز الحالي عند Logout، وADR-019 لفحص أهلية `/me`.

## القرار والسلوك

1. تنفذ `RevokeUserTokens` كـ Application Action مستقل في الوحدة.
2. يستقبل الإجراء نموذج `User` فقط ويحذف جميع سجلات `personal_access_tokens` التي يملكها ذلك النموذج عبر علاقة Eloquent polymorphic الموجودة.
3. يعيد الإجراء عدد السجلات المحذوفة. لا يسمح بالقيمة أو معرف مستخدم من العميل في منطق الإجراء نفسه.
4. لا يحذف الإجراء رموز حسابات أخرى. التفريق يتم بمعرّف المستخدم وحقل نوع النموذج داخل علاقة `tokens()`.
5. لا يضيف الإجراء Endpoint عاماً في هذه المهمة. يبقى الربط الإداري والسياسات اللاحقة مسؤولاً عن استدعائه عند التعليق أو تغيير كلمة المرور أو الخروج من كل الأجهزة أو حادث أمن.
6. يستخدم middleware أهلية `/me` الإجراء عند اكتشاف حساب غير مؤهل، ثم يعيد `401` ويمنع استمرار أي PAT للحساب.

## مواضع التنفيذ

- `app/Modules/Identity/Application/Actions/RevokeUserTokens.php`  
  ينفذ الإبطال الشامل لحساب واحد ويعيد عدد الرموز المحذوفة.
- `app/Modules/Identity/Presentation/Http/Middleware/EnsureIdentityAccountEligible.php`  
  يستدعي الإجراء عند الحالة المعلقة أو المغلقة أو غير المتحققة ويمنع الوصول للـ `/me`.
- `app/Modules/Identity/Tests/Feature/LogoutTest.php`  
  يختبر أن حسابين يملكان رموزاً مستقلة، وأن إبطال حساب واحد لا يمس رمز الحساب الآخر.

لا ينشئ الإجراء جدولاً أو عموداً ولا يحتاج حزمة أو Pattern منفصلة.

## الاختبارات والنتائج

شُغل الاختبار المستهدف:

```text
docker compose exec -T app php artisan test app/Modules/Identity/Tests/Feature/LogoutTest.php
```

النتيجة: **3 اختبارات و19 assertion ناجحة**.

ثبّت الاختبار إبطال اثنين من PAT لحساب مستهدف وإبقاء PAT حساب آخر صالحاً، ثم رفض الرموز المستهدفة عند `GET /api/v1/me`.

شُغلت اختبارات التكامل:

```text
docker compose exec -T app php artisan test app/Modules/Identity/Tests/Feature/LogoutTest.php app/Modules/Identity/Tests/Feature/MeTest.php app/Modules/Identity/Tests/Feature/LoginTest.php
```

النتيجة: **19 اختباراً و120 assertion ناجحة**.

شُغلت Suite المشروع الكاملة بعد الربط:

- **87 اختباراً ناجحاً**
- **420 assertion ناجحة**
- **2 حالات غير مكتملة**: Password lifecycle وProfile في مراحل لاحقة
- **0 إخفاقات**

اجتازت الملفات المعدلة فحص Laravel Pint وفحص PHP syntax.

## حدود النطاق

لا تنشئ هذه المهمة مساراً عاماً لتسجيل الخروج من كل الأجهزة ولا تربط الإجراء آلياً بتغيير كلمة المرور أو التعليق الإداري خارج استخدام middleware الحالي. الإجراء جاهز ليستخدمه تنفيذ تلك السياسات في مرحلة لاحقة.

## English summary

Issue 8.2 implements `RevokeUserTokens`, an Application action that deletes every Sanctum PAT belonging to one supplied `User` through the existing polymorphic relation. It does not accept a client-controlled token or user identifier and does not affect another account. The current `/me` eligibility middleware now delegates suspension/closure revocation to this action. A test suite proved both target tokens return 401 after revocation while another account's token remains valid. Targeted tests passed 19 tests and 120 assertions, and the full suite passed 87 tests and 420 assertions, with two known password/profile placeholders incomplete and zero failures. No schema or dependency changes were made.
