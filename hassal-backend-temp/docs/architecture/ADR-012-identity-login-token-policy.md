# ADR-012: سياسة اسم وصلاحيات Sanctum Token لتسجيل الدخول

- **الحالة:** معتمد ضمن Issue 7.0.
- **التاريخ:** 12 ديسمبر 2026.
- **المالك:** وحدة Identity.
- **النطاق:** تثبيت مصدر معرف الدخول واسم Sanctum PAT وAbilities ومدة الرمز وحدود أثر القرار على قاعدة البيانات. لا ينفذ تدفق تسجيل الدخول نفسه.
- **المراجع:** ADR-001 لآلية المصادقة، ADR-003 لمخطط Identity ومصدر بيانات الدخول، خارطة تطوير Identity، ودليل قاعدة البيانات.

## السياق

تتطلب المرحلة السابعة استقبال معرف دخول، وإصدار Sanctum Personal Access Token لتطبيق Flutter، وحماية `/me`. يملك المستخدم رمزاً عشوائياً لكل عملية دخول ناجحة. تشير الوثائق إلى أن اسم الرمز وصفي، وأن Sanctum abilities ليست صلاحيات للمنشآت، لكنها لم تحدد مصدر الاسم أو قائمة abilities.

تحتوي واجهة تسجيل الدخول المعتمدة في هذه المرحلة على `identifier` وكلمة المرور. لم يعتمد حقل `device_name` أو معرف جهاز من العميل. لا ينبغي إدخال حقل جديد في HTTP contract دون قرار منفصل.

## القرارات

1. **مصدر معرف الدخول:** حقلا `users.email` و`users.phone_e164` هما مصدرا الدخول الأساسيان في MVP، وفق ADR-003. يستخدم تسجيل الدخول `ContactNormalizer` نفسه الذي يستخدمه التسجيل، ثم يبحث بالقيمة الموحدة في `users`. تبقى `user_contacts` قناة اتصال متزامنة وليست مصدراً منافساً لمعرف الدخول الأساسي.
2. **مصدر اسم الرمز:** ينشئ الخادم كل رمز باسم ثابت وصفي `hassal-mobile`. لا يقبل اسم الرمز من العميل ولا يضيف `device_name` إلى الطلب. الاسم لا يثبت نوع الجهاز أو هويته، وقد تتكرر هذه التسمية لعدة أجهزة. إدارة الأجهزة والتسميات المميزة مؤجلة إلى قرار مستقل.
3. **Sanctum abilities:** تصدر رموز Flutter في MVP بالقدرة `['*']`، باعتبارها Bearer credentials عامة للتطبيق الأولي؛ لا تنشئ هذه القدرة عضوية منشأة أو دوراً تجارياً أو إذناً لتنفيذ عملية تجارية. يجب أن تفرض المسارات المحمية المصادقة، وأن تستخدم طبقة التفويض المناسبة (Policies/Gates وعضوية المنشأة ونطاقها) لكل عملية محمية. لا يجوز اتخاذ `tokenCan()` وحده قراراً نهائياً لصلاحية منشأة أو سجل تجاري.
4. **سبب عدم تعريف abilities دقيقة الآن:** لم تعتمد المنصة بعد مصفوفة capabilities لكل وحدات الأعمال، ولا توجد سياسة تفويض قائمة على abilities تغطي مسارات Identity والأعمال. اختراع أسماء abilities الآن سيخلق عقد صلاحيات إضافياً بلا تطبيق شامل. يعاد فتح هذا القرار إذا أضيف عميل محدود الصلاحيات أو تكامل خارجي أو تفويض token-scoped فعلي.
5. **الصلاحية:** مدة Sanctum PAT هي 30 يوماً في MVP، كسياسة أولية منصوص عليها في ADR-001 ومضبوطة حالياً في `config/sanctum.php`. يصدر الرمز بتاريخ انتهاء يوافق السياسة، ويبقى إعداد Sanctum العام حاجز انتهاء أيضاً. تراجع المدة قبل الإنتاج، ولا يضاف Refresh Token خاص.
6. **إرجاع الرمز:** يعاد النص الخام مرة واحدة في استجابة تسجيل الدخول. Sanctum يحتفظ ببصمة الرمز في `personal_access_tokens`; لا يسجل التطبيق الرمز الخام ولا يعيده في `GET /me` أو الموارد الأخرى.
7. **حسابات غير مؤهلة:** لا يصدر Token إلا للمستخدم `ACTIVE` الذي تحقق من قناة دخوله الأساسية. تمنع حالات `PENDING_VERIFICATION`, `SUSPENDED`, و`CLOSED` من تسجيل الدخول، وتكون استجابة الفشل عامة.
8. **التغيير في المخطط:** لا يضيف هذا القرار جدولاً أو عموداً أو فهرساً أو علاقة أو Trigger. يستخدم جدول `personal_access_tokens` الحالي وحقول `users` الموجودة.

## اختلاف نوع عمود الاسم في الجدول الحالي

يسجل `docker compose exec app php artisan migrate:status` أن Migration إنشاء `personal_access_tokens` مطبقة في الدفعة `[1]`. ويعرض فحص الجدول الحالي في قاعدة `hassal` أن العمود `name` من نوع `TEXT`. يصف دليل Identity هذا العمود بأنه `VARCHAR(255)`، كما أن Migration الحالية تستخدم `text('name')`.

هذا القرار **لا يغير المخطط ولا يعدل Migration مطبقة**. قيمة الاسم الثابتة `hassal-mobile` ضمن حدود القيمة النصية ولا تتطلب تغييرا وظيفياً. إذا تطلب الالتزام الحرفي بتعريف `VARCHAR(255)`، يعالج ذلك في مراجعة مخطط منفصلة بعد اعتماد التغيير ومراجعة أثره؛ لا تعدل Migration التاريخية.

## النتائج والحدود

- لا يضاف حقل جهاز أو مدخل API جديد إلى LoginRequest.
- يمكن إبطال رمز كل تسجيل دخول منفرداً عبر Sanctum، لكن الاسم الثابت لا يميز المستخدم بين أجهزته؛ إدارة الجلسات والأجهزة ليست ضمن Issue 7.0.
- `['*']` لا تعني تفويضاً تجارياً. يجب حماية كل عمليات الأعمال بتفويض الخادم. أي مسار يعتمد على `tokenCan()` دون تحقق عضوية/Policy يخالف هذا القرار.
- يظل فحص حالة الحساب عند الدخول ضرورياً؛ كما يجب أن تنسق مرحلة إبطال الرموز سياسة تعليق الحساب والرموز الصادرة سابقاً.
- لا تتضمن هذه المهمة كود Login أو Routes أو اختبارات سلوكية. تتبعها Issues تنفيذ المرحلة السابعة.

## اختبارات التنفيذ اللاحقة

عند تنفيذ إصدار الرمز، ينبغي أن تثبت الاختبارات أن الاسم `hassal-mobile`، والـ abilities `['*']`، ومدة الرمز 30 يوماً، وأن النص الخام لا يحفظ أو يسجل. كما ينبغي اختبار أن مسارات الأعمال ما زالت تعتمد التفويض الخاص بها ولا تعتبر ability وحدها صلاحية منشأة.

لم تضف اختبارات ولم تشغل PHPUnit ضمن Issue 7.0 لأنها توثق قرارات لا تغير سلوك التطبيق.

## English summary

For the MVP Flutter client, the backend uses the normalized `users.email` or `users.phone_e164` identifier, names every Sanctum PAT `hassal-mobile`, and issues it with `['*']` for the first-party app. Sanctum abilities do not grant organization membership or commercial authorization; protected business operations must still enforce server-side policies and membership scopes. Tokens expire after 30 days as an initial policy, are returned in plaintext once, and are stored by Sanctum as a hash. No request field or database schema element is added. The already-applied token migration and its `TEXT` name column remain unchanged; a separate schema review is needed if strict alignment to the guide's `VARCHAR(255)` description is required.
