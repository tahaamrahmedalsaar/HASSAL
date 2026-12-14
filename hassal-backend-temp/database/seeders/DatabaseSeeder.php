<?php

namespace Database\Seeders;

use App\Modules\Identity\Database\Seeders\IdentityDemoSeeder;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Delegate seed execution to the modules that own the seeded data.
     * يفوض تشغيل البذور إلى الوحدات المالكة للبيانات التي ستتم إضافتها.
     */
    public function run(): void
    {
        // Keep this Laravel entry point as an orchestrator; module-specific seed data stays inside its module.
        // نبقي نقطة Laravel هذه منسقاً للتشغيل، وتظل بيانات كل نظام داخل وحدته الخاصة.
        $this->call(IdentityDemoSeeder::class);
    }
}
