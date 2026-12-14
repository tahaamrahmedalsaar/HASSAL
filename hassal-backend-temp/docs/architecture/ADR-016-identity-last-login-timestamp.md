# ADR-016: تحديث وقت آخر دخول ناجح في Identity

- **الحالة:** متحقق منه ضمن Issue 7.4 من المرحلة السابعة.
- **التاريخ:** 12 ديسمبر 2026.
- **المالك:** وحدة Identity.
- **النطاق:** تحديث `users.last_login_at` بعد نجاح التحقق من المعرف وكلمة المرور وأهلية الحساب. لا يضيف هذا القرار عموداً أو مسار HTTP.
- **المراجع:** ADR-012 لسياسة دخول Identity، وADR-015 للتحقق من بيانات الحساب وأهليته.

## القرار والسلوك

1. يحدّث `LoginUser` قيمة `last_login_at` فقط بعد أن ينجح تطبيع معرف الدخول، والعثور على الحساب، والتحقق من كلمة المرور، والتأكد من أن حالة الحساب `ACTIVE` وأن `verified_at` غير فارغ.
2. عند فشل أي شرط، يرمي الإجراء فشل المصادقة العام قبل كتابة `last_login_at`. تبقى قيمة الحقل السابقة كما هي، بما في ذلك كونها `NULL`.
3. يستخدم الإجراء `forceFill` لتحديث الحقل الذي لا تسمح قائمة `$fillable` بتعيينه كمدخل ملف شخصي. يتولى Eloquent Cast الموجود في `User` تحويل الحقل إلى `immutable_datetime` عند قراءته.
4. لا يصدر تحديث الوقت Sanctum PAT بحد ذاته؛ يبقى إصدار الرمز خطوة مستقلة بعد نجاح المصادقة وفق ADR-012.

## التنفيذ والاختبارات

- `app/Modules/Identity/Application/Actions/LoginUser.php`  
  ينفذ تحديث `last_login_at` في نهاية مسار النجاح فقط. كان هذا السلوك موجوداً بالفعل بعد تنفيذ Issue 7.3؛ لم تتطلب Issue 7.4 تغييراً إضافياً في منطق الإنتاج.
- `app/Modules/Identity/Domain/Models/User.php`  
  يعرّف Cast الموجود `last_login_at` كـ `immutable_datetime`. لم يُعدّل النموذج.
- `app/Modules/Identity/Tests/Feature/LoginTest.php`  
  أضيف تأكيد صريح في اختباري النجاح أن الحقل يبدأ فارغاً ثم يصبح غير فارغ بعد المصادقة. وتتحقق اختبارات كلمة المرور الخاطئة والحساب غير المؤهل الموجودة من بقاء القيمة السابقة كما هي وعدم إنشاء أي Sanctum PAT.

شُغّل الاختبار المستهدف داخل حاوية التطبيق:

```text
docker compose exec -T app php artisan test app/Modules/Identity/Tests/Feature/LoginTest.php
```

النتيجة: **نجحت 10 اختبارات مع 38 assertion**. كما اجتاز `LoginUser.php` و`LoginTest.php` فحص Laravel Pint. لم تُشغّل مجموعة الاختبارات الكاملة ضمن هذه المهمة.

## أثر قاعدة البيانات

يستخدم التنفيذ العمود الموجود `users.last_login_at` فقط. لم تُضف Migration أو يتغير أي جدول أو اسم أو علاقة.

## English summary

Issue 7.4 verifies that `LoginUser` updates the existing `users.last_login_at` column only after identifier normalization, password verification, and account eligibility checks all succeed. Failure paths preserve the previous timestamp and do not create a Sanctum PAT. The `User` model's existing `immutable_datetime` cast is reused. The production behavior was already present from Issue 7.3, so this issue added explicit assertions that successful login changes a null timestamp while existing failure tests verify it remains unchanged. The targeted Docker test passed: 10 tests and 38 assertions; Pint checks passed. No schema or dependency changes were made.
