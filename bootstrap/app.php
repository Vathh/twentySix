<?php

use App\Support\Http\DomainExceptionHttp;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Session\TokenMismatchException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        // Nie podawaj `channels` tutaj: wtedy framework woła Broadcast::routes(null) z samym `web`
        // (bez auth) i /broadcasting/auth zwraca 403 dla kanałów prywatnych z Bearerem z aplikacji.
        // Trasy + kanały rejestrujemy w AppServiceProvider.
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'platform.admin' => \App\Http\Middleware\EnsurePlatformAdmin::class,
            'not.banned' => \App\Http\Middleware\EnsureUserNotBanned::class,
        ]);

        $middleware->appendToGroup('web', [
            \App\Http\Middleware\EnsureUserNotBanned::class,
        ]);
    })
    ->withSchedule(function (\Illuminate\Console\Scheduling\Schedule $schedule): void {
        $schedule->command('quick-game:prune-lobbies')->hourly();
        $schedule->command('quick-game:reconcile-ffa-presence')->everyFiveMinutes();
        $schedule->command('application-entities:purge-deleted')->daily();
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontReport(\DomainException::class);

        $exceptions->render(function (\DomainException $e, $request) {
            return DomainExceptionHttp::render($e, $request);
        });

        $exceptions->render(function (TokenMismatchException $e, $request) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Sesja wygasła. Odśwież stronę i spróbuj ponownie.'], 419);
            }

            return redirect()
                ->route('pages.loginPanel')
                ->with('error', 'Sesja wygasła. Zaloguj się ponownie.');
        });
    })->create();
