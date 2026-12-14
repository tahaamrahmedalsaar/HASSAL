# ADR-017: إصدار Sanctum PAT لتسجيل الدخول

- **الحالة:** منفذ ضمن Issue 7.5 من المرحلة السابعة.
- **التاريخ:** 12 ديسمبر 2026.
- **المالك:** وحدة Identity.
- **النطاق:** إصدار رمز Sanctum بعد نجاح التحقق من الحساب، وفق سياسة ADR-012. لا يضيف مسار تسجيل دخول أو `/me` إنتاجياً.
- **المراجع:** ADR-001 لآلية المصادقة، ADR-012 لاسم الرمز وAbilities ومدة صلاحيته، وADR-015 وADR-016 لتدفق التحقق وتحديث وقت الدخول.

## القرار والسلوك

1. يستخدم `SanctumTokenIssuer` واجهة Sanctum الرسمية عبر `User::createToken()` على نموذج Identity الوحيد الذي يستخدم `HasApiTokens`.
2. يثبت الخادم اسم الرمز `hassal-mobile` والـ abilities `['*']` كما حدد ADR-012؛ لا تؤخذ هذه القيم من الطلب.
3. يمرر الإصدار تاريخ انتهاء محسوباً من `config('sanctum.expiration')`. يجب أن تكون القيمة عدداً صحيحاً موجباً؛ يفشل الإصدار بوضوح إذا كانت غير مضبوطة بدلاً من إصدار رمز بلا انتهاء محدد.
4. يحفظ Sanctum SHA-256 digest للجزء السري في عمود `token`، ويعيد `plainTextToken` مرة واحدة إلى طبقة التطبيق عبر `LoginUserResult`. لا يضمّن الرمز الخام في نموذج المستخدم أو سجلات التطبيق.
5. يستدعي `LoginUser` منفذ إصدار الرمز بعد نجاح تطبيع المعرف والتحقق من كلمة المرور وأهلية الحساب. تُحفظ كتابة `last_login_at` وإدراج الرمز ضمن معاملة واحدة كي لا تبقى حالة دخول جزئية عند فشل الإصدار.
6. يستخدم التطبيق عقد `PersonalAccessTokenIssuer` في Identity؛ ويربط `IdentityServiceProvider` هذا العقد بتنفيذ Sanctum. بذلك تبقى Application معتمدة على عقد الوحدة لا على كلاس Infrastructure مباشرة.
7. لا يضاف مسار `/me` إنتاجي في هذه المهمة. اختبر عدم كشف الرمز على مسار محمي مؤقت داخل الاختبار؛ يجب اختبار مورد `/me` الفعلي عند تنفيذ واجهته.

## الملفات ووظيفة كل منها

- `app/Modules/Identity/Infrastructure/Tokens/SanctumTokenIssuer.php`  
  محول البنية التحتية الذي ينفذ إصدار Sanctum PAT والاسم والـ abilities والانتهاء.
- `app/Modules/Identity/Domain/Contracts/PersonalAccessTokenIssuer.php`  
  عقد الوحدة لإصدار الرمز دون جعل Application مرتبطة بتفاصيل Sanctum.
- `app/Modules/Identity/IdentityServiceProvider.php`  
  يربط العقد بتنفيذ Sanctum، وفق نمط تسجيل عقد ناقل التحقق الموجود في الوحدة.
- `app/Modules/Identity/Application/Actions/LoginUser.php`  
  يستدعي الإصدار بعد نجاح المصادقة فقط، ويجمع التحديث وإدراج الرمز في معاملة واحدة.
- `app/Modules/Identity/Application/DTOs/LoginUserResult.php`  
  ينقل المستخدم المصادق عليه والنص الخام أحادي الإرجاع إلى طبقة العرض؛ ولا يعرّف سلوكاً لتسلسل المستخدم والرمز تلقائياً.
- `app/Modules/Identity/Tests/Feature/LoginTest.php`  
  يختبر مسار الدخول وإصدار الرمز والرفض عند الفشل وانتهاء الصلاحية. يستخدم مسار `/me` اختباريّاً مؤقتاً ولا يضيف Route إنتاجياً.

## الاختبارات والنتائج

تغطي الاختبارات:

- إصدار سجل PAT واحد للحساب عند نجاح المصادقة، والتحقق من الاسم `hassal-mobile` والـ abilities `['*']` والانتهاء وفق إعداد Sanctum الحالي.
- أن قيمة `plainTextToken` لا تساوي القيمة المخزنة، وأن القيمة المخزنة هي SHA-256 للجزء السري من الرمز.
- عدم ظهور الرمز الخام في استجابة المستخدم على المسار المحمي الاختباري، وعدم إجراء استدعاءات تسجيل أثناء مسار الإصدار المختبر.
- رفض الرمز بعد جعل `expires_at` في الماضي.
- عدم إنشاء سجل PAT عند معرف أو كلمة مرور غير صحيحة أو حساب غير مؤهل.

شُغّل الاختبار المستهدف داخل حاوية التطبيق:

```text
docker compose exec -T app php artisan test app/Modules/Identity/Tests/Feature/LoginTest.php
```

النتيجة: **نجحت 11 اختباراً مع 65 assertion**. واجتازت الملفات الستة المعدلة فحص Laravel Pint. لم تُشغّل مجموعة الاختبارات الكاملة ضمن هذه المهمة.

## أثر قاعدة البيانات وحدود النطاق

- يستخدم الإدراج جدول `personal_access_tokens` وأعمدته الحالية عبر Sanctum؛ لا توجد Migration أو تغييرات Schema أو علاقات جديدة.
- لا تقبل الواجهة اسم جهاز من العميل، ولا يتغير LoginRequest.
- لا يضيف هذا القرار Endpoint إنتاجياً لتسجيل الدخول أو `/me`. يبقى اختبار كشف الاستجابة مؤقتاً إلى أن تنفذ واجهة الملف الشخصي.
- لا تمنح abilities `['*']` صلاحيات تجارية أو عضوية منشأة، وفق ADR-012.

## English summary

Issue 7.5 adds Sanctum PAT issuance after `LoginUser` has authenticated an eligible account. The Infrastructure adapter uses `User::createToken()` with the server-defined `hassal-mobile` name, `['*']` abilities, and an explicit expiration derived from `sanctum.expiration`. Sanctum persists the token digest while `LoginUserResult` carries the one-time plaintext value to the presentation layer. The account timestamp update and token insertion run in one transaction. Focused tests verify one token on success, its stored hash/name/abilities/expiry, no token on failures, no raw token in the tested user response or application logs, and rejection after expiration. The Docker suite passed 11 tests and 65 assertions; Pint passed for all six changed PHP files. No schema or dependency changes were made. A production login endpoint and `/me` route remain outside this issue.
