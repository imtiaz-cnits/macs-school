<?php

use App\Http\Middleware\AuthenticateWebsiteApi;
use App\Http\Middleware\AuthenticateWebsiteStudent;
use App\Http\Middleware\EnforceSessionSecurity;
use App\Http\Middleware\EnsurePermission;
use App\Http\Middleware\EnsureSuperAdmin;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: '*');
        $middleware->web(append: [
            EnforceSessionSecurity::class,
        ]);
        $middleware->alias([
            'macs.permission'  => EnsurePermission::class,
            'macs.super_admin' => EnsureSuperAdmin::class,
            'website.api'      => AuthenticateWebsiteApi::class,
            'website.student'  => AuthenticateWebsiteStudent::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(static fn (Request $request, Throwable $e): bool => $request->is('api/*')
            || $request->expectsJson());

        $isWebsiteApi = static fn (Request $request): bool => $request->is('api/v1/website')
            || $request->is('api/v1/website/*');

        $isPrivateWebsiteApi = static fn (Request $request): bool => $request->is('api/v1/website/student')
            || $request->is('api/v1/website/student/*')
            || $request->is('api/v1/website/results')
            || $request->is('api/v1/website/results/*');

        $privateNoStoreHeaders = static fn (Request $request): array => $isPrivateWebsiteApi($request)
            ? [
                'Cache-Control'          => 'private, no-store, no-cache, must-revalidate',
                'Pragma'                 => 'no-cache',
                'X-Content-Type-Options' => 'nosniff',
            ]
            : [];

        $isAjaxOrJson = static fn (Request $request): bool => $request->expectsJson()
            || $request->wantsJson()
            || $request->ajax()
            || $request->is('ajax/*')
            || $request->is('api/*');

        $exceptions->render(function (AuthenticationException $e, Request $request) use ($isWebsiteApi, $privateNoStoreHeaders) {
            if ($isWebsiteApi($request)) {
                return response()->json([
                    'error' => 'Unauthorized request.',
                    'code'  => 'WEBSITE_API_UNAUTHORIZED',
                ], 401, $privateNoStoreHeaders($request));
            }

            return null;
        });

        $exceptions->render(function (NotFoundHttpException $e, Request $request) use ($isWebsiteApi, $privateNoStoreHeaders) {
            if ($isWebsiteApi($request)) {
                return response()->json([
                    'error' => 'Resource not found.',
                    'code'  => 'WEBSITE_API_NOT_FOUND',
                ], 404, $privateNoStoreHeaders($request));
            }

            return null;
        });

        $exceptions->render(function (MethodNotAllowedHttpException $e, Request $request) use ($isWebsiteApi, $privateNoStoreHeaders) {
            if ($isWebsiteApi($request)) {
                return response()->json([
                    'error' => 'Method not allowed.',
                    'code'  => 'WEBSITE_API_METHOD_NOT_ALLOWED',
                ], 405, $privateNoStoreHeaders($request));
            }

            return null;
        });

        $exceptions->render(function (ThrottleRequestsException $e, Request $request) use ($isWebsiteApi, $privateNoStoreHeaders) {
            if ($isWebsiteApi($request)) {
                return response()->json([
                    'error' => 'Too many requests.',
                    'code'  => 'WEBSITE_API_RATE_LIMITED',
                ], 429, $privateNoStoreHeaders($request));
            }

            return null;
        });

        $exceptions->render(function (ValidationException $e, Request $request) use ($isWebsiteApi, $privateNoStoreHeaders) {
            if ($isWebsiteApi($request)) {
                return response()->json([
                    'error'  => 'Validation failed.',
                    'code'   => 'WEBSITE_API_VALIDATION_ERROR',
                    'errors' => $e->errors(),
                ], 422, $privateNoStoreHeaders($request));
            }

            return null;
        });

        $exceptions->render(function (AuthorizationException $e, Request $request) use ($isAjaxOrJson, $isWebsiteApi, $privateNoStoreHeaders) {
            if ($isWebsiteApi($request)) {
                return response()->json([
                    'error' => 'Forbidden.',
                    'code'  => 'WEBSITE_API_FORBIDDEN',
                ], 403, $privateNoStoreHeaders($request));
            }

            if ($isAjaxOrJson($request)) {
                return response()->json([
                    'status'  => 'error',
                    'success' => false,
                    'message' => $e->getMessage() ?: 'You do not have permission to perform this action.',
                ], 403);
            }

            return null;
        });

        $exceptions->render(function (AccessDeniedHttpException $e, Request $request) use ($isAjaxOrJson, $isWebsiteApi, $privateNoStoreHeaders) {
            if ($isWebsiteApi($request)) {
                return response()->json([
                    'error' => 'Forbidden.',
                    'code'  => 'WEBSITE_API_FORBIDDEN',
                ], 403, $privateNoStoreHeaders($request));
            }

            if ($isAjaxOrJson($request)) {
                return response()->json([
                    'status'  => 'error',
                    'success' => false,
                    'message' => $e->getMessage() ?: 'You do not have permission to perform this action.',
                ], 403);
            }

            return null;
        });

        // Masked catch-all for `/api/v1/website/*` — never leak SQL, file paths, route names, or stack traces
        $exceptions->render(function (Throwable $e, Request $request) use ($isWebsiteApi, $privateNoStoreHeaders) {
            if ($e instanceof HttpResponseException) {
                return $e->getResponse();
            }

            if (!$isWebsiteApi($request)) {
                return null;
            }

            $status = $e instanceof HttpExceptionInterface ? $e->getStatusCode() : 500;
            if ($status < 400 || $status > 599) {
                $status = 500;
            }

            return response()->json([
                'error' => 'Service error',
                'code'  => 'WEBSITE_API_ERROR',
            ], $status, $privateNoStoreHeaders($request));
        });
    })->create();
