<?php

if (! function_exists('array_last')) {
    function array_last(array $array, $default = null)
    {
        return empty($array) ? $default : end($array);
    }
}

if (! function_exists('array_first')) {
    function array_first(array $array, $default = null)
    {
        return empty($array) ? $default : reset($array);
    }
}

use App\Http\Middleware\EnsureRole;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'role' => EnsureRole::class,
        ]);

        $middleware->redirectGuestsTo('/login');
        $middleware->redirectUsersTo('/dashboard');

        // GERBANG MASUK: seluruh halaman web wajib login.
        // Pengecualian ditandai dengan ->withoutMiddleware('auth') di file routes.
        $middleware->appendToGroup('web', 'auth');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
