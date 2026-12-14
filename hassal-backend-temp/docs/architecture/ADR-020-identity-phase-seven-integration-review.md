# ADR-020: مراجعة تكامل المرحلة السابعة لـ Identity

- **الحالة:** منفذ ضمن Issue 7.8 من المرحلة السابعة.
- **التاريخ:** 13 ديسمبر 2026.
- **المالك:** وحدة Identity.
- **النطاق:** مراجعة التكامل واختبارات الدخول وSanctum وواجهة `/me` وحدود المحاولات وعدم تسريب الأسرار. لا تنفذ هذه المهمة منطق أعمال إضافياً خارج Identity.
- **المراجع:** ADR-012 لسياسة الدخول والـ PAT، ADR-015 لأهلية الحساب، ADR-017 لإصدار الرموز، ADR-018 لواجهة الدخول وحدودها، وADR-019 لحماية `/me`.

## نطاق المراجعة

تثبت مراجعة التكامل السلوك التالي:

1. حساب نشط ومتحقق يسجل دخوله بالبريد أو الهاتف اليمني المطبّع.
2. كلمة المرور الخاطئة والمعرف المجهول والحسابات المعلقة والموقوفة والمغلقة وغياب التحقق تعطي فشل مصادقة عاماً.
3. `last_login_at` يتغير بعد نجاح المصادقة فقط؛ يبقى على قيمته السابقة عند الفشل.
4. النجاح ينشئ سجلاً واحداً في `personal_access_tokens`، ويخزن digest بدلاً من النص الخام، ويثبت الاسم والـ abilities والانتهاء بعمر 30 يوماً.
5. `/me` يتطلب Sanctum PAT صالحاً، ويعيد حساب صاحب الرمز فقط، ويتجاهل `user_id` المرسل من العميل.
6. الرمز المنتهي والرمز غير الصالح والغياب الكلي للرمز تعطي `401`.
7. تعليق الحساب بعد الإصدار يرفض `/me` ويُبطل جميع PAT للحساب.
8. حدود المصدر والمعرف كل منها خمس محاولات في الدقيقة، وتعيد الطلب الزائد `429` مع `Retry-After`.
9. البريد والهاتف الخامان وكلمة المرور والرمز الخام لا تظهر في استجابات JSON أو سجلات المسارات المختبرة.

## مراجعة صلاحيات Sanctum

يحمل PAT في هذه المرحلة ability واحدة عامة `['*']` وفق ADR-012، باعتبارها اعتماداً للتطبيق الأولي. لا تستخدم ability كإثبات عضوية منشأة أو دور تجاري أو إذن لفتح سجل أو تنفيذ عملية تجارية.

اختبار التكامل يثبت أن الرمز المخزن يحمل `['*']` وأن استجابة `/me` لا تعرض abilities أو مفاتيح عضوية أو هوية منشأة أو حالة عضوية. يبقى التفويض الفعلي مسؤولية Policies/Gates وعضوية المنشأة ونطاقها في مهام الأعمال اللاحقة.

## مواضع الاختبارات

- `app/Modules/Identity/Tests/Feature/LoginTest.php`  
  يختبر الدخول بالبريد والهاتف، الفشل العام، بقاء `last_login_at` عند الفشل، digest وبصمة الرمز والانتهاء، عدم تسريب النص الخام والسجلات، وتوضيح أن `['*']` لا يساوي تفويض عضوية منشأة.
- `app/Modules/Identity/Tests/Feature/IdentityAuthHttpTest.php`  
  يختبر مسار Login HTTP، المدخلات غير الصحيحة والحقول الإضافية، حدود المصدر والمعرف، واستجابة `429` و`Retry-After`.
- `app/Modules/Identity/Tests/Feature/MeTest.php`  
  يختبر غياب الرمز والرمز غير الصالح والمنتهي، وملكية حساب الرمز، وتجاهل `user_id`، وتعليق الحساب وإبطال PAT.
- `app/Modules/Identity/Presentation/Http/Resources/UserResource.php`  
  قائمة الحقول التي تسمح بمراجعة تسرب بيانات الاعتماد والسياق العام في `/me`.

## نتائج الاختبارات

شُغلت اختبارات التكامل الثلاثة مستمرة داخل حاوية التطبيق:

```text
docker compose exec -T app php artisan test app/Modules/Identity/Tests/Feature/LoginTest.php app/Modules/Identity/Tests/Feature/IdentityAuthHttpTest.php app/Modules/Identity/Tests/Feature/MeTest.php
```

النتيجة: **نجحت 25 اختباراً مع 168 assertion**.

اجتازت ملفات الاختبار المعززة فحص Laravel Pint. لم تُشغّل مجموعة الاختبارات الكاملة للمشروع ضمن هذه المهمة.

## مراجعة Unit وHTTP

- اختبارات Action تثبت قواعد المصادقة والأهلية وتحديث `last_login_at`.
- اختبارات HTTP تثبت عقد الطلب والمسار و`Retry-After` والفشل العام.
- اختبارات `/me` تثبت استخراج المستخدم من الرمز ومنع اختيار حساب آخر.
- لم تُنفذ تغييرات قاعدة بيانات أو Migration أو أعمدة أو علاقات جديدة.
- لم تُضف حزم أو نمط مستودع أو طبقة صلاحيات منشأة جديدة.

## English summary

Issue 7.8 strengthens the Phase 7 integration review instead of changing login behavior. The focused MySQL-backed suites cover email and Yemen-phone login, generic failures, successful-only `last_login_at` updates, Sanctum PAT digest/name/abilities/30-day expiry, secret-safe JSON and logs, `/me` token states and account ownership, source/identifier throttling, and suspension revocation. They also verify that wildcard PAT abilities are not exposed or used as organization membership authority. The three targeted suites passed: 25 tests and 168 assertions. Pint passed for the strengthened test files. No schema, migrations, dependencies, or organization authorization model were added.
