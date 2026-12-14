# المرحلة التاسعة - دورة كلمة مرور Identity

- **الحالة:** مكتملة برمجياً ومجتازة للاختبارات المستهدفة في 13 ديسمبر 2026.
- **النطاق:** Forgot Password وReset Password وChange Password واستخدام تحديات Identity وإبطال Sanctum PAT.
- **مراجع التصميم:** ADR-002 وADR-010 وADR-012 وADR-023 وADR-027.

## 1. Forgot Password

المسار:

```text
POST /api/v1/auth/forgot-password
```

الطلب يقبل `identifier` فقط بحد أقصى 512 محرفاً ويرفض حقولاً إضافية.

الإجراء يطبع المعرف ويبحث عن قناة أساسية متحققة لحساب نشط ومتحقق. عند العثور يصدر غرض التحدي `PASSWORD_RESET` ويستخدم ناقل الإرسال الموجود.

الاستجابة دائماً عامة ولا تكشف وجود الحساب:

```json
{
  "message": "If the account is eligible, password reset instructions will be sent."
}
```

حدود المعدل: 10 محاولات لكل مصدر و3 لكل معرف مطبع خلال 15 دقيقة.

## 2. Reset Password

المسار:

```text
POST /api/v1/auth/reset-password
```

المدخلات:

- `identifier`
- `code` من ست خانات
- `password`
- `password_confirmation`

الإجراء يطبع المعرف ويجد القناة والحساب، ويستهلك تحدي `PASSWORD_RESET`، ويحدث `password_hash`، ويُبطل جميع PAT للحساب. رموز خاطئة أو منتهية أو مستنفدة أو مستهلكة تفشل بدون تغيير كلمة المرور.

## 3. Change Password

المسار:

```text
POST /api/v1/auth/change-password
```

المسار محمي بـ `auth:sanctum` وفحص أهلية الحساب.

المدخلات:

- `current_password`
- `password`
- `password_confirmation`

الإجراء يتحقق من كلمة المرور الحالية، ويرفض كلمة جديدة مطابقة للحالية، ويحدث Hash ويُبطل كل PAT للحساب. رمز المصادقة الذي نفذ الطلب يفقد صلاحية الاستخدام بعد نجاح التغيير.

## الأمان

- الحد الأدنى لكلمة المرور 12 محرفاً والحد الأقصى 72.
- كلمة المرور الخام لا تُسجل ولا تُرجع.
- تستهلك تحديات إعادة التعيين مرة واحدة.
- الرموز القديمة تُبطل عند Reset أو Change الناجح.
- لا يكشف Forgot أو Reset وجود الحساب أو سبب الفشل التفصيلي.
- مفاتيح المعدل تستخدم HMAC ولا تحتوي البريد أو الهاتف الخام.
- لا ينشأ Password Broker أو جدول استعادة متوازٍ.

## الاختبارات والنتائج

شُغل الاختبار:

```text
docker compose exec -T app php artisan test app/Modules/Identity/Tests/Feature/PasswordLifecycleTest.php
```

النتيجة:

- 5 اختبارات ناجحة.
- 43 assertion ناجحة.

شُغلت Suite المشروع الكاملة:

- 96 اختباراً ناجحاً.
- 486 assertion ناجحة.
- حالة incomplete واحدة فقط لـ Profile.
- 0 إخفاقات.

## أثر قاعدة البيانات

لا توجد Migration أو جدول أو عمود أو علاقة جديدة. تستخدم المرحلة تحديات `user_auth_challenges` وحقول `users.password_hash` وجدول `personal_access_tokens` الموجود.

## English summary

Phase 9 adds the full Identity password lifecycle. Forgot Password is account-independent and bounded; it sends a `PASSWORD_RESET` challenge to an eligible verified primary contact. Reset Password consumes that challenge, updates the hash, and revokes all PATs. Change Password verifies the current password, rejects reuse, updates the hash, and revokes all PATs. Password requests enforce unknown-field rejection and 12–72 character limits. The password suite passed 5 tests and 43 assertions, and the full suite passed 96 tests and 486 assertions with only the profile placeholder incomplete and zero failures. No schema or dependency changes were made.
