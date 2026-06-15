<?php

use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {

    })
    ->withExceptions(function (Exceptions $exceptions) {

        $exceptions->shouldRenderJsonWhen(
            fn ($request, Throwable $e) => $request->is('api/*') || $request->expectsJson()
        );

        $wantsJson = fn ($request) => $request->is('api/*') || $request->expectsJson();

        $exceptions->render(function (AuthenticationException $e, $request) use ($wantsJson) {
            if ($wantsJson($request)) {
                return response()->json(
                    ['message' => $e->getMessage() ?: 'Unauthenticated.'],
                    401
                );
            }
        });

        $exceptions->render(function (NotFoundHttpException $e, $request) use ($wantsJson) {
            if ($wantsJson($request)) {
                $message = $e->getPrevious() instanceof ModelNotFoundException
                    ? 'Product not found.'
                    : 'Resource not found.';

                return response()->json(['message' => $message], 404);
            }
        });

        $exceptions->render(function (ThrottleRequestsException $e, $request) use ($wantsJson) {
            if ($wantsJson($request)) {
                return response()->json(
                    ['message' => 'Too many requests.'],
                    429,
                    $e->getHeaders()
                );
            }
        });
    })->create();
