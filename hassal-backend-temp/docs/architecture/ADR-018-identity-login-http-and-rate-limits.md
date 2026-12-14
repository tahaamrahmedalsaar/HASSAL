# ADR-018: واجهة دخول Identity وحدود المحاولات

- **الحالة:** منفذ ضمن Issue 7.6 من المرحلة السابعة.
- **التاريخ:** 13 ديسمبر 2026.
- **المالك:** وحدة Identity.
- **النطاق:** ربط `POST /api/v1/auth/login` بطلب الدخول وDTO والإجراء وإصدار Sanctum PAT، وتطبيق حدود خمس محاولات في الدقيقة حسب المصدر والمعرف المطبّع.
- **المراجع:** ADR-012 لسياسة Sanctum ودخول الهاتف والبريد، ADR-013 لعقد الطلب، ADR-015 للتحقق والأهلية، ADR-017 لإصدار PAT، ودليل التنفيذ قسم 8.

## القرار والسلوك

1. يعلن ملف مسارات الوحدة المسار:

   ```text
   POST /api/v1/auth/login
   ```

   ويحوّله إلى `AuthController::login` ضمن middleware باسم `throttle:identity-login`.

2. يبني Controller كائن `LoginUserData` حصراً من `LoginRequest::validated()`، وينفذ `LoginUser`. ويمنع Request أو حقولاً نظامية أو حقولاً إضافية من الانتقال إلى طبقة التطبيق.

3. عند نجاح المصادقة يعيد المسار JSON موحداً يحتوي:

   - `message`
   - `access_token`
   - `token_type`
   - بيانات المستخدم المسموح إظهارها في الاستجابة مثل `public_id` و`name` والقناة والحالة وأوقات التحقق والدخول

   النص الخام للرمز ظاهر مرة واحدة فقط في استجابة الدخول الناجح ولا يكتب في السجلات.

4. عند فشل المصادقة يعيد المسار رسالة عامة:

   ```text
   The login credentials are invalid.
   ```

   ولا يميز الاستجابة بين معرف غير موجود وكلمة مرور خاطئة وحساب غير مؤهل.

5. يطبق `identity-login` عدادين مستقلين لمدة دقيقة:

   - خمس محاولات حسب عنوان المصدر الموثوق.
   - خمس محاولات حسب المعرف المطبّع.

   يطلب تجاوز أحدهما استجابة `429` مع رأس `Retry-After`.

6. لا يستخدم مفتاح Cache البريد أو الهاتف الخام. تطبع قيمة `identifier` عبر `ContactNormalizer` ثم تجزأ النتيجة HMAC-SHA256 بمفتاح Identity المخصص. وللمدخل غير الصالح تُستخدم قيمة مجزأة ثابتة بدون إدراج المدخل الخام في المفتاح.

7. لا يعتمد الحد على IP وحده ولا على المعرف وحده؛ ويصنع النجاح أو الفشل بأي منهما نتيجة مستقلة عن الحدود المستقلة الأخرى. يجب توفير Cache مشترك في الإنتاج كما هو موثق في ADR-011.

## مواضع التنفيذ

- `app/Modules/Identity/Presentation/Http/Controllers/AuthController.php`  
  يربط FormRequest بـ DTO ويستدعي `LoginUser`، ويحول فشل المصادقة إلى استجابة `401` عامة ويعاد الرمز والبيانات الآمنة عند النجاح.
- `app/Modules/Identity/Presentation/Http/routes.php`  
  يعلن المسار الإنتاجي المحدد ويعتمد middleware الحد المسمى `identity-login`.
- `app/Modules/Identity/IdentityServiceProvider.php`  
  يسجل حدود المصدر والمعرف ويطبّق تجزئة المعرف المطبّع بمفتاح HMAC ولا يضيف أي مخزن أو حزمة جديدة.
- `docs/api/identity-openapi.yaml`  
  يوثق مسار Login وطلبه واستجابتاه و`401` و`422` و`429`.
- `app/Modules/Identity/Tests/Feature/IdentityAuthHttpTest.php`  
  يختبر النجاح والبيانات غير الصالحة والفشل العام وحدود المصدر والمعرف مع عزل مفاتيح Cache.

## الاختبارات والنتائج

شُغّل اختبار HTTP المحدد داخل حاوية التطبيق:

```text
docker compose exec -T app php artisan test app/Modules/Identity/Tests/Feature/IdentityAuthHttpTest.php
```

النتيجة: **نجحت 9 اختبارات مع 64 assertion**. وقد أثبتت الاختبارات أن مسار Login الناجح يعيد Bearer PAT، وأن المدخلات غير الصالحة والحقول الزائدة ترفض، وأن الفشل المجهول يعيد الاستجابة العامة، وأن حدود المصدر والمعرف تعيدان `429` مع `Retry-After`.

شُغل أيضاً اختبار Action التابع لـ Login:

```text
docker compose exec -T app php artisan test app/Modules/Identity/Tests/Feature/LoginTest.php
```

النتيجة: **نجحت 11 اختباراً مع 65 assertion**.

اجتازت الملفات الأربع المنفذة فحص Laravel Pint. لم تُشغّل مجموعة الاختبارات الكاملة ضمن هذه المهمة.

## ما لم يتغير

- لم تتغير Schema أو أسماء الجداول أو العلاقات أو Migration.
- لم تُضف حزمة أو نوع Cache أو Pattern خارج الترتيبين المعتمدين في Laravel.
- لم تُضف واجهة `/me`؛ تبقى المهمة التالية لإضافة المسار المحمي واستخدام المستخدم المصادق عليه منه.
- لا يحفظ البريد أو الهاتف الخام أو كلمة المرور في مفاتيح تحديد المعدل؛ ولا يسجل النص الخام للرمز.

## English summary

Issue 7.6 exposes `POST /api/v1/auth/login` and binds it to `LoginRequest`, `LoginUserData`, `LoginUser`, and the Sanctum issuance result. The controller returns a generic 401 for authentication failures and returns a Bearer token on success. Identity's named limiter applies two independent one-minute limits of five attempts: one for the trusted source IP and one for the normalized identifier. Valid identifiers are normalized and HMAC-SHA256 keyed before cache lookup; malformed identifiers use a fixed hashed sentinel rather than placing raw input in a key. The route returns `429` with `Retry-After` when either limit is exceeded. The HTTP test suite passed 9 tests and 64 assertions, and the Login action suite passed 11 tests and 65 assertions; Pint checks passed for the four implementation files. No schema or dependency changes were made.
