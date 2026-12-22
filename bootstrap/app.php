<?php

use App\Http\Middleware\ConfineAdminToPanel;
use App\Http\Middleware\SetLocale;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Tin cậy reverse proxy của Vercel để nhận diện đúng HTTPS (tránh lỗi CSRF 419 và Mixed Content)
        $middleware->trustProxies(at: '*');

        // Apply the visitor's chosen language on every web request (Livewire updates included)
        $middleware->web(append: [
            SetLocale::class,
            ConfineAdminToPanel::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
