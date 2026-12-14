# ADR-028: عقد تحديث اسم الملف الشخصي في Identity

- **الحالة:** مكتمل ضمن Issue 10.1 وIssue 10.2 من المرحلة العاشرة.
- **التاريخ:** 13 ديسمبر 2026.
- **المالك:** وحدة Identity.
- **النطاق:** إنشاء Request وDTO وتدفق Application وHTTP لتحديث اسم الحساب بواسطة المستخدم المصادق عليه.
- **المراجع:** ADR-019 لملف المستخدم الحالي وADR-012 لحدود الهوية وعدم تعيين حقول الخادم.

## القرار والسلوك

1. يقبل المسار `PATCH /api/v1/me/profile` حقل `name` فقط.
2. يحد `name` بـ 150 محرفاً ولا يقبل الاسم فارغاً بعد trim.
3. يرفض الطلب حقول النظام واعتماد المسار: `status` و`verified_at` و`last_login_at` و`password_hash` و`password` و`password_confirmation` و`public_id` و`remember_token`.
4. يستخدم `FailOnUnknownFields` رفض حقول مثل `user_id` وحقولاً غير معتمدة أخرى قبل وصولها إلى Action.
5. يبني Controller `UpdateProfileData` حصراً من بيانات `UpdateProfileRequest::validated()` وينفذ `UpdateProfile` بالمستخدم المصادق عليه فقط.
6. لا يحدث Action إلا عمود `name` ولا يمرر حقولاً خارج allowlist أو يعيد مفاتيح الاعتماد.

## مواضع التنفيذ

- `app/Modules/Identity/Presentation/Http/Requests/UpdateProfileRequest.php`
  يحدد contract المدخل ويزيل المسافات الطرفية ويرفض حقول النظام والحقول غير المعتمدة.
- `app/Modules/Identity/Application/DTOs/UpdateProfileData.php`
  يمثل اسم الملف المنظف ويثبت أنه غير فارغ وأقل من الحد المعتمد.
- `app/Modules/Identity/Application/Actions/UpdateProfile.php`
  يحدث حقل `name` في مستخدم مصادق عليه ولا يعرف HTTP أو حقولاً زائدة.
- `app/Modules/Identity/Presentation/Http/Controllers/ProfileController.php`
  يستخرج المستخدم من الطلب ويحول نجاح التحديث إلى UserResource.
- `app/Modules/Identity/Presentation/Http/routes.php`
  يعلن المسار المحمي بـ `auth:sanctum` وأهلية حساب Identity.
- `app/Modules/Identity/Tests/Feature/ProfileTest.php`
  يغطي المصادقة والتحديث الناجح والتحقق والحقول المحمية وحقول المستخدم الآخر.
- `docs/api/identity-openapi.yaml`
  يوثق PATCH وحقول الطلب والاستجابة وأخطاء المصادقة والتحقق.

## الاختبارات والنتائج

شُغل الاختبار المستهدف:

```text
docker compose exec -T app php artisan test app/Modules/Identity/Tests/Feature/ProfileTest.php
```

النتيجة:

- **4 اختبارات ناجحة**
- **39 assertion ناجحة**

تغطي الاختبارات رفض عدم المصادقة وتحديث الاسم المنظف وعدم تغيير public_id والحالة والتحقق وكلمة المرور، ورفض الاسم الفارغ أو الأطول من 150، ورفض حقول النظام والاعتماد ومفتاح مستخدم آخر.

شُغلت Suite المشروع الكاملة بعد التنفيذ:

- **100 اختبار ناجح**
- **525 assertion ناجحة**
- **0 حالات غير مكتملة**
- **0 إخفاقات**

اجتازت الملفات الستة المعدلة فحص Pint وPHP syntax، كما اجتاز OpenAPI فحص YAML في Node.js.

## أثر قاعدة البيانات وحدود النطاق

- لا Migration أو جدول أو عمود أو علاقة أو حزمة جديدة.
- يحدث عمود `users.name` الموجود فقط.
- لا تتضمن المهمة تحديث البريد أو الهاتف؛ هذه مهام تحقق قنوات مستقلة لاحقاً.
- لا ينفذ هذا Issue حماية حقول إضافية خارج allowlist أو سلوكاً موازياً لتحديث الملف.

## English summary

Issue 10.1 implements the profile name-update contract only. `UpdateProfileRequest` accepts a trimmed 1–150-character name and rejects system, credential, ownership, and unknown fields. `UpdateProfileData` is the application input object; `UpdateProfile` changes only `users.name`; `ProfileController` derives the account exclusively from the Sanctum request. `PATCH /api/v1/me/profile` is protected and documented in OpenAPI. Focused tests passed 4 tests and 39 assertions, and the full suite passed 100 tests and 525 assertions with zero incomplete tests and no failures. No schema or dependency changes were made.
