<?php
namespace App\Services;

use App\Core\Db;
use App\Core\Logger;

/**
 * 历史数据导入：把飞书多维表格导出的 Excel(xlsx) / CSV 导进来
 * 一行 = 一条工作内容；导入时按（部门, 日期, 汇报人）聚合成一份报告
 */
class ImportService
{
    public static function tmpDir()
    {
        $dir = DATA_PATH . '/import_tmp';
        if (!is_dir($dir)) {
            @mkdir($dir, 0777, true);
        }
        return $dir;
    }

    /** 读文件 → 二维数组 */
    public static function readFile($path, $originalName = '')
    {
        $ext = strtolower(pathinfo($originalName !== '' ? $originalName : $path, PATHINFO_EXTENSION));
        if ($ext === 'xlsx') {
            return self::readXlsx($path);
        }
        if (in_array($ext, ['csv', 'txt'], true)) {
            return self::readCsv($path);
        }
        if ($ext === 'xls') {
            throw new \RuntimeException('老版 .xls 请先另存为 .xlsx 或 .csv');
        }
        throw new \RuntimeException('只支持 .xlsx / .csv');
    }

    public static function readCsv($path)
    {
        $content = file_get_contents($path);
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content);
        // 统一换行
        $content = str_replace(["\r\n", "\r"], "\n", $content);
        $lines = explode("\n", $content);
        $rows = [];
        foreach ($lines as $line) {
            if (trim($line) === '') {
                continue;
            }
            $rows[] = str_getcsv($line);
        }
        return $rows;
    }

    public static function readXlsx($path)
    {
        if (!class_exists('ZipArchive')) {
            throw new \RuntimeException('PHP 未开启 zip 扩展，无法读取 xlsx，请改用 CSV');
        }
        $zip = new \ZipArchive();
        if ($zip->open($path) !== true) {
            throw new \RuntimeException('无法打开 Excel 文件');
        }
        $shared = [];
        $ss = $zip->getFromName('xl/sharedStrings.xml');
        if ($ss) {
            $xml = simplexml_load_string($ss);
            if ($xml) {
                foreach ($xml->si as $si) {
                    $shared[] = self::siText($si);
                }
            }
        }
        $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        if (!$sheet) {
            throw new \RuntimeException('Excel 里没有找到第一个工作表');
        }
        $xml = simplexml_load_string($sheet);
        $rows = [];
        foreach ($xml->sheetData->row as $r) {
            $cells = [];
            foreach ($r->c as $c) {
                $ref = (string) $c['r'];
                $col = preg_replace('/[0-9]+/', '', $ref);
                $idx = self::colIndex($col);
                $type = (string) $c['t'];
                $val = (string) $c->v;
                if ($type === 's') {
                    $val = isset($shared[(int) $val]) ? $shared[(int) $val] : '';
                } elseif ($type === 'inlineStr') {
                    $val = (string) $c->is->t;
                }
                $cells[$idx] = $val;
            }
            $max = $cells ? max(array_keys($cells)) : -1;
            $full = [];
            for ($i = 0; $i <= $max; $i++) {
                $full[$i] = isset($cells[$i]) ? trim((string) $cells[$i]) : '';
            }
            if (implode('', $full) === '') {
                continue;
            }
            $rows[] = $full;
        }
        return $rows;
    }

    private static function siText($si)
    {
        if (isset($si->t)) {
            return (string) $si->t;
        }
        $text = '';
        if (isset($si->r)) {
            foreach ($si->r as $r) {
                $text .= (string) $r->t;
            }
        }
        return $text;
    }

    private static function colIndex($col)
    {
        $col = strtoupper($col);
        $n = 0;
        for ($i = 0; $i < strlen($col); $i++) {
            $n = $n * 26 + (ord($col[$i]) - 64);
        }
        return $n - 1;
    }

    /** 系统字段（导入时映射用） */
    public static function targetFields()
    {
        return [
            'dept'          => '部门',
            'date'          => '日期',
            'user'          => '汇报人',
            'work_content'  => '工作内容（本周完成情况）',
            'work_result'   => '具体完成情况',
            'extra_content' => '计划外工作',
            'extra_result'  => '完成情况（计划外）',
            'next_plan'     => '工作计划（下周）',
            'next_expect'   => '预计完成情况',
            'play_count'    => '本周播放量',
            'publish_count' => '发布条数',
            'sales_amount'  => '本周销量金额',
        ];
    }

    /** 自动猜列名 */
    public static function guessMapping(array $header)
    {
        $map = [];
        $rules = [
            'dept'          => ['部门', '所属部门', 'dept'],
            'date'          => ['日期', '时间', '汇报日期', 'date'],
            'user'          => ['汇报人', '姓名', '成员名', 'user'],
            'work_content'  => ['工作内容', '计划内工作', '本周工作'],
            'work_result'   => ['具体完成情况'],
            'extra_content' => ['计划外工作'],
            'extra_result'  => ['完成情况（计划外）', '计划外完成情况'],
            'next_plan'     => ['工作计划', '下周计划', '下周工作计划'],
            'next_expect'   => ['预计完成情况', '备注'],
            'play_count'    => ['播放量', '本周播放量'],
            'publish_count' => ['发布条数', '条数'],
            'sales_amount'  => ['销量金额', '销售金额', '金额'],
        ];
        foreach ($rules as $key => $words) {
            foreach ($header as $i => $col) {
                foreach ($words as $w) {
                    if ($col !== '' && mb_strpos($col, $w) !== false) {
                        $map[$key] = $i;
                        break 2;
                    }
                }
            }
        }
        return $map;
    }

    /**
     * 执行导入
     * @return array 统计结果
     */
    public static function run(array $rows, array $mapping, $typeId, $operatorId, $dryRun = false)
    {
        if (!$rows) {
            return ['reports' => 0, 'entries' => 0, 'unmatched' => [], 'skipped' => 0];
        }
        $header = array_shift($rows);
        $groups = [];
        $unmatched = [];
        $skipped = 0;

        $col = function ($row, $key) use ($mapping) {
            if (!isset($mapping[$key]) || $mapping[$key] === '') {
                return '';
            }
            $i = (int) $mapping[$key];
            return isset($row[$i]) ? trim((string) $row[$i]) : '';
        };

        foreach ($rows as $row) {
            $userName = $col($row, 'user');
            $dateRaw = $col($row, 'date');
            $deptName = $col($row, 'dept');
            if ($userName === '' && $dateRaw === '') {
                $skipped++;
                continue;
            }
            $date = self::parseDate($dateRaw);
            if (!$date) {
                $skipped++;
                continue;
            }
            $key = $date . '|' . $userName . '|' . $deptName;
            if (!isset($groups[$key])) {
                $groups[$key] = [
                    'date' => $date,
                    'user' => $userName,
                    'dept' => $deptName,
                    'values' => [
                        'play_count'    => $col($row, 'play_count'),
                        'publish_count' => $col($row, 'publish_count'),
                        'sales_amount'  => $col($row, 'sales_amount'),
                    ],
                    'blocks' => ['block_done' => [], 'block_extra' => [], 'block_next' => []],
                ];
            }
            $g = &$groups[$key];
            foreach (['play_count', 'publish_count', 'sales_amount'] as $f) {
                if ($g['values'][$f] === '' && $col($row, $f) !== '') {
                    $g['values'][$f] = $col($row, $f);
                }
            }
            if ($col($row, 'work_content') !== '' || $col($row, 'work_result') !== '') {
                $g['blocks']['block_done'][] = [
                    'work_content' => $col($row, 'work_content'),
                    'work_result'  => $col($row, 'work_result'),
                ];
            }
            if ($col($row, 'extra_content') !== '' || $col($row, 'extra_result') !== '') {
                $g['blocks']['block_extra'][] = [
                    'extra_content' => $col($row, 'extra_content'),
                    'extra_result'  => $col($row, 'extra_result'),
                ];
            }
            if ($col($row, 'next_plan') !== '' || $col($row, 'next_expect') !== '') {
                $g['blocks']['block_next'][] = [
                    'next_plan'   => $col($row, 'next_plan'),
                    'next_expect' => $col($row, 'next_expect'),
                ];
            }
            unset($g);
        }

        $stat = ['reports' => 0, 'entries' => 0, 'unmatched' => [], 'skipped' => $skipped, 'groups' => count($groups), 'existing' => []];
        if ($dryRun) {
            foreach ($groups as $g) {
                if (!self::findUser($g['user'])) {
                    $stat['unmatched'][$g['user']] = true;
                }
            }
            $stat['unmatched'] = array_keys($stat['unmatched']);
            return $stat;
        }

        $batchId = Db::insert('import_batches', [
            'file_name'  => 'import-' . date('Ymd-His'),
            'total_rows' => count($rows),
            'status'     => 'running',
            'operator_id'=> (int) $operatorId,
        ]);

        foreach ($groups as $g) {
            $user = self::findUser($g['user']);
            if (!$user) {
                $stat['unmatched'][$g['user']] = true;
                continue;
            }
            $period = PeriodService::findPeriodByDate($typeId, $g['date']);
            if (!$period) {
                $stat['skipped']++;
                continue;
            }
            $exists = Db::one('SELECT * FROM reports WHERE user_id = ? AND type_id = ? AND period_id = ?', [(int) $user['id'], (int) $typeId, (int) $period['id']]);
            if ($exists) {
                // 这个人这期已经有报告了（可能是他自己提交的），导入不覆盖真实报告
                $stat['existing'][] = $user['name'] . ' · ' . $period['name'];
                continue;
            }
            {
                $tpl = ReportService::templateFor($typeId, (int) $user['dept_id'], (int) $user['level_id']);
                $reportId = Db::insert('reports', [
                    'type_id'        => (int) $typeId,
                    'period_id'      => (int) $period['id'],
                    'user_id'        => (int) $user['id'],
                    'template_id'    => $tpl ? (int) $tpl['id'] : 0,
                    'title'          => $user['name'] . '的' . $period['name'] . '工作报告（导入）',
                    'status'         => 'archived',
                    'submitted_at'   => $g['date'] . ' 12:00:00',
                    'deadline'       => $period['deadline'],
                    'is_imported'    => 1,
                    'import_batch_id'=> $batchId,
                    'values_json'    => json_encode(array_filter($g['values'], function ($v) { return $v !== ''; }), JSON_UNESCAPED_UNICODE),
                ]);
            }
            foreach ($g['blocks'] as $blockKey => $list) {
                $sort = 0;
                foreach ($list as $vals) {
                    $clean = array_filter($vals, function ($v) { return $v !== '' && $v !== null; });
                    if (!$clean) {
                        continue;
                    }
                    $sort++;
                    Db::insert('report_entries', [
                        'report_id'         => $reportId,
                        'block_type'        => $blockKey,
                        'field_values_json' => json_encode($clean, JSON_UNESCAPED_UNICODE),
                        'sort_no'           => $sort,
                    ]);
                    $stat['entries']++;
                }
            }
            $stat['reports']++;
        }

        Db::update('import_batches', [
            'ok_rows'  => $stat['entries'],
            'fail_rows'=> count($stat['unmatched']),
            'status'   => 'done',
        ], 'id = ?', [$batchId]);
        $stat['unmatched'] = array_keys($stat['unmatched']);
        $stat['batch_id'] = $batchId;
        Logger::audit('import_run', 'import_batch', $batchId, $stat);
        return $stat;
    }

    public static function findUser($name)
    {
        $name = trim((string) $name);
        if ($name === '') {
            return null;
        }
        $user = Db::one('SELECT * FROM sys_users WHERE name = ? LIMIT 1', [$name]);
        if ($user) {
            return $user;
        }
        return Db::one('SELECT * FROM sys_users WHERE username = ? LIMIT 1', [$name]);
    }

    public static function parseDate($raw)
    {
        $raw = trim((string) $raw);
        if ($raw === '') {
            return null;
        }
        $raw = str_replace(['年', '月'], '-', $raw);
        $raw = str_replace('日', '', $raw);
        $ts = strtotime($raw);
        if (!$ts) {
            return null;
        }
        return date('Y-m-d', $ts);
    }

    /** 回滚整批导入 */
    public static function rollback($batchId)
    {
        $reports = Db::all('SELECT id FROM reports WHERE import_batch_id = ?', [(int) $batchId]);
        foreach ($reports as $r) {
            Db::delete('report_entries', 'report_id = ?', [(int) $r['id']]);
            Db::delete('report_versions', 'report_id = ?', [(int) $r['id']]);
            Db::delete('reports', 'id = ?', [(int) $r['id']]);
        }
        Db::update('import_batches', ['status' => 'rolled_back', 'rolled_back_at' => date('Y-m-d H:i:s')], 'id = ?', [(int) $batchId]);
        Logger::audit('import_rollback', 'import_batch', $batchId, ['reports' => count($reports)]);
        return count($reports);
    }

    public static function batches()
    {
        return Db::all('SELECT * FROM import_batches ORDER BY id DESC LIMIT 20');
    }
}
