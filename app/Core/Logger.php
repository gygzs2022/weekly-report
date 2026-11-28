<?php
namespace App\Core;

class Logger
{
    public static function write($channel, $message, array $context = [])
    {
        $dir = DATA_PATH . '/logs';
        if (!is_dir($dir)) {
            @mkdir($dir, 0777, true);
        }
        $line = date('Y-m-d H:i:s') . ' [' . $channel . '] ' . $message;
        if ($context) {
            $line .= ' ' . json_encode($context, JSON_UNESCAPED_UNICODE);
        }
        @file_put_contents($dir . '/' . date('Y-m') . '.log', $line . PHP_EOL, FILE_APPEND);
    }

    /** 错误日志（不要在记录日志时再抛异常） */
    public static function error($message, array $context = [])
    {
        try {
            self::write('error', $message, $context);
        } catch (\Throwable $e) {
            // 日志失败不影响主流程
        }
    }

    /** 普通信息日志 */
    public static function info($message, array $context = [])
    {
        try {
            self::write('info', $message, $context);
        } catch (\Throwable $e) {
        }
    }

    /** 警告日志 */
    public static function warn($message, array $context = [])
    {
        try {
            self::write('warn', $message, $context);
        } catch (\Throwable $e) {
        }
    }

    public static function audit($action, $targetType = null, $targetId = 0, $detail = null)
    {
        try {
            Db::insert('sys_audit_logs', [
                'user_id'     => Auth::id(),
                'action'      => $action,
                'target_type' => $targetType,
                'target_id'   => (int) $targetId,
                'detail'      => is_array($detail) ? json_encode($detail, JSON_UNESCAPED_UNICODE) : $detail,
                'ip'          => Request::ip(),
            ]);
        } catch (\Throwable $e) {
            self::write('audit', '写入审计日志失败: ' . $e->getMessage());
        }
    }
}
