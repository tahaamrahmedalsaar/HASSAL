# ADR-030: قائمة حقول عرض المستخدم في Identity

- **الحالة:** منفذ ضمن Issue 10.3 من المرحلة العاشرة.
- **التاريخ:** 13 ديسمبر 2026.
- **المالك:** وحدة Identity.
- **النطاق:** مراجعة وتثبيت حقول `UserResource` المعادة عبر `/me` وPATCH profile.
- **المراجع:** ADR-019 لحماية `/me` وADR-028 وADR-029 لتحديث الاسم.

## القرار والسلوك

1. لا يعكس `UserResource` نموذج `User` كاملاً ولا يستخدم تسلسلاً عاماً للحقول.
2. يعيد المورد فقط حقول الحساب العامة المعتمدة التالية:

   - `public_id`
   - `name`
   - `email`
   - `phone_e164`
   - `status`
   - `verified_at`
   - `last_login_at`

3. لا يعيد:

   - المفتاح الرقمي `id`
   - `password_hash`
   - `remember_token`
   - PAT الخام أو `PersonalAccessToken.token`
   - `abilities`
   - OTP أو challenge hashes
   - علاقات عضويات المنشآت

4. يحصل المورد على المستخدم الذي يؤمنه Sanctum عند الطلب؛ لا يقبل معرف مستخدم من query string أو body ويصدر الحقول لحساب مختلف.

## مواضع التنفيذ

- `app/Modules/Identity/Presentation/Http/Resources/UserResource.php`
  يعرّف قائمة حقول صريحة ويمنع تسرب بقية نموذج المستخدم.
- `app/Modules/Identity/Presentation/Http/Controllers/ProfileController.php`
  يستخدم Resource في GET وPATCH ويحصل دائماً على المستخدم المصادق عليه.
- `app/Modules/Identity/Tests/Feature/MeTest.php`
  يثبت الشكل الدقيق للحقول ويرفض حقول Token والHash والاعتماد والرقم الداخلي.
- `docs/api/identity-openapi.yaml`
  يوثق الحقول العامة وحصرية حساب الرمز.

## الاختبارات والنتائج

شُغلت اختبارات `/me` وProfile معاً:

```text
docker compose exec -T app php artisan test app/Modules/Identity/Tests/Feature/MeTest.php app/Modules/Identity/Tests/Feature/ProfileTest.php
```

النتيجة:

- **9 اختبارات ناجحة**
- **77 assertion ناجحة**

شُغلت Suite المشروع الكاملة:

- **101 اختبار ناجح**
- **537 assertion ناجحة**
- **0 إخفاقات**
- **0 حالات غير مكتملة**

اجتاز ملف Resource واختبار Me فحص Pint وPHP syntax.

## أثر قاعدة البيانات وحدود النطاق

- لا Migration أو جدول أو عمود أو علاقة أو حزمة جديدة.
- لا يغير المورد مخطط بيانات جهات الاتصال؛ لا تُعرض جهات إضافية من `user_contacts` في هذه المهمة.
- لا تتضمن Issue 10.3 نموذج صلاحيات المنشآت أو abilities؛ يبقى التفويض التجاري خارج Resource.

## English summary

Issue 10.3 fixes the `UserResource` public allowlist. It exposes only public ID, name, email, normalized phone, status, verified timestamp, and last-login timestamp. It excludes numeric IDs, password hashes, remember tokens, PAT secrets/abilities, challenge hashes, and organization membership data. Both `/me` and profile PATCH use this resource and obtain the account exclusively from the Sanctum-authenticated request. Focused tests passed 9 tests and 77 assertions, and the full suite passed 101 tests and 537 assertions with zero incomplete tests or failures. No schema or dependency changes were made.
