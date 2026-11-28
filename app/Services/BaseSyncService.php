<?php
namespace App\Services;

use App\Core\Db;
use App\Core\Logger;

/**
 * 飞书多维表格（Base）自动同步：
 *  - syncWeekly  : 把多维表格里的周报记录同步进系统（按 姓名+周 归并，重复同步只更新不重复建）
 *  - syncMembers : 同步团队成员（部门/岗位/飞书 open_id）
 * 运行方式：后台「数据同步」按钮，或 cron.php?key=xxx&sync=base（宝塔计划任务每 5~10 分钟）
 */
class BaseSyncService
{
    /** 多维表格配置（可在系统设置里改） */
    public static function cfg()
    {
        return [
            'app_token'     => setting('base_app_token', ''),
            'table_weekly'  => setting('base_table_weekly', ''),
            'table_members' => setting('base_table_members', ''),
            'lookback'      => (int) setting('base_lookback_weeks', '8'),
        ];
    }

    /** 在多维表格字段里按关键字找字段值（字段名可能带空格/后缀） */
    public static function pickField(array $fields, array $keywords)
    {
        foreach ($keywords as $kw) {
            foreach ($fields as $name => $val) {
                if (mb_strpos((string) $name, $kw) !== false && $val !== null && $val !== '' && $val !== []) {
                    return $val;
                }
            }
        }
        return null;
    }

    /** 把字段值取成纯文本（兼容 文本/人员/单选 等类型） */
    public static function fieldText($v)
    {
        if ($v === null) { return ''; }
        // 形如 {"type":11,"value":[{...}]} 的包装（人员/多选等字段）
        if (is_array($v) && isset($v['type']) && array_key_exists('value', $v)) {
            return self::fieldText($v['value']);
        }
        if (is_array($v)) {
            $first = reset($v);
            if (is_array($first)) {
                if (isset($first['text'])) { return trim((string) $first['text']); }
                if (isset($first['name'])) { return trim((string) $first['name']); }
                if (isset($first['value']) && is_string($first['value'])) { return trim($first['value']); }
            }
            if (is_string($first)) { return trim($first); }
            return '';
        }
        return trim((string) $v);
    }

    /**
     * 把飞书字段值转成纯文本（不要 JSON）：
     *  - [{"text":"产业园","type":"text"}]  → 产业园
     *  - 多段富文本会按顺序拼接
     *  - {"type":11,"value":[...]} 包装也会拆开
     */
    public static function richText($v)
    {
        if ($v === null) { return ''; }
        if (is_string($v)) { return trim($v); }
        if (is_numeric($v)) { return (string) $v; }
        if (!is_array($v)) { return trim((string) $v); }
        // {type: 11, value: [...]} 包装
        if (isset($v['type']) && array_key_exists('value', $v)) {
            return self::richText($v['value']);
        }
        // 纯文本字段的 {text: '...'} 结构
        if (isset($v['text']) && !is_array($v['text'])) { return trim((string) $v['text']); }
        if (isset($v['name']) && !is_array($v['name'])) { return trim((string) $v['name']); }
        // 元素数组：按顺序拼接各段的文本
        $parts = [];
        foreach ($v as $item) {
            if (is_array($item)) {
                if (isset($item['text'])) { $parts[] = (string) $item['text']; }
                elseif (isset($item['name'])) { $parts[] = (string) $item['name']; }
                elseif (isset($item['value']) && is_string($item['value'])) { $parts[] = $item['value']; }
            } elseif (is_string($item) || is_numeric($item)) {
                $parts[] = (string) $item;
            }
        }
        $text = implode('', $parts);
        // 去掉多余空行，保留正常换行
        $text = preg_replace('/[ \t]+\n/u', "\n", $text);
        $text = preg_replace('/\n{3,}/u', "\n\n", $text);
        return trim($text);
    }

    /** 把多维表格的日期值统一成秒级时间戳（飞书 Base 返回毫秒，也可能是日期字符串） */
    public static function toTimestamp($v)
    {
        if ($v === null || $v === '' || $v === []) {
            return 0;
        }
        if (is_array($v)) {
            // 可能是 [{text: '2026-10-12'}] 形式
            $first = reset($v);
            if (is_array($first)) {
                if (isset($first['text'])) { return self::toTimestamp($first['text']); }
                if (isset($first['value'])) { return self::toTimestamp($first['value']); }
                return 0;
            }
            return self::toTimestamp($first);
        }
        if (is_numeric($v)) {
            $n = (float) $v;
            // 毫秒时间戳（13 位）→ 秒；微秒（16 位）也兼容
            if ($n > 100000000000) { $n = $n / 1000; }
            if ($n > 100000000000) { $n = $n / 1000; }
            $n = (int) $n;
            // 只接受 2000-01-01 ~ 2100 之间的时间，其余视为脏数据
            return ($n >= 946684800 && $n <= 4102444800) ? $n : 0;
        }
        $ts = strtotime((string) $v);
        if (!$ts || $ts < 946684800 || $ts > 4102444800) {
            return 0;
        }
        return $ts;
    }

    /** 老库缺 source_ref 字段时自动补上（升级用，不需要手工跑 SQL） */
    public static function ensureSchema()
    {
        static $checked = false;
        if ($checked) { return; }
        $checked = true;
        try {
            $has = (int) Db::value('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?', ['reports', 'source_ref']);
            if (!$has) {
                Db::execute('ALTER TABLE reports ADD COLUMN source_ref varchar(128) DEFAULT NULL');
                try { Db::execute('ALTER TABLE reports ADD KEY idx_source_ref (source_ref)'); } catch (Throwable $e) {}
                Logger::audit('schema_upgrade', 'reports', 0, ['added' => 'source_ref']);
            }
        } catch (Throwable $e) {
            Logger::error('自动补字段失败：' . $e->getMessage());
        }
    }

    /** 调用飞书开放接口（应用身份） */
    public static function api($method, $path, $body = null)
    {
        $t = FeishuService::tenantToken();
        if (empty($t['token'])) {
            return ['code' => -1, 'msg' => '无法获取 tenant_access_token（检查 App ID / Secret）'];
        }
        return FeishuService::request($method, $path, $body, $t['token']);
    }

    /** 本机出口 IP（配置飞书 IP 白名单时用） */
    public static function egressIp()
    {
        foreach (['https://api.ipify.org', 'https://ifconfig.me/ip', 'https://ipinfo.io/ip'] as $url) {
            $ch = @curl_init($url);
            if (!$ch) { continue; }
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, 6);
            $ip = trim((string) curl_exec($ch));
            curl_close($ch);
            if ($ip !== '' && preg_match('/^[0-9a-fA-F:.]{7,45}$/', $ip)) {
                return $ip;
            }
        }
        return isset($_SERVER['SERVER_ADDR']) ? (string) $_SERVER['SERVER_ADDR'] : '未知';
    }

    /** 测试连通性：读取多维表格信息 */
    public static function ping()
    {
        $cfg = self::cfg();
        $r = self::api('GET', '/bitable/v1/apps/' . urlencode($cfg['app_token']));
        $code = isset($r['code']) ? (int) $r['code'] : -1;
        $msg = isset($r['msg']) ? (string) $r['msg'] : '';
        if ($code === 0) {
            $name = isset($r['data']['app']['name']) ? $r['data']['app']['name'] : '';
            return ['ok' => true, 'msg' => '✅ 连接成功，多维表格：' . $name . '（' . $cfg['app_token'] . '）'];
        }
        $hint = '';
        if ($code === 99991401 || strpos($msg, 'ip') !== false && strpos($msg, 'denied') !== false) {
            $hint = '【原因】飞书应用设置了 IP 白名单，当前服务器出口 IP 不在名单里。请到飞书开发者后台 → 应用 → 安全设置 → IP 白名单，把本机出口 IP（' . self::egressIp() . '）加进去，或清空白名单。';
        } elseif ($code === 99991672 || strpos($msg, 'scopes is required') !== false) {
            $hint = '【原因】应用还没开通多维表格权限。请到飞书开发者后台 → 权限管理，开通 bitable:app:readonly（只读即可），然后创建版本 → 发布 → 管理员审批。';
        } elseif ($code === 1254005 || $code === 1254006 || strpos($msg, 'permission') !== false) {
            $hint = '【原因】应用没有该多维表格的权限。请在该多维表格右上角「分享」里，把应用（机器人）添加为协作者，或在开发者后台开通 bitable 相关权限。';
        }
        return ['ok' => false, 'msg' => '❌ 连接失败 code=' . $code . ' ' . $msg . ($hint !== '' ? '；' . $hint : '')];
    }

    /** 分页拉取全部记录 */
    public static function fetchAll($tableId, $max = 8000, $sortField = '日期', $stopBefore = 0)
    {
        $cfg = self::cfg();
        $out = [];
        $pageToken = '';
        $guard = 0;
        while ($guard++ < 40 && count($out) < $max) {
            $path = '/bitable/v1/apps/' . urlencode($cfg['app_token']) . '/tables/' . urlencode($tableId) . '/records/search?page_size=500'
                . ($pageToken !== '' ? '&page_token=' . urlencode($pageToken) : '');
            $body = [];
            if ($sortField !== '') {
                $body['sort'] = [['field_name' => $sortField, 'desc' => true]];
            }
            $r = self::api('POST', $path, $body);
            if (!isset($r['code']) || (int) $r['code'] !== 0) {
                return ['ok' => false, 'msg' => '拉取失败：code=' . (isset($r['code']) ? $r['code'] : '?') . ' ' . (isset($r['msg']) ? $r['msg'] : ''), 'items' => $out];
            }
            $items = isset($r['data']['items']) ? $r['data']['items'] : [];
            $allOld = $items ? true : false;
            foreach ($items as $it) {
                $out[] = $it;
                if ($stopBefore > 0 && $sortField !== '') {
                    $ts = self::toTimestamp(self::pickField(isset($it['fields']) ? $it['fields'] : [], ['日期', '填报日期', 'Date']));
                    if ($ts && $ts >= $stopBefore) { $allOld = false; }
                }
            }
            // 已按日期倒序：整页都比回看窗口还旧就可以停了
            if ($stopBefore > 0 && $sortField !== '' && $allOld) { break; }
            $pageToken = isset($r['data']['page_token']) ? (string) $r['data']['page_token'] : '';
            if (!isset($r['data']['has_more']) || !$r['data']['has_more'] || $pageToken === '') { break; }
        }
        return ['ok' => true, 'msg' => '共拉取 ' . count($out) . ' 条记录', 'items' => $out];
    }

    /** 把 Base 记录（[{record_id, fields}...]）同步成周报；dryRun=true 只试算 */
    public static function syncFromRecords(array $records, $dryRun = false, $lookbackWeeks = 8)
    {
        $stat = ['groups' => 0, 'created' => 0, 'updated' => 0, 'skipped' => 0, 'entries' => 0, 'users_new' => 0, 'old' => 0, 'errors' => [], 'no_date' => 0, 'no_reporter' => 0, 'names' => [], 'weeks' => []];
        $norm = function ($s) { return preg_replace('/\\s+/u', '', (string) $s); };
        $has = function ($f, $k) { return isset($f[$k]) && $f[$k] !== null && $f[$k] !== '' && $f[$k] !== []; };
        $txt = function ($v) { return self::richText($v); };

        // 部门/用户索引
        $deptMap = [];
        foreach (Db::all('SELECT id, name FROM sys_departments') as $d) { $deptMap[$norm($d['name'])] = (int) $d['id']; }
        $userMap = [];
        foreach (Db::all('SELECT * FROM sys_users') as $u) { $userMap[$norm($u['name'])] = $u; }
        $periods = [];
        foreach (Db::all('SELECT * FROM periods WHERE type_id = 2') as $p) { $periods[$p['name']] = $p; }
        $tplDefault = (int) Db::value('SELECT id FROM form_templates WHERE is_default = 1 ORDER BY id LIMIT 1');

        // 按 姓名 + ISO 周 归并
        $groups = [];
        $cutoff = strtotime('-' . (int) $lookbackWeeks . ' weeks');
        foreach ($records as $rec) {
            $f = isset($rec['fields']) ? $rec['fields'] : [];
            $rid = isset($rec['record_id']) ? (string) $rec['record_id'] : '';
            $dateVal = self::pickField($f, ['日期', '填报日期', 'Date']);
            $reporter = self::pickField($f, ['汇报人', '姓名', '填报人']);
            if ($dateVal === null) { $stat['no_date']++; continue; }
            if ($reporter === null) { $stat['no_reporter']++; continue; }
            // 汇报人可能是「人员」类型：[{name, id, en_name, ...}]；取出姓名和 open_id
            $repOpenId = '';
            $repName = '';
            if (is_array($reporter)) {
                $first = isset($reporter[0]) && is_array($reporter[0]) ? $reporter[0] : null;
                if ($first !== null) {
                    $repOpenId = isset($first['id']) ? (string) $first['id'] : '';
                    $repName = isset($first['name']) ? (string) $first['name'] : (isset($first['en_name']) ? (string) $first['en_name'] : '');
                    if ($repName === '' && isset($first['text'])) { $repName = (string) $first['text']; }
                } else {
                    $repName = self::fieldText($reporter);
                }
            } else {
                $repName = (string) $reporter;
            }
            $name = $norm($repName);
            if ($name === '') { continue; }
            $ts = self::toTimestamp($dateVal);
            if (!$ts) { continue; }
            if ($ts < $cutoff) { $stat['old']++; continue; }
            $stat['names'][$name] = 1;
            $stat['weeks'][date('o', $ts) . '年第' . (int) date('W', $ts) . '周'] = 1;
            $key = $name . '|' . date('o-W', $ts);
            $groups[$key]['name'] = $name;
            $groups[$key]['ts'] = max(isset($groups[$key]['ts']) ? $groups[$key]['ts'] : 0, $ts);
            $groups[$key]['items'][] = ['rid' => $rid, 'ts' => $ts, 'f' => $f];
        }
        $stat['groups'] = count($groups);

        foreach ($groups as $key => $g) {
            $name = $g['name'];
            $ts = $g['ts'];
            $weekName = date('o', $ts) . '年第' . (int) date('W', $ts) . '周';
            if (!isset($periods[$weekName])) {
                $monday = date('Y-m-d', strtotime('monday this week', $ts));
                $sunday = date('Y-m-d', strtotime($monday . ' +6 days'));
                // 注意：periods 的 year / seq_no 是 NOT NULL，必须一起写（否则报 1364 Field 'year' doesn't have a default value）
                $isoYear = (int) date('o', $ts);
                $isoWeek = (int) date('W', $ts);
                // 同一年同一周的周期若已存在则复用（避免 uk_period 唯一键冲突）
                $existPid = Db::value('SELECT id FROM periods WHERE type_id = 2 AND year = ? AND seq_no = ?', [$isoYear, $isoWeek]);
                if ($existPid) {
                    $pid = (int) $existPid;
                } else {
                    $pid = Db::insert('periods', [
                        'type_id'    => 2,
                        'year'       => $isoYear,
                        'seq_no'     => $isoWeek,
                        'name'       => $weekName,
                        'start_date' => $monday,
                        'end_date'   => $sunday,
                        'deadline'   => date('Y-m-d 23:59:00', strtotime($monday . ' +4 days')),
                        'status'     => 1,
                    ]);
                }
                $periods[$weekName] = Db::one('SELECT * FROM periods WHERE id = ?', [$pid]);
            }
            $period = $periods[$weekName];
            // 先按飞书 open_id 匹配（最可靠，不受姓名空格影响），再按姓名
            $user = null;
            if ($repOpenId !== '' && isset($userByOpenId[$repOpenId])) { $user = $userByOpenId[$repOpenId]; }
            if (!$user && isset($userMap[$name])) { $user = $userMap[$name]; }
            if ($user && $repOpenId !== '' && empty($user['feishu_open_id']) && !$dryRun) {
                Db::execute('UPDATE sys_users SET feishu_open_id = ? WHERE id = ?', [$repOpenId, (int) $user['id']]);
                $user['feishu_open_id'] = $repOpenId;
                $userByOpenId[$repOpenId] = $user;
            }
            if (!$user) {
                if ($dryRun) {
                    $user = ['id' => 0, 'name' => $name, 'dept_id' => 0, 'level_id' => 1];
                } else {
                    $deptName = '';
                    foreach ($g['items'] as $it) {
                        $deptRaw = self::pickField($it['f'], ['部门', '所属部门']);
                        if ($deptRaw !== null) { $deptName = $norm(self::richText($deptRaw)); break; }
                    }
                    $deptId = isset($deptMap[$deptName]) ? $deptMap[$deptName] : 0;
                    if (!$deptId && $deptName !== '') {
                        // 名字对不上时用「别名」匹配（如 旅投公司 → 示例子公司）
                        $local = OrgService::findDeptByName($deptName);
                        if ($local) { $deptId = (int) $local['id']; }
                    }
                    $uid = Db::insert('sys_users', ['username' => $name, 'password_hash' => password_hash(setting('default_password', 'ChangeMe@2026'), PASSWORD_DEFAULT), 'name' => $name, 'dept_id' => $deptId, 'level_id' => 1, 'status' => 1, 'need_report' => 1, 'is_admin' => 0]);
                    $user = Db::one('SELECT * FROM sys_users WHERE id = ?', [$uid]);
                    $userMap[$name] = $user;
                    $stat['users_new']++;
                }
            }
            $refs = [];
            foreach ($g['items'] as $it) { if ($it['rid'] !== '') { $refs[] = $it['rid']; } }
            $sourceRef = 'base:' . ($refs ? $refs[0] : md5($key));

            $existing = null;
            if ($refs) {
                $in = implode(',', array_fill(0, count($refs), '?'));
                $existing = Db::one('SELECT * FROM reports WHERE source_ref IN (' . $in . ') LIMIT 1', $refs);
            }
            if (!$existing && (int) $user['id'] > 0) {
                $existing = Db::one('SELECT * FROM reports WHERE user_id = ? AND period_id = ? AND type_id = 2 LIMIT 1', [(int) $user['id'], (int) $period['id']]);
            }
            // 数字字段取最大值
            $num = ['play_count' => null, 'publish_count' => null, 'sales_amount' => null];
            $map = ['play_count' => '本周播放量', 'publish_count' => '发布条数', 'sales_amount' => '本周销量金额'];
            foreach ($g['items'] as $it) {
                foreach ($map as $k => $label) {
                    if ($has($it['f'], $label) && is_numeric($it['f'][$label])) {
                        $v = (float) $it['f'][$label];
                        if ($num[$k] === null || $v > $num[$k]) { $num[$k] = $v; }
                    }
                }
            }
            $values = [];
            foreach ($num as $k => $v) { if ($v !== null) { $values[$k] = ($v == (int) $v) ? (string) (int) $v : (string) $v; } }

            if ($dryRun) {
                if ($existing) { $stat['updated']++; } else { $stat['created']++; }
                continue;
            }

            $deptId = (int) $user['dept_id'];
            $tpl = ReportService::templateFor(2, $deptId, (int) $user['level_id']);
            $tplId = $tpl ? (int) $tpl['id'] : $tplDefault;
            $submitted = date('Y-m-d 18:00:00', $ts);
            $data = [
                'template_id'  => $tplId,
                'status'       => 'archived',
                'title'        => $user['name'] . '的' . $period['name'] . '工作汇报',
                'values_json'  => json_encode($values, JSON_UNESCAPED_UNICODE),
                'submitted_at' => $submitted,
                'deadline'     => $period['deadline'],
                'source_ref'   => $sourceRef,
                'snapshot_json' => json_encode(['dept_id' => $deptId, 'dept_name' => OrgService::deptName($deptId), 'level_id' => (int) $user['level_id'], 'level_name' => OrgService::levelName((int) $user['level_id']), 'imported_from' => 'feishu_base', 'imported_at' => date('Y-m-d H:i:s')], JSON_UNESCAPED_UNICODE),
            ];
            if ($existing) {
                Db::update('reports', $data, 'id = ?', [(int) $existing['id']]);
                $rid = (int) $existing['id'];
                Db::execute('DELETE FROM report_entries WHERE report_id = ?', [$rid]);
                $stat['updated']++;
            } else {
                $data['period_id'] = (int) $period['id'];
                $data['type_id'] = 2;
                $data['user_id'] = (int) $user['id'];
                $data['is_late'] = 0;
                $rid = Db::insert('reports', $data);
                $stat['created']++;
            }
            $sort = ['block_done' => 0, 'block_extra' => 0, 'block_next' => 0];
            foreach ($g['items'] as $it) {
                $fr = $it['f'];
                $add = function ($block, array $vals) use ($rid, &$sort, &$stat) {
                    $clean = [];
                    foreach ($vals as $k => $v) { if ($v !== '' && $v !== null) { $clean[$k] = $v; } }
                    $keep = false;
                    foreach ($clean as $k => $v) { if (strpos($k, 'category') === false && trim((string) $v) !== '') { $keep = true; } }
                    if (!$keep) { return; }
                    $sort[$block]++;
                    Db::insert('report_entries', ['report_id' => $rid, 'block_type' => $block, 'field_values_json' => json_encode($clean, JSON_UNESCAPED_UNICODE), 'sort_no' => $sort[$block]]);
                    $stat['entries']++;
                };
                if ($has($fr, '工作内容') || $has($fr, '具体完成情况')) {
                    $add('block_done', ['work_content' => $txt(isset($fr['工作内容']) ? $fr['工作内容'] : ''), 'work_result' => $txt(isset($fr['具体完成情况']) ? $fr['具体完成情况'] : '')]);
                }
                if ($has($fr, '工作计划') || $has($fr, '预计完成情况')) {
                    $add('block_next', ['next_plan' => $txt(isset($fr['工作计划']) ? $fr['工作计划'] : ''), 'next_expect' => $txt(isset($fr['预计完成情况']) ? $fr['预计完成情况'] : '')]);
                }
                if ($has($fr, '计划外工作') || $has($fr, '完成情况')) {
                    $add('block_extra', ['extra_content' => $txt(isset($fr['计划外工作']) ? $fr['计划外工作'] : ''), 'extra_result' => $txt(isset($fr['完成情况']) ? $fr['完成情况'] : '')]);
                }
            }
        }
        return $stat;
    }

    /** 拉取并同步周报 */
    public static function syncWeekly($dryRun = false)
    {
        self::ensureSchema();
        $cfg = self::cfg();
        $stopBefore = strtotime('-' . ((int) $cfg['lookback'] + 2) . ' weeks');
        $pull = self::fetchAll($cfg['table_weekly'], 8000, '日期', $stopBefore);
        if (!$pull['ok']) {
            self::log('weekly', false, 0, 0, 0, ['error' => $pull['msg']]);
            return ['ok' => false, 'msg' => $pull['msg']];
        }
        Db::execute('START TRANSACTION');
        try {
            $stat = self::syncFromRecords($pull['items'], $dryRun, (int) $cfg['lookback']);
            if ($dryRun) { Db::execute('ROLLBACK'); } else { Db::execute('COMMIT'); }
        } catch (\Throwable $e) {
            Db::execute('ROLLBACK');
            self::log('weekly', false, 0, 0, 0, ['error' => $e->getMessage()]);
            return ['ok' => false, 'msg' => '同步失败：' . $e->getMessage()];
        }
        $diag = '；读取到汇报人 ' . count($stat['names']) . ' 个、涉及周次 ' . count($stat['weeks']) . ' 个；缺日期跳过 ' . (int) $stat['no_date'] . ' 条、缺汇报人跳过 ' . (int) $stat['no_reporter'] . ' 条';
        if (!empty($stat['names'])) {
            $diag .= '；汇报人名单：' . implode('、', array_slice(array_keys($stat['names']), 0, 40));
        }
        $msg = ($dryRun ? '【试算】' : '【已同步】') . '多维表格 ' . count($pull['items']) . ' 条记录 → 归并 ' . $stat['groups'] . ' 组；新增报告 ' . $stat['created'] . ' 份、更新 ' . $stat['updated'] . ' 份、明细 ' . $stat['entries'] . ' 条；新增人员 ' . $stat['users_new'] . ' 人；忽略较早记录 ' . $stat['old'] . ' 条';
        $msg .= $diag;   // 诊断信息：读到了哪些汇报人 / 哪些周次 / 缺字段跳过了多少
        if (!$dryRun) { self::log('weekly', true, count($pull['items']), $stat['created'] + $stat['updated'], 0, $stat); }
        return ['ok' => true, 'msg' => $msg, 'stat' => $stat];
    }

    /** 拉取并同步团队成员 */
    public static function syncMembers($dryRun = false)
    {
        self::ensureSchema();
        OrgService::ensureTypeColumn();
        $cfg = self::cfg();
        $pull = self::fetchAll($cfg['table_members'], 1000, '');
        if (!$pull['ok']) {
            self::log('members', false, 0, 0, 0, ['error' => $pull['msg']]);
            return ['ok' => false, 'msg' => $pull['msg']];
        }
        $norm = function ($s) { return preg_replace('/\\s+/u', '', (string) $s); };
        $levelOf = ['副总经理' => 4, '总经理' => 5, '经理' => 3, '部长' => 3, '专员' => 1, '借调' => 1, '员工' => 1];
        $deptMap = [];
        foreach (Db::all('SELECT id, name FROM sys_departments') as $d) { $deptMap[$norm($d['name'])] = (int) $d['id']; }
        $created = 0; $updated = 0;
        foreach ($pull['items'] as $rec) {
            $f = isset($rec['fields']) ? $rec['fields'] : [];
            $name = $norm(self::fieldText(self::pickField($f, ['成员名', '姓名', '名字', '成员', '汇报人', 'Name', 'name'])));
            if ($name === '') { continue; }
            $deptName = $norm(self::fieldText(self::pickField($f, ['部门', '所属部门', 'Dept'])));
            $pos = $norm(self::fieldText(self::pickField($f, ['岗位', '职位', '职务', 'Position'])));
            $openId = '';
            $openRaw = self::pickField($f, ['申请人', '成员名', '飞书', 'open_id', 'OpenID', '账号']);
            if (is_array($openRaw) && isset($openRaw[0]['id'])) { $openId = $openRaw[0]['id']; }
            elseif (is_string($openRaw) && strpos($openRaw, 'ou_') === 0) { $openId = $openRaw; }
            $deptId = isset($deptMap[$deptName]) ? $deptMap[$deptName] : 0;
            if (!$deptId && $deptName !== '') {
                $local = OrgService::findDeptByName($deptName);
                if ($local) { $deptId = (int) $local['id']; }
            }
            $data = ['name' => $name, 'dept_id' => $deptId, 'level_id' => isset($levelOf[$pos]) ? $levelOf[$pos] : 1, 'position' => $pos, 'status' => 1, 'need_report' => 1];
            if ($openId !== '') { $data['feishu_open_id'] = $openId; }
            $exists = Db::one('SELECT id, dept_id FROM sys_users WHERE name = ? ORDER BY id LIMIT 1', [$name]);
            if ($exists) {
                if ($dryRun) { $updated++; continue; }
                Db::update('sys_users', $data, 'id = ?', [(int) $exists['id']]);
                $updated++;
            } else {
                if ($dryRun) { $created++; continue; }
                $data['username'] = $name;
                $data['password_hash'] = password_hash(setting('default_password', 'ChangeMe@2026'), PASSWORD_DEFAULT);
                $data['is_admin'] = 0;
                Db::insert('sys_users', $data);
                $created++;
            }
        }
        $msg = ($dryRun ? '【试算】' : '【已同步】') . '团队成员 ' . count($pull['items']) . ' 条 → 新增 ' . $created . ' 人、更新 ' . $updated . ' 人';
        if (!$dryRun) { self::log('members', true, count($pull['items']), $created + $updated, 0, ['created' => $created, 'updated' => $updated]); }
        return ['ok' => true, 'msg' => $msg];
    }

    /** 同步记录 */
    public static function log($type, $ok, $total, $okRows, $failRows, array $json)
    {
        try {
            Db::insert('import_batches', [
                'file_name'  => '[飞书多维表格] ' . $type,
                'total_rows' => (int) $total,
                'ok_rows'    => (int) $okRows,
                'fail_rows'  => (int) $failRows,
                'status'     => $ok ? 'success' : 'failed',
                'operator_id' => 0,
                'log_json'   => json_encode($json, JSON_UNESCAPED_UNICODE),
            ]);
        } catch (\Throwable $e) {
            Logger::error('同步日志写入失败：' . $e->getMessage());
        }
    }

    public static function logs($limit = 20)
    {
        return Db::all("SELECT * FROM import_batches WHERE file_name LIKE '[飞书多维表格]%' ORDER BY id DESC LIMIT " . (int) $limit);
    }

    public static function lastSync()
    {
        $row = Db::one("SELECT created_at FROM import_batches WHERE file_name LIKE '[飞书多维表格]%' AND status = 'success' ORDER BY id DESC LIMIT 1");
        return $row ? $row['created_at'] : '';
    }
}