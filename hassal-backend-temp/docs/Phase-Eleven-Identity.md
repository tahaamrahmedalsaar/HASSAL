# المرحلة الحادية عشرة - منع تكرار الأثر في Identity

- **الحالة:** منفذ في 14 ديسمبر 2026.
- **النطاق:** Registration وعمليات جهات الاتصال ذات الأثر المتكرر، لا كل المسارات.
- **المراجع:** ADR-007 وADR-031 وADR-032 وADR-033.

## العمليات المدمجة

| العملية | النطاق | Operation name |
|---|---|---|
| Registration | SYSTEM / 0 | `identity.register` |
| إضافة جهة | USER / user_id | `identity.contact.add` |
| تغيير جهة | USER / user_id | `identity.contact.change` |
| تعيين أساسية | USER / user_id | `identity.contact.make-primary` |
| حذف جهة | USER / user_id | `identity.contact.delete` |

## سلوك Idempotency

- Header هو 16 إلى 100 محرف ASCII مرئي.
- payload canonical يتحول إلى HMAC-SHA256 بمفتاح IDEMPOTENCY_HASH_KEY.
- نفس المفتاح والpayload يعيد أثر النجاح أو الفشل الآمن المخزن ولا يعيد تنفيذ العملية.
- payload مختلف لنفس المفتاح يعيد 409 وcode `IDEMPOTENCY_KEY_REUSE`.
- طلب Processing يعيد 409 ويجبر العميل على إعادة المحاولة.
- فشل التنفيذ يعيد 503 عام ولا يسجل SQL أو كلمات مرور أو رموزاً.

## الاختبارات

- Shared Idempotency: Replay والمفتاح المختلف وProcessing والفشل وقيد scope.
- Contact: replay إضافة، concurrency التكرار، concurrency تعيين primary.
- Suite كاملة: 113 ناجحاً و610 assertions.

## English summary

Phase 11 applies the existing shared Idempotency registry to registration and mutating contact operations. Other endpoints are not wrapped unless they have a repeated side effect or a separate approved decision. No new table or migration was added.
