# HASSAL — دليل تنفيذ نظام الهوية والحسابات
## Identity & Accounts Module — MVP ثم Full Platform

**الإصدار:** 1.0 | **التاريخ:** 4 ديسمبر 2026  
**المعمارية:** Laravel Modular Monolith + MySQL/InnoDB + JSON API + Flutter

> هذه الوثيقة مبنية على قرارات حصّال المعتمدة في Database Architecture V2: المستخدم يمثل شخصًا طبيعيًا، والمنشأة والعضوية والصلاحيات وحدات منفصلة؛ التنفيذ Modular Monolith؛ ولا يعني وجود تصميم للمستقبل أن جميع وظائفه مطلوبة في MVP.

---

# 1. القرار التنفيذي

ابدأ بـ **Identity & Accounts**، لكن لا تخلطها مع Organizations أو Memberships أو Authorization.

| الوحدة | المسؤولية |
|---|---|
| Identity & Accounts | من هو الشخص؟ كيف يسجل الدخول؟ ما حالة حسابه؟ |
| Geography | المواقع والعناوين |
| Organizations | بيانات المنشأة ومواقعها |
| Memberships | علاقة المستخدم بالمنشأة ودعوات الأعضاء |
| Authorization | ما الأفعال المسموحة للعضو؟ |
| Verification | التحقق من المنشأة ومستنداتها |

**أول Vertical Slice:** تسجيل شخص، التحقق من وسيلة اتصاله، تسجيل الدخول، ثم لاحقًا إنشاء منشأة وعضوية مالك ودعوة عضو. إنشاء المنشأة والعضوية والصلاحيات ينفذ في Modules مستقلة.

## 1.1 ما يدخل في MVP؟

- إنشاء حساب شخص طبيعي.
- تسجيل الدخول والخروج.
- Hash آمن لكلمات المرور باستخدام Laravel Hash.
- التحقق من وسيلة اتصال واحدة على الأقل (هاتف أو بريد؛ اختر وفق قناة الإطلاق التي تم اختبارها).
- إعادة إرسال رمز/رابط التحقق مع حدود للمحاولات.
- استعادة كلمة المرور وتغييرها.
- عرض وتحديث بيانات الملف الشخصي الأساسية.
- حالات الحساب: `PENDING_VERIFICATION`, `ACTIVE`, `SUSPENDED`, `CLOSED` (قلّصها إن لم تحتج كلها).
- إبطال Token عند Logout أو التعليق وفق السياسة.
- Rate limiting مستقل للمسارات الحساسة.
- سجل أمني للأحداث الحساسة دون تسجيل الأسرار.
- تغيير وسيلة الاتصال عبر تدفق تحقق جديد.
- API Contract ثابت وOpenAPI.
- Unit / Feature / Security tests.

## 1.2 ما يؤجل إلى Full Platform؟

- ربط أكثر من وسيلة اتصال موثقة.
- إدارة الأجهزة والجلسات النشطة.
- إشعار الدخول من جهاز جديد.
- MFA، Passkeys، SSO، Social Login عند ثبوت الحاجة.
- كشف محاولات الاستيلاء على الحساب ومؤشرات المخاطر المتقدمة.
- استرداد حساب بمراجعة بشرية وسير عمل دعم متقدم.
- إدارة تفضيلات اللغة والمنطقة الزمنية والإشعارات بصورة موسعة.
- سياسات متقدمة للأجهزة الموثوقة والجلسات.

لا تنفذ عناصر Full Platform قبل ظهور الحاجة. لكن لا تؤجل ضوابط الأمان الأساسية مثل Hashing والتحقق وRate limiting وإبطال التوكن.

---

# 2. حدود الوحدة

## ما تملكه Identity
1. هوية الشخص داخل حصّال.
2. بيانات الدخول السرية.
3. حالة الحساب.
4. وسائل الاتصال والتحقق منها.
5. دورة حياة كلمة المرور.
6. إصدار وإبطال بيانات المصادقة.
7. أحداث أمن الحساب.
8. واجهات API الخاصة بالحساب.

## ما لا تملكه
- إنشاء منشأة أو تحديد نوعها.
- تحديد المستخدم كمالك أو مدير أو موظف.
- إنشاء عضوية أو دعوة عضو.
- صلاحيات المنشأة أو الفرع.
- التحقق من السجل التجاري أو مستندات المنشأة.
- أهلية نشر عرض أو إنشاء طلب.
- بيانات المخزون والمعاملات.
- صلاحيات موظفي إدارة حصّال.

المستخدم شخص طبيعي وقد يمثل أكثر من منشأة. لا تنشئ `seller_users` أو `buyer_users` ولا تعتبر التسجيل عضوية تجارية تلقائية.

---

# 3. نموذج البيانات

## 3.1 الكيانات

وفق نموذج حصّال:
- `users`: الشخص الطبيعي.
- `user_contacts`: وسائل الاتصال، إذا اعتمد القاموس تخزينها منفصلة.
- `idempotency_keys`: بنية مشتركة لمنع تكرار أثر العمليات، وليست ملكية حصرية للهوية.
- `personal_access_tokens`: جدول تقني عند استخدام Laravel Sanctum، وليس جدول مجال.

## 3.2 حقول users المقترحة

> طابق هذه القائمة مع قاموس Database Architecture V2 قبل كتابة Migration. لا تعتبرها استبدالًا للقاموس.

| الحقل | الغرض | ملاحظة |
|---|---|---|
| `id` | مفتاح داخلي | BIGINT UNSIGNED |
| `public_id` | معرف عام للـ API | UUID/ULID؛ لا تكشف المفتاح المتسلسل |
| `name` | الاسم الظاهر | تحقق من الطول |
| `password` | كلمة مرور Hash | Laravel Hash |
| `status` | حالة الحساب | Enum أو قيم مقيدة |
| `email` / `phone` | معرف الدخول وفق القرار | قيمة معيارية وUnique عند اعتمادها |
| `email_verified_at` / `phone_verified_at` | وقت التحقق | لا تكرر مصدر الحقيقة |
| `last_login_at` | آخر دخول ناجح | معلومة تشغيلية |
| `password_changed_at` | وقت آخر تغيير | مفيد لإبطال الاعتمادات القديمة |
| timestamps | أوقات الإنشاء والتحديث | تخزين UTC |

### قرار معرف الدخول
اختر معرف دخول أساسيًا واضحًا في MVP. لا تسمح بتسجيل الدخول باستخدام وسيلة اتصال غير موثقة. إذا كان الهاتف هو المعرف، فطبّعه إلى صيغة دولية موحدة قبل التخزين والبحث. لا تكتب منطق تطبيع الهاتف يدويًا بصورة مرتجلة؛ استخدم مكتبة موثوقة عند دعم صيغ متعددة.

إذا كان `user_contacts` هو مصدر الحقيقة، وثّق نوع الاتصال، والقيمة المعيارية، وهل هو أساسي ونشط وقابل للدخول، وحالة التحقق. لا تجعل حقول التحقق في `users` تتعارض مع جدول الاتصال.

## 3.3 قيود قاعدة البيانات
- Unique على `public_id`.
- Unique على معرف الدخول بعد التطبيع.
- NOT NULL للحقول المطلوبة.
- قيود على قيم الحالة.
- فهارس على أعمدة البحث الفعلية.
- لا تخزن OTP أو reset token كنص مكشوف.
- لا تسجل كلمة المرور أو الرموز في Logs.
- لا تضف cascade delete قد يمحو سجلات تجارية أو تدقيقية.

---

# 4. حالات الحساب

| الحالة | المعنى | السياسة |
|---|---|---|
| `PENDING_VERIFICATION` | لم يكتمل التحقق | يسمح بإكمال التحقق فقط |
| `ACTIVE` | حساب صالح | يسمح بالمصادقة |
| `SUSPENDED` | تعليق أمني/إداري | يمنع المصادقة والعمليات المحمية |
| `CLOSED` | الحساب مغلق | يمنع الدخول مع الاحتفاظ بالسجلات اللازمة |

الانتقالات:
- التسجيل ← `PENDING_VERIFICATION`.
- نجاح التحقق ← `ACTIVE`.
- إجراء إداري/أمني موثق ← `SUSPENDED`.
- إغلاق وفق السياسة ← `CLOSED`.

لا تسمح للعميل بتغيير `status` عبر Profile API. رفع التعليق يحتاج صلاحية إدارية وسجلًا بالفاعل والسبب. إغلاق حساب شخص لا يحذف منشآته أو ينقل ملكيتها تلقائيًا؛ هذه مسؤولية Organizations/Memberships.

---

# 5. File Structure — Modular Monolith

```text
app/
├── Modules/
│   ├── Identity/
│   │   ├── Domain/
│   │   │   ├── Models/User.php
│   │   │   ├── Enums/UserStatus.php
│   │   │   ├── Events/
│   │   │   ├── Exceptions/
│   │   │   └── Contracts/
│   │   ├── Application/
│   │   │   ├── Actions/
│   │   │   │   ├── RegisterUser.php
│   │   │   │   ├── VerifyUserContact.php
│   │   │   │   ├── ResendVerificationCode.php
│   │   │   │   ├── LoginUser.php
│   │   │   │   ├── LogoutUser.php
│   │   │   │   ├── RequestPasswordReset.php
│   │   │   │   ├── ResetPassword.php
│   │   │   │   ├── ChangePassword.php
│   │   │   │   └── UpdateProfile.php
│   │   │   ├── DTOs/
│   │   │   └── Services/
│   │   ├── Infrastructure/
│   │   │   ├── Notifications/
│   │   │   ├── Persistence/
│   │   │   └── Providers/
│   │   ├── Presentation/Http/
│   │   │   ├── Controllers/
│   │   │   ├── Requests/
│   │   │   ├── Resources/
│   │   │   └── Routes/
│   │   ├── Database/
│   │   │   ├── Migrations/
│   │   │   └── Seeders/
│   │   ├── Tests/
│   │   │   ├── Unit/
│   │   │   ├── Feature/
│   │   │   └── Security/
│   │   └── module.php
│   ├── Geography/
│   ├── Organizations/
│   ├── Memberships/
│   ├── Authorization/
│   └── ...
├── Shared/
│   ├── Domain/
│   ├── Application/
│   ├── Infrastructure/
│   └── Support/
└── Providers/
```

### قواعد الهيكل
- اختر مكانًا واحدًا للمigrations: داخل Modules أو `database/migrations`، ولا تخلط النمطين دون سبب.
- عرّف تحميل Routes وMigrations من Module Provider بوضوح.
- لا تكرر `User` داخل Modules أخرى.
- لا تجعل Identity يستورد Models من Offers أو Transactions.
- التواصل بين الوحدات يكون عبر Contracts أو Application Actions أو Domain Events محددة.
- لا تحول `Shared` إلى مجلد عشوائي.
- لا تنشئ Interface لكل Class؛ استخدم abstraction عند وجود حد خارجي أو بديل أو حاجة اختبار حقيقية.
- لا تضع كل منطق الأعمال في Controller أو Model Events.

### تدفق الطلب
```text
HTTP Request
 → Route + Middleware (auth/throttle)
 → Form Request (validation)
 → Thin Controller
 → Application Action
 → Domain rules / Model
 → Infrastructure adapter (عند الحاجة)
 → API Resource
 → HTTP Response
```

لا تحتاج Repository Pattern فوق Eloquent في كل موضع. أضف طبقة فقط إذا كانت تحل مشكلة ملموسة.

---

# 6. خطة المهام بالتسلسل

## المرحلة A — تثبيت التصميم

### A1: وثيقة نطاق Identity
نفّذ:
1. اكتب مسؤوليات الوحدة وخارج نطاقها.
2. قرر معرف الدخول الأساسي.
3. قرر هل التسجيل مفتوح أم بدعوة في التجربة.
4. حدد حالات الحساب.
5. حدد سياسة تعليق وإغلاق الحساب.
6. حدد تدفق تغيير رقم الهاتف/البريد.

**المخرج:** `Identity-Module-Scope.md`  
**القبول:** لا توجد فيه مسؤوليات تخص المنشأة أو عضوية التاجر أو صلاحياته.

### A2: مراجعة قاموس البيانات
1. راجع `users`, `user_contacts`, `idempotency_keys` في قاموس V2.
2. طابق أنواع الحقول والقيود والفهارس.
3. حدد مصدر الحقيقة لمعرف الدخول والتحقق.
4. سجل التعارضات أو القرارات الجديدة في ADR.

**المخرج:** مخطط حقول Identity معتمد.  
**القبول:** لكل حقل غرض، ولكل Unique/Index سبب واضح، ولا توجد مصادر تحقق متضاربة.

### A3: تجهيز Laravel
1. أنشئ Laravel بإصدار مدعوم ومتوافق مع PHP المستهدف.
2. جهز MySQL/InnoDB/utf8mb4.
3. افصل `.env` عن Git.
4. جهز بيئات local/testing/production.
5. أضف PHPUnit أو Pest، واختر واحدًا.
6. أضف Pint للتنسيق.
7. أضف Larastan/PHPStan تدريجيًا.
8. أضف CI يشغل الاختبارات والتحليل والتنسيق.
9. أنشئ هيكل Modules وتأكد من تحميل Routes/Migrations.

**القبول:** clone نظيف + إعداد البيئة + migrate + test تعمل دون خطوات مخفية.

## المرحلة B — قاعدة بيانات المستخدم

### B1: Migration
1. أنشئ جدول `users` وفق القاموس.
2. أضف PK و`public_id` والحقول المطلوبة.
3. أضف Unique وIndexes.
4. لا تخزن كلمة المرور إلا Hash.
5. أضف قيم الحالة المعتمدة.
6. راجع سياسة الحذف قبل cascade.

اختبر إنشاء المستخدم، ورفض المعرف المكرر، وقيود الحالة، وعدم تسريب الحقول الحساسة.

### B2: Model
1. أنشئ `User`.
2. استخدم `$fillable` مضبوطًا أو تعيينًا صريحًا.
3. عرّف casts.
4. أخفِ password والأسرار من JSON.
5. لا تجعل Model يرسل SMS أو ينشئ منشأة.
6. لا تضع رحلة التسجيل كاملة داخل Model.

### B3: تطبيع معرف الدخول
1. أنشئ خدمة تطبيع واحدة.
2. استدعها في التسجيل والدخول والتغيير.
3. خزن القيمة المعيارية.
4. اختبر الصيغ المختلفة لنفس الرقم/البريد.
5. لا تكرر منطق التطبيع في Controllers.

## المرحلة C — التسجيل والتحقق

### C1: RegisterUser Action
1. يستقبل DTO.
2. يتحقق من البيانات.
3. يطبع معرف الدخول.
4. يتحقق من عدم التكرار.
5. ينشئ الحساب داخل Transaction عند الحاجة.
6. يخزن كلمة المرور عبر `Hash::make`.
7. يحدد `PENDING_VERIFICATION`.
8. ينشئ تحدي تحقق آمنًا.
9. يرسل عبر Notification Adapter.
10. يعيد استجابة لا تكشف أسرارًا.

### C2: آلية التحقق
في MVP:
- رمز عشوائي آمن أو رابط موقّع قصير العمر.
- تخزين Hash للرمز.
- وقت انتهاء.
- حد أقصى للمحاولات.
- استخدام مرة واحدة.
- إبطال الرمز السابق عند إصدار بديل وفق السياسة.
- ربط الرمز بالحساب والغرض.
- Rate limit حسب الحساب/IP.

إذا كانت SMS غير مستقرة في سوق الإطلاق، اختبر قناة بديلة قبل جعلها شرطًا تشغيليًا. لا تخفض الضوابط الأمنية لمجرد صعوبة القناة.

### C3: ResendVerificationCode
1. استقبل معرف الاتصال.
2. أعد استجابة عامة لا تكشف وجود الحساب.
3. تحقق من حالة الحساب.
4. طبق حد الإرسال.
5. أبطل الرمز السابق حسب السياسة.
6. أنشئ رمزًا جديدًا.
7. أرسل عبر Queue إذا كانت القناة بطيئة.
8. سجل النتيجة دون تسجيل الرمز.

اختبر: حد الإرسال، انتهاء الرمز، إعادة الاستخدام، ربط الرمز بحساب واحد، وعدم كشف وجود الحساب.

## المرحلة D — تسجيل الدخول والخروج

### D1: LoginUser
1. استقبل معرف الدخول وكلمة المرور.
2. طبّع المعرف بالطريقة نفسها.
3. ابحث عن الحساب.
4. تحقق من حالة الحساب.
5. تحقق من كلمة المرور باستخدام Hash facade.
6. أعد رسالة عامة عند الفشل.
7. طبق محاولات الدخول المحدودة.
8. أصدر Token مناسبًا لتطبيق Flutter.
9. سجل وقت الدخول وحدثًا أمنيًا.
10. أعد أقل بيانات لازمة.

**التوصية:** قيّم Laravel Sanctum لتوكنات Flutter. لا تستخدم JWT لمجرد شهرته؛ اختر آلية واحدة بناءً على الإبطال ودورة حياة التوكن وتعدد الأجهزة.

### D2: Logout
- يتطلب مصادقة.
- يبطل Token الحالي على الخادم.
- لا تكتف بحذفه من Flutter.
- اختبر أن استخدامه بعد Logout يفشل.

### D3: الأجهزة والجلسات
- MVP: إبطال التوكن الحالي، وإبطال الاعتمادات القديمة عند تغيير كلمة المرور/تعليق الحساب حسب السياسة.
- Full: قائمة أجهزة وجلسات، إبطال جهاز محدد، تنبيه دخول جديد، وانتهاء/تدوير أكثر تقدمًا.

## المرحلة E — كلمة المرور

### E1: Forgot Password
- استجابة عامة لا تكشف وجود الحساب.
- رمز عشوائي قوي، Hash فقط، انتهاء زمني، حد للإرسال والمحاولات، استخدام مرة واحدة.
- لا ترسل كلمة المرور عبر الرسائل.

### E2: Reset Password
- تحقق من الرمز وصلاحيته.
- تحقق من كلمة المرور الجديدة.
- خزّنها عبر Hash.
- أبطل رمز الاستعادة.
- أبطل التوكنات القديمة وفق السياسة.
- سجل الحدث دون تسجيل كلمة المرور.
- أرسل إشعارًا بعد التغيير.

### E3: Change Password
- يتطلب مصادقة.
- تحقق من كلمة المرور الحالية.
- تحقق من الجديدة وتأكيدها.
- أبطل الجلسات الأخرى وفق السياسة.

## المرحلة F — الملف الشخصي ودورة الحياة

### F1: GetCurrentUser
يعيد البيانات المسموح بها فقط، ولا يعيد password أو OTP أو tokens أو صلاحيات المنشأة.

### F2: UpdateProfile
- Allow-list للحقول.
- يمنع تعديل `status`, `password`, حقول التحقق و`last_login_at`.
- تغيير الهاتف/البريد يمر بتدفق تحقق منفصل.
- لا تمرر Request كاملًا إلى `update()`.

### F3: Suspend/Close
- التعليق إجراء إداري مصرح وموثق.
- الإغلاق يطبق سياسة الاحتفاظ.
- لا تحذف المعاملات التاريخية.
- لا تحذف المنشآت أو تنقل ملكيتها تلقائيًا.

---

# 7. API Contract

| Method | Endpoint | المصادقة | الوظيفة |
|---|---|---|---|
| POST | `/api/v1/auth/register` | Guest | التسجيل |
| POST | `/api/v1/auth/verify-contact` | تحدي تحقق | التحقق |
| POST | `/api/v1/auth/resend-verification` | Guest | إعادة الإرسال |
| POST | `/api/v1/auth/login` | Guest | الدخول |
| POST | `/api/v1/auth/logout` | Auth | الخروج |
| POST | `/api/v1/auth/forgot-password` | Guest | طلب الاستعادة |
| POST | `/api/v1/auth/reset-password` | تحدي استعادة | تعيين كلمة جديدة |
| POST | `/api/v1/auth/change-password` | Auth | تغيير كلمة المرور |
| GET | `/api/v1/me` | Auth | الحساب الحالي |
| PATCH | `/api/v1/me/profile` | Auth | تحديث الملف |
| POST | `/api/v1/me/contact-change` | Auth | بدء تغيير الاتصال |
| POST | `/api/v1/me/close-account` | Auth | طلب الإغلاق |

استجابة موحدة مقترحة:

```json
{
  "data": {"id": "public-id", "name": "Example User", "status": "ACTIVE"},
  "meta": {},
  "message": "Account retrieved successfully"
}
```

والأخطاء:

```json
{
  "error": {
    "code": "VALIDATION_FAILED",
    "message": "The submitted data is invalid",
    "details": {"phone": ["The phone format is invalid."]},
    "request_id": "correlation-id"
  }
}
```

لا تعرض stack trace أو تفاصيل قاعدة البيانات في الإنتاج. وثّق لكل Endpoint المصادقة والمدخلات والمخرجات والأخطاء والحدود وأمثلة OpenAPI.

---

# 8. Rate Limiting

لا تستخدم حدًا واحدًا لكل API. افصل الحدود بحسب تكلفة العملية وخطورتها.

## 8.1 حدود أولية

هذه أرقام بدء تجريبية؛ راقب الاستخدام وعدّلها.

| المسار | مفتاح التحديد | بداية مقترحة |
|---|---|---|
| Register | IP + معرف الاتصال المعياري | 5 / 10 دقائق |
| Login | IP + معرف دخول مطبع | 5 / دقيقة مع تباطؤ |
| Verify | تحدي التحقق + IP | 5 محاولات لكل تحدٍ |
| Resend verification | معرف الاتصال + IP | 3 / 15 دقيقة |
| Forgot password | معرف الاتصال + IP | 3 / 15 دقيقة |
| Reset password | رمز الاستعادة + IP | 5 / رمز |
| Change password | User ID + IP | 5 / 10 دقائق |
| Authenticated API | User ID أو Token + IP | حد عام ملائم |
| Public read API | IP | أعلى من مسارات المصادقة |

لا تعتمد على IP وحده، ولا على User ID وحده. لا تضع الهاتف/البريد الخام في cache keys؛ استخدم hash بعد التطبيع.

## 8.2 Laravel RateLimiter — مثال

```php
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

RateLimiter::for('auth-login', function (Request $request) {
    $identifier = app(LoginIdentifierNormalizer::class)
        ->normalize((string) $request->input('identifier'));

    $identifierKey = hash('sha256', $identifier);

    return [
        Limit::perMinute(5)->by('login-ip:' . $request->ip()),
        Limit::perMinute(5)->by('login-id:' . $identifierKey),
    ];
});
```

```php
Route::post('/auth/login', [AuthController::class, 'login'])
    ->middleware('throttle:auth-login');
```

نقاط مهمة:
- استخدم Redis في الإنتاج عند تعدد instances حتى تكون العدادات مشتركة.
- Cache محلي لكل خادم قد يضاعف الحد الفعلي.
- أعد HTTP 429 و`Retry-After`.
- اضبط Trusted Proxies حتى لا يقرأ التطبيق IP خاطئًا.
- لا تثق في Headers يرسلها العميل لتجاوز الحد.
- Rate limiting ليس بديلًا عن مراقبة credential stuffing والتباطؤ التدريجي.
- لا تكشف وجود الحساب برسالة الدخول أو الاستعادة.

## 8.3 اختبارات Rate Limiting
1. الطلبات ضمن الحد تمر.
2. الطلب الزائد يرجع 429.
3. يعود السماح بعد انتهاء النافذة.
4. حدود المسارات مستقلة.
5. لا تتشارك حسابات مختلفة حدًا غير مقصود.
6. تتشارك خوادم التطبيق العداد عند استخدام Redis.
7. لا يتغير المفتاح بسبب اختلاف تنسيق المعرف.
8. اختبار Proxy يثبت IP الحقيقي وفق إعداد موثوق.

---

# 9. الأمن — Checklist

## كلمات المرور والمصادقة
- [ ] Laravel Hash (Argon2id أو إعداد bcrypt مناسب).
- [ ] لا كلمة مرور أو Token في Logs.
- [ ] استبعاد الأسرار من API Resources.
- [ ] رسائل عامة عند فشل الدخول والاستعادة.
- [ ] تحقق من حالة الحساب قبل إصدار Token.
- [ ] إبطال Token عند Logout.
- [ ] إبطال الاعتمادات القديمة عند تغيير كلمة المرور حسب السياسة.
- [ ] عمر Token مبرر وقابل للإبطال.
- [ ] تخزين Token في Flutter Secure Storage.
- [ ] HTTPS في البيئات غير المحلية.

## OTP / Reset
- [ ] مولد عشوائي آمن تشفيريًا.
- [ ] تخزين Hash فقط.
- [ ] انتهاء صلاحية.
- [ ] حد محاولات.
- [ ] استخدام مرة واحدة.
- [ ] ربط الرمز بالحساب والغرض.
- [ ] إبطال الرمز السابق حسب السياسة.
- [ ] لا يظهر الرمز في Logs أو Analytics.

## API
- [ ] Form Requests واضحة.
- [ ] Allow-list لحقول التعديل.
- [ ] API Resources تحدد الحقول المكشوفة.
- [ ] لا تثق بمعرف المستخدم القادم من Body.
- [ ] لا تسمح بتعديل `status` أو حقول التحقق.
- [ ] حماية Mass Assignment.
- [ ] حد لحجم Payload.
- [ ] CORS مضبوط حسب التطبيق.
- [ ] لا stack traces في الإنتاج.
- [ ] الأسرار خارج Git.
- [ ] تحديث Laravel والحزم بانتظام.

## هجمات يجب اختبارها
- Credential stuffing وBrute force.
- تخمين OTP.
- Account enumeration.
- Password reset abuse.
- Token replay بعد الإبطال.
- Mass assignment.
- IDOR.
- تسريب أسرار عبر Logs.
- تجاوز Rate limit عبر Proxy خاطئ أو تعدد IP.
- استخدام Token بعد Logout أو Suspension.
- تكرار التسجيل وإحداث سجلات مكررة.

---

# 10. Clean Code وSoftware Engineering عمليًا

## SOLID
- **S:** `RegisterUser` للتسجيل، `LoginUser` للدخول، `VerifyUserContact` للتحقق؛ Controller رفيع.
- **O:** أضف Adapter لقناة إرسال جديدة دون تغيير منطق التحقق.
- **L:** كل Adapter يلتزم بالعقد نفسه وسلوك متوقع.
- **I:** عقود صغيرة لقنوات الإرسال بدل Interface عملاق.
- **D:** Application يعتمد على Contract لإرسال التحقق، وInfrastructure ينفذ العقد.

## قواعد Clean Code
- أسماء تصف النية.
- Functions محددة؛ لا تقسيم شكلي مبالغ فيه.
- لا تكرر تطبيع الهاتف/البريد.
- لا تستخدم Magic Strings للحالات.
- لا تضع قواعد الأعمال في Controllers أو Observers غامضة.
- لا تلتقط Exception وتتجاهلها.
- لا تمرر Request كاملًا إلى Model.
- لا تضف Design Pattern بلا مشكلة يحلها.
- Laravel هو مرجع التحقق النهائي؛ تحقق Flutter لتحسين UX فقط.

## Dependency Rules
- Presentation → Application.
- Application → Domain + Contracts.
- Infrastructure → تنفيذ Contracts.
- Domain لا يعتمد على HTTP أو Flutter أو مزود SMS.
- Identity لا يعتمد على Organizations لتسجيل الدخول.
- Organizations يمكنها استخدام معرف المستخدم/Contract من Identity.

## اختبارات معمارية
امنع:
- Controllers من الاتصال بمزود SMS مباشرة.
- Identity من استيراد Models للعروض والمعاملات.
- تسريب Eloquent Models مباشرة إلى API.
- اعتماد دائري بين Modules.
- تنفيذ منطق الأعمال من طبقة Presentation.

---

# 11. خطة الاختبارات

## Unit
- انتقالات حالة الحساب.
- تطبيع معرف الدخول.
- انتهاء رمز التحقق.
- حدود المحاولات.
- سياسة كلمة المرور.
- شروط السماح بالدخول.

## Feature
- تسجيل ناجح وفاشل.
- معرف مكرر.
- تحقق صحيح/منتهي/مستخدم.
- دخول صحيح/خاطئ.
- منع الحساب غير الموثق أو المعلق.
- Logout وإبطال Token.
- Forgot/Reset/Change Password.
- تحديث الملف.
- رفض تعديل status من Profile API.

## Security
- عدم كشف وجود الحساب.
- عدم تسريب Password/OTP/Token في response/log.
- منع إعادة استخدام رمز التحقق والاستعادة.
- رفض Token بعد الإبطال.
- منع Mass Assignment.
- منع الوصول لحساب آخر.
- Rate limiting على كل المسارات الحساسة.
- منع استخدام رمز صادر لحساب آخر.

## Integration
- Fake Notification Provider للاختبارات.
- فشل مزود الرسائل لا يفسد حالة الحساب.
- Queue failure لا يترك حالة غير متسقة.
- Transaction rollback عند فشل الإنشاء.
- migrations تعمل على قاعدة فارغة.

## CI
شغّل PHPUnit/Pest، Pint، PHPStan/Larastan، فحص الحزم، اختبارات migrations، واختبارات Architecture الأساسية. لا تطارد نسبة تغطية 100%؛ غطِّ القواعد والحالات الحرجة.

---

# 12. Logging والتشغيل

فرّق بين Application Logs وSecurity Events وAudit Logs.

سجل عند الحاجة:
- معرف مستخدم داخلي/عام.
- نوع الحدث.
- وقت UTC.
- IP وUser-Agent وفق سياسة الخصوصية.
- Request ID.
- نتيجة الحدث وسبب عام.

لا تسجل:
- Password.
- OTP.
- Reset Token.
- Access Token.
- Secret Keys.

في الإنتاج:
- Redis للـ Rate limits/Queues عند الحاجة.
- لا ترسل SMS داخل Transaction طويلة.
- `APP_DEBUG=false`.
- HTTPS.
- Trusted Proxies مضبوط.
- مراقبة 401/403/429 وفشل الدخول.
- نسخ احتياطي واختبار استعادة.
- لا تضع بيانات شخصية في Metrics labels عالية الكاردينالية.

---

# 13. Definition of Done — متى تنتقل؟

لا تعتبر Identity جاهزة لمجرد أن التسجيل يعمل.

## الوظائف
- [ ] Register.
- [ ] Verify contact.
- [ ] Login / Logout.
- [ ] Forgot / Reset / Change Password.
- [ ] Get / Update Profile.
- [ ] حالات الحساب تعمل.
- [ ] تغيير وسيلة الاتصال يتطلب تحققًا.
- [ ] تعليق الحساب يمنع المصادقة.

## البيانات
- [ ] migrations مطابقة للقاموس.
- [ ] Unique/FK/Indexes صحيحة.
- [ ] Password Hash.
- [ ] OTP/Reset Token Hash.
- [ ] لا يوجد مصدران متعارضان للتحقق.
- [ ] الحقول السرية غير مكشوفة.

## الأمن
- [ ] Rate limits.
- [ ] 429 وRetry-After.
- [ ] لا Account Enumeration.
- [ ] Token revocation.
- [ ] لا Mass Assignment للحقول المحمية.
- [ ] لا أسرار في Git أو Logs.
- [ ] HTTPS وإعدادات الإنتاج موثقة.
- [ ] اختبارات OTP/Reset/Brute-force ناجحة.

## الهندسة
- [ ] Controllers رفيعة.
- [ ] منطق الأعمال في Actions/Domain.
- [ ] لا اعتماد دائري.
- [ ] Unit + Feature + Security tests ناجحة.
- [ ] CI ناجح من clone نظيف.
- [ ] OpenAPI محدث.
- [ ] README للتشغيل والاختبار.
- [ ] ADRs للقرارات المهمة.
- [ ] مراجعة الكود دون عيوب حرجة.

## اختبار قبول يدوي
1. أنشئ حسابًا.
2. تحقق من وسيلة الاتصال.
3. سجل الدخول من API/Flutter.
4. افتح `/me`.
5. غيّر كلمة المرور.
6. تحقق من إبطال التوكن القديم وفق السياسة.
7. سجل الدخول بكلمة المرور الجديدة.
8. Logout.
9. أعد استخدام التوكن وتأكد من رفضه.
10. علّق الحساب من إجراء إداري.
11. حاول الدخول وتأكد من الرفض.
12. افحص Logs وتأكد من خلوها من الأسرار.

**بوابة الانتقال:** عند اجتياز الوظائف والأمن والاختبارات الحرجة، انتقل إلى Geography وOrganizations. لا تنتظر تنفيذ MFA وSSO وإدارة الأجهزة المتقدمة.

---

# 14. ما بعد Identity: النظام التالي

الترتيب:
1. Geography.
2. Organizations.
3. Memberships.
4. Authorization.
5. Verification.

ثم اختبر الرحلة المتكاملة:
- مستخدم موثق ينشئ منشأة.
- ينشأ له Membership بصفة Owner.
- يدعو عضوًا آخر.
- يقبل العضو الدعوة.
- يمنح المالك العضو دورًا محدودًا.
- العضو ينفذ فعلًا مسموحًا.
- يحاول فعلًا غير مسموح فيرفضه الخادم.
- لا يستطيع الوصول إلى منشأة أخرى بتغيير ID.

هذه الرحلة تثبت تكامل Identity + Organizations + Memberships + Authorization.

---

# 15. MVP مقابل Full Platform

| القدرة | MVP | Full Platform | القرار |
|---|---|---|---|
| حساب شخص طبيعي | نعم | نعم | أساس الاستخدام |
| معرف دخول أساسي | نعم | نعم | تقليل التعقيد |
| تحقق وسيلة اتصال واحدة | نعم | نعم | تقليل الحسابات الوهمية |
| وسائل اتصال متعددة | لا/عند الحاجة | نعم | توسع لاحق |
| Password Hash | نعم | نعم | إلزامي |
| Login/Logout | نعم | نعم | إلزامي |
| Password reset/change | نعم | نعم | حاجة تشغيلية وأمنية |
| Profile أساسي | نعم | نعم | حاجة تطبيقية |
| Account status | نعم | نعم | التحكم في الوصول |
| Rate limiting | نعم | نعم | حماية من الإساءة |
| Security logging أساسي | نعم | نعم | التحقيق |
| Token revocation | نعم | نعم | التحكم في الوصول |
| إدارة الأجهزة والجلسات | لا | نعم | تحسين متقدم |
| MFA | لا افتراضيًا | حسب المخاطر | لا تضف احتكاكًا دون داعٍ |
| Passkeys | لا | خيار مستقبلي | يتطلب دعمًا وتجربة |
| SSO | لا | عند الحاجة المؤسسية | ليس قيمة MVP |
| Social login | لا | إذا ثبتت الحاجة | اعتماد خارجي إضافي |
| Risk detection متقدم | لا | نعم | يحتاج بيانات تشغيل |
| إشعار دخول جديد | اختياري | نعم | قيمة أمنية |
| تفضيلات حساب موسعة | لا | نعم | توسع لاحق |

**لا تؤجل من MVP:** Hashing، تحقق وسيلة الاتصال، Rate limiting، إبطال Token، عدم كشف وجود الحساب، حماية الاستعادة، HTTPS، أسرار البيئة، والاختبارات الأمنية الأساسية.

---

# 16. GitHub Backlog المقترح

أنشئ Milestones:

### M1 — Identity Foundation
- [ ] ADR: Identity boundaries.
- [ ] Identity scope.
- [ ] Review users schema.
- [ ] Module provider/autoload.
- [ ] User migration/model.
- [ ] Login identifier normalization.
- [ ] CI baseline.

### M2 — Registration & Verification
- [ ] Register DTO/Request/Action.
- [ ] Verification challenge storage.
- [ ] Notification contract/adapter.
- [ ] Verify endpoint.
- [ ] Resend endpoint.
- [ ] Rate limits.
- [ ] Feature/Security tests.

### M3 — Authentication
- [ ] Login action.
- [ ] Token issuance.
- [ ] Auth middleware.
- [ ] Logout/revocation.
- [ ] Login throttling.
- [ ] Token security tests.

### M4 — Account Lifecycle
- [ ] Forgot password.
- [ ] Reset password.
- [ ] Change password.
- [ ] Profile read/update.
- [ ] Contact change flow.
- [ ] Suspend/close policies.
- [ ] Security event logging.

### M5 — Hardening & Acceptance
- [ ] OpenAPI.
- [ ] Security review.
- [ ] Rate-limit integration tests.
- [ ] Architecture tests.
- [ ] CI green.
- [ ] Manual acceptance run.
- [ ] Definition of Done signed off.

لكل Issue اكتب: الهدف، النطاق، شروط القبول، الاختبارات، الملفات المتوقع لمسها، وجود Migration، والاعتماديات/المخاطر.

---

# 17. أول Vertical Slice تنفذه فعليًا

لا تبدأ بكل شيء دفعة واحدة. نفذ:
1. Register.
2. Verify contact.
3. Login وإصدار Token.
4. `GET /me`.
5. Logout وإبطال Token.
6. Forgot/Reset Password.
7. Rate limiting.
8. Security tests.
9. OpenAPI.

ثم انتقل إلى Geography وOrganizations وMemberships وAuthorization. لا تبدأ عروض ومخزون ومطابقة قبل إتمام رحلة المستخدم → المنشأة → العضوية → الصلاحية.

---

# 18. مراجع رسمية

- Laravel Authentication: https://laravel.com/docs/authentication
- Laravel Sanctum: https://laravel.com/docs/sanctum
- Laravel Rate Limiting: https://laravel.com/docs/rate-limiting
- Laravel Validation: https://laravel.com/docs/validation
- Laravel Notifications: https://laravel.com/docs/notifications
- OWASP Authentication Cheat Sheet: https://cheatsheetseries.owasp.org/cheatsheets/Authentication_Cheat_Sheet.html
- OWASP Forgot Password Cheat Sheet: https://cheatsheetseries.owasp.org/cheatsheets/Forgot_Password_Cheat_Sheet.html
- OWASP API Security: https://owasp.org/API-Security/

تحقق من الوثائق المطابقة لإصدار Laravel الذي ستثبته؛ قد تختلف بعض التفاصيل بين الإصدارات.

---

# 19. القرار النهائي

ابدأ الآن بـ **Identity & Accounts MVP**. لا تنفذ MFA أو SSO أو Social Login أو إدارة الأجهزة المتقدمة الآن.

لكن لا تتنازل عن التحقق، وHashing، وRate Limiting، وإبطال Token، وحماية استعادة كلمة المرور، واختبارات الأمن. هذه متطلبات تأسيسية.

اعتبر Identity مكتملة عندما تجتاز Definition of Done، ثم انتقل إلى Geography وOrganizations. النتيجة المطلوبة: وحدة هوية صغيرة وآمنة وقابلة للاختبار، لا تعرف تفاصيل التجارة، وتوفر أساسًا لبقية وحدات حصّال.
