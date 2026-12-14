# ADR-014: تطبيع معرف الدخول في وحدة Identity

- **الحالة:** منفذ ضمن Issue 7.2 من المرحلة السابعة.
- **التاريخ:** 12 ديسمبر 2026.
- **المالك:** وحدة Identity.
- **النطاق:** إعادة استخدام سياسة `ContactNormalizer` لتوحيد البريد والهاتف اليمني عند معالجة معرف الدخول. لا ينفذ هذا القرار البحث عن الحساب أو المصادقة أو إصدار Sanctum PAT.
- **المراجع:** ADR-004 لسياسة تطبيع قنوات الاتصال، ADR-012 لمصدر معرف الدخول، وADR-013 لعقد طلب الدخول.

## السياق والهدف

يجب أن يعثر تسجيل الدخول على جهة الاتصال نفسها التي حفظها التسجيل، حتى لو اختلفت حالة أحرف البريد أو أضيفت مسافات خارجية، أو اختلف التنسيق الشكلي لرقم الجوال اليمني. إنشاء قواعد منفصلة للدخول قد يجعل قيمة صحيحة عند التسجيل غير قابلة للمطابقة عند الدخول.

يحدد ADR-012 حقلي `users.email` و`users.phone_e164` كمصدري معرف الدخول الأساسيين. وتحدد ADR-004 سياسة التطبيع المعتمدة بالفعل في Identity. لذلك لا ينشئ Issue 7.2 مطبعاً جديداً ولا يكرر قواعد البريد أو أرقام اليمن.

## القرار والسلوك المعتمد

1. تستخدم عملية الدخول `ContactNormalizer::normalize()` نفسها المستخدمة في عمليات Identity الأخرى، ثم تعتمد على `NormalizedContact` لإعطاء نوع القناة والقيمة المعيارية التي ستستخدم في البحث.
2. يزيل المطبع المسافات الطرفية ويحوّل البريد إلى أحرف صغيرة بعد التحقق من صيغته. وبذلك تنتج القيم مثل `Taha.User@Example.Test` و`  taha.user@example.test  ` المعرف المعياري نفسه.
3. توحّد أرقام الجوال اليمنية المدعومة إلى صيغة `+967` واحدة. تشمل الصيغ المقبولة الرقم المحلي مع أو دون بادئة `0`، والصيغتين الدوليتين `+967` و`00967`، كما تزال الفواصل الشكلية المسموحة وتحوّل الأرقام العربية والفارسية إلى ASCII.
4. يستمر تطبيق قيود ADR-004 على الهواتف: تسع خانات وطنية، وبادئة مدعومة `70` أو `71` أو `72` أو `73` أو `77`. ترفض مفاتيح الدول الأجنبية، والخطوط الثابتة، والأطوال أو البادئات غير المدعومة، والامتدادات والحروف.
5. المدخل الفارغ أو المشوه أو غير المدعوم يسبب `InvalidArgumentException` برسالة ثابتة عامة لا تحتوي على قيمة البريد أو الهاتف. على طبقة HTTP المستقبلية تحويل هذا الفشل إلى استجابة دخول عامة، وألا تكشف للمستخدم ما إذا كان المعرف صحيح الصيغة أو مرتبطاً بحساب.
6. لا تطبع الخدمة كلمة المرور؛ مسؤوليتها محصورة في معرف الاتصال الذي سيستخدمه المستهلك قبل البحث. يبقى التحقق من كلمة المرور وحالة الحساب وإصدار الرمز خارج هذه المهمة.

## مواضع التنفيذ

- `app/Modules/Identity/Application/Services/ContactNormalizer.php`  
  هو المالك الوحيد لتحديد قناة الاتصال والتحقق الدلالي والتطبيع. عُدّل وصف `normalize()` ثنائي اللغة ليصرّح بأن الناتج المعياري مخصص للمطابقة والبحث والتخزين. لم تتغير قواعد التطبيع نفسها لأنها كانت مطبقة مسبقاً وفق ADR-004.
- `app/Modules/Identity/Tests/Unit/ContactNormalizerTest.php`  
  اختبارات الوحدة الموجودة تثبت أن البريد ذي اختلاف حالة الأحرف والمسافات ينتج القيمة المعيارية المتوقعة، وأن صيغ الهاتف اليمني المدعومة تنتج قيمة E.164 واحدة، وأن الأرقام المختلفة لا تندمج. عُزز اختبار القيم المرفوضة للتحقق أيضاً من ثبات رسالة الخطأ العامة لجميع حالات الرفض.

## حدود التحقق

تثبت اختبارات `ContactNormalizer` أن المدخلات المتكافئة تنتج قيمة معيارية واحدة مطابقة للصيغة التي يحفظها التسجيل، وأن القيم الأجنبية أو غير الصالحة ترفض برسالة عامة. لكنها لا تثبت تنفيذ استعلام قاعدة بيانات أو العثور على حساب فعلي؛ لا توجد عملية `LoginUser` منفذة بعد، واختبار تسجيل الدخول الحالي placeholder. يجب على تنفيذ تسجيل الدخول اللاحق استخدام `NormalizedContact::type` و`NormalizedContact::value` للبحث في الحقل الأساسي الموافق وفق ADR-012، دون تطبيع موازٍ أو البحث في مصدر اتصال بديل.

## نتائج التحقق

شُغّل اختبار الوحدة المحدد داخل حاوية التطبيق:

```text
docker compose exec -T app php artisan test app/Modules/Identity/Tests/Unit/ContactNormalizerTest.php
```

النتيجة: **نجحت 18 اختباراً مع 40 assertion**، بما في ذلك تحقق رسالة الرفض العامة لكل قيمة من مجموعة المدخلات غير الصالحة.

كما اجتاز الملفان فحص Laravel Pint باستخدام `pint --test`. لم تُشغّل مجموعة الاختبارات الكاملة ضمن هذه المهمة.

## ما لم يتغير

- لم تتغير خوارزمية أو حدود التطبيع القائمة في ADR-004، ولم تضاف قاعدة منفصلة لتسجيل الدخول.
- لم يُعدّل مخطط قاعدة البيانات أو أسماء الجداول أو العلاقات أو ملفات Migration.
- لم تُضف حزمة أو نمط معماري جديد.
- لم يُنفذ البحث عن المستخدم أو التحقق من كلمة المرور أو فحص حالة الحساب أو إصدار Sanctum PAT؛ هذه مسؤوليات تدفق الدخول اللاحق.

## English summary

Issue 7.2 reuses Identity's existing `ContactNormalizer` policy rather than introducing a login-specific canonicalization rule. Email input is trimmed and case-folded; supported Yemeni mobile forms normalize to the same `+967` value, while foreign, malformed, or unsupported values are rejected with a fixed generic exception message that contains no contact data. The existing unit tests already verify canonical email and phone values; the invalid-input test was strengthened to assert the generic message for every rejected case. The targeted Docker test passed: 18 tests and 40 assertions, and Pint checks passed for both changed PHP files. No schema, dependencies, login action, account lookup, or token issuance behavior was added. Actual database account matching remains to be verified when the later `LoginUser` action is implemented.
