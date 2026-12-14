# ADR-025: مراجعة تكامل المرحلة الثامنة لـ Logout وإبطال الرموز

- **الحالة:** منفذ ضمن Issue 8.4 من المرحلة الثامنة.
- **التاريخ:** 13 ديسمبر 2026.
- **المالك:** وحدة Identity.
- **النطاق:** مراجعة التكامل النهائية لفرض إبطال PAT عند Logout والإبـطال الشامل وتعليق/إغلاق الحساب ومنع إعادة استخدام الرموز الملغاة.
- **المراجع:** ADR-001 وADR-012 وADR-019 وADR-022 وADR-023 وADR-024.

## نطاق المراجعة

تتحقق المراجعة من السلسلة الآمنة التالية:

1. تسجيل الدخول الناجح يصدر PAT للحساب النشط والمتحقق.
2. Logout يحذف PAT المستخدم في الطلب فقط.
3. إعادة استخدام PAT الملغى على `GET /api/v1/me` يعيد `401`.
4. PAT آخر لنفس الحساب الذي لم يُلغَ يظل صالحاً بعد Logout.
5. إبطال جميع PAT لحساب مستهدف يمنع استخدام كل رموزه ولا يؤثر في حساب آخر.
6. تعيين الحساب إلى `SUSPENDED` أو `CLOSED` يبطل رموزه ويمنع الدخول والحصول على `/me`.
7. لا يظهر الرمز الخام أو بصمته في JSON أو السجلات أثناء سيناريوهات الإبطال.

## الاختبارات المضافة

- `app/Modules/Identity/Tests/Feature/LogoutTest.php`

أضيف اختبار سلسلة متكامل يغطي:

- تسجيل دخول حساب نشط.
- إصدار PAT إضافي لنفس الحساب.
- Logout للرمز الأول.
- رفض رمز Logout القديم عند `/me`.
- بقاء الرمز المتبقي في حالته الصالحة قبل الإغلاق.
- تطبيق `CLOSED` بالحالة والإبطال الذري.
- رفض رمز Logout السابق والرمز المتبقي بعد الإغلاق.
- رفض دخول الحساب المغلق برسالة المصادقة العامة.
- بقاء حساب مختلف ورمز PAT الخاص به صالحين.

يستخدم الاختبار عزل مفاتيح Cache الخاصة بالمصدر والمعرّف حتى لا تصبح حدود Login سبباً عشوائياً في النتيجة.

## نتائج الاختبارات

شُغل اختبار Logout المستهدف بعد إضافة المراجعة:

```text
docker compose exec -T app php artisan test app/Modules/Identity/Tests/Feature/LogoutTest.php
```

النتيجة: **7 اختبارات و42 assertion ناجحة**.

شُغلت اختبارات التكامل الثلاثة:

```text
docker compose exec -T app php artisan test app/Modules/Identity/Tests/Feature/LogoutTest.php app/Modules/Identity/Tests/Feature/MeTest.php app/Modules/Identity/Tests/Feature/LoginTest.php
```

النتيجة: **23 اختباراً و143 assertion ناجحة**.

شُغلت Suite المشروع الكاملة:

- **91 اختباراً ناجحاً**
- **443 assertion ناجحة**
- **2 حالات غير مكتملة**: Password lifecycle وProfile في مراحل لاحقة
- **0 إخفاقات**

اجتاز الاختبار المضاف فحص Laravel Pint وفحص PHP syntax.

## أثر قاعدة البيانات وحدود النطاق

- لا Migration أو جدول أو عمود أو علاقة جديدة.
- تستخدم المراجعة جدول `personal_access_tokens` والأعمدة والحالة الموجودة.
- لا تنفذ Issue 8.4 مسار Logout-all أو Password lifecycle أو تغيير كلمة المرور.
- لا تختبر المراجعة مزوداً أو إرسالاً خارجياً ولا تبرر جاهزية الإنتاج.

## English summary

Issue 8.4 adds a final Phase 8 integration test. It verifies login, current-PAT logout, replay rejection for the revoked PAT, preservation of another PAT when only the current token is revoked, all-PAT revocation on closure, rejection of remaining target tokens, generic rejection of a closed account login, and isolation from another account. The focused Logout suite passed 7 tests and 42 assertions; the login/me/logout integration passed 23 tests and 143 assertions; and the full Docker suite passed 91 tests and 443 assertions, with only password and profile placeholders incomplete and zero failures. No production behavior or schema changed beyond strengthening the test suite.
