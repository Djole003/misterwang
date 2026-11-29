<?php

use App\Http\Middleware\CheckOpeningHours;
use App\Http\Middleware\CheckRestaurantOpen;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\RoleMiddleware;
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
            // postojeći role middleware
            'role' => RoleMiddleware::class,

            // ✅ RESTORAN OPEN MIDDLEWARE (OVO JE FALILO)
            'restaurant.open' => CheckRestaurantOpen::class,
        ]);

        // Baner o radnom vremenu ($openingMessage) na svim web stranicama.
        // Ranije je bio registrovan samo u app/Http/Kernel.php, koji Laravel 12 ne učitava.
        $middleware->web(append: [
            CheckOpeningHours::class,
            // Deaktiviran korisnik se odjavljuje i ako je već prijavljen
            EnsureUserIsActive::class,
        ]);

    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })
    ->create();
