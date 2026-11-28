<?php
namespace App\Core;

class Router
{
    public static function run($defaultModule = 'home')
    {
        $m = isset($_GET['m']) ? (string) $_GET['m'] : $defaultModule;
        $a = isset($_GET['a']) ? (string) $_GET['a'] : 'index';

        if (!preg_match('#^[a-zA-Z0-9_\-/]+$#', $m) || !preg_match('#^[a-zA-Z0-9_]+$#', $a)) {
            self::notFound();
        }

        $segments = array_values(array_filter(explode('/', $m), 'strlen'));
        $class = 'App' . chr(92) . 'Controllers' . chr(92);
        $last = count($segments) - 1;
        foreach ($segments as $i => $seg) {
            $studly = '';
            foreach (explode('-', $seg) as $part) {
                $studly .= ucfirst($part);
            }
            if ($i < $last) {
                $class .= $studly . chr(92);
            } else {
                $class .= $studly . 'Controller';
            }
        }

        if (!class_exists($class)) {
            // 大小写容错：Linux 区分大小写，m=fsorg 会拼出 FsorgController，
            // 而实际文件是 FsOrgController.php，这里做一次忽略大小写的兜底加载。
            self::requireCaseInsensitive($class);
        }
        if (!class_exists($class)) {
            self::notFound();
        }
        $controller = new $class();
        if (!method_exists($controller, $a)) {
            self::notFound();
        }
        $controller->{$a}();
    }

    /** 按类名找控制器文件（忽略大小写），找到就 require */
    private static function requireCaseInsensitive($class)
    {
        $rel = str_replace('App' . chr(92) . 'Controllers' . chr(92), '', $class);
        $parts = explode(chr(92), $rel);
        $file = array_pop($parts) . '.php';
        $dir = APP_PATH . '/Controllers';
        foreach ($parts as $p) {
            if ($p !== '') {
                $dir .= '/' . $p;
            }
        }
        if (!is_dir($dir)) {
            return false;
        }
        foreach (scandir($dir) as $f) {
            if (strcasecmp($f, $file) === 0) {
                require_once $dir . '/' . $f;
                return true;
            }
        }
        return false;
    }

    public static function notFound()
    {
        http_response_code(404);
        echo '<!doctype html><html><head><meta charset="utf-8"><title>页面不存在</title></head>'
           . '<body style="font-family:system-ui;padding:60px;color:#334155">'
           . '<h2>404 页面不存在</h2><p><a href="index.php">返回首页</a></p></body></html>';
        exit;
    }
}