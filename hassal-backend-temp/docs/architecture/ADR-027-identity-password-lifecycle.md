# ADR-027: دورة كلمة مرور Identity

- **الحالة:** منفذ ضمن المرحلة التاسعة، 13 ديسمبر 2026.
- **المالك:** وحدة Identity.
- **النطاق:** Forgot Password وReset Password وChange Password باستخدام تحديات Identity الحالية وSanctum PAT.
- **المراجع:** ADR-002 وADR-004 وADR-008 وADR-010 وADR-012 وADR-023.

## القرار والسلوك

1. تستخدم المرحلة التاسعة تحديات `AuthChallengeService` ذات الغرض `PASSWORD_RESET` بدلاً من Laravel Password Broker مستقل. لا ينشأ جدول استعادة مواز ولا مخطط جديد.
2. يعيد `POST /api/v1/auth/forgot-password` استجابة `202` عامة لكل معرف. لا يكشف وجود حساب أو حالة أهليته، ويصدر التحدي فقط لحساب نشط ومتحقق وقناة أساسية متحققة.
3. يحد طلب Forgotten Password الاتصال والمصدر: 3 محاولات لكل معرف مطبع و10 لكل عنوان مصدر خلال 15 دقيقة. المفاتيح تستخدم HMAC ولا تحتوي البريد أو الهاتف الخام.
4. يعيد `POST /api/v1/auth/reset-password` نجاحاً عند رمز صالح، ويستهلك التحدي مرة واحدة ويحدث `password_hash` ويُبطل جميع PAT للحساب. الرمز الخطأ يزداد عداده؛ المنتهي والمستنفد والرمز المفقود يعيد استجابة عامة دون نجاح.
5. يطلب `POST /api/v1/auth/change-password` مصادقة Sanctum وكلمة المرور الحالية والجديدة وتأكيدها. لا يقبل استخدام كلمة المرور الجديدة نفسها والحالية.
6. عند نجاح Reset أو Change، يحذف الإجراء كل PAT للحساب باستخدام `RevokeUserTokens`. لا تبقى جلسات قديمة على حساب كلمة المرور الجديد.
7. تتبع جميع العمليات الحد الأدنى لكلمة المرور المعتمد في تسجيل Identity: 12 محرفاً مع حد أقصى 72 محرفاً.
8. تستخدم طلبات Password `FailOnUnknownFields` لرفض حقول خارج العقد وعدم تمرير حقول حالة أو hashes من العميل.

## مواضع التنفيذ

- `app/Modules/Identity/Presentation/Http/Requests/ForgotPasswordRequest.php`
  يتعامل مع معرف واحد بحد 512 ويرفض حقولاً إضافية.
- `app/Modules/Identity/Presentation/Http/Requests/ResetPasswordRequest.php`
  يتحقق من `identifier` ورمز ستة خانات وكلمة مرور مؤكدة ضمن الحدود المعتمدة.
- `app/Modules/Identity/Presentation/Http/Requests/ChangePasswordRequest.php`
  يتحقق من كلمة المرور الحالية والجديدة المؤكدة ويرفض استخدام كلمة المرور نفسها.
- `app/Modules/Identity/Application/DTOs/ForgotPasswordData.php`
- `app/Modules/Identity/Application/DTOs/ResetPasswordData.php`
- `app/Modules/Identity/Application/DTOs/ChangePasswordData.php`
  تنقل مدخلات التطبيق الصريحة دون تمرير FormRequest أو حقول HTTP إضافية.
- `app/Modules/Identity/Application/Actions/RequestPasswordReset.php`
  يطبع المعرف ويحدد الحساب والقناة المؤهلين ويصدر `PASSWORD_RESET`، وتبقى الاستجابة عامة.
- `app/Modules/Identity/Application/Actions/ResetPassword.php`
  يستهلك التحدي ويحدث Hash ويُبطل PAT داخل معاملة واحدة.
- `app/Modules/Identity/Application/Actions/ChangePassword.php`
  يتحقق من كلمة المرور الحالية ويحدث Hash ويُبطل PAT للحساب المصادق عليه.
- `app/Modules/Identity/IdentityServiceProvider.php`
  يسجل حدود Forgot وReset وChange ويستخدم Cache مشتركاً في الإنتاج.
- `app/Modules/Identity/Presentation/Http/Controllers/AuthController.php`
  يحول مدخلات HTTP إلى DTO والأخطاء إلى استجابات عامة وآمنة.
- `app/Modules/Identity/Presentation/Http/routes.php`
  يعلن مسارات Forgot وReset وChange ويحمي Change بـ Sanctum وأهلية الحساب.
- `docs/api/identity-openapi.yaml`
  يوثق العقود والاستجابات وحدودها.

## الاختبارات والنتائج

شُغل الاختبار المستهدف:

```text
docker compose exec -T app php artisan test app/Modules/Identity/Tests/Feature/PasswordLifecycleTest.php
```

النتيجة:

- **5 اختبارات ناجحة**
- **43 assertion ناجحة**

تغطي الاختبارات:

- Forgot Password لحساب موجود وغير موجود بإستجابة `202` عامة.
- إصدار `PASSWORD_RESET` وإرسال التحدي إلى القناة المؤهلة.
- Reset ناجح وتحديث Hash واستهلاك التحدي وإبطال PAT.
- رفض رمز خاطئ ومنتهي ومشوّه دون تغيير كلمة المرور.
- رفض إعادة استخدام رمز Reset بعد نجاحه.
- Change ناجح والفشل بكلمة حالية خاطئة وإبطال PAT القديمة.
- حدود Forgot Password و`Retry-After`.

شُغلت Suite المشروع الكاملة بعد التنفيذ:

- **96 اختباراً ناجحاً**
- **486 assertion ناجحة**
- **1 حالة غير مكتملة**: Profile behavior في مرحلة لاحقة
- **0 إخفاقات**

اجتازت ملفات المرحلة صياغة PHP وفحص Laravel Pint.

## أثر قاعدة البيانات وحدود النطاق

- لا جدول أو عمود أو Migration أو علاقة جديدة.
- يستخدم Reset جدول التحديات الموجود لغرض `PASSWORD_RESET` ويحدث `users.password_hash` ويستخدم PAT الموجود للإبطال.
- لا يستخدم Password Broker منفصلاً ولا ينشئ Reset Token بنمط متعارض.
- لا ينفذ إرسال مزود SMS فعلياً في هذه المهمة؛ يستخدم `AuthChallengeService` وناقل الإرسال المعتمد الذي نفذته المرحلة السادسة.
- لا يغير هذه المهمة Login أو `/me` أو صلاحيات المنشآت؛ تبقى العمليات اللاحقة هي تغيير جهة الاتصال والملف الشخصي.

## English summary

Phase 9 implements the complete password lifecycle in Identity using the existing challenge system and Sanctum PAT infrastructure. Forgot Password returns a generic 202 and issues a `PASSWORD_RESET` challenge only for an eligible primary verified contact. Reset Password consumes a valid challenge, updates `password_hash`, and revokes all PATs. Change Password verifies the current password, rejects the same password, updates the hash, and revokes all PATs. All password inputs are bounded and unknown fields are rejected. Rate limits cover forgot/reset/change operations and cache keys use HMAC for identifiers. The focused password suite passed 5 tests and 43 assertions, and the full suite passed 96 tests and 486 assertions with only the profile placeholder incomplete and zero failures. No schema or dependency changes were made.
