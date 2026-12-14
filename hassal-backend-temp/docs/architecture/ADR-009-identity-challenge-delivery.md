# ADR-009: إرسال تحديات التحقق عبر قنوات Identity

- **الحالة:** معتمد للتنفيذ ضمن المهمة 6.5.
- **التاريخ:** 10 ديسمبر 2026.
- **المالك:** وحدة Identity.
- **المراجع:** خارطة تطوير Identity هي المرجع التنفيذي، ودليل التنفيذ مرجع ضوابط الأمان، ومخطط المنصة مرجع السياق العام.

## السياق

تُصدر Identity تحديات تحقق مرتبطة بجهة اتصال المستخدم. يجب ألا تعتمد طبقة التطبيق على مزود SMS بعينه، وألا يُحفظ OTP الخام أو يُسجل. سوق الإطلاق هو اليمن؛ لا يجوز اعتبار SMS قابلاً للإنتاج قبل التحقق من تغطية المزود وتكلفته وموثوقيته.

## القرار

1. يظل `ContactVerificationSender` حد الإرسال الذي تستخدمه خدمة التحديات.
2. يستخدم `LaravelContactVerificationSender` بريد Laravel لقناة `EMAIL`، ويستقبل `SmsGateway` كواجهة مستقلة عن المزود لقناة `PHONE`.
3. لا يوجد تنفيذ مزود SMS أو ربط له حالياً. عند عدم تسجيل `SmsGateway`، يرفض محول الإرسال SMS برسالة تشغيلية عامة؛ لا ينشئ تكاملاً تخمينياً ولا يختار مزوداً.
4. يقبل محول الهاتف أرقام الجوال اليمنية المعيارية فقط بصيغة `+967` مع البادئات المحلية التي يعتمدها `ContactNormalizer`. لا يضيف مفتاح دولة ولا يعيد تطبيع وجهة الاتصال.
5. يرفض محول البريد ناقلي Laravel `log` و`array`، ويفحص نواقل fallback المتداخلة أيضاً؛ الأول قد يكتب محتوى الرسالة ورمز OTP إلى السجلات، والثاني لا يحقق تسليماً فعلياً. يجب ضبط ناقل بريد فعلي في الإنتاج.
6. يبقى `FakeContactVerificationSender` محصوراً في `local` و`testing`. تخزين الرمز في ذاكرته المؤقتة لأغراض الاختبار لا يبرر استخدامه في بيئة فعلية.
7. تحتوي رسالة البريد على تعليمات عربية وإنجليزية ورمز التحقق ومدة صلاحيته. رسالة SMS مختصرة بالعربية. يمنع تسجيل محتوى الرسالتين أو الرمز في كود Identity؛ ويجب على أي مزود لاحق الالتزام بالمنع نفسه.
8. يظل الإرسال مؤجلاً حتى اعتماد معاملة قاعدة البيانات بواسطة `AuthChallengeService`. عند فشل الإرسال بعد الاعتماد، يبطل التحدي وفق السلوك الموجود ويسجل تحذير بمعرف التحدي والغرض فقط.
9. لا يضاف جدول أو عمود أو فهرس أو Trigger. جدول `user_auth_challenges` إضافة Identity المعتمدة سابقاً، وليس الجدول الأوسع `verification_challenges` الوارد في سياق المنصة العامة.
10. يفحص التسجيل جاهزية قناة الاتصال قبل إنشاء الحساب؛ إذا لم يوجد ناقل آمن للقناة، لا ينشئ المستخدم أو الاتصال أو التحدي، ويعيد الاستجابة العامة نفسها لتقليل كشف وجود الحساب.

## الملفات

- العقد الحالي: `app/Modules/Identity/Domain/Contracts/ContactVerificationSender.php`.
- عقد ناقل SMS المحايد: `app/Modules/Identity/Domain/Contracts/SmsGateway.php`.
- محول القنوات: `app/Modules/Identity/Infrastructure/Notifications/LaravelContactVerificationSender.php`.
- محتوى الرسائل: `app/Modules/Identity/Infrastructure/Notifications/Notifications/VerifyContactNotification.php`.
- اختيار Fake أو المحول: `app/Modules/Identity/IdentityServiceProvider.php`.
- الاختبارات: `app/Modules/Identity/Tests/Unit/ContactVerificationSenderTest.php`.

## أثر البيانات والمخاطر

- لا تغيير في قاعدة البيانات؛ تستمر الخدمة باستخدام حقول `user_auth_challenges` المعتمدة: `user_id`, `user_contact_id`, `purpose`, `token_hash`, `expires_at`, `consumed_at`, `attempts`, `max_attempts`, و`created_at`.
- لا تنشأ حسابات يتعذر عليها استلام التحقق بسبب غياب ناقل القناة وقت التسجيل.
- يمر الرمز الخام في الذاكرة إلى ناقل التسليم فقط، بينما يحفظ `token_hash` كما هو في التصميم.
- لا يضمن الإرسال المتزامن بعد اعتماد المعاملة التسليم إذا توقفت العملية بين الاعتماد والإرسال. لم يعتمد Outbox أو جدول طابور خاص بهذه المهمة؛ يلزم قرار تصميم مستقل إذا تطلبت قياسات التشغيل ضمان استعادة التسليم.
- قناة الهاتف غير جاهزة للإنتاج قبل تسجيل تنفيذ `SmsGateway` واختبار تغطيته وتكلفته في اليمن. قناة البريد تتطلب إعداد ناقل Laravel فعلي وعدم استخدام `log` أو `array`.

## الاختبار

يغطي اختبار الوحدة توجيه البريد إلى الوجهة المحفوظة، ومنع ناقل البريد الذي قد يسجل الرمز، وتمرير رقم يمني معياري إلى واجهة SMS المحايدة، ورفض الأرقام غير اليمنية أو غياب ناقل SMS. الاختبار لا يثبت التغطية أو التسليم لدى مزود فعلي.

## English summary

Identity uses its existing sender contract with a Laravel mail adapter and a provider-neutral `SmsGateway` port. No SMS vendor is selected or implemented; phone delivery fails closed until an approved Yemen-capable gateway is bound, and registration does not create an account when its channel has no safe transport. Yemeni E.164 numbers are validated without guessing or rewriting the country code. Laravel `log` and `array` mail transports, including unsafe nested fallbacks, are rejected for challenge delivery to prevent OTP exposure or false delivery. The Fake sender remains local/testing only. No database schema, index, or trigger is added. Real SMS production readiness still requires vendor coverage, reliability, and cost evaluation in Yemen.
