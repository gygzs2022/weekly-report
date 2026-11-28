<?php
namespace App\Core;

class Auth
{
    private static $user = null;
    private static $loaded = false;

    public static function attempt($username, $password)
    {
        $user = Db::one('SELECT * FROM sys_users WHERE username = ? LIMIT 1', [$username]);
        if (!$user || empty($user['password_hash'])) {
            return false;
        }
        if (!password_verify($password, $user['password_hash'])) {
            return false;
        }
        if ((int) $user['status'] !== 1) {
            return false;
        }
        self::login($user);
        return true;
    }

    public static function login(array $user)
    {
        $_SESSION['uid'] = (int) $user['id'];
        session_regenerate_id(true);
        self::$user = null;
        self::$loaded = false;
        Db::update('sys_users', [
            'last_login_at' => now(),
            'last_login_ip' => Request::ip(),
        ], 'id = ?', [(int) $user['id']]);
    }

    public static function logout()
    {
        unset($_SESSION['uid']);
        self::$user = null;
        self::$loaded = false;
    }

    public static function check()
    {
        return self::user() !== null;
    }

    public static function id()
    {
        $u = self::user();
        return $u ? (int) $u['id'] : 0;
    }

    public static function user()
    {
        if (!self::$loaded) {
            self::$loaded = true;
            if (!empty($_SESSION['uid'])) {
                $user = Db::one('SELECT * FROM sys_users WHERE id = ? LIMIT 1', [(int) $_SESSION['uid']]);
                if ($user && (int) $user['status'] === 1) {
                    self::$user = $user;
                }
            }
        }
        return self::$user;
    }

    public static function isAdmin()
    {
        $u = self::user();
        return $u && (int) $u['is_admin'] === 1;
    }
}
