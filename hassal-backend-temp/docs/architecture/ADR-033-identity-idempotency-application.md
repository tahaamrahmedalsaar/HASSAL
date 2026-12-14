# ADR-033: تطبيق منع تكرار الأثر في Identity

- **الحالة:** منفذ ضمن المرحلة الحادية عشرة.
- **التاريخ:** 14 ديسمبر 2026.
- **المالك:** Shared/Identity.
- **النطاق:** تطبيق Idempotency على Registration وجهة اتصال ذات أثر متكرر، مع الحفاظ على مخطط جدول منع التكرار الموجود.
- **المراجع:** ADR-007 للتسجيل، ADR-031 لمزامنة جهات الاتصال، ADR-032 لإدارة جهات الاتصال.

## القرار والسلوك

1. لا تطبق Idempotency على Login أو Logout أو التحقق التلقائي لرمز؛ هذه العمليات إما بلا أثر إبداعي متكرر أو يحدها challenge state.
2. تطبق Idempotency على التسجيل لأنه ينشئ حساباً وجهة تحدياً؛ سجل التسجيل يستخدم `SYSTEM / 0`.
3. تطبق على عمليات جهات الاتصال ذات الأثر المتكرر:
   - إضافة جهة.
   - تغيير جهة.
   - تعيين قناة أساسية.
   - حذف قناة ثانوية.
4. تستخدم العمليات نطاق `USER` مع scope_id مساوي لـ`users.id`.
5. تطبق أسماء Operation ثابتة:
   - `identity.register`
   - `identity.contact.add`
   - `identity.contact.change`
   - `identity.contact.make-primary`
   - `identity.contact.delete`
6. يمرر Header `Idempotency-Key` بطول 16 إلى 100 ASCII ظاهر. المفتاح غير الصالح يعيد 400.
7. يحسب Hash HMAC/SHA-256 للـpayload المعياري باستخدام `IDEMPOTENCY_HASH_KEY`.
8. مفتاح واحد ومع payload واحد يعيد النتيجة المحفوظة ولا يكرر الأثر.
9. مفتاح واحد مع payload مختلف يعيد `409` ويرفع `IdempotencyKeyReuseException`.
10. أثناء PROCESSING يعيد التنفيذ `409` بمنع التأثير الثانوي. لا يحذف أو يعيد إدراج أثر جزئي.
11. الفشل يراجع المعاملة ويخزن استجابة عامة `503` لا تتضمن SQL أو secrets.

## مواضع التنفيذ

- `app/Modules/Shared/Application/Idempotency/ExecuteIdempotentRequest.php`
  تنفيذ الحجز والReplay وحساب Hash وProcessing وإعادة الفشل الآمن.
- `app/Modules/Shared/Domain/Idempotency/`
  أنواع Scope وStatus والنتيجة واستثناء إعادة استخدام المفتاح.
- `app/Modules/Shared/Infrastructure/Persistence/2026_12_10_000000_create_idempotency_keys_table.php`
  الجدول المشترك دون Migration جديدة.
- `app/Modules/Identity/Application/Actions/RegisterUser.php`
  التسجيل يستخدم SYSTEM ولا ينفذ مرتين لنفس المفتاح والـpayload.
- `app/Modules/Identity/Application/Actions/AddUserContact.php`
  منع إعادة إضافة Channel والتحدي عند Retry.
- `app/Modules/Identity/Application/Actions/ChangeUserContact.php`
  منع تنفيذ تغيير القناة مرتين لنفس المفتاح.
- `app/Modules/Identity/Application/Actions/SetPrimaryUserContact.php`
  منع تبديل Primary مرتين أو بواجهة قفلة أخرى.
- `app/Modules/Identity/Application/Actions/DeleteUserContact.php`
  منع حذف القناة مرتين وإعادة إبطال Challenges.
- `ProfileController`
  يتحقق من Header ويرسل مفتاح العملية ويرفض reuse بخلط payload.
- OpenAPI
  يربط Header بأحداث جهات الاتصال الحساسة ويعرض رموز 400 و409 و429 حسب المسار.

## الاختبارات والنتائج

شُغلت اختبارات الخدمة والجهات والمسار:

- نفس المفتاح ونفس payload لا يكرر الأثر.
- مفتاح جديد ينفذ.
- payload مختلف لنفس المفتاح يرفض 409.
- PROCESSING لا ينفذ الأثر الثانوي.
- فشل Transaction يعيد 503 عاماً ولا يسجل secrets.
- إضافة جهة متزامنة بنفس المفتاح تنتج جهة واحدة وتحدياً واحداً.
- تعيين primary متزامناً لنفس المفتاح والpayload لا ينشئ أساسيتين.

شُغلت Suite المشروع الكاملة بعد ربط جهات الاتصال:

- **113 اختباراً ناجحاً**
- **610 assertion ناجحة**
- **0 إخفاقات**
- **0 حالات غير مكتملة**

اجتاز تنفيذ وPint وPHP syntax وOpenAPI YAML.

## أثر المخطط وحدود النطاق

- لا Migration جديدة ولا تغيير جدول أو عمود أو Index أو Trigger.
- الجدول المشترك `idempotency_keys` يبقى حسب Migration وحقول القاموس الموجودة.
- لا تحفظ response_json كلمات مرور أو PAT أو OTP أو authorization.
- لا تطبق Idempotency على GET أو عمليات challenge verify لأن الطابع السابق نفسه يحميها؛ إذا أضيفت معرفات جديدة لاحقاً يراجع القرار منفصلاً.

## English summary

Phase 11 activates the existing Shared idempotency service for registration and contact mutations. Registration uses SYSTEM/0, while add/change/promote/delete contact operations use USER/user_id scopes and fixed operation names. Same key plus canonical payload replays the stored safe result; different payload or concurrent processing produces 409; failures persist a generic 503 response. It does not apply Idempotency to read or single-use challenge verification endpoints. The full Docker suite passed 113 tests and 610 assertions with no failures or incomplete tests. No schema or dependency changes were made.
