# ADR-003: مخطط Identity ومصدر بيانات الاتصال

- **الحالة:** مطبق في قاعدة التطوير وفق أولوية Development Roadmap.
- **مرجع أسماء ومسؤوليات المجال:** قاموس قاعدة البيانات المضمّن في Blueprint.
- **مرجع أعمدة MVP وأنواعها:** `HASSAL_Identity_Accounts_Development_Roadmap_AR.md`؛ فهو المرجع التنفيذي الأعلى لوحدة Identity.
- **نموذج الشخص:** `users` يمثل الشخص الطبيعي فقط، ولا يحمل دورًا تجاريًا أو `organization_id`.
- **مصدر بيانات الدخول:** حقلا `users.email` و`users.phone_e164` هما بيانات الدخول الأساسية في MVP. يسجل `user_contacts` وسيلة الاتصال الأساسية والقنوات الإضافية؛ وتحدّث السجلات المتطابقة ضمن Transaction واحدة. `users.verified_at` يعكس تحقق قناة الدخول الأساسية، و`user_contacts.verified_at` يخص كل قناة على حدة.
- **تطبيع الاتصال:** يخزن `user_contacts.value` بعد التطبيع، دون عمود تطبيع إضافي. تطبق Unique على `(type, value)`، وعلى `users.email` و`users.phone_e164` عند وجودهما.
- **القناة الأساسية:** تبدل داخل Transaction مع قفل صف المستخدم. لا نستخدم `UNIQUE(user_id, is_primary)` ولا Trigger.
- **حالة المستخدم:** `PENDING_VERIFICATION`, `ACTIVE`, `SUSPENDED`, `CLOSED`.
- **القيود المرجعية:** علاقات `user_contacts` و`user_auth_challenges` تستخدم `RESTRICT` للحذف والتحديث؛ مع إنهاء السجلات التابعة صراحة قبل حذف سجل أب.
- **Idempotency:** خارج تنفيذ Identity الحالي؛ يؤجل إنشاء جدولها إلى أول عملية حساسة، ويبقى ضمن Shared Infrastructure.

## English summary

The Development Roadmap is the implementation authority for Identity MVP columns and types. `users` remains the source for primary login identifiers; `user_contacts` records normalized primary and additional channels and is synchronized transactionally. No custom triggers are used. Idempotency remains shared infrastructure and is deferred.

## ملاحظة ترحيل البيانات

تم فحص قاعدة التطوير: جدول `users` موجود، وعدد سجلاته صفر، ولا توجد Foreign Keys تشير إليه. ستضاف Migration تعديلية؛ لن يعاد إنشاء الجدول أو تعديل Migration سبق تنفيذها. يجب إعادة فحص عدد السجلات قبل تطبيق Migration، والتوقف إذا ظهرت بيانات.
