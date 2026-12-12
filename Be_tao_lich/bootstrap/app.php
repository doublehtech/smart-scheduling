<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'role' => \App\Http\Middleware\CheckRole::class,
            'must_change_password' => \App\Http\Middleware\CheckMustChangePassword::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Lỗi HTTP của API (404, 405, 429...): trả thông báo tiếng Việt thay cho câu mặc định tiếng Anh của Laravel
        $exceptions->render(function (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e, \Illuminate\Http\Request $request) {
            if (!$request->is('api/*') && !$request->expectsJson()) {
                return null;
            }
            $status = $e->getStatusCode();
            $message = trim($e->getMessage());
            // Giữ thông báo do code tự đặt (tiếng Việt); chỉ thay câu mặc định tiếng Anh hoặc rỗng
            if ($message === '' || preg_match('/^[ -~]*$/', $message)) {
                $message = match ($status) {
                    403 => 'Bạn không có quyền thực hiện thao tác này.',
                    404 => 'Không tìm thấy đường dẫn hoặc dữ liệu được yêu cầu.',
                    405 => 'Phương thức không được hỗ trợ cho đường dẫn này.',
                    419 => 'Phiên làm việc đã hết hạn, vui lòng tải lại trang.',
                    429 => 'Bạn thao tác quá nhanh, vui lòng thử lại sau ít phút.',
                    503 => 'Hệ thống đang bảo trì, vui lòng thử lại sau.',
                    default => $status >= 500 ? 'Đã xảy ra lỗi máy chủ, vui lòng thử lại sau.' : 'Yêu cầu không hợp lệ.',
                };
            }

            return response()->json(['status' => false, 'message' => $message], $status, $e->getHeaders());
        });
        $exceptions->render(function (\Illuminate\Auth\AuthenticationException $e, \Illuminate\Http\Request $request) {
            if (!$request->is('api/*') && !$request->expectsJson()) {
                return null;
            }
            $bearer = (string) $request->bearerToken();
            $plain = str_contains($bearer, '|') ? explode('|', $bearer, 2)[1] : $bearer;
            $replaced = $plain !== '' && \Illuminate\Support\Facades\Cache::has('session_replaced:' . hash('sha256', $plain));

            return response()->json([
                'status'  => false,
                'code'    => $replaced ? 'SESSION_REPLACED' : 'UNAUTHENTICATED',
                'message' => $replaced
                    ? 'Tài khoản của bạn đã được đăng nhập ở nơi khác.'
                    : 'Chưa đăng nhập hoặc phiên làm việc đã hết hạn.',
            ], 401);
        });
    })->create();
