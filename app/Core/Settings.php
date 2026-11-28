<?php
namespace App\Core;

class Settings
{
    private static $cache = null;

    public static function all()
    {
        if (self::$cache === null) {
            self::$cache = [];
            foreach (Db::all('SELECT setting_key, setting_value FROM sys_settings') as $row) {
                self::$cache[$row['setting_key']] = $row['setting_value'];
            }
        }
        return self::$cache;
    }

    public static function get($key, $default = null)
    {
        $all = self::all();
        return array_key_exists($key, $all) ? $all[$key] : $default;
    }

    public static function set($key, $value)
    {
        $exists = Db::value('SELECT setting_key FROM sys_settings WHERE setting_key = ?', [$key]);
        if ($exists) {
            Db::update('sys_settings', ['setting_value' => $value], 'setting_key = ?', [$key]);
        } else {
            Db::insert('sys_settings', ['setting_key' => $key, 'setting_value' => $value]);
        }
        self::$cache = null;
    }

    public static function siteName()
    {
        return self::get('site_name', '周报系统');
    }
}
