<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Identity configures trusted proxy addresses after Laravel has loaded deployment configuration.
        // تضبط Identity عناوين الوكلاء الموثوقين بعد تحميل Laravel لإعدادات النشر.
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
