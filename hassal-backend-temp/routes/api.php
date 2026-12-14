<?php

// Delegate route ownership to the Identity module while keeping Laravel's API middleware group.
// نفوض ملكية المسارات لوحدة Identity مع الإبقاء على مجموعة Middleware الخاصة بـ API في Laravel.
require base_path('app/Modules/Identity/Presentation/Http/routes.php');
