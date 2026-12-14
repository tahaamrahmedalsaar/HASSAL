# HASSAL Backend Module Ownership

## Modular monolith boundaries

- Keep every system-specific artifact inside its owning module under `app/Modules/<ModuleName>/`. This includes domain and application code, infrastructure, presentation, migrations, seeders, factories, and tests.
- Store Identity migrations, seeders, factories, and tests in `app/Modules/Identity/Database/` and `app/Modules/Identity/Tests/` respectively.
- Do not place module-specific implementation or data definitions in Laravel's global `database/migrations`, `database/seeders`, `database/factories`, or top-level `tests` directories.
- Keep Laravel's global `DatabaseSeeder` as an orchestration entry point only. It may invoke module-owned seeders, but must not contain system-specific data or persistence logic.
- Put genuinely cross-module capabilities in the Shared module. Do not move module-owned code to Shared merely to make it globally accessible.
- When introducing module-owned code, update its module provider or the smallest appropriate framework registration point so it is discoverable without moving ownership out of the module.

## التعريب والتعليقات

- ضع كل ملف أو منطق خاص بنظام داخل الوحدة المالكة له تحت `app/Modules/<ModuleName>/`، ويشمل ذلك طبقات النظام والترحيلات والبذور والمصانع والاختبارات.
- احفظ ترحيلات وبذور ومصانع واختبارات Identity في `app/Modules/Identity/Database/` و`app/Modules/Identity/Tests/` بحسب نوعها.
- لا تضع تعريفات أو منطقاً خاصاً بوحدة في مجلدات Laravel العامة `database/migrations` أو `database/seeders` أو `database/factories` أو `tests`.
- أبقِ `DatabaseSeeder` العام منسقاً لاستدعاء بذور الوحدات فقط؛ لا تضع فيه بيانات أو منطق تخزين خاصاً بنظام.
- ضع القدرات المشتركة فعلياً بين الأنظمة في وحدة Shared، ولا تنقل إليها كوداً تملكه وحدة محددة لمجرد تسهيل الوصول إليه.
- عند إضافة كود مملوك لوحدة، حدّث مزود الوحدة أو أضيق نقطة تسجيل مناسبة كي يكتشفه الإطار دون نقل ملكيته خارج الوحدة.
- اكتب التعليقات التفسيرية المهمة بالعربية والإنجليزية بصياغة احترافية، واشرح الغرض والقرارات المنطقية دون إضافة تعليقات شكلية لكل سطر نحوي.
