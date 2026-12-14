# ADR-010: التحقق من جهة الاتصال وإعادة إرسال التحدي

- **الحالة:** منفذ؛ تفاصيل HTTP واختبار التزامن وتجهيز التشغيل موثقة لاحقاً في ADR-011.
- **التاريخ:** 11 ديسمبر 2026؛ استكمال 12 ديسمبر 2026.
- **المالك:** وحدة Identity.
- **المراجع:** خارطة تطوير Identity (10.7 و10.8) هي المرجع التنفيذي، ودليل التنفيذ مرجع ضوابط الأمان، ومخطط المنصة مرجع السياق العام.

## القرار

1. ينفذ `VerifyUserContact` التحقق من رمز مكوّن من ست خانات، ويربطه بجهة الاتصال المالكة وبالغرض الثابت `VERIFY_CONTACT`. لا يقبل Action معرف مستخدم من العميل.
2. يجري التحقق والاستهلاك وتحديث `user_contacts.verified_at` وتفعيل المستخدم ضمن معاملة واحدة. ترتيب الأقفال هو المستخدم ثم جهة الاتصال ثم سجل التحدي، وهو ترتيب إصدار التحدي نفسه لتقليل التعارضات.
3. القناة الأساسية المؤكدة فقط تنقل `PENDING_VERIFICATION` إلى `ACTIVE` وتملأ `users.verified_at`. التحقق من قناة ثانوية لا يفعّل الحساب. لا يغيّر التحقق حالتي `SUSPENDED` أو `CLOSED`.
4. تحدي مفقود أو منتهي أو مستنفد أو خاطئ يعيد فشلاً عاماً. كل رمز خاطئ يزيد `attempts` تحت قفل سجل التحدي. الرمز المستهلك لا يقبل مرة أخرى، وأي إعادة إرسال بعد تحقق القناة ترفض.
5. يبقى قيد `UNIQUE(token_hash)` كما هو. بعد إنشاء سجل التحدي المؤقت داخل المعاملة، تشتق الخدمة HMAC-SHA256 من مجال إصدار الخوارزمية ومعرف التحدي والمالك والاتصال والغرض والرمز؛ لذا لا تنتج رموز OTP المتطابقة بصمة متطابقة بين السجلات.
6. المفتاح `IDENTITY_CHALLENGE_HASH_KEY` مستقل عن `APP_KEY`. يجب ضبطه سرياً ومتطابقاً على كل نسخ التطبيق. يحتفظ التحقق بتوافق محدود مع بصمات APP_KEY القديمة حتى انتهاء صلاحية تحديات ما قبل النشر (10 دقائق كحد أقصى). تغيير المفتاح الجديد يبطل التحديات الصادرة به؛ نسق تدويره بعد انتهاء التحديات الحية.
7. `ResendAuthChallenge` يحدد المعدل قبل البحث عن الحساب: 3 محاولات لكل جهة اتصال و10 لكل عنوان مصدر خلال 15 دقيقة افتراضياً. مفاتيح Cache هي HMAC ولا تتضمن البريد أو الهاتف الخام. تخضع الجهات غير الموجودة للحدود نفسها، والنتيجة لا تكشف وجود الحساب. يعتمد التشغيل متعدد النسخ على مخزن Cache مشترك.
8. تعيد عملية إعادة الإرسال تحدياً جديداً وتستهلك التحديات السابقة غير المستهلكة ضمن قفل الحساب والاتصال، وتستخدم `ContactVerificationSender` وفحص `supports`. لا يُعاد إرسال القنوات غير المدعومة ولا يجرى تخمين مزود SMS. تعتمد حدود البدء على منع إساءة الاستخدام وكلفة الرسائل في السوق اليمني؛ تراجع القيم بعد قياس الإرسال الفعلي.
9. نطاق إعادة الإرسال في هذه المهمة هو التحقق من جهة الاتصال الأساسية للحساب `PENDING_VERIFICATION` فقط. تغيير جهة اتصال واستعادة كلمة المرور مراحل مستقلة.
10. عند تنفيذ 6.6 كانت المهمة محصورة في Application. استُكمل ربط HTTP في ADR-011: Routes وController وRequests وOpenAPI داخل Identity، مع رفض الحقول غير المعروفة وتمرير عنوان المصدر بعد إعداد الوكلاء الموثوقين.
11. لا Migration ولا جدول أو عمود أو Index أو Trigger جديد. لا يتغير مخطط قاعدة البيانات.

## الملفات

- `app/Modules/Identity/Application/Actions/VerifyUserContact.php`: التحقق الذري وتفعيل الحساب المؤهل.
- `app/Modules/Identity/Application/Actions/ResendAuthChallenge.php`: حد المصدر وجهة الاتصال وإصدار بديل باستجابة عامة.
- `app/Modules/Identity/Application/DTOs/VerifyUserContactData.php` و`ResendAuthChallengeData.php`: عقود نقل لا تعتمد على HTTP.
- `app/Modules/Identity/Application/Services/AuthChallengeService.php`: بصمة خاصة لكل سجل، توافق مؤقت مع البصمة القديمة، الاستهلاك والمحاولات والإرسال بعد الاعتماد.
- `config/identity.php` و`.env.example`: مفتاح بصمة التحدي وإعدادات حدود إعادة الإرسال.
- `app/Modules/Identity/Tests/Feature/ContactVerificationTest.php`: اختبارات MySQL للتحقق والتفعيل والانتهاء والمحاولات والإعادة والحدود والتزامن عبر عمليتي Laravel منفصلتين.

## أثر البيانات والقيود

تقرأ وتحدّث المهمة الحقول الموجودة فقط: `user_auth_challenges.token_hash`, `purpose`, `expires_at`, `consumed_at`, `attempts`, `max_attempts`, `user_id`, `user_contact_id`؛ و`user_contacts.type`, `value`, `is_primary`, `verified_at`; و`users.status`, `verified_at`. يستمر الاعتماد على المفاتيح الخارجية والفهرس الفريد `token_hash` وفهرس جهة الاتصال الفريد `(type,value)`. لا تعديل بنيوياً في قاعدة البيانات.

## المخاطر والحدود التشغيلية

- يجب توفير `IDENTITY_CHALLENGE_HASH_KEY` قبل تفعيل الإصدار أو التحقق في أي بيئة، وإدارته كسِرّ إنتاجي.
- يجب استعمال Cache مشترك في الإنتاج. مخزن محلي لكل نسخة يجعل حد المصدر والاتصال غير موحد بين النسخ.
- على تكامل HTTP احترام Proxy الموثوق كي لا يختار العميل عنوان المصدر الذي يمرر إلى حد IP.
- لا تختبر الاختبارات تسليم SMS حقيقياً ولا تبرر إطلاقه في اليمن. يلزم اختيار مزود وتقييم التغطية والاعتمادية والتكلفة قبل الإنتاج.
- الإرسال بعد اعتماد المعاملة قد يفشل بعد حفظ التحدي؛ يعالج `AuthChallengeService` ذلك بإبطال التحدي وتسجيل معرفه وغرضه فقط. ضمان استعادة التسليم يتطلب Outbox بقرار مستقل.

## الاختبارات

تغطي اختبارات Feature: الرمز الصحيح وتفعيل الحساب الأساسي، طلبا تحقق متزامنان عبر اتصالين MySQL، الرمز الخاطئ وتسجيل المحاولة، الانتهاء، استنفاد المحاولات، الغرض الخاطئ، استبدال التحدي وإبطال الرمز السابق، قبول الاستجابة العامة لجهة غير موجودة، وحدود جهة الاتصال وعنوان المصدر. لا تنشئ الاختبارات Migration ولا تستخدم `migrate:fresh`.

## English summary

Issue 6.6 adds Identity application actions and DTOs for contact verification and resend. Verification consumes a six-digit code and updates the contact and eligible pending account in one transaction, locking user, contact, then challenge. Only a verified primary contact activates a pending account. The global unique `token_hash` constraint remains unchanged; HMAC is bound to challenge identity and purpose using a dedicated `IDENTITY_CHALLENGE_HASH_KEY`, with short-lived compatibility for active pre-deployment challenges. Resend limits default to three per contact and ten per source in 15 minutes, uses HMAC cache keys, and gives the same account-independent result for unknown contacts. The subsequent ADR-011 records the module-owned HTTP routes, OpenAPI contract, process-level concurrency test, and production secret/cache/proxy requirements. No schema changes are introduced; vendor SMS integration remains pending written API and commercial details.
