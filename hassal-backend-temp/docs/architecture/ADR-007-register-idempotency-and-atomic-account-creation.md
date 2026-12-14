# ADR-007: منع تكرار التسجيل وإنشاء الحساب ذرياً

- **الحالة:** معتمد للتنفيذ ضمن المهمتين 6.4 وقرار Idempotency للتسجيل.
- **التاريخ:** 10 ديسمبر 2026.
- **المالك:** Shared Infrastructure لآلية Idempotency، وIdentity لعملية التسجيل.
- **النطاق:** سجل مفتاح الطلب المشترك، وربطه بإنشاء الحساب وجهة الاتصال. لا يشمل إرسال Challenge أو واجهة HTTP.

## السياق ومراجع القرار

توضح خارطة تطوير Identity أن `idempotency_keys` بنية Shared، وأن حقولها تشمل `scope_type`, `scope_id`, `operation`, `key`, `request_hash`, `status`, `response_code`, `response_json`, و`expires_at`، مع القيد المركب `UNIQUE(scope_type, scope_id, operation, key)`. وتسمح قيمة `SYSTEM` ضمن أنواع النطاق، لكنها لا تحدد قيمة حرفية لـ `scope_id` عند استخدامه.

أقر المستخدم قيمة اصطلاحية محجوزة `scope_id = 0` عند `scope_type = SYSTEM`. هذا **قرار تنفيذي لهذا المشروع وليس قيمة حرفية منصوصاً عليها في قاموس البيانات**. لا يغير القرار الأعمدة أو القيد، ولا ينشئ جدولاً أو عموداً إضافياً. لا تنشئ مفاتيح النظام Foreign Key؛ فالنطاق polymorphic.

تسجيل المستخدمين يتم من عملاء Flutter وقد يعاد بسبب ضعف الاتصال أو انقطاعه. يجب منع تكرار الأثر مع إعادة الاستجابة عند تكرار المفتاح والحمولة، من دون تحويل Idempotency إلى بديل عن Unique Constraints أو Transactions أو Row Locks.

## القرار

1. تنفذ Shared آلية Idempotency مرة واحدة، ولا تعتمد على Identity. يبقى جدول `idempotency_keys` في Shared Infrastructure.
2. قواعد النطاق: `SYSTEM` يستلزم `scope_id = 0`، و`USER` و`ORGANIZATION` يستلزمان معرّفاً حقيقياً موجباً. الصفر محجوز ولا يمثل مستخدماً أو منشأة.
3. يستخدم تسجيل الحساب `SYSTEM / 0` والعملية الثابتة `identity.register`؛ فالمستخدم غير موجود قبل الطلب.
4. يبقى الجدول مطابقاً لأعمدة وأنواع وقيد وفهارس خارطة الطريق. الفهارس: القيد المركب، وفهرس `expires_at`، وفهرس `status, created_at` للرصد التشغيلي.
5. مفتاح الطلب نص ASCII ظاهر من 16 إلى 100 محرف، ويجب أن يولده العميل عشوائياً لكل عملية تسجيل منطقية وأن يحتفظ به لإعادات المحاولة. إذا تغيرت بيانات الطلب، ينشأ مفتاح جديد.
6. يحسب Shared `request_hash` كـ HMAC-SHA-256 لتمثيل JSON معياري ترتب مفاتيح كائناته ترتيباً ثابتاً. هذا يحافظ على عرض `CHAR(64)` في القاموس، لكنه تفسير أمني تنفيذي لخوارزمية SHA-256 لا تغيير لعمود القاموس. لا يدخل نص كلمة المرور إلى التخزين أو السجلات؛ يحمي HMAC بصمتها من هجمات التخمين عند تسرب الجدول وحده.
7. يستخدم HMAC سراً مستقلاً `IDEMPOTENCY_HASH_KEY`، لا `APP_KEY`. يجب توفير سر عشوائي قوي، وإدارته خارج Git، وعدم تغييره قبل انتهاء كل سجلاته الحية أو دعم تحقق بمفتاح سابق عند تدويره.
8. يحجز المفتاح بحالة `PROCESSING` في معاملة قصيرة منفصلة. بعد ذلك تنفذ العملية التجارية وتحديث `COMPLETED` ضمن معاملة واحدة؛ لذلك لا يبقى أثر المستخدم أو جهة الاتصال دون نتيجة Idempotency مكتملة عند فشل المعاملة.
9. الطلب المطابق الذي يصل أثناء `PROCESSING` يحصل على استجابة مؤقتة `409` عامة ويعيد المحاولة بالمفتاح والبيانات نفسيهما. المفتاح نفسه مع `request_hash` مختلف يرفض باستثناء نطاقي آمن. الطلب المطابق بعد `COMPLETED` أو `FAILED` يعيد الاستجابة الآمنة المسجلة.
10. عند فشل التنفيذ تتراجع تغييرات العملية، ويحفظ Shared حالة `FAILED` مع استجابة عامة `503` بلا رسالة استثناء أو تفاصيل قاعدة البيانات. يجب على العميل بدء محاولة جديدة بمفتاح جديد بعد استلام الفشل النهائي.
11. مدة الاحتفاظ الأولية 24 ساعة لتغطية إعادة المحاولة المتأخرة على شبكات الهاتف. تنظف السجلات بعد الانتهاء؛ وعند إعادة استخدام مفتاح منتهي يعامل كسجل جديد. يجب مراجعة المدة وفق القياسات التشغيلية.
12. لا تخزن استجابة Idempotency حقولاً تحمل كلمات مرور أو Tokens أو أسراراً أو OTP. يعيد التسجيل استجابة عامة `202` لا تكشف وجود الحساب ولا تتضمن معرفاً سرياً.
13. `RegisterUser` يطبع البريد/الهاتف عبر `ContactNormalizer` قبل التحقق من التكرار أو حساب بصمة الطلب. يدرج `users` و`user_contacts` معاً في معاملة واحدة، ويبدأ الحساب `PENDING_VERIFICATION`، وتظل `verified_at` فارغة.
14. تطبق سياسة منع التكرار على `users.email` أو `users.phone_e164` و`user_contacts(type, value)`. فحص التطبيق يحسن مسار الحالة المعروفة؛ لكن قيود Unique في قاعدة البيانات تظل الحكم النهائي في السباقات. لا يكشف وجود جهة اتصال مسجلة؛ يعيد التسجيل استجابة عامة متطابقة.
15. لا يصدر هذا القرار Challenge أو يرسل رسالة. ربط إنشاء Challenge والإرسال يأتي في المهمة 6.5، مع الإرسال بعد اعتماد المعاملة وسياسة إعادة إرسال مستقلة.
16. لا يطبق المفتاح على GET. استخدامه هنا مبرر لأن التسجيل ينشئ سجلات ويطلق لاحقاً تدفق تحقق.

## حالات النتيجة

| الحالة | السلوك |
|---|---|
| أول طلب صحيح | ينشئ الحساب والاتصال أو يعيد الاستجابة العامة عند وجود القناة، ويحفظ `COMPLETED`. |
| المفتاح والحمولة نفسيهما بعد الإكمال | يعيد `response_code` و`response_json` الأصليين دون تكرار الأثر. |
| المفتاح نفسه بحمولة مختلفة | يرفض الطلب؛ لا ينفذ الأثر ولا يستبدل البصمة. |
| وصول إعادة المحاولة أثناء التنفيذ | يعيد `409` عاماً بحالة `PROCESSING`؛ يعيد العميل المحاولة بالمفتاح نفسه. |
| فشل التنفيذ | تتراجع معاملة الحساب والاتصال، ويحفظ `FAILED` واستجابة عامة `503` بلا تفاصيل داخلية. |
| تكرار قناة موجودة بمفتاح جديد | لا ينشئ حساباً ثانياً، ويعيد الاستجابة العامة نفسها للحد من حصر الحسابات. |
| انتهاء سجل المفتاح | يصبح المفتاح قابلاً لإعادة الاستخدام بعد انتهاء الاحتفاظ؛ تظل قيود التفرد فعالة. |

## حدود الضمانات والتشغيل

- المعاملات وقيود Unique تحمي سلامة البيانات؛ Idempotency تحفظ نتيجة العملية وتمنع إعادة الأثر عند إعادة الطلب.
- إرسال الرسائل الخارجية لا يدخل معاملة قاعدة البيانات. في المهمة 6.5 يجب ربط الإرسال بعد الإقرار بالمعاملة أو عبر Outbox عند اعتماده، وتوفير مسار إعادة إرسال آمن.
- `PROCESSING` قد يبقى بعد توقف العامل قبل بدء معاملة العمل. مدة السجل تسمح بالتخلص منه وإعادة المحاولة بعد انتهائه؛ يلزم مراقبة سجلات `PROCESSING` العالقة.
- لا تسجل Header المفتاح أو الحمولة أو بصمة HMAC أو استثناء يحتوي بيانات الطلب في سجلات التطبيق. يمكن تسجيل معرف تتبع منفصل وحالة عامة بعد تنقيحها.
- التشغيل يحتاج إعداد `IDEMPOTENCY_HASH_KEY` في كل بيئة، وإدارة تدويره. تغيير السر أثناء وجود سجلات حية يجعل إعادة حساب البصمة مختلفة؛ لذلك لا يدوّر دون خطة توافق مع مدة الاحتفاظ.

## التنفيذ والاختبار

- Migration مشتركة: `app/Modules/Shared/Infrastructure/Persistence/2026_12_10_000000_create_idempotency_keys_table.php`.
- التنفيذ المشترك: `app/Modules/Shared/Application/Idempotency/ExecuteIdempotentRequest.php`.
- عملية Identity: `app/Modules/Identity/Application/Actions/RegisterUser.php`.
- اختبارات Shared: `app/Modules/Shared/Tests/Feature/IdempotencyExecutionTest.php`.
- اختبارات التسجيل: `app/Modules/Identity/Tests/Feature/RegisterUserActionTest.php`.
- يجب تشغيل الاختبارات ضمن قاعدة الاختبار، والتحقق من DDL والفهارس على MySQL الفعلي قبل النشر.

## ملخص English

Shared owns the dictionary-shaped idempotency table and executor. Registration uses the approved reserved namespace `SYSTEM / 0` with operation `identity.register`; zero is a project execution convention, not a literal dictionary value. A client reuses a high-entropy key only for retries of the same logical attempt. The canonical normalized payload, including the password, is fingerprinted with HMAC-SHA-256 using a dedicated secret, while plaintext credentials and secret responses are never persisted or logged. Reservation is committed as `PROCESSING`; user/contact writes and transition to `COMPLETED` share one transaction. Same-key/same-payload replays the stored safe response, changed payload is rejected, in-flight retry receives a generic 409, and failures roll back business data and record a generic 503. Identity still relies on unique constraints and transactions for integrity. The initial retention is 24 hours and requires operational review.
