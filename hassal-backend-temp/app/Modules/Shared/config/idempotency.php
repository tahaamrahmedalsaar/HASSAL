<?php

return [
    // Use an independent secret so password-bearing request fingerprints are not vulnerable to offline guessing.
    // نستخدم سراً مستقلاً لحماية بصمات الطلبات التي تتضمن كلمة مرور من التخمين دون اتصال.
    'hash_key' => env('IDEMPOTENCY_HASH_KEY'),
    // Keep records long enough to cover delayed mobile retries on unstable connections.
    // نحتفظ بالسجلات مدة تكفي لإعادة محاولات تطبيق الهاتف المتأخرة عند ضعف الاتصال.
    'retention_hours' => (int) env('IDEMPOTENCY_RETENTION_HOURS', 24),
];
