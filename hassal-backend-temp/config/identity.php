<?php

return [
    // Trust only deployment-configured reverse proxies when resolving source IP addresses.
    // لا نثق إلا بالوكلاء العكسيين المحددين بإعدادات النشر عند تحديد عنوان المصدر.
    'trusted_proxies' => array_values(array_filter(array_map('trim', explode(',', (string) env('TRUSTED_PROXIES', ''))))),
    // Authentication challenges expire quickly and accept only a small number of attempts.
    // تنتهي تحديات المصادقة سريعًا وتسمح بعدد محدود من المحاولات.
    'challenge' => [
        'expires_in_minutes' => 10,
        'max_attempts' => 5,
        // A dedicated secret isolates challenge verification from application encryption keys.
        // يعزل المفتاح المخصص للتحقق من التحديات عن مفاتيح تشفير التطبيق العامة.
        'hash_key' => env('IDENTITY_CHALLENGE_HASH_KEY'),
    ],
    'resend' => [
        // Contact and source limits control SMS cost and automated abuse in the Yemen launch market.
        // تحد حدود الاتصال والمصدر تكلفة الرسائل والإساءة الآلية في سوق الإطلاق اليمني.
        'contact_attempts' => 3,
        'source_attempts' => 10,
        'decay_seconds' => 900,
    ],
];
