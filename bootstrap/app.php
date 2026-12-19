<?php

use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        //
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (Throwable $e, Request $request) {
            if (! $request->is('api/*') && ! $request->expectsJson()) {
                return null;
            }

            return match (true) {
                $e instanceof ValidationException => api_response($e->getMessage(), $e->errors(), 422),
                $e instanceof AuthenticationException => api_response('Unauthenticated.', status: 401),
                $e->getPrevious() instanceof ModelNotFoundException => api_response('Resource not found.', status: 404),
                $e instanceof HttpExceptionInterface => api_response(
                    $e->getMessage() ?: 'Request failed.',
                    status: $e->getStatusCode(),
                ),
                default => config('app.debug') ? null : api_response('Server error.', status: 500),
            };
        });
    })->create();
