<?php
// 配置模板：安装向导会生成 config/config.php
return [
    'db' => [
        'host'    => '127.0.0.1',
        'port'    => 3306,
        'name'    => 'weekreport',
        'user'    => 'root',
        'pass'    => '',
        'charset' => 'utf8mb4',
    ],
    'app' => [
        'name'     => '周报系统',
        'timezone' => 'Asia/Shanghai',
        'debug'    => false,
        'key'      => 'please-change-this-key',
    ],
];
