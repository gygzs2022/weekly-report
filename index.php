<?php
require __DIR__ . '/app/bootstrap.php';

if (!IS_INSTALLED) {
    header('Location: install/index.php');
    exit;
}

try {
    App\Core\Router::run('home');
} catch (\Throwable $e) {
    http_response_code(500);
    if (config('app.debug')) {
        echo '<pre style="padding:20px;font:13px/1.6 Consolas">' . e($e->getMessage()) . "\n" . e($e->getTraceAsString()) . '</pre>';
    } else {
        App\Core\Logger::write('error', $e->getMessage(), ['file' => $e->getFile(), 'line' => $e->getLine()]);
        echo '系统繁忙，请稍后再试';
    }
}
