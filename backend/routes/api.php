<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\NodeController as ApiNodeController;
use App\Http\Controllers\Api\PlanController as ApiPlanController;
use App\Http\Controllers\Api\ProtocolController;
use App\Http\Controllers\Api\SubscriptionController;
use App\Http\Controllers\Api\UserController as ApiUserController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| 用户端 API 路由（前缀 /api）
|--------------------------------------------------------------------------
*/

Route::get('/ping', function (): \Illuminate\Http\JsonResponse {
    return response()->json(['code' => 0, 'msg' => 'ok', 'data' => ['pong' => true]]);
});

// 公开：站点配置（无需鉴权）
Route::get('/site-config', function (): \Illuminate\Http\JsonResponse {
    $keys = ['site_title', 'site_subtitle', 'site_description', 'site_keywords', 'site_logo', 'site_favicon', 'register_email_verify', 'announcement', 'feedback_link', 'sub_clash_enabled', 'sub_singbox_enabled', 'sub_show_flag', 'sub_rename_enabled', 'sub_rename_regex', 'sub_rename_replacement'];
    $data = \App\Models\SiteConfig::getMany($keys);
    return response()->json(['code' => 0, 'msg' => 'ok', 'data' => $data]);
});

// 认证（Token 登录，无状态）
Route::post('/login', [AuthController::class, 'login']);

// 需要 session 的接口（验证码、注册、邮箱登录）
Route::middleware('web')->group(function () {
    Route::get('/csrf', function (): \Illuminate\Http\JsonResponse {
        return response()->json(['code' => 0, 'data' => null]);
    });
    Route::get('/captcha', [AuthController::class, 'captcha']);
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login-email', [AuthController::class, 'loginEmail']);
    Route::post('/email-verify/send', [\App\Http\Controllers\Api\EmailVerifyController::class, 'sendCode']);
    Route::post('/email-verify/check', [\App\Http\Controllers\Api\EmailVerifyController::class, 'verifyCode']);

    // 找回密码（自助，邮箱验证码）
    Route::post('/password-reset/send', [\App\Http\Controllers\Api\PasswordResetController::class, 'sendCode']);
    Route::post('/password-reset/reset', [\App\Http\Controllers\Api\PasswordResetController::class, 'reset']);
});

// 订阅：仅凭 token，无需 Bearer
Route::get('/sub/{token}', [SubscriptionController::class, 'show']);

// 公开接口
Route::get('/plans', [ApiPlanController::class, 'index']);

// 教程（公开，只返回已启用的）
Route::get('/tutorials', function () {
    return response()->json(['code' => 0, 'data' => \App\Models\Tutorial::where('enabled', true)
        ->selectRaw("id, title, COALESCE(NULLIF(TRIM(category), ''), '默认') as category, content, created_at")
        ->orderBy('sort')->orderByDesc('id')->get()]);
});
Route::get('/tutorials/{tutorial}', function (\App\Models\Tutorial $tutorial) {
    if (!$tutorial->enabled) return response()->json(['code' => 404, 'msg' => 'Not found'], 404);
    return response()->json(['code' => 0, 'data' => $tutorial->only(['id', 'title', 'content', 'created_at'])]);
});
// Payment, orders, and referral APIs are intentionally not exposed in the
// private MVP. They will be enabled only in a separately reviewed payment phase.

// 受 api.auth 保护的端点
Route::middleware('api.auth')->group(function () {
    Route::get('/me', [ApiUserController::class, 'me']);
    Route::post('/sync-traffic', [ApiUserController::class, 'syncTraffic']);
    Route::get('/sync-traffic/status', [ApiUserController::class, 'syncTaskStatus']);
    Route::get('/nodes', [ApiNodeController::class, 'index']);
    Route::post('/protocol', [ProtocolController::class, 'switch']);

    Route::get('/_auth_check', function (\Illuminate\Http\Request $request): \Illuminate\Http\JsonResponse {
        return response()->json([
            'code' => 0, 'msg' => 'ok',
            'data' => ['user_id' => $request->user()?->id],
        ]);
    });
});
