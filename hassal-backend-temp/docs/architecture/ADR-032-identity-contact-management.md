# ADR-032: إدارة جهات اتصال Identity وإصدار التحديات

- **الحالة:** منفذ ضمن 10.4–10.9 من المرحلة العاشرة.
- **التاريخ:** 14 ديسمبر 2026.
- **المالك:** وحدة Identity.
- **النطاق:** إضافة وتغيير والتحقق وتعيين وحذف جهات اتصال المستخدم ومزامنتها مع بيانات الدخول.
- **المراجع:** ADR-003 وADR-004 وADR-010 وADR-031.

## القرار والسلوك

1. يضيف المستخدم جهة اتصال عبر `POST /api/v1/me/contacts`. تطبع القيمة وتخزن كقناة ثانوية غير موثقة ويصدر لها تحدي غرضه `CHANGE_CONTACT`.
2. يمنع `(type, value)` تكرار قناة موجودة لحساب أو حسابين. الطلب الدوامي يعيد استجابة آمنة ولا يكشف مالك القناة.
3. يغير المستخدم قناة ثانوية عبر `PATCH /api/v1/me/contacts/{contact}`، ويضبط `verified_at = NULL` ويصدر تحدي تغيير جديد.
4. لا يسمح بتغيير قناة أساسية مباشرة. عند تغيير قناة أساسية، تُفصل القناة مؤقتاً كغير أساسية، ويُفرغ مصدر users من هذه القناة ويُنفى users.verified_at حتى ينجح التحدي الجديد؛ عند التحقق تعاد القناة أساسية وتزامن users في Transaction.
5. لا تعين قناة غير موثقة أساسية عبر `POST /.../make-primary`. القناة الموثقة فقط تنقل Primary ويزامن users.
6. يتحقق التحدي عبر `POST /api/v1/me/contacts/{contact}/verify` بهدف `CHANGE_CONTACT` ولا يفعل المستخدم الذي يملك القناة وحده؛ بل يضع verified_at للقناة.
7. لا يحذف الحذف القناة الأساسية ولا القناة ذات مالك آخر. يحذف قناة ثانوية، ويبطل التحديات النشطة المرتبطة ويضع user_contact_id = NULL ويحفظ سجلات التحديات.
8. لا تستخدم Triggers أو Migration أو أعمدة أو indexes أو جدولاً جديداً.

## مواضع التنفيذ

- `Application/Actions/`
  - `AddUserContact`
  - `ChangeUserContact`
  - `VerifyChangedUserContact`
  - `SetPrimaryUserContact`
  - `DeleteUserContact`
- `Application/DTOs/`
  - Add/Change/Verify/SetPrimary/Delete DTOs تمرر القيم الصريحة فقط.
- `Presentation/Http/Requests/`
  - Requests للقيمة والتحدي مع رفض حقول غير معتمدة.
- `ProfileController` و`routes.php`
  - المسارات الخمس وMiddleware المصادقة وأهلية الحساب.
- `ContactManagementTest`
  - اختبارات الخصم والتفرد والتزامن والحذف وIDOR والمزجنة.
- `docs/api/identity-openapi.yaml`
  - توثيق المسارات والقيود والاستجابات.

## الاختبارات والنتائج

شُغل الاختبار المستهدف:

```text
docker compose exec -T app php artisan test app/Modules/Identity/Tests/Feature/ContactManagementTest.php
```

النتيجة: **11 اختباراً و59 assertion ناجحة**.

تغطي الاختبارات إضافة قناة وتحدي CHANGE_CONTACT، التفرد وUnique، تعيين أساسية ومزامنة users، منع قناة غير موثقة أساسية، تغيير قناة ثانوية وتحققها، تغيير قناة أساسية وإعادة مزامنة users بعد التحقق، منع حذف الأساسية، إبطال التحديات النشطة وإبقاء expired/consumed وعدم ارتباطها بالقناة المحذوفة، ورفض IDOR.

شُغلت Suite المشروع الكاملة:

- **112 اختباراً ناجحاً**
- **603 assertion ناجحة**
- **0 إخفاقات**
- **0 حالات غير مكتملة**

اجتازت ملفات التنفيذ وPint وPHP syntax، ونجح فحص OpenAPI YAML.

## أثر قاعدة البيانات

- لا تغيير في Schema.
- لا Migration أو جدول أو عمود أو index أو trigger جديد.
- تستخدم الأعمدة والحوافز والقيم الموجودة:
  - users.email وphone_e164 وverified_at
  - user_contacts.type/value/is_primary/verified_at
  - user_auth_challenges.purpose/token_hash/consumed_at/user_contact_id
- تطبق الحذف بقواعد RESTRICT وNULL كما وافقته قبل التنفيذ.

## English summary

Phase 10.4–10.9 implements contact management with the existing schema. It supports adding, changing, verifying, promoting, and deleting contacts, including primary login-field synchronization and challenge-aware deletion. No primary or unverified contact can become primary; primary changes temporarily remove the primary login source and restore it after verification. Active challenges are consumed before secondary contact deletion, while challenge records retain no deleted contact reference. Concurrency and duplicate tests use existing unique constraints and row locks. The targeted suite passed 11 tests and 59 assertions; the full suite passed 112 tests and 603 assertions with no failures or incomplete tests. No migration or schema changes were added.
