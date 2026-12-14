# ADR-021: استكمال أحداث وتنبيهات Domain للمرحلة السادسة

- **الحالة:** منفذ في 13 ديسمبر 2026 بعد اكتمال مراجعة المرحلة السابعة.
- **المالك:** وحدة Identity.
- **النطاق:** استكمال حدثي التسجيل والتحقق واستثناء التحدي الخاص بالمرحلة السادسة دون تغيير Schema أو الاعتمادات.
- **المراجع:** ADR-008 لإصدار تحدي التسجيل، ADR-010 للتحقق، ومذكرة ملاحظات الأحداث المعتمدة بعد المرحلة السابعة.

## القرار

1. ينفذ `UserRegistered` كحدث Domain غير قابل للتغيير ويحمل `public_id` الحساب فقط. لا يحمل كلمة مرور أو جهة اتصال خامة أو رمز تحدٍ.
2. ينفذ `UserContactVerified` كحدث Domain غير قابل للتغيير ويحمل `public_id` ونوع القناة. لا يحمل قيمة البريد أو الهاتف الخامّة.
3. يطلق الحدثان فقط بعد اعتماد المعاملة عبر `DB::afterCommit`. لن يؤدي تراجع تسجيل أو تحقق إلى نشر حدث كاذب.
4. تنفذ `InvalidAuthChallenge` كاستثناء Domain لحالات التحدي المنتهي والمستنفد ومثيلات المصادقة غير القابلة للاستهلاك. تبقى محاولة رمز خاطئ فشلاً قابلاً للمحاولة ويزيد عداد المحاولات بدلاً من استثناء.
5. عندما لا يوجد تحدٍ نشط أو يكون التحدي مستهلكاً، يعيد `AuthChallengeService::consume()` قيمة `false` للحفاظ على عقد إعادة استخدام الرمز وقبول الاستجابة العامة.
6. يبقى `EloquentUserRepository.php` فارغاً كطبقة اختيارية. لا يضاف Repository لمجرد الالتزام بالبنية؛ الوصول الحالي لـ Eloquent مناسب ولا توجد حاجة ملموسة تبرر الواجهة الإضافية.

## التنفيذ

- `app/Modules/Identity/Application/Actions/RegisterUser.php`
  يطلق `UserRegistered` بعد اعتماد المعاملة وداخل سياق نجاح إنشاء الحساب والقناة والتحدي.
- `app/Modules/Identity/Application/Actions/VerifyUserContact.php`
  يطلق `UserContactVerified` بعد اعتماد تحديث جهة الاتصال والتحقق الناجح.
- `app/Modules/Identity/Application/Services/AuthChallengeService.php`
  يستخدم استثناءات Domain للحالات النهائية للمحدودية والانتهاء ويعيد `false` للتحدي المفقود أو المستهلك.
- اختبارات Feature وUnit
  تثبت الحدث بعد commit، وعدم تكراره عند replay، ونطاق الاستثناءات ورضا عقد الاستهلاك.

## التحقق

شُغلت مجموعة الاختبارات الكاملة داخل Docker بعد الاستكمال:

```text
docker compose exec -T app php artisan test
```

النتيجة النهائية:

- **84 اختباراً ناجحاً**
- **401 assertion ناجحة**
- **3 حالات غير مكتملة**: Logout وكلمات المرور والملف الشخصي في مراحل لاحقة
- **0 إخفاقات**

نجحت اختبارات التسجيل والتحقق والأحداث ووحدة التحديات، ثم نجحت مجموعة المشروع الكاملة.

لم تُضف Migration أو جدول أو عمود أو علاقة أو حزمة. لا يملك المستودع الاختياري تطبيقاً لأن كلفة الإضافة لا تبرر فائدة حالية.

## English summary

The remaining optional Phase 6 scaffold is now completed selectively. `UserRegistered` and `UserContactVerified` are immutable domain events containing only public identifiers and contact type; they dispatch after commit, so rollback and replay cannot publish false success events. `InvalidAuthChallenge` represents terminal challenge states internally, while missing or consumed challenges remain `false` and wrong codes continue to increment attempts under the established API contract. `EloquentUserRepository` remains intentionally unimplemented because direct Eloquent access has no demonstrated need for an extra repository abstraction.

The full Docker test suite passed: 84 tests and 401 assertions, with three known incomplete placeholders for Logout, password lifecycle, and profile in later phases, and zero failures.
