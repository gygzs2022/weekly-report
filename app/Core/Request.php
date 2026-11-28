<?php
namespace App\Core;

class Request
{
    public static function get($key, $default = null)
    {
        return isset($_GET[$key]) ? $_GET[$key] : $default;
    }

    public static function post($key, $default = null)
    {
        return isset($_POST[$key]) ? $_POST[$key] : $default;
    }

    public static function input($key, $default = null)
    {
        if (isset($_POST[$key])) {
            return $_POST[$key];
        }
        return isset($_GET[$key]) ? $_GET[$key] : $default;
    }

    public static function all()
    {
        return array_merge($_GET, $_POST);
    }

    public static function isPost()
    {
        return isset($_SERVER['REQUEST_METHOD']) && strtoupper($_SERVER['REQUEST_METHOD']) === 'POST';
    }

    public static function ip()
    {
        return isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '';
    }

    public static function str($key, $default = '')
    {
        $v = self::input($key, $default);
        return is_string($v) ? trim($v) : $default;
    }

    public static function int($key, $default = 0)
    {
        $v = self::input($key, $default);
        return is_numeric($v) ? (int) $v : $default;
    }
}
