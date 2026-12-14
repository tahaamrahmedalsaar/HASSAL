# ملاحظة: استكمال أحداث Identity بعد المرحلة السابعة

- **الحالة:** منفذ بعد اكتمال المرحلة السابعة في 13 ديسمبر 2026.
- **التاريخ:** 12 ديسمبر 2026.
- **النطاق:** تذكير باستكمال حدثي المجال الاختياريين للتسجيل والتحقق؛ لا يغيّر سلوك النظام الحالي.

## الملاحظة

يحتوي مجلد `app/Modules/Identity/Domain/Events/` حالياً على ملفين فارغين:

- `UserRegistered.php`
- `UserContactVerified.php`

أُنشئا كجزء من هيكل المشروع، ثم نُفذت تطبيقهما وإطلاقهما بعد اكتمال المرحلة السابعة. لا يحمل الحدثان كلمات مرور أو رموز تحدٍ أو قيم جهات اتصال خامة.

## الإجراء بعد المرحلة السابعة

نفذت عناصر المراجعة اللاحقة في وحدة Identity على النحو الآتي:

1. `UserRegistered` بعد نجاح إنشاء الحساب واعتماد المعاملة.
2. `UserContactVerified` بعد نجاح التحقق واعتماد تحديث جهة الاتصال.
3. لا تطلق الحدث عند فشل العملية أو تراجع المعاملة.
4. لا تضع كلمة المرور أو رمز التحقق أو بيانات حساسة في بيانات الحدث.
5. أضف اختبارات تثبت إطلاق الحدث في مسار النجاح وعدم إطلاقه عند الفشل أو التراجع.
6. لا تضف مستمعين أو آثاراً جانبية جديدة إلا عند وجود مستهلك ومتطلب واضحين.

لا تُعتبر هذه المذكرة تكليفاً لتنفيذ الحدثين الآن، ولا تستلزم تغيير Schema أو إضافة حزم.

## English summary

`UserRegistered.php` and `UserContactVerified.php` are now implemented and dispatched only after successful committed registration or contact verification. Payloads contain public account identifiers and contact types, not passwords, raw verification codes, or raw contact values. Focused tests verify dispatch on success and no duplicate dispatch on replay. No schema or dependency changes were made.
