<?php
namespace App\Core;

class View
{
    public static function render($template, array $data = [], $layout = 'layouts/main')
    {
        $content = self::capture($template, $data);
        if ($layout === null) {
            echo $content;
            return;
        }
        $data['content'] = $content;
        echo self::capture($layout, $data);
    }

    public static function capture($template, array $data = [])
    {
        $file = APP_PATH . '/Views/' . str_replace('.', '/', $template) . '.php';
        if (!is_file($file)) {
            throw new \RuntimeException('视图不存在：' . $template);
        }
        extract($data, EXTR_SKIP);
        ob_start();
        include $file;
        return ob_get_clean();
    }
}
