# ملاحظة: الملفات الهيكلية الفارغة في Identity

- **الحالة:** توثيق وتحديد نطاق؛ استُكمل استثناء التحدي، وبقي مستودع المستخدم اختيارياً.
- **التاريخ:** 13 ديسمبر 2026.
- **المالك:** وحدة Identity.

## InvalidAuthChallenge.php

يتبع ملف:

- `app/Modules/Identity/Domain/Exceptions/InvalidAuthChallenge.php`

المرحلة السادسة — التسجيل والتحقق، ويرتبط تحديداً بمهمة **10.7 — `VerifyUserContact`** في خارطة تطوير Identity.

وظيفته المقصودة تمثيل حالة تحدي غير صالح، أو منتهي الصلاحية، أو مستهلك، ثم تحويلها إلى استجابة آمنة موحدة عند حدود HTTP. لا يكشف هذا الاستثناء سبباً جديداً للحساب ولا يطبع رمز التحدي الخام أو بيانات جهة الاتصال الحساسة.

نفذت الآن الفئة `InvalidAuthChallenge.php` وتمثل حالات التحدي المفقود والمنتهي والمستنفد. تستعملها `AuthChallengeService`، ويتعامل `VerifyUserContact` معها دون كشف السبب في HTTP، لأن رمزاً خاطئاً يبقى فشلاً قابلًا للمحاولة ويزيد عداد المحاولات.

لا يتبع هذا الملف المرحلة السابعة ولا مهمة تسجيل الدخول. وهو ذو صلة بالحالة المسماة `Invalid/Expired/Consumed Challenge` في تدفق التحقق والمرحلة السادسة.

## EloquentUserRepository.php

يتبع ملف:

- `app/Modules/Identity/Infrastructure/Persistence/EloquentUserRepository.php`

البنية التحتية لوحدة Identity، وهو اختياري ولا يرتبط إلزامياً بمرحلة بعينها. يمكن أن يُستخدم في المرحلة السابعة عند وجود حاجة واضحة لإعطاء Actions واجهة Repository مستقلة عن Eloquent؛ وخارطة Identity تذكّر أن لا ينشأ Repository شكلياً إذا كان Eloquent مباشر مناسباً.

التطبيق الحالي نفذ الوصول إلى المستخدم عبر Eloquent في `LoginUser` و`RegisterUser` وActions الأخرى. لذلك بقي هذا الملف فارغاً ولا يغير منطق القراءة أو Schema أو العلاقات.

ينفذ الملف مستقبلاً فقط إذا كانت هناك دوافع معمارية واضحة، مثل توحيد استعلامات متعددة للدخول وفصلهما عن تفاصيل ORM أو جعل الوصول قابلاً للاختبار داخل حدود طبقة Infrastructure. لا يضيفها بمفرده في المهام الحالية.

## English summary

`InvalidAuthChallenge.php` belongs to Phase 6, specifically Phase 6.7 / `VerifyUserContact`, and represents missing, expired, or exhausted authentication challenges. `AuthChallengeService` raises it internally while `VerifyUserContact` preserves a safe boolean/API result.

`EloquentUserRepository.php` belongs to Identity's Infrastructure/Persistence area but is optional. It is not currently required or used; the existing actions use Eloquent directly. Implement it only if a real repository abstraction is needed to solve a demonstrated persistence or testability problem.
