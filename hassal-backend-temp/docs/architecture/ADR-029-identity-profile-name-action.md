# ADR-029: تنفيذ تحديث اسم المستخدم في Application

- **الحالة:** منفذ ضمن Issue 10.2 من المرحلة العاشرة.
- **التاريخ:** 13 ديسمبر 2026.
- **المالك:** وحدة Identity.
- **النطاق:** حماية وتنفيذ تحديث `users.name` داخل `UpdateProfile` ومنع تعديل حقول النظام.
- **المراجع:** ADR-028 لعقد Request وDTO، وADR-019 لملف المستخدم الحالي.

## القرار والسلوك

1. ينفذ `UpdateProfile` التحقق في حدود Application، لا يعتمد حصراً على HTTP أو DTO.
2. يزيل الإجراء المسافات الطرفية ويمنع الاسم فارغاً أو أطول من 150 محرفاً Unicode.
3. يحدث الإجراء عمود `name` فقط ويستخدم `$forceFill` لتجنب قبول حقول DTO إضافية.
4. لا يحدث `status` أو `verified_at` أو `last_login_at` أو `password_hash` أو `public_id` أو أي حقول اعتمادات.
5. يعيد الإجراء نموذج المستخدم بعد refresh كي يعكس القيمة المحفوظة دون بيانات حساسة.

## مواضع التنفيذ

- `app/Modules/Identity/Application/Actions/UpdateProfile.php`
  يضع التحقق الملزمي وتحديد allowlist ويحدث اسم المستخدم.
- `app/Modules/Identity/Application/DTOs/UpdateProfileData.php`
  ينقل الاسم مع تحقق DTO إضافي، ولا يحتوي حقولاً نظامية.
- `app/Modules/Identity/Tests/Feature/ProfileTest.php`
  يختبر استدعاء Action المباشر والتحديث الناجح وبقاء حقول النظام على قيمها.

## الاختبارات والنتائج

شُغل الاختبار المستهدف:

```text
docker compose exec -T app php artisan test app/Modules/Identity/Tests/Feature/ProfileTest.php
```

النتيجة:

- **5 اختبارات ناجحة**
- **46 assertion ناجحة**

يغطي الاختبار المصادقة وتحديث الاسم الناجح ورفض الاسم الناقص/الفارغ/الطويل وحقول النظام، ويثبت عند الاستدعاء المباشر أن public_id والحالة والتحقق وكلمة المرور ووقت الدخول لا تتغير.

شُغلت Suite المشروع الكاملة:

- **101 اختبار ناجح**
- **532 assertion ناجحة**
- **0 حالات غير مكتملة**
- **0 إخفاقات**

اجتاز الملفان المعدلان فحص Pint وPHP syntax.

## أثر قاعدة البيانات وحدود النطاق

- لا Migration أو جدول أو عمود أو علاقة أو حزمة جديدة.
- يتغير عمود `users.name` الموجود فقط.
- لا يتضمن Issue 10.2 إدارة جهات اتصال أو تغيير البريد أو الهاتف.

## English summary

Issue 10.2 implements and hardens `UpdateProfile` at the Application boundary. It trims names, rejects empty or over-150-character values, updates only `users.name`, and leaves status, verification, login timestamp, public ID, and password fields unchanged. The focused suite passed 5 tests and 46 assertions, while the full Docker suite passed 101 tests and 532 assertions with no incomplete tests or failures. No schema or dependency changes were made.
