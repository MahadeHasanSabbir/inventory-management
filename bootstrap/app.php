<?php

use App\Actions\Sales\IdempotencyConflict;
use App\Http\Api\ApiErrors;
use App\Http\Middleware\Api\LimitFailedApiTokens;
use App\Http\Middleware\Api\SetApiCompany;
use App\Http\Middleware\RefuseBlockedGuests;
use App\Http\Middleware\RefuseBlockedIps;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use App\Support\Errors\UserFacingException;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Laravel\Sanctum\Http\Middleware\CheckAbilities;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append([SecurityHeaders::class, RefuseBlockedIps::class]);

        $middleware->web(append: [
            RefuseBlockedGuests::class,
            SetLocale::class,
        ]);

        $middleware->alias([
            'abilities' => CheckAbilities::class,
        ]);

        // The API's company must be set right after authentication: route model
        // binding queries tenant models, which refuse to run without a company.
        $middleware->appendToPriorityList(AuthenticatesRequests::class, SetApiCompany::class);

        // Around authentication, to see the tokens it refuses.
        $middleware->prependToPriorityList(AuthenticatesRequests::class, LimitFailedApiTokens::class);

        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('api/*') ? null : route('filament.app.auth.login'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Business-rule refusals are answers (422/409), not faults: don't log them as errors.
        $exceptions->dontReport([UserFacingException::class, IdempotencyConflict::class]);

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(fn (Throwable $e, Request $request) => ApiErrors::render($e, $request));
    })->create();
