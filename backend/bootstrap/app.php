<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'api.auth' => \App\Http\Middleware\ApiAuth::class,
            'admin.auth' => \App\Http\Middleware\AdminAuth::class,
        ]);

        $middleware->web(append: [\App\Http\Middleware\RecordOperationLog::class]);
        $middleware->api(append: [\App\Http\Middleware\RecordOperationLog::class]);

        // Browser sessions use the default CSRF check for both admin and user forms.
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // api/* 与 admin-api/* 均为 JSON 接口，一律返回 {code, msg}，不返回 HTML
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->is('api/*') || $request->is('admin-api/*') || $request->expectsJson());

        $exceptions->render(function (Throwable $e, Request $request): ?JsonResponse {
            if (! ($request->is('api/*') || $request->is('admin-api/*'))) {
                return null;
            }

            $code = $e instanceof HttpException ? $e->getStatusCode() : 500;
            $msg = $e->getMessage() ?: '服务器错误';

            // 路由未命中
            if ($e instanceof NotFoundHttpException) {
                $msg = '接口不存在';
                $code = 404;
            }

            // 业务层抛出的 HttpException 带 message
            return response()->json([
                'code' => $code,
                'msg' => $msg,
                'data' => null,
            ], 200);
        });
    })->create();
