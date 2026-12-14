# ADR-013: عقد طلب الدخول في وحدة Identity

- **الحالة:** منفذ ضمن Issue 7.1 من المرحلة السابعة.
- **التاريخ:** 12 ديسمبر 2026.
- **المالك:** وحدة Identity.
- **النطاق:** توثيق عقد مدخلات HTTP لتسجيل الدخول ونقل بياناته إلى طبقة التطبيق. لا ينفذ التحقق من الحساب أو إصدار Sanctum PAT أو بقية تدفق تسجيل الدخول.
- **المراجع:** ADR-005 لعقد التحقق من مدخلات Identity، وADR-006 لنقل البيانات بين طبقات الوحدة، وADR-012 لسياسة معرف الدخول وSanctum Token.

## السياق والهدف

طلب تسجيل الدخول مدخل غير موثوق يعبر حد HTTP. يجب أن يحدد الطلب الحقول التي يقبلها صراحة، ويرفض القيم المشوهة والحقول الإضافية قبل وصول المدخلات إلى منطق التطبيق. ويجب ألا يسمح للعميل بتحديد هوية المستخدم الداخلية أو حالة الحساب أو بيانات اعتماد يملكها الخادم.

نفذت هذه المهمة عقد الطلب وDTO فقط، بما يتفق مع حدود وحدة Identity في بنية Laravel Modular Monolith. لا تضيف هذه المهمة مساراً إنتاجياً أو إجراء تسجيل دخول أو إصدار رمز.

## القرار وعقد المدخلات

1. يقبل الطلب الحقلين التاليين فقط:

   | الحقل | القاعدة | الغرض |
   | --- | --- | --- |
   | `identifier` | مطلوب، نص، بحد أقصى 512 حرفاً | قيمة البريد أو الهاتف التي ستعالجها طبقة التطبيق وفق سياسة ADR-012. |
   | `password` | مطلوب، نص، بحد أقصى 72 حرفاً | كلمة المرور التي ستستهلكها طبقة التطبيق عند تنفيذ تدفق الدخول. |

2. يستخدم `LoginRequest` علامة Laravel `FailOnUnknownFields` لرفض أي حقل غير معتمد، بدلاً من تجاهله. ويشمل ذلك حقولاً مثل `user_id` و`status` و`device_name`.
3. لا يقبل الطلب بيانات اعتماد أو حالة حساب يحددها الخادم. تبقى هوية المستخدم وحالة الحساب واسم Sanctum PAT وAbilities ومدة الرمز مسؤوليات الخادم في المهام التي تنفذ تدفق الدخول.
4. لا يفرض الطلب حداً أدنى جديداً لكلمة المرور ولا يتحقق من كون `identifier` بريداً أو هاتفاً بصيغة معينة. يمنع ذلك رفض بيانات اعتماد قديمة بسبب سياسة إنشاء كلمات مرور جديدة، ويبقي التطبيع والتحقق الدلالي لمعرف الدخول في مسؤولية `ContactNormalizer` عند تنفيذ منطق التطبيق وفق ADR-012.
5. يحتفظ `LoginUserData` بالقيمتين المقبولتين فقط ككائن `final readonly` في `Application/DTOs`. وبذلك لا تحتاج طبقة التطبيق إلى استلام كائن HTTP أو حقول إضافية منه.
6. على المستهلك المستقبلي إنشاء DTO من بيانات الطلب التي اجتازت التحقق فقط، لا من كامل جسم الطلب. بناء المستهلك خارج نطاق Issue 7.1.

## مواضع التنفيذ وسببها

- `app/Modules/Identity/Presentation/Http/Requests/LoginRequest.php`  
  يملك حدود HTTP والتحقق من شكل المدخلات. وجود القواعد هنا يمنع القيم غير المقبولة من الوصول إلى طبقة التطبيق، ويتبع نمط `RegisterRequest` الموجود. تتضمن تعليقات الشيفرة توضيحاً موجزاً بالعربية والإنجليزية.
- `app/Modules/Identity/Application/DTOs/LoginUserData.php`  
  يعرّف عقد نقل بيانات الدخول إلى طبقة التطبيق، مع أنواع صريحة وخصائص غير قابلة للتغيير. وضعه في `Application/DTOs` يفصل بيانات التطبيق عن Laravel FormRequest، ولا يضيف منطقاً للمصادقة.
- `app/Modules/Identity/Tests/Feature/LoginRequestTest.php`  
  يختبر عقد FormRequest عبر مسار مؤقت يعرّفه الاختبار نفسه. لا يضيف الاختبار مساراً إنتاجياً ولا يستدعي منطق الدخول أو قاعدة البيانات.

## التغطية الاختبارية

تغطي اختبارات القبول:

- قبول `identifier` نصي وكلمة مرور ضمن الحدين المقررين.
- رفض غياب الحقلين أو غياب أي منهما.
- رفض القيم غير النصية.
- رفض تجاوز حد طول المعرف أو كلمة المرور.
- رفض الحقول غير المعتمدة، بما فيها `user_id` و`status` و`device_name`.

التحقق من الحقول الإضافية والمدخلات الناقصة أو المشوهة يجري عند FormRequest، قبل أي تنفيذ لمنطق تسجيل الدخول. استجابة الرفض في الاختبار هي استجابة Laravel المعتادة للتحقق الفاشل (`422`).

## نتائج التحقق

شُغّل الاختبار المحدد داخل حاوية التطبيق:

```text
docker compose exec -T app php artisan test app/Modules/Identity/Tests/Feature/LoginRequestTest.php
```

النتيجة: **نجحت 5 اختبارات مع 25 assertion**.

وفُحص تنسيق الملفات الثلاثة باستخدام Laravel Pint؛ اجتازت الملفات فحص `pint --test` بعد تطبيق التنسيق الذي طلبه Pint. لم تُشغّل مجموعة الاختبارات الكاملة ضمن هذه المهمة.

## ما لم يتغير

- لم تُعدّل Schema أو أسماء الجداول أو العلاقات أو ملفات Migration.
- لم تُضف حزمة أو إعداداً جديداً.
- لم يُضف Controller أو مسار API إنتاجي، ولم ينفذ التحقق من كلمة المرور أو حالة الحساب أو إنشاء Sanctum PAT.
- لا تقبل واجهة الطلب `device_name` أو معرفاً داخلياً؛ تفاصيل إصدار الرمز تبقى خاضعة لـ ADR-012 ومهام تدفق الدخول اللاحقة.

## English summary

Issue 7.1 implements the Identity login input contract only. `LoginRequest` accepts a required string `identifier` (maximum 512 characters) and a required string `password` (maximum 72 characters), and rejects unknown fields through Laravel's `FailOnUnknownFields` attribute. It does not accept server-owned identity or account-state values, and it does not add a password minimum or duplicate contact normalization rules. `LoginUserData` is a final readonly application DTO containing only the two validated inputs. A feature test exercises the request through a test-only route without invoking login logic or adding a production endpoint. The targeted Docker test passed: 5 tests and 25 assertions; Pint formatting checks passed for all three implementation/test files. No schema, migrations, dependencies, production routes, or token issuance behavior changed.
