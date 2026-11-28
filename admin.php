<?php
require __DIR__ . '/app/bootstrap.php';

if (!IS_INSTALLED) {
    header('Location: install/index.php');
    exit;
}

// 后台入口统一加 admin/ 前缀，避免与前台控制器混淆
$adminModule = isset($_GET['m']) ? ltrim((string) $_GET['m'], '/') : 'home';
// 兼容页面里回传的 m=admin/xxx（老链接不会重复加前缀导致 404）
if (strpos($adminModule, 'admin/') === 0) {
    $adminModule = substr($adminModule, 6);
}
$GLOBALS['__admin_route'] = [
    'm' => $adminModule,
    'a' => isset($_GET['a']) && $_GET['a'] !== '' ? (string) $_GET['a'] : 'index',
];
$_GET['m'] = 'admin/' . $adminModule;

try {
    App\Core\Router::run('admin/home');
} catch (\Throwable $e) {
    http_response_code(500);
    if (config('app.debug')) {
        echo '<pre style="padding:20px;font:13px/1.6 Consolas">' . e($e->getMessage()) . "\n" . e($e->getTraceAsString()) . '</pre>';
    } else {
        App\Core\Logger::write('error', $e->getMessage(), ['file' => $e->getFile(), 'line' => $e->getLine()]);
        echo '系统繁忙，请稍后再试';
    }
}
