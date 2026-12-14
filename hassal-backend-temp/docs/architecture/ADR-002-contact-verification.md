# ADR-002: التحقق من وسائل الاتصال واستعادة كلمة المرور

- **الحالة:** معتمد تنفيذيًا وفق قرار مالك المشروع.
- **السياق:** يدعم MVP الهاتف والبريد، مع اختلاف توفر مزودي الرسائل وتكلفتهم في اليمن.
- **القرار:** استخدام جدول `user_auth_challenges` للتحديات ذات الأغراض `VERIFY_CONTACT`, `PASSWORD_RESET`, و`CHANGE_CONTACT`. لا نشغل Password Broker بالتوازي كمسار استعادة مستقل.
- **الأمان:** يخزن HMAC-SHA256 بطول 64 في `token_hash` فقط، بمفتاح التطبيق، لتقليل خطر التخمين دون اتصال لرمز OTP قصير. التحدي محدود الصلاحية والمحاولات ويستهلك مرة واحدة. التحقق والاستهلاك يتمان داخل Transaction مع Row Lock.
- **الإرسال:** يعتمد النظام Contract باسم `ContactVerificationSender` مع Adapters قابلة للاستبدال وFake Sender للتطوير والاختبارات. لا نربط النطاق بمزود SMS واحد.
- **الإعداد الأولي:** صلاحية 10 دقائق وحد أقصى 5 محاولات.
- **الإنتاج:** قبل اختيار مزود SMS، يعرض الفريق تغطيته وتكلفته ونتيجة اختبار الإرسال إلى أرقام يمنية.

## English summary

Use `user_auth_challenges` for contact verification, password reset, and contact changes. Store only token hashes, enforce expiry and attempt limits, and consume challenges once under a transaction and row lock. Use a replaceable sender contract with a fake development adapter; do not couple the system to one SMS provider.

## النتائج

- لا تخزن OTP أو Token خامًا.
- لا تكشف استجابات استعادة كلمة المرور وجود الحساب.
- يجب التحقق من أن Contact المرتبط بالتحدي يخص المستخدم نفسه في Application Layer.
