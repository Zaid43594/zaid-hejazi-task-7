<?php

use App\Exceptions\BusinessRuleException;
use App\Support\ApiResponse;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Spatie\Permission\Middleware\RoleOrPermissionMiddleware;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Spatie\Permission\Exceptions\UnauthorizedException as PermissionDeniedException;


return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        api: __DIR__ . '/../routes/api.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'role'               => RoleMiddleware::class,
            'permission'         => PermissionMiddleware::class,
            'role_or_permission' => RoleOrPermissionMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn(Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(fn(ValidationException $e) =>
        ApiResponse::error('The entered data is invalid', 422, $e->errors()));

        $exceptions->render(fn(AuthenticationException $e) =>
        ApiResponse::error('Not authenticated, please login', 401));

        $exceptions->render(fn(AuthorizationException|AccessDeniedHttpException $e) =>
        ApiResponse::error('You are not authorized to perform this action', 403));

        $exceptions->render(fn(ModelNotFoundException|NotFoundHttpException $e) =>
        ApiResponse::error('The requested resource was not found', 404));

        $exceptions->render(fn(MethodNotAllowedHttpException $e) =>
        ApiResponse::error('The requested method is not allowed', 405));

        $exceptions->render(fn(BusinessRuleException $e) =>
        ApiResponse::error($e->getMessage(), $e->status()));

        $exceptions->render(fn(PermissionDeniedException $e) =>
        ApiResponse::error('You are not authorized to perform this action', 403));
    })->create();
