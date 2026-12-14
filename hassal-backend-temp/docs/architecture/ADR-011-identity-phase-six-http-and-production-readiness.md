# ADR-011: واجهات المرحلة السادسة وتجهيز تشغيل Identity للإنتاج

- **الحالة:** اجتازت واجهات HTTP واختبارات التزامن اختبارات MySQL داخل Docker. اختيار ناقل SMS اليمني ما زال معلقاً على مواصفاته وعرضه التجاري.
- **التاريخ:** 12 ديسمبر 2026.
- **المالك:** وحدة Identity.
- **المراجع:** خارطة Identity هي المرجع التنفيذي، ودليل التنفيذ مرجع عقد API والأمان، ومخطط المنصة مرجع السياق العام.

## ما اكتمل

1. تسجل الوحدة واجهاتها من `routes/api.php` كمدخل تنسيقي، وتبقى تعريفات المسارات داخل `app/Modules/Identity/Presentation/Http/routes.php` وتستخدم مجموعة Middleware الخاصة بـ API.
2. `POST /api/v1/auth/register` يتطلب `Idempotency-Key` من 16 إلى 100 محرف ASCII مرئي. إعادة المفتاح مع محتوى مختلف تعيد 409؛ وإعادة الطلب نفسه تعيد الاستجابة المخزنة دون إرسال تحدٍ جديد. أضيف حد 10 طلبات في الدقيقة لكل عنوان مصدر.
3. `POST /api/v1/auth/verify-contact` يقبل `contact` و`code` من ست خانات فقط، ولا يقبل معرف المستخدم. الرمز المفقود أو الخاطئ أو المنتهي أو المستهلك يعيد نتيجة موحدة.
4. `POST /api/v1/auth/resend-challenge` يعيد 202 ورسالة واحدة للحساب الموجود وغير الموجود، و429 مع `Retry-After` عند تجاوز حد المصدر أو الاتصال.
5. تستخدم Requests علامة Laravel `FailOnUnknownFields` كي ترفض الحقول الإضافية بدلاً من تجاهلها بصمت. تستخدم قاعدة `prohibits` المدعومة في إصدار Laravel الحالي لضمان إرسال قناة اتصال واحدة فقط. توثق الاستجابات والحقول والرؤوس في `docs/api/identity-openapi.yaml`.
6. يسمح Middleware للـ Proxy headers فقط عبر عناوين/CIDRs تحددها `TRUSTED_PROXIES`. لا تثق بقيم `X-Forwarded-*` من عناوين غير مدرجة.
7. يفشل إقلاع Identity في بيئة الإنتاج عند غياب أحد المفتاحين `IDENTITY_CHALLENGE_HASH_KEY` أو `IDEMPOTENCY_HASH_KEY` بطول 32 محرفاً على الأقل، أو عند ضبط Cache على `array` أو `file` أو `null`. يقبل مخزن Cache مشتركاً مثل Redis أو قاعدة البيانات نفسها.
8. أضيف اختبار تزامن يستخدم عاملي Laravel منفصلين واتصالين MySQL للتحقق بالرمز نفسه. المتوقع نجاح واحد فقط واستهلاك تحدٍ واحد.
9. لا توجد تغييرات على مخطط قاعدة البيانات. تظل جميع التعريفات والاختبارات المملوكة لـ Identity داخل الوحدة.

## تقييم SMS لليمن

- ينشر Twilio سعراً لليمن قدره **0.2929 دولار لكل مقطع SMS**، مع احتمال رسوم مشغل إضافية. تشير إرشاداته إلى أن الرسائل أحادية الاتجاه فقط مدعومة، وأن Sender ID الأبجدي الديناميكي لا يعمل بشكل كامل وقد يظهر للعميل كمعرف عام. هذا يجعله مرجع سعر وتغطية معلن، لكنه ليس اختيارنا الأول لسوق حساس للتكلفة.
- يعلن الموقع الرسمي لشركة الأوائل اليمنية ادعاء الترخيص وتغطية يمن موبايل وسبأفون وYOU وY، ودعم REST وSMPP. لم نعثر على مواصفة SMS API عامة أو تعرفة رسائل منشورة قابلة للتحقق؛ أسعار WhatsApp أو خدمات أخرى لا تثبت تعرفة SMS.
- **القرار:** لا نضيف تكاملاً تجارياً تخمينياً ولا نرسل OTP حقيقياً بعد. الأوائل مرشح محلي أول للحصول على مواصفة API مكتوبة، أسعار لكل شبكة ومقطع، متطلبات اعتماد Sender ID، مناطق التغطية الفعلية، معالجة حالة التسليم وإعادة المحاولة، وسياسة حفظ بيانات الوجهة. يظل `SmsGateway` هو الحد المحايد. يلزم اختبار إرسال محدود على شرائح المشغلين الفعلية قبل فتح التسجيل بالهاتف.
- لا تستخدم تكاملات WhatsApp غير الرسمية بديلاً لـ SMS OTP؛ مخاطر تعليق الحساب واستقرار قناة الاستعادة لا تناسب الاعتماد الأمني لتسجيل الدخول.

## الإعداد التشغيلي المطلوب

1. ضبط `IDENTITY_CHALLENGE_HASH_KEY` و`IDEMPOTENCY_HASH_KEY` من مدير أسرار النشر، وعدم وضع قيم إنتاجية في Git أو `phpunit.xml` أو سجلات CI. لا تدوّر مفتاح التحديات حتى تنتهي كل التحديات الصادرة به.
2. اختيار Cache مشترك لجميع العمال. إعداد المثال المحلي `CACHE_STORE=database` مشترك عندما تتصل كل النسخ بقاعدة Cache نفسها؛ Redis أنسب عند زيادة الحمل.
3. ضبط `TRUSTED_PROXIES` بعناوين أو CIDRs حقيقية لموازن الحمل/الوكيل في كل بيئة، وعدم تعيين `*` إلا عند وجود طبقة شبكة تمنع الوصول المباشر للتطبيق.
4. ضبط ناقل بريد إنتاجي آمن؛ لا تستخدم `log` أو `array` لإرسال OTP.
5. لا يعد تشغيل الاختبارات أو Fake Sender اختبار تسليم لمزود خارجي.

## اختبارات القبول

- `ContactVerificationTest`: التزامن المتوازي، استهلاك الرمز مرة واحدة، انتهاء الرمز، المحاولات والغرض، واستبدال الرمز وحدود الإرسال.
- `IdentityAuthHttpTest`: تسجيل HTTP مع Idempotency، التحقق، الإعادة العامة، التحقق من المدخلات، ورفض مفتاح Idempotency غير الصالح.
- جميع اختبارات قاعدة البيانات تستخدم MySQL الاختباري ولا تنفذ `migrate:fresh`.
- أمر التحقق المعتمد: `docker compose exec app php artisan test app/Modules/Identity/Tests/Feature` ثم `docker compose exec app php artisan test app/Modules/Identity/Tests/Unit`. نتيجة 12 ديسمبر 2026: Feature عدد 24 ناجحاً و4 غير مكتملة لمراحل Login/Logout/Password/Profile؛ Unit عدد 27 ناجحاً بلا اختبارات غير مكتملة.

## ملخص إنجليزي

Identity now exposes module-owned, versioned registration, contact verification, and resend endpoints. Registration requires a validated Idempotency-Key; all request DTOs remain separate from HTTP. Unknown request fields are rejected, resend returns an account-independent 202 and precise Retry-After on throttling, and forwarded IP headers are trusted only from an explicit proxy allowlist. Production startup requires both 32-character Identity/Idempotency secrets and a shared cache. On 12 December 2026, the MySQL Identity Feature suite passed 24 tests (4 placeholders remain for later Login/Logout/Password/Profile issues) and the Unit suite passed all 27 tests. No database schema changes are made.

For Yemen SMS, Twilio currently publishes USD 0.2929 per outbound segment plus possible carrier fees and documents one-way messaging and limitations on dynamic alphanumeric sender IDs. Yemen-based Al-Awael publicly claims licensing, all-network Yemen coverage, and REST/SMPP APIs, but no public API specification or price was found. The local provider is the first vendor to evaluate, not an integrated or approved provider. Obtain its written API and commercial terms, then test all target operators before enabling phone registration.

## المصادر الرسمية للمزودين

- [Twilio Yemen SMS pricing](https://www.twilio.com/en-us/sms/pricing/ye)
- [Twilio Yemen SMS guidelines](https://www.twilio.com/en-us/guidelines/ye/sms)
- [Al-Awael Smart official site](https://www.alawaelsmart.com.ye/)
- [Al-Awael SMS integration information](https://alawaelsmart.com.ye/marketing-integrations/)
