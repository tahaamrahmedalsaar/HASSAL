# ADR-015: التحقق من بيانات الحساب وأهليته لتسجيل الدخول

- **الحالة:** منفذ ضمن Issue 7.3 من المرحلة السابعة.
- **التاريخ:** 12 ديسمبر 2026.
- **المالك:** وحدة Identity.
- **النطاق:** التحقق من معرف الدخول وكلمة المرور وأهلية الحساب داخل `LoginUser`. لا يضيف واجهة HTTP ولا ينفذ إصدار Sanctum PAT.
- **المراجع:** ADR-004 لتطبيع قنوات الاتصال، ADR-012 لمصدر معرف الدخول وسياسة الحسابات المؤهلة، ADR-013 لعقد طلب الدخول، وADR-014 لإعادة استخدام معرف الاتصال المعياري.

## السياق والقرار

يجب أن يتحقق تدفق الدخول من بيانات الاعتماد وحالة الحساب قبل تسجيل دخول ناجح أو متابعة إصدار رمز. ويجب ألا تميز نتيجة الفشل بين معرف غير موجود وكلمة مرور خاطئة وحساب غير مؤهل.

1. يستدعي `LoginUser` خدمة `ContactNormalizer` نفسها المستخدمة في بقية Identity.
2. يبحث عن قيمة الاتصال المعيارية في الحقل الأساسي الموافق فقط: `users.email` للبريد أو `users.phone_e164` للهاتف، وفق ADR-012. لا يستخدم `user_contacts` كمصدر بديل لمعرف الدخول.
3. يتحقق من كلمة المرور المخزنة في `password_hash` باستخدام `Hash::check`.
4. لا يعد الحساب مؤهلاً إلا إذا كانت حالته `UserStatus::Active` وكان `verified_at` غير فارغ. بذلك تُرفض الحالات المعلقة والموقوفة والمغلقة، كما يرفض الحساب النشط الذي لم يثبت التحقق.
5. يعيد كل فشل مصادقة، بما فيه المعرف غير الصالح أو غير الموجود، أو كلمة المرور الخاطئة، أو الحساب غير المؤهل، استثناء `AuthenticationException` برسالة ثابتة: `The login credentials are invalid.` لا تتضمن الرسالة قيمة المستخدم أو سبب الفشل التفصيلي.
6. لا يحدّث `last_login_at` إلا بعد نجاح التحقق من كلمة المرور والأهلية.
7. لا ينشئ هذا التنفيذ رمزاً في مسار النجاح أو الفشل. بعد نجاح `LoginUser` يعيد نموذج `User` المؤهل؛ ويظل إصدار Sanctum PAT مسؤولية خطوة/خدمة إصدار الرموز المنفصلة وفق ADR-012. يجب أن يستدعي المستهلك إصدار الرمز بعد نجاح هذا الإجراء فقط.

## مواضع التنفيذ

- `app/Modules/Identity/Application/Actions/LoginUser.php`  
  ينسق تطبيع المعرف والبحث والتحقق من كلمة المرور والأهلية، ويحدّث آخر دخول بعد النجاح. وضع المنطق في Application Action يبقيه خارج Controller وFormRequest ويحافظ على حدود وحدة Identity. تتضمن التعليقات التوضيحية اللازمة بالإنجليزية والعربية.
- `app/Modules/Identity/Tests/Feature/LoginTest.php`  
  يستبدل اختبار placeholder باختبارات قاعدة بيانات تستخدم اتصال MySQL الاختباري ومعاملة تُلغى بعد كل اختبار. يغطي البريد والهاتف المعياريين، والمعرف المجهول، وكلمة المرور الخاطئة، والمعرف المشوه، وحالات الحساب غير المؤهلة.

## الاختبارات والنتائج

تتحقق الاختبارات من أن الحساب النشط المتحقق يمكن مصادقته عبر البريد أو الهاتف بصيغة مكافئة، وأن `last_login_at` يسجل بعد النجاح. كما تتحقق حالات الفشل من الرسالة العامة نفسها، وبقاء `last_login_at` كما كان، وعدم زيادة عدد سجلات Sanctum PAT.

شُغّل الاختبار المستهدف داخل حاوية التطبيق:

```text
docker compose exec -T app php artisan test app/Modules/Identity/Tests/Feature/LoginTest.php
```

النتيجة: **نجحت 10 اختبارات مع 36 assertion**.

اجتاز الملفان فحص Laravel Pint بعد تطبيق تنسيق Pint. لم تُشغّل مجموعة الاختبارات الكاملة ضمن هذه المهمة.

## ما لم يتغير وحدود المهمة

- لم تتغير Schema أو أسماء الجداول أو العلاقات، ولم تُعدّل Migration.
- لم تُضف حزمة أو مسار HTTP أو Controller.
- لم ينفذ `LoginUser` إصدار Sanctum PAT؛ لا يصدر هذا الإجراء رمزاً حتى للحساب المؤهل. يجب أن يتم الإصدار لاحقاً بعد نجاحه عبر خدمة إصدار الرموز المتوافقة مع ADR-012.
- لم يُسجل أي فشل في `last_login_at`.
- على مستهلك HTTP اللاحق تحويل `AuthenticationException` إلى استجابة دخول عامة موحدة، وألا يعرض تفاصيل الاستثناء أو يميز حالات الفشل.

## English summary

Issue 7.3 implements account authentication and eligibility in the Identity `LoginUser` action. It normalizes the identifier through the shared `ContactNormalizer`, searches only the corresponding primary `users.email` or `users.phone_e164` column, verifies `password_hash` with Laravel `Hash::check`, and requires both `ACTIVE` status and a non-null `verified_at`. Unknown, malformed, incorrect, and ineligible credentials fail with the same generic `AuthenticationException`. `last_login_at` changes only after successful checks. This issue does not issue a Sanctum PAT; token issuance remains a separate step and must only be invoked after this action succeeds. The targeted Docker test passed: 10 tests and 36 assertions; Pint checks passed. No schema or dependency changes were made.
