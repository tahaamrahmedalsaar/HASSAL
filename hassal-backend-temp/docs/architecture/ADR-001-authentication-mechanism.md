# ADR-001: آلية مصادقة تطبيق Flutter

- **الحالة:** مطبق في Identity Foundation؛ مدة 30 يومًا سياسة أولية تعاد مراجعتها قبل الإنتاج.
- **السياق:** تطبيق Flutter يحتاج مصادقة API قابلة للإبطال ولا يحتاج OAuth2.
- **القرار:** استخدام Laravel Sanctum Personal Access Tokens بصيغة Bearer. لا نستخدم JWT أو Passport أو Session/Cookie لمصادقة Flutter في MVP.
- **الرموز:** يضاف Trait `HasApiTokens` إلى Model المستخدم الوحيد. يستخدم جدول `personal_access_tokens` الرسمي للحزمة، بعلاقة polymorphic ومن دون Foreign Key على `tokenable_id`.
- **الصلاحية:** 30 يومًا كإعداد أولي، مع إبطال الرمز الحالي عند Logout وإبطال الرموز وفق سياسة تعليق الحساب أو تغيير كلمة المرور. يجب مراجعة القيمة قبل الإنتاج.
- **التخزين:** لا يسجل الرمز الخام في قاعدة البيانات أو السجلات؛ Sanctum يخزن قيمة التجزئة ويعيد الرمز الخام عند الإصدار فقط.
- **السبب:** Sanctum مصمم لرموز API وتطبيقات الهاتف، وهو أبسط من إضافة OAuth2 أو آلية JWT لهذا النطاق.

## English summary

Use Laravel Sanctum personal access tokens as Bearer tokens for the Flutter API. Do not use JWT, Passport, or browser sessions for the MVP mobile authentication flow. Use Sanctum's official polymorphic token table and the single Identity User model. The initial 30-day lifetime must be reviewed before production.

## النتائج

- تثبيت Sanctum وإضافة Migration الرسمية فقط.
- لا ننشئ Model مخصصًا لرموز Sanctum.
- إبطال الرموز عبر API الحزمة.
- لا تستخدم Token abilities بديلًا عن تفويض العضوية التجارية.
