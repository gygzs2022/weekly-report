<?php
namespace App\Core;

class Csrf
{
    public static function token()
    {
        if (empty($_SESSION['_csrf'])) {
            $_SESSION['_csrf'] = bin2hex(random_bytes(16));
        }
        return $_SESSION['_csrf'];
    }

    public static function check($token = null)
    {
        if ($token === null) {
            $token = isset($_POST['_token']) ? $_POST['_token'] : '';
        }
        return !empty($_SESSION['_csrf']) && hash_equals($_SESSION['_csrf'], (string) $token);
    }
}
