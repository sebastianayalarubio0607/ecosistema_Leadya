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
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->alias([
            'app.access' => \App\Http\Middleware\EnsureUserCanUseApplication::class,
            'permission' => \App\Http\Middleware\AuthorizeWebPermission::class,
        ]);
        // Recheck subscription and page permission on every request, including Livewire updates.
        $middleware->appendToGroup('web', [
            \App\Http\Middleware\EnsureUserCanUseApplication::class,
            \App\Http\Middleware\AuthorizeWebPermission::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
