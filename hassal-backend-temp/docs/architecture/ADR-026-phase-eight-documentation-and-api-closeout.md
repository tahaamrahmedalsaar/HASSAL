# ADR-026: إقفال توثيق المرحلة الثامنة لـ Logout وإبطال الرموز

- **الحالة:** منفذ ضمن Issue 8.5 من المرحلة الثامنة.
- **التاريخ:** 13 ديسمبر 2026.
- **المالك:** وحدة Identity.
- **النطاق:** توثيق وإقفال قرارات Logout والإبطال وحماية الحساب ومراجعة التكامل وتحديث عقد OpenAPI. لا ينفذ Migration أو إعادة بناء قاعدة بيانات.
- **المراجع:** ADR-001 وADR-012 وADR-019 إلى ADR-025، وملف المرحلة [docs/Phase-Eight-Identity.md](../../Phase-Eight-Identity.md).

## نطاق الإقفال

تغلق هذه المهمة توثيق المرحلة الثامنة بعد اكتمال Issues 8.1 إلى 8.4:

1. **Issue 8.1:** إبطال PAT الحالي فقط عند Logout.
2. **Issue 8.2:** إبطال جميع PAT لحساب مستخدم محدد داخلياً.
3. **Issue 8.3:** توحيد تعليق وإغلاق الحساب وإبطال PAT داخل معاملة.
4. **Issue 8.4:** اختبار سلسلة Logout والإبطال والحسابات المستهدفة وغير المستهدفة.
5. **Issue 8.5:** إقفال ADR والمسارات OpenAPI وملخص المرحلة.

لا تنفذ هذه المهمة مساراً إدارياً جديداً أو تغير تطبيق تغيير كلمة المرور أو مسار خروج جميع الأجهزة.

## عقد OpenAPI النهائي للمرحلة

يصف [docs/api/identity-openapi.yaml](../api/identity-openapi.yaml) عقود Identity التالية ضمن الإصدار `1.1.0`:

- `POST /api/v1/auth/login`
- `POST /api/v1/auth/logout`
- `GET /api/v1/me`
- التسجيل والتحقق وإعادة إرسال التحديات.

مسار Logout محمي بـ `Bearer` ويصف أنه يبطل PAT المرفق بالطلب فقط. مستخدم آخر أو PAT آخر لنفس الحساب لا ينقضه Logout الحالي.

لا يحتوي Contract بيانات حساسة أو حقولاً لاختيار مستخدم آخر في Logout أو `/me`.

## توثيق قرارات المرحلة

- ADR-022: إبطال PAT الحالي عند Logout.
- ADR-023: إبطال كل PAT لحساب واحد.
- ADR-024: التعليق والإغلاق والإبطال الذري للحالة والرموز.
- ADR-025: سلسلة مراجعة التكامل وانعكاس الرموز الملغاة.

يربط ملخص [docs/Phase-Eight-Identity.md](../../Phase-Eight-Identity.md) هذه القرارات بالملفات والاختبارات ومسارات HTTP.

## الملفات المستقلة المتبقية

تبقى ملفات كلمات المرور والملف الشخصي placeholders حتى مراحلها، ولا يحول إقفال المرحلة الثامنة هذه الاختبارات إلى نجاحات جديدة:

- `PasswordLifecycleTest.php`
- `ProfileTest.php`

لا يمر ملفان من مرحلتيهما بوسم مكتمل في التوثيق دون تنفيذهما واختبارهما.

## نتائج التحقق التي يعتمد عليها الإقفال

النتيجة المسجلة للمشروع بعد Issue 8.4:

- **91 اختباراً ناجحاً**
- **443 assertion ناجحة**
- **2 حالات غير مكتملة**: Password lifecycle وProfile
- **0 إخفاقات**

تم التحقق من مسارات API التالية:

- `POST /api/v1/auth/login`
- `POST /api/v1/auth/logout`
- `POST /api/v1/auth/register`
- `POST /api/v1/auth/verify-contact`
- `POST /api/v1/auth/resend-challenge`
- `GET /api/v1/me`

تأكدت فحوص الصياغة والتنسيق، ولم ينفذ أثناء هذه المهمة أي إعادة بناء قاعدة أو `migrate:fresh`.

## أثر قاعدة البيانات وحدود النطاق

- لا Migration أو Schema أو اسم جدول أو علاقة جديدة.
- لا إضافة حزمة أو Pattern أو مسار إداري عام.
- لا تغيير في Password lifecycle أو Profile.
- لا إخراج إعدادات إنتاجية جديدة؛ تبقى مفاتيح الأسرار وCache وTrusted Proxies ومتطلبات المزود ضمن قرارات التشغيل الموثقة سابقاً.

## English summary

Issue 8.5 closes and documents Phase 8 without modifying application behavior or schema. It updates the Identity OpenAPI contract to the logout/current-user/logout-revocation scope, consolidates ADR-022 through ADR-026, and marks Issues 8.1–8.4 as completed. It does not run destructive database reconstruction or implement password/profile work. The final recorded suite result was 91 passing tests and 443 assertions, with two known incomplete password/profile placeholders and zero failures.
