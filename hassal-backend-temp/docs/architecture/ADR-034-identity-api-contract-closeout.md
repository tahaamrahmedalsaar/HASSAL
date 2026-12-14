# ADR-034: إقفال عقد API لوحدة Identity

- **الحالة:** منفذ ضمن المرحلة الثانية عشرة.
- **التاريخ:** 14 ديسمبر 2026.
- **المالك:** وحدة Identity.
- **النطاق:** مطابقة مسارات Identity الفعلية مع OpenAPI وإقفال استجابات HTTP وHeaders والتحقق والمعالجة الأمنية.
- **المراجع:** ADR-033 لـIdempotency، ADR-032 لجهات الاتصال، ADR-001 وADR-012 للمصادقة وPAT.

## قرار الإقفال

1. يصبح [docs/api/identity-openapi.yaml](../api/identity-openapi.yaml) المرجع التعاقدي لمسارات Identity، والإصدار النهائي للمرحلة هو `1.9.0`.
2. المسارات الموثقة والفعلية متطابقة:
   - تسجيل الدخول والتسجيل والتحقق والإعادة والخروج.
   - Forgot/Reset/Change Password.
   - GET/PATCH `/me`.
   - إضافة وتغيير والتحقق وتعيين وحذف جهات الاتصال.
3. مسارات جهات الاتصال خمسة مسارات، وكلها خلف Sanctum وأهلية الحساب ومحدد معدل `throttle:20,1`.
4. عمليات Idempotency المسموح بها تستخدم Header باسم `Idempotency-Key` بطول 16–100 ASCII مرئي؛ التسجيل وعمليات جهات الاتصال المترتبة على الأثر تستخدمه.
5. لا يحتوي عقد `/me` على query parameter مثل `user_id`; صاحب الاستجابة هو مستخدم PAT فقط.
6. لا يحتوي Contract أو Resource أو الاختبارات حقولاً حساسة من password_hash أو remember_token أو PAT أو token_hash أو OTP.
7. حالات `400`, `409`, `422`, `429`, `401`, و`503` موثقة وفق الأثر الفعلي؛ لا يعاد SQL أو stack trace.

## الاختبارات

موجود اختبار معمارية يحصّن:

- خمس عشرة route name لمنطقة Identity مسجلة تحت `/api/v1`.
- مسارات جهات الاتصال تطبق auth وeligible-account وthrottle.
- OpenAPI يذكر جميع المسارات المترقبة وIdempotency وBearer.
- OpenAPI لا يمرر password_hash أو حقول اعتماد حساسة.

شُغل الاختبار المعماري:

- **3 اختبارات و44 assertion ناجحة**.

شُغلت Suite المشروع الكاملة:

- **113 اختباراً ناجحاً**
- **610 assertion ناجحة**
- **0 إخفاقات**
- **0 حالات غير مكتملة**

اجتاز OpenAPI فحص YAML وتمت مراجعة قائمة المسارات الفعلية.

## أثر قاعدة البيانات وحدود النطاق

- لا Migration أو جدول أو عمود أو index أو trigger جديد.
- لا تغييرات في الاعتمادات أو حزم جديدة.
- لا يضاف Endpoint تجاري أو صلاحيات منشآت في عقد Identity؛ التفويض خارج هذا القرار.

## English summary

Phase 12 closes the Identity API contract. OpenAPI now covers every registered Identity route, including contact management and password lifecycle endpoints, and is aligned with route middleware and response families. Mutating contact routes require bearer auth, account eligibility, throttling, and idempotency headers where mutation is repeated. The contract excludes `user_id` selection and secret fields. An architectural test passed 3 tests and 44 assertions, and the full suite passed 113 tests and 610 assertions with no failures or incomplete tests. No schema or dependency changes were made.
