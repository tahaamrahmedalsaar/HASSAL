# ADR-031: مزامنة وسائل الدخول وحذف user_contacts المرتبطة بالتحديات

- **الحالة:** معتمد لتصميم المرحلة العاشرة، غير منفذ بعد.
- **التاريخ:** 14 ديسمبر 2026.
- **المالك:** وحدة Identity.
- **النطاق:** مزامنة وسيلة الدخول الأساسية بين `users` و`user_contacts`، وسلوك حذف قناة غير أساسية مرتبطة بتحديات قائمة.
- **المراجع:** ADR-003 لمصدر بيانات الدخول والقناة الأساسية، ADR-004 لتطبيع القنوات، ADR-010 للتحديات، دليل قاعدة البيانات وV2.1.

## القرار الأول: مزامنة بيانات الدخول في MVP

1. تظل حقلا `users.email` و`users.phone_e164` هما مصدر بيانات الدخول الأساسي في MVP.
2. تبقى `user_contacts` سجلاً إضافياً لقنوات المستخدم وتاريخ تحققها؛ ولا تصبح مصدر دخول منافساً.
3. عند تسجيل حساب جديد، تنشأ جهة الاتصال الأساسية وسجل `users` في Transaction واحدة. تطبق القيمة الموحدة على الحقلين المتطابقين.
4. عند تعيين قناة موثقة أساسية، تحدث العملية في Transaction واحدة:
   - القناة القديمة `is_primary = false`.
   - القناة الجديدة `is_primary = true`.
   - `users.email` أو `phone_e164` يأخذ القناة المعتمدة الجديدة وفق نوعها.
   - يملأ `users.verified_at` وقت التحقق إذا كانت القناة الأساسية نوعها مطابقاً لوسيلة الدخول.
5. لا يسمح بتعيين قناة `verified_at = NULL` كقناة أساسية.
6. إذا تغيرت قيمة قناة فعلياً، تعين `verified_at = NULL` للقناة في نفس Transaction. لا يُطلب تغييرها إلى قناة أخرى أو استمرار اعتبارها موثقة.
7. لا تستخدم قناة غير موثقة كوسيلة دخول أساسية ولا يسمح بإعادة مزامنة `users.email/phone_e164` بقيمة غير موثقة.
8. تبقى قناة واحدة فعالة فقط. لا يستخدم قيد `UNIQUE(user_id, is_primary)`؛ بل يتم قفل صف المستخدم وإلغاء القناة الأساسية السابقة وتعيين الجديدة في Transaction.

## القرار الثاني: حذف قنوات مرتبطة بالتحديات

1. يستمر ربط `user_auth_challenges.user_contact_id` بـ `user_contacts.id` بقاعدة `ON DELETE RESTRICT` و`ON UPDATE RESTRICT`.
2. لا يحذف حذف قناة أساسية.
3. عند طلب حذف قناة غير أساسية:
   - يتحقق الإجراء من ملكية القناة للمستخدم.
   - يفحص كل التحديات المرتبطة بالقناة وغير المستهلكة.
   - يحدد التحديات المنتهية والمستهلكة والمستنفدة دون تحديثها للتحديات النشطة فقط.
   - يضع `consumed_at = now()` لكل تحدٍ غير مستهلك وفعال بعد طلب الحذف.
   - يضع `user_contact_id = NULL` لسجلات التحديات المرتبطة بالقناة قبل حذفها.
4. تحفظ سجلات التحديات ولا تحذفها. تبقى علاقة اتصالها فارغة لأن العمود موجود وnullable وبالـ FK وRESTRICT مطابقين فعلياً.
5. ينفذ إبطال التحديات وتصفية المرجع وحذف القناة في Transaction واحدة.
6. لا يستخدم CASCADE ولا يحذف سجل التحديات ولا يستخدم soft-delete ولا يضيف `deleted_at`.
7. لا يتغير مخطط الجدول. لا يلزم Migration أو Index أو Trigger أو عمود جديد للقرارين.

## مراجعة المخطط الحالي

المخطط التطبيقي المطابق موجود:

- `user_contacts.user_id` FK إلى `users.id` مع RESTRICT.
- `user_auth_challenges.user_contact_id` nullable FK إلى `user_contacts.id` مع RESTRICT.
- `user_contacts` يملك `UNIQUE(type, value)`.
- لا يوجد UNIQUE على `(user_id, is_primary)`، لذا تبقى القناة الأساسية محكومة بـ Application lock.
- لا توجد Migrations جديدة مطلوبة لإضافة NULL أو قواعد الحذف؛ العمود وFK متوافقان مع القرار.

تم التحقق من أن Migrations التالية مطبقة في بيئة التطوير:

- Migration إنشاء `user_contacts`.
- Migration إنشاء `user_auth_challenges`.
- Migration Align users.
- Migration SANCTUM وايدنتيتي.

لا ينفذ هذا القرار `migrate:fresh` ولا تعديل Migration مطبقة.

فحص `SHOW CREATE TABLE` الفعلي أكد التطابق التالي:

- `user_contacts.user_id` هو `unsigned bigint NOT NULL` ويرتبط بـ`users.id` بـ`ON DELETE RESTRICT` و`ON UPDATE RESTRICT`.
- `user_auth_challenges.user_contact_id` هو `unsigned bigint NULL` ويرتبط بـ`user_contacts.id` بـ`ON DELETE RESTRICT` و`ON UPDATE RESTRICT`.
- موجود `UNIQUE(type, value)` للموانع القناة نفسها بحسابين.
- موجودا `UNIQUE users.email` و`UNIQUE users.phone_e164`.
- لا يوجد `UNIQUE(user_id, is_primary)`؛ تبقى القناة الأساسية خاضعة لـApplication lock.

## أثر البيانات

- لا تغيير على أعمدة أو جداول أو indexes أو triggers.
- يقرأ ويحدث `users.email`, `users.phone_e164`, `users.verified_at`, `users.updated_at`.
- يقرأ ويحدث `user_contacts.value`, `is_primary`, `verified_at`, `updated_at`.
- يحدّث `user_auth_challenges.consumed_at` ويعزل مرجعه إلى NULL قبل حذف القناة.
- لا يخزن حذف القناة التحديات الخام أو OTP الخام؛ التحدي يبقى بالبصمة والدورة فقط.

## المخاطر والضوابط

1. التحديات المنتهية أو المستهلكة لا تحتاج إبطالاً ثانياً، وتظل محفوظة للمراجعة.
2. تحدي نشط قد يصل بين الإبطال والحذف؛ يجب استخدام قفل صف المستخدم والقناة والتحديات في Transaction.
3. التحدي القديم الذي أعيدت مراجعته إلى NULL سيفشل الربط بجهة المحذوفة ولا يستهلك قناة.
4. حذف القناة الأساسية أو آخر قناة موثقة محظور على مستوى Action ويجب اختباره بالتزامن.
5. تحديث primary و`users.email/phone_e164` يجب أن يحدث ذرياً كيلا تبقى بيانات الدخول متنافرة.
6. لا يعرض API وجود قناة مملوكة لحساب آخر.

## اختبارات إلزامية قبل التنفيذ

- تسجيل User وContact الأساسي في Transaction؛ رجوع rollback لا يترك حساباً دون challenge أو contact.
- تغيير قناة أساسية ناجحاً يحدث users وuser_contacts بالقيمة نفسها.
- محاولة تعيين قناة غير موثقة أساسية ترفض ولا تغير أي صف.
- تغيير value يملأ `verified_at = NULL`.
- الاتصال المكرر عبر حسابين يرفض ويفشل أيضاً بالتزامن.
- حذف آخر قناة أساسية يرفض.
- حذف قناة غير أساسية ذات challenge نشط:
  - يبطل التحدي بـ consumed_at.
  - يضبط user_contact_id = NULL.
  - يحذف القناة.
- حذف قناة ذات challenge منتهي أو مستهلك:
  - يحتفظ بالسجلين؛ لا يضيف أو يغير consumed_at لتحدٍ مستهلك أو منتهي خارج سياق الإبطال النشط.
- بعد حذف قناة ذات challenge نشط، لا يمكن استهلاك التحدي من جهة حذفها.
- اختبار التزامن لتعيين أساسية succeeds مرة واحدة ولا يخلق أساسيتين.

## English summary

The implementation may proceed conceptually under this ADR once approved. MVP login identifiers remain `users.email` and `users.phone_e164`; `user_contacts` mirrors only verified primary/secondary channels transactionally. Primary changes lock the account and update both tables atomically. Contacts cannot become primary until verified, and changing a value clears `verified_at`. Deleting a secondary contact never cascades: active challenges are consumed, `user_contact_id` is set to NULL to preserve audit records, and the contact is deleted within the same transaction. Existing schema already supports nullable challenge contact references and RESTRICT foreign keys, so no migration or new column/index/trigger is required.
