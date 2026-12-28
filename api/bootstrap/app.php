<?php

use App\Support\Auth\RequirePermission;
use App\Support\Http\RequestContext;
use App\Support\Tenancy\TenantViolation;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        apiPrefix: 'api/v1',
        health: '/up',
    )
    ->withCommands([
        __DIR__.'/../app/Modules/Crm/Console',
        __DIR__.'/../app/Modules/Daycare/Console',
        __DIR__.'/../app/Modules/Finance/Console',
        __DIR__.'/../app/Modules/Communication/Console',
        __DIR__.'/../app/Modules/Platform/Console',
        __DIR__.'/../app/Modules/Reports/Console',
    ])
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prependToGroup('api', RequestContext::class);
        $middleware->throttleApi();
        $middleware->alias(['permission' => RequirePermission::class]);
        // There is no web sign-in route: a guest gets a JSON 401, never a redirect to one.
        $middleware->redirectGuestsTo(fn () => null);
        $middleware->encryptCookies(except: ['refresh_token']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (TenantViolation $e, Request $request) {
            return response()->json(['message' => __('messages.forbidden')], 403);
        });
    })->create();
