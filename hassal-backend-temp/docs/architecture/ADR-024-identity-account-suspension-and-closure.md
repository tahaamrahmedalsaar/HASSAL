# ADR-024: توحيد التعليق والإغلاق وإبطال رموز الحساب

- **الحالة:** منفذ ضمن Issue 8.3 من المرحلة الثامنة.
- **التاريخ:** 13 ديسمبر 2026.
- **المالك:** وحدة Identity.
- **النطاق:** خدمة Application موحدة لتطبيق حالات الحساب الإدارية `SUSPENDED` و`CLOSED` وإبطال PAT للحساب في معاملة واحدة.
- **المراجع:** ADR-001 لآلية Sanctum، ADR-012 لحالات الحساب وعدم صدور رموز للحسابات غير المؤهلة، ADR-023 لإبطال جميع PAT لحساب واحد.

## القرار والسلوك

1. تنفذ `SuspendOrCloseAccount` كـ Application Action موحد للحالتين الإداريتين المتبقيتين.
2. يقبل الإجراء `UserStatus::Suspended` أو `UserStatus::Closed` فقط. يرفض `ACTIVE` و`PENDING_VERIFICATION` برفع `InvalidArgumentException` ولا يغيّر الحساب.
3. ينفذ الإجراء داخل معاملة قاعدة البيانات: يقفل مستخدم الهدف صفياً، يحدّث `users.status` إلى الحالة الإدارية، ويستدعي `RevokeUserTokens`.
4. يكتمل الإجراء أو يتراجع بأكمله عند فشل تحديث الحالة أو إبطال الرموز. لا توجد حالة حساب محدثة مع بقاء PAT نشطة.
5. لا يضيف الإجراء مساراً عاماً ولا يفترض صلاحية مشغّل أو منصة؛ التفويض الإداري وصلاحيات المنشآت ونطاق العملية يقررها تنفيذ لاحق من وحدة صلاحيات معتمدة.
6. يظل middleware `EnsureIdentityAccountEligible` حاجزاً ثانياً عند الوصول إلى `/me` للحساب الذي أصبح موقوفاً أو مغلقاً أو غير متحقق بعد الإصدار.

## مواضع التنفيذ

- `app/Modules/Identity/Application/Actions/SuspendOrCloseAccount.php`  
  ينفذ انتقال الحالة الإدارية والإبطال الذري داخل معاملة واحدة، ويمنع الحالات غير النهائية.
- `app/Modules/Identity/Application/Actions/RevokeUserTokens.php`  
  ينفذ الإبطال الفعلي لجميع PAT للحساب المستهدف.
- `app/Modules/Identity/Presentation/Http/Middleware/EnsureIdentityAccountEligible.php`  
  يحمي المسارات المحمية ويمنع متابعة PAT لحساب فقد أهليته.
- `app/Modules/Identity/Tests/Feature/LogoutTest.php`  
  يثبت تعليق وإغلاق الحساب وإبطال رموزه وعدم تأثير حساب آخر، ويرفض الحالات غير المسموحة.

## الاختبارات والنتائج

شُغل الاختبار المستهدف:

```text
docker compose exec -T app php artisan test app/Modules/Identity/Tests/Feature/LogoutTest.php
```

النتيجة: **6 اختبارات و33 assertion ناجحة**.

تثبت الاختبارات أن `SUSPENDED` و`CLOSED` يحدثان الحالة ويُبطلان رموز الحساب المستهدف، وأن رمز حساب آخر يبقى صالحاً، وأن `ACTIVE` أو `PENDING_VERIFICATION` لا يقبلهما الإجراء الإداري.

شُغلت Suite المشروع الكاملة بعد التنفيذ:

- **90 اختباراً ناجحاً**
- **434 assertion ناجحة**
- **2 حالات غير مكتملة**: Password lifecycle وProfile في مراحل لاحقة
- **0 إخفاقات**

اجتازت الملفات المعدلة فحص Laravel Pint وفحص PHP syntax.

## أثر قاعدة البيانات وحدود النطاق

- لا جدول أو عمود أو Migration أو علاقة جديدة.
- يستخدم الإجراء أعمدة `users.status` وجدول `personal_access_tokens` الموجودين.
- لا يحدد مسار HTTP إدارياً ولا يضيف تشفير صلاحيات أو Membership.
- لا يمس الإجراء Password lifecycle أو Logout من جهاز واحد أو الإبطال الشامل من خلال endpoints غير منفذة؛ هذه وظائف يمكنها استدعاء الإجراء أو RevokeUserTokens لاحقاً حسب السياسة المعتمدة.

## English summary

Issue 8.3 provides a unified administrative Application action for setting an Identity account to `SUSPENDED` or `CLOSED` and revoking all of its Sanctum PATs atomically. It rejects `ACTIVE` and `PENDING_VERIFICATION`, locks the target account, updates status, revokes PAT records, and rolls back both changes together on failure. No public administrative route or organization authorization system was added. Tests passed 6 tests and 33 assertions, and the full Docker suite passed 90 tests and 434 assertions, with two password/profile placeholders incomplete and zero failures. No schema or dependency changes were made.
