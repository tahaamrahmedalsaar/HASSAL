# المرحلة الثانية عشرة - إقفال API Contract لوحدة Identity

- **الحالة:** منفذ في 14 ديسمبر 2026.
- **النطاق:** تطابق Routes وOpenAPI وMiddleware وResponse contracts.
- **مراجع التصميم:** ADR-001 وADR-007 وADR-012 وADR-031 إلى ADR-034.

## المسارات المغلقة

مسارات Identity المسجلة فعلياً:

```text
POST /api/v1/auth/register
POST /api/v1/auth/verify-contact
POST /api/v1/auth/resend-challenge
POST /api/v1/auth/login
POST /api/v1/auth/logout
POST /api/v1/auth/forgot-password
POST /api/v1/auth/reset-password
POST /api/v1/auth/change-password
GET  /api/v1/me
PATCH /api/v1/me/profile
POST /api/v1/me/contacts
PATCH /api/v1/me/contacts/{contact}
POST /api/v1/me/contacts/{contact}/verify
POST /api/v1/me/contacts/{contact}/make-primary
DELETE /api/v1/me/contacts/{contact}
```

## قواعد العقد

- جميع مسارات `/me` وLogout وChange Password وعمليات جهات الاتصال محمية بـSanctum وأهلية الحساب.
- `/me` لا يقبل اختيار حساب آخر عبر `user_id`.
- تعديل جهات الاتصال يستخدم Idempotency-Key وRequest Hash.
- عمليات جوهرية تعيد 400/409 عند Idempotency Header أو Payload conflict.
- تسجيل الدخول والدخول العام يعيدان استجابات عامة ولا يكشفان وجود الحساب.
- لا يظهر password_hash أو remember_token أو OTP أو PAT plain-text في Contract أو Responses.
- جميع مسارات جهات الاتصال محددة المعدل.

## اختبارات الإقفال

- 15 route name مسجلة تحت `/api/v1`.
- OpenAPI يحتوي 400/409/422/429 وBearer وIdempotency.
- المسارات المحمية تستدعي auth:sanctum والـeligible middleware والـthrottle.
- OpenAPI لا يحتوي حقول اعتماد حساسة ولا `/me` مع user_id.

النتيجة:

- اختبار المعمارية: 3 اختبارات و44 assertion.
- Suite كاملة: 113 اختباراً و610 assertions.
- لا إخفاقات ولا حالات incomplete.

لا توجد Migration أو Schema أو حزمة جديدة في هذه المرحلة.

## English summary

Phase 12 closes the Identity API contract. The Laravel route table and OpenAPI document now cover registration, login, logout, password lifecycle, profile, contacts, idempotency, auth, and throttle behavior. The contract excludes secret fields and account-selection parameters, while mutating contact routes include bearer auth, eligibility, throttling, and idempotency. Architectural contract tests passed 3 tests and 44 assertions, and the full suite passed 113 tests and 610 assertions with no failures or incomplete tests.
