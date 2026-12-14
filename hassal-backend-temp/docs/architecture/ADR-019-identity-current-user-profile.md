# ADR-019: حماية واجهة المستخدم الحالي في Identity

- **الحالة:** منفذ ضمن Issue 7.7 من المرحلة السابعة.
- **التاريخ:** 13 ديسمبر 2026.
- **المالك:** وحدة Identity.
- **النطاق:** حماية `GET /api/v1/me` بواسطة Sanctum، وإظهار حقول الحساب العامة فقط للمستخدم المرتبط بالرمز، وإبطال الرموز عند فقدان أهلية الحساب.
- **المراجع:** ADR-001 لآلية Sanctum PAT، ADR-012 لاسم الرمز وAbilities وحالة الحساب، ADR-017 لإصدار PAT، وADR-018 لواجهة الدخول وحدودها.

## القرار والسلوك

1. يسجل ملف مسارات Identity المسار الآتي:

   ```text
   GET /api/v1/me
   ```

   ويستخدم ترتيب Middleware التالي:

   - `auth:sanctum` للتحقق من PAT.
   - `EnsureIdentityAccountEligible` لإعادة التحقق من حالة الحساب والتحقق الأساسي.

2. لا يقبل المسار ولا الطلب `user_id` لتحديد حساب آخر. يحصل Controller على المستخدم حصراً من `$request->user()` الذي يملأه Sanctum من الرمز المصادق عليه.

3. يعيد `UserResource` قائمة حقول عامة محددة فقط:

   - `public_id`
   - `name`
   - `email`
   - `phone_e164`
   - `status`
   - `verified_at`
   - `last_login_at`

   لا تعرض القائمة المفتاح الرقمي `id` ولا `password_hash` ولا `remember_token` ولا الرمز الخام أو بصماته أو abilities.

4. لا يوجد Token أو يوجد Token غير صالح أو منتهي: يعيد Sanctum استجابة `401`.

5. حساب موقوف أو مغلق أو غير متحقق بعد إصدار الرمز لا يعتبر مؤهلاً لاستدعاء `/me`. يُبطل middleware جميع PAT للحساب ثم يعيد `401`، كي لا يبقى رمز قديم صالحاً بعد تعليق الحالة أو إغلاقها أو فقدان التحقق.

6. يطبق middleware الحل نفسه عند `PENDING_VERIFICATION` أيضاً، ولو لم يتم إصدار الرمز للحساب أصلاً عبر Login. الحالة النشطة مع `verified_at` غير فارغ هي الشرط الوحيد لتمرير المسار.

## مواضع التنفيذ

- `app/Modules/Identity/Presentation/Http/Routes.php`  
  يعلن المسار ويجمع middleware المصادقة وفحص أهلية الحساب.
- `app/Modules/Identity/Presentation/Http/Controllers/ProfileController.php`  
  يستخرج المستخدم فقط من الطلب المصادق عليه ويسلمه إلى Resource؛ لا يبحث بالـ query parameters أو user_id.
- `app/Modules/Identity/Presentation/Http/Resources/UserResource.php`  
  يحدد القائمة البيضاء لحقول ملف المستخدم ولا يعيد بيانات الاعتماد أو Secrets.
- `app/Modules/Identity/Presentation/Http/Middleware/EnsureIdentityAccountEligible.php`  
  يعيد التحقق من حالة `ACTIVE` ووجود `verified_at` ويُبطل رموز PAT للحساب غير المؤهل.
- `app/Modules/Identity/Tests/Feature/MeTest.php`  
  اختبارات غياب الرمز والرمز غير الصالح والمنتهي، وملكية الرمز، وتجاهل `user_id`، وتعليق الحساب وإبطال رموزه.
- `docs/api/identity-openapi.yaml`  
  يوثق المسار المحمي وحقل `data` وحقول الاستجابة ورمز `401`.

## الاختبارات والنتائج

شُغّل الاختبار المستهدف داخل حاوية التطبيق:

```text
docker compose exec -T app php artisan test app/Modules/Identity/Tests/Feature/MeTest.php
```

النتيجة: **نجحت 4 اختبارات مع 26 assertion**.

تغطي الاختبارات غياب الرمز والرمز العشوائي، والرمز المنتهي، وكون المستخدم المعاد هو صاحب الرمز حتى عند إرسال `user_id` لشخص آخر، وتعليق الحساب بعد إصدار الرمز وإبطال جميع PAT المرتبطة به.

اجتازت الملفات المنفذة فحص Laravel Pint. لم تُشغّل مجموعة الاختبارات الكاملة ضمن هذه المهمة.

## أثر قاعدة البيانات وحدود النطاق

- لا تغييرات Schema أو Migration أو أسماء جدول أو علاقة.
- يستخدم إبطال الحساب الجدول الموجود `personal_access_tokens` ويحذف سجلاته فقط للحساب غير المؤهل؛ لا يضيف عمود حالة إلى الجدول.
- لا تضع الواجهة abilities أو صلاحيات منشآت؛ التفويض التجاري يبقى مسؤولية Policies وGates اللاحقة.
- يظل إبطال الرموز عند تعليق الحساب أو إغلاقه متسقاً مع فحص `/me`؛ يمكن إعادة استخدام السياسة نفسها في استدعاءات الخدمات المستقبلية.

## English summary

Issue 7.7 adds protected `GET /api/v1/me` with Sanctum and an Identity account-eligibility middleware. The controller reads the account only from the authenticated request, and `UserResource` exposes a strict public allowlist. Missing, invalid, and expired tokens return 401. A `user_id` query parameter is ignored. If an account becomes suspended, closed, pending, or loses verification after issuance, `/me` returns 401 and revokes all of that user's existing Sanctum PAT records. No schema or dependency changes were made. The focused Docker suite passed 4 tests and 26 assertions; Pint passed for the five PHP implementation/test files.
