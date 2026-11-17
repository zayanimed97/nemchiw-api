<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Modules\Shared\Errors\ApiExceptionRenderer;
use Modules\Shared\Http\ForceJson;
use Modules\Shared\Http\LimitBodySize;
use Modules\Shared\Http\SecurityHeaders;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->api(
            prepend: [ForceJson::class, SecurityHeaders::class],
            append: [LimitBodySize::class],
        );
        $middleware->throttleApi();
        // A tunnel on this machine (cloudflared) forwards https over plain http: trust its
        // X-Forwarded-Proto, only from loopback, so url() builds https links. The client IP
        // is never taken from a header (rate limits stay on the connection's address).
        $middleware->trustProxies(at: ['127.0.0.1', '::1'], headers: \Illuminate\Http\Request::HEADER_X_FORWARDED_PROTO);
        // No route is named `login`: guests on admin web routes go to the Filament login.
        $middleware->redirectGuestsTo(fn () => route('filament.admin.auth.login'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        ApiExceptionRenderer::register($exceptions);
    })->create();
