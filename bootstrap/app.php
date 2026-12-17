<?php

use App\Http\Middleware\AuthenticateApiToken;
use App\Http\Middleware\EnforceSingleSession;
use App\Http\Middleware\HandleRedirects;
use App\Support\AlertHooks;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

require __DIR__.'/refresh-after-update.php';

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(prepend: [
            HandleRedirects::class,
        ]);
        $middleware->web(append: [
            EnforceSingleSession::class,
        ]);
        $middleware->validateCsrfTokens(except: [
            'payments/*/notify',
            'email-preferences', // protected by its signature; mail apps post to it without a session
            'logout', // signing out must always work, even from a page that was open all night
            'admin/logout',
        ]);
        $middleware->alias([
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
            'api.token' => AuthenticateApiToken::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->report(fn (Throwable $e) => AlertHooks::error($e));

        // A form sent from a page whose session ended: back to the form with what was typed, never "Page expired"
        $exceptions->render(function (HttpExceptionInterface $e, Request $request) {
            if ($e->getStatusCode() !== 419 || $request->expectsJson() || $request->hasHeader('X-Livewire')) {
                return null;
            }

            return redirect()->back(fallback: url($request->is('admin*') ? 'admin' : '/'))
                ->withInput(Arr::except((array) $request->input(), ['_token', 'password', 'password_confirmation', 'current_password']))
                ->with('warning', 'This page was open for a long time, so we refreshed it for your safety. Please submit it once more.');
        });
    })->create();
