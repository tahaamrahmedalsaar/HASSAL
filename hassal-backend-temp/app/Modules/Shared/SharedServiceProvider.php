<?php

namespace App\Modules\Shared;

use Illuminate\Support\ServiceProvider;

/** Registers persistence resources owned by cross-module Shared infrastructure.
 * يسجل موارد التخزين التابعة للبنية المشتركة بين الوحدات.
 */
final class SharedServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/config/idempotency.php', 'idempotency');
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Infrastructure/Persistence');
    }
}
