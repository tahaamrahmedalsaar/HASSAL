# المرحلة الثامنة - Logout وإبطال رموز Identity

- **الحالة:** Issue 8.1 منفذ في 13 ديسمبر 2026.
- **الحالة الحالية:** Issue 8.1 وIssue 8.2 منفذان في 13 ديسمبر 2026.
- **استكمال:** Issue 8.3 منفذ في 13 ديسمبر 2026.
- **مراجعة نهائية:** Issue 8.4 منفذ في 13 ديسمبر 2026.
- **إقفال التوثيق:** Issue 8.5 منفذ في 13 ديسمبر 2026.
- **النطاق المنفذ:** إبطال PAT الحالي عند Logout وإبطال جميع PAT لحساب معيّن.
- **8.3:** توحيد انتقال `SUSPENDED` و`CLOSED` مع الإبطال الذري لكل PAT للحساب.
- **ما تبقى:** الربط الإداري لتغيير كلمة المرور والخروج من كل الأجهزة وتفصيل عمليات التعليق اللاحقة.
- **مراجع التصميم:** ADR-001 وADR-012 وADR-017 وADR-019 وADR-022 وADR-023.
- **مراجع الإقفال:** ADR-024 وADR-025 وADR-026.

## Issue 8.1 — إبطال رمز Sanctum الحالي

الملفات:

- `app/Modules/Identity/Application/Actions/LogoutUser.php`
- `app/Modules/Identity/Presentation/Http/Controllers/AuthController.php`
- `app/Modules/Identity/Presentation/Http/routes.php`
- `app/Modules/Identity/Tests/Feature/LogoutTest.php`
- `docs/api/identity-openapi.yaml`

المسار:

```text
POST /api/v1/auth/logout
```

يتطلب Bearer PAT صالحاً ويستخدم middleware `auth:sanctum` وفحص أهلية حساب Identity.

الإجراء يستخدم الرمز المصادق عليه الحالي ويقع السجل الوحيد المرتبط به في `personal_access_tokens`. لا يقبل معرّف Token من العميل ولا يبطل كل Tokens للحساب.

استجابة النجاح:

```json
{
  "message": "Logged out."
}
```

رمز Logout القديم يعيد `401` عند `GET /api/v1/me`. PAT آخر لنفس الحساب يبقى صالحاً.

لا تغيير Schema ولا جدول أو حزمة جديدة.

## Issue 8.2 — إبطال جميع رموز حساب واحد

الملف:

- `app/Modules/Identity/Application/Actions/RevokeUserTokens.php`

الإجراء يقبل نموذج `User` ولا يقبل معرف PAT أو `user_id` من العميل، ويحذف جميع رموز PAT المرتبطة بالحساب عبر علاقة Sanctum الموجودة. يعيد عدد السجلات المحذوفة.

يستدعي middleware أهلية `/me` الإجراء عند تعليق أو إغلاق أو فقدان التحقق، ثم يمنع الوصول بالرموز الحالية للحساب.

اختبر الإجراء أن حسابين منفصلين لا يتشاركان الإبطال؛ رموز الحساب المستهدف تفشل، بينما يبقى رمز حساب آخر صالحاً.

## Issue 8.3 — توحيد التعليق والإغلاق وإبطال الرموز

الملف:

- `app/Modules/Identity/Application/Actions/SuspendOrCloseAccount.php`

الإجراء يقبل فقط حالتي `SUSPENDED` و`CLOSED`، ويقفل الحساب، ويغير الحالة، ويُبطل جميع PAT في معاملة واحدة. يرفض انتقال الحالة إلى `ACTIVE` أو `PENDING_VERIFICATION`.

لم يُضف مسار إداري عام لأن صلاحيات المشرف أو إدارة المنشآت لم تعتمد بعد. يمكن لمسار إداري لاحق استدعاء الإجراء بعد تطبيق تفويضه الخاص.

## الاختبارات

- غياب الرمز يعيد `401`.
- رمز عشوائي غير صالح يعيد `401`.
- نجاح Logout يحذف PAT الحالي فقط.
- الرمز الملغى يفشل في `/me`.
- PAT آخر لنفس الحساب يبقى صالحاً.

## Issue 8.4 — مراجعة تكامل نهائية للإبطال وإعادة الاستخدام

أُضيف اختبار سلسلة يغطي تسجيل الدخول، Logout للرمز الحالي، رفض إعادة استخدام الرمز الملغى، إبقاء رمز ثانٍ صالحاً مؤقتاً، الإغلاق وإبطال جميع الرموز، ومنع الدخول بعد الإغلاق. كما يثبت أن حساباً آخر ورمزه يظلان صالحين ولا يتأثران بالإبطال المستهدف.

المراجعة لا تنشئ Endpoint أو Schema جديداً ولا تغيّر منطق الإنتاج؛ إنها تحقق سلوك المرحلة الثامنة كسلسلة أمنية مترابطة.

## Issue 8.5 — توثيق وإقفال المرحلة الثامنة

أُغلق التوثيق بعد مراجعة مسارات Identity وعقود OpenAPI وملفات ADR:

- `POST /api/v1/auth/logout` موثق كمسار محمي ويُبطل PAT الحالي فقط.
- `GET /api/v1/me` موثق كمسار مصادق عليه ويحظر اختيار حساب آخر.
- خطة الإبطال الشامل والتعليق والإغلاق موثقة بوضوح، بلا مسار إداري عام لم تعتمد صلاحياته.
- `docs/architecture/ADR-022` إلى `ADR-026` تربط قرارات Logout والإبطال والحالة والمراجعة النهائية.

لا تنفذ هذه المهمة إعادة بناء قاعدة بيانات أو `migrate:fresh` ولا تغير Schema أو Migration.

النتيجة:

- Logout: 2 اختبارات و11 assertion.
- الإبطال الشامل داخل LogoutTest: 3 اختبارات و19 assertion.
- التعليق والإغلاق داخل LogoutTest: 6 اختبارات و33 assertion.
- سلسلة المراجعة النهائية داخل LogoutTest: جزء من مجموعة 7 اختبارات و42 assertion.
- تكامل Login و`/me` وLogout: 27 اختباراً و179 assertion.
- Suite كاملة بعد Issue 8.4: 91 اختباراً و443 assertion، وبحالتين incomplete فقط لـ Password lifecycle وProfile.

## English summary

Phase 8 is implemented and closed through Issues 8.1–8.5. It includes current-PAT logout, target-account all-PAT revocation, atomic `SUSPENDED`/`CLOSED` transitions, and final integration review. OpenAPI documents the protected logout and current-user contracts. No public administrative route or organization authorization system was added, and no schema or migration changed. The full suite passed 91 tests and 443 assertions with only password and profile placeholders incomplete.
