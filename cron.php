<?php
/**
 * 定时任务入口（供宝塔「计划任务」定时访问）
 * 用法：https://你的域名/cron.php?key=后台生成的任务密钥
 * 建议频率：每 10 分钟一次
 */
require __DIR__ . '/app/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');

$key = isset($_GET['key']) ? (string) $_GET['key'] : '';
$expect = (string) setting('cron_key', '');
if ($expect === '' || $key === '' || !hash_equals($expect, $key)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'msg' => '密钥不正确，请在后台「消息通知」页面复制完整的任务地址'], JSON_UNESCAPED_UNICODE);
    exit;
}

@set_time_limit(600);
$dry = isset($_GET['dry']) && $_GET['dry'] === '1';

// 多维表格同步：cron.php?key=xxx&sync=base
$sync = isset($_GET['sync']) ? (string) $_GET['sync'] : '';
$syncOut = [];
if ($sync === 'base' || $sync === 'all') {
    $r1 = \App\Services\BaseSyncService::syncWeekly($dry);
    $syncOut[] = ['task' => 'weekly', 'ok' => $r1['ok'], 'msg' => $r1['msg']];
    $r2 = \App\Services\BaseSyncService::syncMembers($dry);
    $syncOut[] = ['task' => 'members', 'ok' => $r2['ok'], 'msg' => $r2['msg']];
}

$res = \App\Services\NotifyService::runScheduled(null, $dry);

echo json_encode([
    'ok'      => true,
    'time'    => $res['time'],
    'dry'     => $res['dry'],
    'sent'    => $res['sent'],
    'details' => $res['details'],
    'sync'    => $syncOut,
], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
