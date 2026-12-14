<?php

use App\Modules\Admin\Http\Middleware\EnsureStaff;
use App\Modules\Billing\Exceptions\BillingException;
use App\Modules\Storage\Exceptions\StorageException;
use App\Modules\Tenancy\Http\Middleware\ResolveTenant;
use App\Support\Http\Middleware\AssignRequestId;
use App\Support\Http\Middleware\LogApiRequests;
use App\Support\Http\ProblemDetails;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->statefulApi();

        $middleware->prependToPriorityList(AuthenticatesRequests::class, LogApiRequests::class);
        $middleware->prependToPriorityList(AuthenticatesRequests::class, AssignRequestId::class);

        $middleware->api(append: [
            AssignRequestId::class,
            LogApiRequests::class,
        ]);

        $middleware->redirectGuestsTo(
            fn ($request) => $request->is('api/*') ? null : route('login'),
        );

        $middleware->alias([
            'tenant' => ResolveTenant::class,
            'staff' => EnsureStaff::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request, Throwable $e) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (ValidationException $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return ProblemDetails::make(
                $request, 422, 'validation_failed', 'Validation failed', 'The request contains invalid data.',
                ['errors' => $e->errors()],
            );
        });

        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return ProblemDetails::make($request, 401, 'unauthenticated', 'Unauthenticated');
        });

        $exceptions->render(function (AuthorizationException $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return ProblemDetails::make(
                $request, 403, 'forbidden', 'Forbidden', $e->getMessage() ?: null,
            );
        });

        $exceptions->render(function (ModelNotFoundException|NotFoundHttpException $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return ProblemDetails::make($request, 404, 'not_found', 'Not found');
        });

        $exceptions->render(function (BillingException $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return ProblemDetails::make(
                $request, $e->getCode() ?: 422, $e->errorCode, 'Billing operation failed', $e->getMessage(),
            );
        });

        $exceptions->render(function (StorageException $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return ProblemDetails::make(
                $request, $e->getCode() ?: 422, $e->errorCode, 'Storage operation failed', $e->getMessage(),
            );
        });

        $exceptions->render(function (ThrottleRequestsException $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return ProblemDetails::make(
                $request, 429, 'too_many_requests', 'Too many requests', 'Too many requests. Please retry later.',
            )->withHeaders($e->getHeaders());
        });

        $exceptions->render(function (HttpExceptionInterface $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            $status = $e->getStatusCode();
            $code = match ($status) {
                400 => 'bad_request',
                405 => 'method_not_allowed',
                default => 'http_error',
            };

            return ProblemDetails::make(
                $request, $status, $code, $e->getMessage() ?: 'Request failed', $e->getMessage() ?: null,
            );
        });

        $exceptions->render(function (Throwable $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            Log::error('api.unhandled_exception', [
                'exception' => $e::class,
                'message' => $e->getMessage(),
            ]);

            return ProblemDetails::make(
                $request, 500, 'internal_error', 'Internal server error',
                app()->isProduction() ? 'An unexpected error occurred.' : $e->getMessage(),
            );
        });
    })->create();
