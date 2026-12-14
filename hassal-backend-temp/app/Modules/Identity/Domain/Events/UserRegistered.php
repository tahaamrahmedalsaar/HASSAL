<?php

namespace App\Modules\Identity\Domain\Events;

/**
 * Signals that a new Identity account and its primary contact were committed.
 * يشير إلى اعتماد إنشاء حساب Identity جديد وقناته الأساسية في قاعدة البيانات.
 */
final readonly class UserRegistered
{
    public function __construct(
        public string $publicId,
    ) {}
}
