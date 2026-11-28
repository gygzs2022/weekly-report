<?php
namespace App\Services;

use App\Core\Db;
use App\Core\Logger;

/**
 * 数据库管理：备份 / 恢复 / 导出 / 优化
 * 备份文件放在 data/backups/，文件名带随机串，避免被猜到直接下载
 */
class DbService
{
    public static function backupDir()
    {
        $dir = DATA_PATH . '/backups';
        if (!is_dir($dir)) {
            @mkdir($dir, 0777, true);
        }
        // 顺手放一个 .htaccess，Apache 下禁止直接访问
        $ht = $dir . '/.htaccess';
        if (!is_file($ht)) {
            @file_put_contents($ht, "Require all denied\nDeny from all\n");
        }
        return $dir;
    }

    /** 数据库概况 + 表清单 */
    public static function info()
    {
        $dbName = (string) Db::value('SELECT DATABASE()');
        $version = (string) Db::value('SELECT VERSION()');
        $rows = Db::all('SHOW TABLE STATUS');
        $tables = [];
        $totalSize = 0;
        foreach ($rows as $r) {
            $size = (int) $r['Data_length'] + (int) $r['Index_length'];
            $totalSize += $size;
            $tables[] = [
                'name' => $r['Name'],
                'rows' => (int) $r['Rows'],
                'data' => (int) $r['Data_length'],
                'index' => (int) $r['Index_length'],
                'size' => $size,
                'engine' => isset($r['Engine']) ? $r['Engine'] : '',
                'collation' => isset($r['Collation']) ? $r['Collation'] : '',
            ];
        }
        usort($tables, function ($a, $b) { return $b['size'] - $a['size']; });
        return ['db' => $dbName, 'version' => $version, 'size' => $totalSize, 'tables' => $tables];
    }

    /** 优化所有表 */
    public static function optimize(array $tables = null)
    {
        $names = $tables;
        if (!$names) {
            $names = [];
            foreach (Db::all('SHOW TABLES') as $r) { $names[] = array_values($r)[0]; }
        }
        $result = [];
        foreach ($names as $t) {
            $t = preg_replace('/[^A-Za-z0-9_]/', '', (string) $t);
            if ($t === '') { continue; }
            $ok = false;
            try {
                Db::all('OPTIMIZE TABLE `' . $t . '`');
                $ok = true;
            } catch (\Throwable $e) {
                $ok = false;
            }
            $result[] = ['table' => $t, 'ok' => $ok];
        }
        Logger::audit('db_optimize', 'database', 0, ['tables' => count($result)]);
        return $result;
    }

    /** 生成备份文件，返回文件信息 */
    public static function backup($note = '')
    {
        $dir = self::backupDir();
        $name = 'db_' . date('Ymd_His') . '_' . substr(bin2hex(random_bytes(3)), 0, 6) . '.sql';
        $path = $dir . '/' . $name;
        $fh = fopen($path, 'w');
        if (!$fh) {
            return ['ok' => false, 'msg' => '备份目录不可写：' . $dir];
        }
        $dbName = (string) Db::value('SELECT DATABASE()');
        $note = preg_replace('/[\r\n]+/u', ' ', $note);   // 备注单行化，防止注入 SQL 行
        $dbLabel = preg_replace('/[\r\n]+/u', ' ', (string) config('app.name', '周报系统'));
        fwrite($fh, '-- ' . $dbLabel . ' 数据库备份' . PHP_EOL);
        fwrite($fh, '-- WEEKRPT_BACKUP_MARKER_V1' . PHP_EOL);
        fwrite($fh, '-- 数据库：' . $dbName . '  时间：' . date('Y-m-d H:i:s') . ($note !== '' ? '  备注：' . $note : '') . PHP_EOL);
        fwrite($fh, 'SET NAMES utf8mb4;' . PHP_EOL . 'SET FOREIGN_KEY_CHECKS = 0;' . PHP_EOL . PHP_EOL);
        $count = 0;
        foreach (Db::all('SHOW TABLES') as $row) {
            $t = array_values($row)[0];
            $create = Db::one('SHOW CREATE TABLE `' . $t . '`');
            $createSql = isset($create['Create Table']) ? $create['Create Table'] : (isset($create['Create View']) ? $create['Create View'] : '');
            fwrite($fh, '-- ---------- ' . $t . ' ----------' . PHP_EOL);
            fwrite($fh, 'DROP TABLE IF EXISTS `' . $t . '`;' . PHP_EOL);
            fwrite($fh, $createSql . ';' . PHP_EOL . PHP_EOL);
            $total = (int) Db::value('SELECT COUNT(*) FROM `' . $t . '`');
            $count += $total;
            $offset = 0;
            while ($offset < $total) {
                $rows = Db::all('SELECT * FROM `' . $t . '` LIMIT 200 OFFSET ' . $offset);
                if (!$rows) { break; }
                $cols = array_keys($rows[0]);
                $colSql = '`' . implode('`,`', $cols) . '`';
                $values = [];
                foreach ($rows as $r) {
                    $vals = [];
                    foreach ($cols as $c) {
                        $v = $r[$c];
                        $vals[] = ($v === null) ? 'NULL' : Db::quote($v);
                    }
                    $values[] = '(' . implode(',', $vals) . ')';
                }
                fwrite($fh, 'INSERT INTO `' . $t . '` (' . $colSql . ') VALUES' . PHP_EOL . implode(',' . PHP_EOL, $values) . ';' . PHP_EOL);
                $offset += 200;
            }
            fwrite($fh, PHP_EOL);
        }
        fwrite($fh, 'SET FOREIGN_KEY_CHECKS = 1;' . PHP_EOL);
        fclose($fh);
        Logger::audit('db_backup', 'database', 0, ['file' => $name, 'rows' => $count]);
        return ['ok' => true, 'file' => $name, 'size' => filesize($path), 'rows' => $count];
    }

    /** 备份文件列表（新的在前） */
    public static function backups()
    {
        $dir = self::backupDir();
        $out = [];
        foreach (glob($dir . '/*.sql') ?: [] as $f) {
            $out[] = ['name' => basename($f), 'size' => filesize($f), 'time' => date('Y-m-d H:i:s', filemtime($f))];
        }
        usort($out, function ($a, $b) { return strcmp($b['time'], $a['time']); });
        return $out;
    }

    public static function deleteBackup($name)
    {
        $name = basename((string) $name);
        if ($name === '' || substr($name, -4) !== '.sql') {
            return false;
        }
        $path = self::backupDir() . '/' . $name;
        if (!is_file($path)) {
            return false;
        }
        Logger::audit('db_backup_delete', 'database', 0, ['file' => $name]);
        return @unlink($path);
    }

    public static function backupPath($name)
    {
        $name = basename((string) $name);
        $path = self::backupDir() . '/' . $name;
        return (substr($name, -4) === '.sql' && is_file($path)) ? $path : null;
    }

    /** 把 SQL 文本拆成一条条语句（正确处理引号、反引号、注释） */
    public static function splitSql($sql)
    {
        $statements = [];
        $buf = '';
        $len = strlen($sql);
        $inSingle = false; $inDouble = false; $inBacktick = false; $inLineComment = false; $inBlockComment = false;
        for ($i = 0; $i < $len; $i++) {
            $ch = $sql[$i];
            $next = $i + 1 < $len ? $sql[$i + 1] : '';
            if ($inLineComment) {
                if ($ch === "\n") { $inLineComment = false; $buf .= $ch; }
                continue;
            }
            if ($inBlockComment) {
                if ($ch === '*' && $next === '/') { $inBlockComment = false; $i++; }
                continue;
            }
            if (!$inSingle && !$inDouble && !$inBacktick) {
                if ($ch === '-' && $next === '-') { $inLineComment = true; $i++; continue; }
                if ($ch === '#') { $inLineComment = true; continue; }
                if ($ch === '/' && $next === '*') { $inBlockComment = true; $i++; continue; }
            }
            if ($ch === "'" && !$inDouble && !$inBacktick) {
                if ($inSingle && $next === "'") { $buf .= "''"; $i++; continue; }
                $inSingle = !$inSingle;
            } elseif ($ch === '"' && !$inSingle && !$inBacktick) {
                $inDouble = !$inDouble;
            } elseif ($ch === '`' && !$inSingle && !$inDouble) {
                $inBacktick = !$inBacktick;
            } elseif ($ch === ';' && !$inSingle && !$inDouble && !$inBacktick) {
                $s = trim($buf);
                if ($s !== '') { $statements[] = $s; }
                $buf = '';
                continue;
            }
            $buf .= $ch;
        }
        $s = trim($buf);
        if ($s !== '') { $statements[] = $s; }
        return $statements;
    }

    /** 从文件恢复（逐条执行）；requireMarker=true 时只接受本系统生成的备份 */
    public static function restoreFile($path, $dryRun = false, $requireMarker = false)
    {
        if (!$path || !is_file($path)) {
            return ['ok' => false, 'msg' => '备份文件不存在', 'statements' => 0, 'done' => 0];
        }
        $sql = (string) file_get_contents($path);
        if ($requireMarker && strpos($sql, 'WEEKRPT_BACKUP_MARKER_V1') === false) {
            return ['ok' => false, 'msg' => '该文件不是本系统生成的备份（缺少备份标记），已拒绝执行', 'statements' => 0, 'done' => 0];
        }
        $statements = self::splitSql($sql);
        if ($dryRun) {
            return ['ok' => true, 'msg' => '试算完成（未执行）', 'statements' => count($statements), 'done' => 0, 'preview' => array_slice($statements, 0, 5)];
        }
        $done = 0;
        $error = '';
        foreach ($statements as $s) {
            $upper = strtoupper(ltrim($s));
            if (preg_match('/^(DROP\s+DATABASE|GRANT|REVOKE|CREATE\s+USER|CREATE\s+DATABASE|ALTER\s+USER|USE\s+)/', $upper)) {
                $error = '检测到危险语句，已拦截：' . mb_substr($s, 0, 60);
                break;
            }
            try {
                Db::execute($s);
                $done++;
            } catch (\Throwable $e) {
                $error = '第 ' . ($done + 1) . ' 条语句执行失败：' . $e->getMessage() . '（语句开头：' . mb_substr($s, 0, 80) . '）';
                break;
            }
        }
        Logger::audit('db_restore', 'database', 0, ['statements' => count($statements), 'done' => $done, 'error' => $error]);
        return ['ok' => $error === '', 'msg' => $error === '' ? ('恢复完成，共执行 ' . $done . ' 条语句') : $error, 'statements' => count($statements), 'done' => $done];
    }

    public static function restore($name, $dryRun = false)
    {
        return self::restoreFile(self::backupPath($name), $dryRun);
    }

    /** 导出某张表为 CSV 文本 */
    public static function exportCsv($table)
    {
        $table = preg_replace('/[^A-Za-z0-9_]/', '', (string) $table);
        if ($table === '') { return null; }
        $exists = Db::value('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?', [$table]);
        if (!$exists) { return null; }
        $rows = Db::all('SELECT * FROM `' . $table . '`');
        $out = '';
        if ($rows) {
            $out .= implode(',', array_map(function ($c) { return '"' . str_replace('"', '""', $c) . '"'; }, array_keys($rows[0]))) . "\n";
            foreach ($rows as $r) {
                $vals = [];
                foreach ($r as $v) {
                    $s = (string) $v;
                    // CSV 公式注入防护：以 = + - @ 制表符/回车开头的值前面加单引号
                    if ($s !== '' && strpbrk($s[0], '=+-@' . "\t\r") !== false) {
                        $s = "'" . $s;
                    }
                    $vals[] = '"' . str_replace('"', '""', $s) . '"';
                }
                $out .= implode(',', $vals) . "\n";
            }
        }
        return $out;
    }

    public static function humanSize($bytes)
    {
        $bytes = (float) $bytes;
        if ($bytes >= 1048576) { return round($bytes / 1048576, 2) . ' MB'; }
        if ($bytes >= 1024) { return round($bytes / 1024, 1) . ' KB'; }
        return round($bytes) . ' B';
    }
}