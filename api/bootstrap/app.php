<?php

use App\Desk\OutOfTurn;
use App\Http\Middleware\CountQueries;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->api(prepend: [CountQueries::class]);
        // There is no login page here to send anybody to.
        $middleware->redirectGuestsTo(fn () => null);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(fn () => true);
        $exceptions->dontReport(OutOfTurn::class);
        $exceptions->render(fn (OutOfTurn $e) => response()->json(['message' => $e->getMessage()], 409));
    })->create();
