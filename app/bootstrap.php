<?php
/**
 * 周报系统引导文件
 */
define('BASE_PATH', dirname(__DIR__));
define('APP_PATH', BASE_PATH . '/app');
define('DATA_PATH', BASE_PATH . '/data');
define('PUBLIC_PATH', BASE_PATH . '/public');
define('APP_VERSION', '0.1.0');

$configFile = BASE_PATH . '/config/config.php';
define('IS_INSTALLED', is_file($configFile));

spl_autoload_register(function ($class) {
    $prefix = 'App\\';
    if (strpos($class, $prefix) !== 0) {
        return;
    }
    $rel = str_replace('\\', '/', substr($class, strlen($prefix)));
    $file = APP_PATH . '/' . $rel . '.php';
    if (is_file($file)) {
        require $file;
    }
});

$GLOBALS['__config'] = IS_INSTALLED
    ? require $configFile
    : require BASE_PATH . '/config/config.sample.php';

require APP_PATH . '/helpers.php';

if (!defined('WR_VERSION')) { define('WR_VERSION', '1.3.3'); }
if (!defined('WR_BUILD')) { define('WR_BUILD', '2026-11-29a'); }

if (IS_INSTALLED) {
    date_default_timezone_set(config('app.timezone', 'Asia/Shanghai'));
    mb_internal_encoding('UTF-8');
    $debug = (bool) config('app.debug', false);
    ini_set('display_errors', $debug ? '1' : '0');
    error_reporting($debug ? E_ALL : (E_ALL & ~E_NOTICE & ~E_DEPRECATED & ~E_WARNING));
    if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_NONE) {
        session_name('wrsid');
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string) $_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https');
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'secure'   => $https,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }
}
