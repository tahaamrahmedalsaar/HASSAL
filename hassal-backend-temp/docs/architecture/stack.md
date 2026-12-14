# HASSAL Backend Stack

## الإصدارات التي تحققت داخل Docker

| المكوّن | النسخة / الحالة |
|---|---|
| Laravel Framework | 13.46.0 |
| PHP CLI | 8.4.28 |
| MySQL | 8.4.13 |
| Storage engine | InnoDB |
| Collation الحالية | `utf8mb4_unicode_ci` |
| Laravel Sanctum | 4.5.0 |
| PHPUnit | 12.x من Composer lock |

الخدمات في `compose.yaml`: `app`, `mysql`, `nginx`. يعمل التطبيق على PHP-FPM داخل `app`، وتتصل به قاعدة MySQL عبر خدمة `mysql` ضمن شبكة Compose.

## English summary

The stack was inspected from the running Docker services on 2026-12-08. All project PHP and Artisan commands run inside the `app` service. MySQL uses InnoDB and the current database collation is `utf8mb4_unicode_ci`.

## ملاحظة تغيير الاعتمادات

أضاف أمر Laravel الرسمي `install:api` حزمة Sanctum، وأعاد حل Composer تبعياتها؛ لذلك ارتفع Laravel من 13.45.0 إلى 13.46.0 وتحدثت تبعيات متوافقة أخرى ضمن `composer.lock`. يلزم مراجعة هذا التحديث ضمن تغييرات المشروع قبل دمجها.
