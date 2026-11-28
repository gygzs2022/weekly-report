<?php
function config($key = null, $default = null)
{
    $cfg = isset($GLOBALS['__config']) ? $GLOBALS['__config'] : [];
    if ($key === null) {
        return $cfg;
    }
    $node = $cfg;
    foreach (explode('.', $key) as $seg) {
        if (is_array($node) && array_key_exists($seg, $node)) {
            $node = $node[$seg];
        } else {
            return $default;
        }
    }
    return $node;
}

function e($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function base_url($path = '')
{
    $dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    return $dir . '/' . ltrim($path, '/');
}

function url($module = 'home', $action = 'index', array $params = [])
{
    $query = array_merge(['m' => $module, 'a' => $action], $params);
    return 'index.php?' . http_build_query($query);
}

/** 当前后台页面（保留筛选条件）的地址，可覆盖/追加参数 */
/** 备份文件大小可读化 */
function db_size($bytes)
{
    return \App\Services\DbService::humanSize($bytes);
}
/** 未读站内通知数量 */
/** 组织节点类型名称：group/company/dept → 集团/公司/部门 */
/**
 * 把一段文本拆成「条目数组」：去掉原有编号（1. 1、 一、 ① - * 等）和空行
 */
/** 大项库的排序号（名称 → sort_no） */
function work_category_order()
{
    static $order = null;
    if ($order === null) {
        $order = [];
        try {
            $i = 1;
            foreach (\App\Core\Db::all('SELECT name FROM works WHERE status = 1 ORDER BY sort_no ASC, id ASC') as $w) {
                $n = mb_strtolower(trim((string) $w['name']));
                if ($n !== '' && !isset($order[$n])) { $order[$n] = $i; }
                $i++;
            }
        } catch (\Throwable $e) { $order = []; }
    }
    return $order;
}

/** 按「工作大项库」里设置的顺序给分组排序（库里没有的排最后，保持原相对顺序） */
function sort_groups_by_library(array $groups)
{
    $order = work_category_order();
    if (!$order || count($groups) < 2) { return $groups; }
    $decorated = [];
    foreach ($groups as $i => $g) {
        $key = mb_strtolower(trim((string) (isset($g['cat']) ? $g['cat'] : '')));
        $decorated[] = ['k' => isset($order[$key]) ? $order[$key] : PHP_INT_MAX, 'i' => $i, 'g' => $g];
    }
    usort($decorated, function ($a, $b) {
        if ($a['k'] === $b['k']) { return $a['i'] <=> $b['i']; }
        return $a['k'] <=> $b['k'];
    });
    $out = [];
    foreach ($decorated as $d) { $out[] = $d['g']; }
    return $out;
}
function split_items($text)
{
    $text = str_replace(["\r\n", "\r"], "\n", (string) $text);
    $out = [];
    foreach (explode("\n", $text) as $line) {
        $line = trim($line);
        if ($line === '') { continue; }
        // 去掉行首编号/项目符号
        $line = preg_replace('/^[\s\x{3000}]*(\(\d+\)|\（\d+\）|\d+[\.、,，:：\)\）]|[一二三四五六七八九十]+[、\.]|[①-⑳]|[\-\*·•●○■□▶►]+)\s*/u', '', $line);
        $line = trim($line);
        if ($line === '') { continue; }
        $out[] = $line;
    }
    return $out;
}

/** 把内容按顺序编号成 HTML（1、2、3…），用于表格合并显示 */
function numbered_html($text, $start = 1)
{
    $items = split_items($text);
    if (!$items) { return ''; }
    $lines = [];
    $n = (int) $start;
    foreach ($items as $it) {
        $lines[] = $n . '、' . e($it);
        $n++;
    }
    return implode('<br>', $lines);
}

/** 一组行合并后的「编号内容 + 编号完成情况」，返回 [内容HTML, 完成情况HTML, 条数] */
function merge_group_lines(array $rows, $contentKey, $resultKey, $start = 1)
{
    $contents = [];
    $results = [];
    foreach ($rows as $row) {
        $vals = isset($row['values']) ? $row['values'] : [];
        $c = isset($vals[$contentKey]) ? $vals[$contentKey] : '';
        $r = isset($vals[$resultKey]) ? $vals[$resultKey] : '';
        foreach (split_items($c) as $x) { $contents[] = $x; }
        foreach (split_items($r) as $x) { $results[] = $x; }
    }
    $cHtml = [];
    $n = (int) $start;
    foreach ($contents as $x) { $cHtml[] = $n . '、' . e($x); $n++; }
    $rHtml = [];
    $i = (int) $start;
    foreach ($results as $x) { $rHtml[] = $i . '、' . e($x); $i++; }
    return [implode('<br>', $cHtml), implode('<br>', $rHtml), count($contents)];
}
/** 工作大项库里的名称（缓存，按小写归一） */
function work_category_names()
{
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        try {
            foreach (\App\Core\Db::all('SELECT name FROM works WHERE status = 1') as $w) {
                $n = mb_strtolower(trim((string) $w['name']));
                if ($n !== '') { $cache[$n] = 1; }
            }
        } catch (\Throwable $e) { $cache = []; }
    }
    return $cache;
}

/**
 * 「具体完成情况」这一列填的是「状态」还是「正文内容」？
 * 实测：94% 的历史数据这里填的是正文（多行/较长），只有 6% 填的是「完成」「已报」这类短状态。
 */
function is_status_text($text)
{
    $t = trim((string) $text);
    if ($t === '') { return true; }
    if (strpos($t, "\n") !== false) { return false; }
    return mb_strlen($t) <= 8;
}

/**
 * 这个值是不是「工作大项」：以工作框架库为准（辅助判断）
 */
function is_work_category($text)
{
    $t = mb_strtolower(trim((string) $text));
    if ($t === '') { return false; }
    $cats = work_category_names();
    if (!$cats) { return false; }   // 大项库为空 → 不做推断
    if (isset($cats[$t])) { return true; }
    foreach ($cats as $name => $_) {
        if (mb_strlen($name) >= 2 && mb_strpos($t, $name) !== false) { return true; }
    }
    return false;
}

/**
 * 归一化一行公文数据：[大项, 内容, 完成情况]
 * 兼容历史数据/多维表格里「工作内容」列其实填的是大项、真正内容写在「具体完成情况」列的情况。
 */
function doc_row_parts(array $vals, $catKey, $contentKey, $resultKey)
{
    $cat = $catKey !== null && isset($vals[$catKey]) ? trim((string) $vals[$catKey]) : '';
    $c   = $contentKey !== null && isset($vals[$contentKey]) ? trim((string) $vals[$contentKey]) : '';
    $r   = $resultKey !== null && isset($vals[$resultKey]) ? trim((string) $vals[$resultKey]) : '';
    // 严格按字段显示：谁填在哪一列就显示在哪一列（不再把内容列的值挪到大项列，避免列错位）
    return [$cat, $c, $r];
}

/** 把一组已归一化的行合并成编号 HTML，返回 [大项, 内容HTML, 完成情况HTML] */
function doc_group_html(array $rowsNormalized)
{
    $cat = '';
    $items = [];
    $results = [];
    foreach ($rowsNormalized as $row) {
        if ($cat === '' && $row[0] !== '') { $cat = $row[0]; }
        foreach (split_items($row[1]) as $x) { $items[] = $x; }
        foreach (split_items($row[2]) as $x) { $results[] = $x; }
    }
    // 不再自动编号；内容列去掉重复项（同一大项合并后只显示一次），完成情况列保留全部
    $cHtml = [];
    foreach (array_values(array_unique($items)) as $x) { $cHtml[] = e($x); }
    $rHtml = [];
    foreach ($results as $x) { $rHtml[] = e($x); }
    return [$cat, implode('<br>', $cHtml), implode('<br>', $rHtml)];
}
/** 部门所属的公司/集团名（用于「部门」列显示层级） */
function org_company_name($deptId)
{
    $deptId = (int) $deptId;
    if ($deptId <= 0) { return ''; }
    try {
        $all = \App\Services\OrgService::allDepts();
    } catch (\Throwable $e) { return ''; }
    $byId = [];
    foreach ($all as $d) { $byId[(int) $d['id']] = $d; }
    if (!isset($byId[$deptId])) { return ''; }
    // 先找最近的「公司」祖先
    $cur = $byId[$deptId]; $guard = 0; $top = null;
    while ($guard++ < 30) {
        $t = \App\Services\OrgService::nodeType($cur);
        if ($t === 'company' && (int) $cur['id'] !== $deptId) { return (string) $cur['name']; }
        $top = $cur;
        $pid = (int) $cur['parent_id'];
        if ($pid <= 0 || !isset($byId[$pid])) { break; }
        $cur = $byId[$pid];
    }
    // 没有公司节点：退回最顶层的祖先（集团）
    if ($top && (int) $top['id'] === $deptId) {
        // 本节点就是顶层：返回它自己（如「示例集团有限公司」下面的部门由上面循环处理）
        $t0 = \App\Services\OrgService::nodeType($byId[$deptId]);
        return $t0 === 'company' ? (string) $byId[$deptId]['name'] : '';
    }
    // 找到最顶层祖先
    $cur2 = $byId[$deptId]; $guard = 0; $rootId = $deptId;
    while ($guard++ < 30) {
        $pid = (int) $cur2['parent_id'];
        if ($pid <= 0 || !isset($byId[$pid])) { break; }
        $cur2 = $byId[$pid]; $rootId = (int) $cur2['id'];
    }
    return $rootId !== $deptId ? (string) $cur2['name'] : '';
}
/** 把值安全地嵌入 JS 上下文（单引号字符串 / onclick / confirm），防止 XSS */
function js_encode($value)
{
    return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
}

/** 跳转目标是否本站（防开放重定向）：只允许相对入口或同域 */
/** 把字符串安全嵌入 JS 单引号字符串内（不额外加引号），防 XSS */
function js_string($value)
{
    $s = (string) $value;
    return str_replace(['\\', "'", '<', '>', '&', "\r", "\n"], ['\\\\', "\\'", '\\x3C', '\\x3E', '\\x26', '\\r', '\\n'], $s);
}
function is_local_url($u)
{
    $u = trim((string) $u);
    if ($u === '' || $u === '#') { return false; }
    if (preg_match('#^(https?://|//)#i', $u)) {
        $host = isset($_SERVER['HTTP_HOST']) ? (string) $_SERVER['HTTP_HOST'] : '';
        if ($host === '') { return false; }
        $p = parse_url($u);
        return isset($p['host']) && $p['host'] === $host;
    }
    // 相对路径：只允许本站入口或站内路径
    $first = $u[0];
    if ($first === '/') { return true; }
    return strpos($u, 'index.php') === 0 || strpos($u, 'admin.php') === 0 || strpos($u, 'cron.php') === 0;
}

/** 安全的跳转目标：非站内就退回默认地址 */
function safe_url($u, $fallback)
{
    return is_local_url($u) ? $u : $fallback;
}
function org_node_type_name($type)
{
    return \App\Services\OrgService::nodeTypeName($type);
}
function unread_notice_count()
{
    if (!\App\Core\Auth::check()) {
        return 0;
    }
    return (int) \App\Core\Db::value('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0', [(int) \App\Core\Auth::id()]);
}
function admin_self_url(array $extra = [])
{
    $route = isset($GLOBALS['__admin_route']) ? $GLOBALS['__admin_route'] : ['m' => 'home', 'a' => 'index'];
    $qs = $_GET;
    unset($qs['m'], $qs['a']);
    foreach ($extra as $k => $v) {
        if ($v === null) { unset($qs[$k]); } else { $qs[$k] = $v; }
    }
    return 'admin.php?' . http_build_query(array_merge(['m' => $route['m'], 'a' => $route['a']], $qs));
}

function admin_url($module = 'home', $action = 'index', array $params = [])
{
    $query = array_merge(['m' => $module, 'a' => $action], $params);
    return 'admin.php?' . http_build_query($query);
}

function redirect($to)
{
    header('Location: ' . $to);
    exit;
}

function can($perm)
{
    if (!IS_INSTALLED) {
        return false;
    }
    return App\Core\Perms::has($perm);
}

function auth_is_admin()
{
    return App\Core\Auth::check() && App\Core\Auth::isAdmin();
}

function can_manage_works()
{
    return App\Core\Auth::check() && App\Core\Perms::canManageWorks(App\Core\Auth::id());
}

function role_perm_count($roleId)
{
    return count(App\Core\Perms::rolePerms($roleId));
}

function pending_approval_count()
{
    static $count = null;
    if ($count === null) {
        $count = 0;
        if (App\Core\Auth::check()) {
            $count = (int) App\Core\Db::value("SELECT COUNT(*) FROM reports WHERE approver_id = ? AND status = 'submitted'", [App\Core\Auth::id()]);
        }
    }
    return $count;
}

function feishu_enabled()
{
    return App\Services\FeishuService::enabled();
}

/** 当前请求自动识别出的网站地址（如 https://your-domain.example.com 或 http://127.0.0.1:8080） */
function detected_base_url()
{
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string) $_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https')
        || (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443);
    $scheme = $https ? 'https' : 'http';
    // CLI（定时任务）或异常入口没有 Host：返回空，交给 site_url 设置兜底，绝不拼出 localhost
    $host = (isset($_SERVER['HTTP_HOST']) && $_SERVER['HTTP_HOST'] !== '') ? $_SERVER['HTTP_HOST'] : '';
    if ($host === '') { return ''; }
    $script = isset($_SERVER['SCRIPT_NAME']) ? str_replace('\\', '/', (string) $_SERVER['SCRIPT_NAME']) : '';
    // CLI / 非正常入口时不要拼出怪异路径；Windows 下 dirname 会返回反斜杠，一并规范化
    $dir = ($script !== '' && $script[0] === '/') ? str_replace('\\', '/', dirname($script)) : '';
    $dir = rtrim($dir, '/');
    if ($dir === '.' || $dir === '/') {
        $dir = '';
    }
    return $scheme . '://' . $host . $dir;
}

/** 系统设置里填的网站地址；留空则用自动识别的 */
function site_base_url()
{
    $set = trim((string) setting('site_url', ''));
    if ($set !== '') {
        if (!preg_match('#^https?://#i', $set)) {
            $auto = detected_base_url();
            $scheme = strpos($auto, 'https://') === 0 ? 'https' : 'http';
            $set = $scheme . '://' . $set;
        }
        return rtrim($set, '/');
    }
    $auto = detected_base_url();
    // 自动识别的地址若为 localhost/127.0.0.1（CLI 定时任务、内网访问），对外链接一律不要用
    if ($auto === '' || preg_match('#^https?://(localhost|127\.0\.0\.1|0\.0\.0\.0)(:|/|$)#i', $auto)) {
        return '';
    }
    return $auto;
}

/** 拼一个完整地址（对外展示、飞书回调、消息里的链接） */
function abs_url($module = 'home', $action = 'index', array $params = [])
{
    return site_base_url() . '/index.php?' . http_build_query(array_merge(['m' => $module, 'a' => $action], $params));
}


function metric_format($value, $metric)
{
    return App\Services\MetricService::format($value, $metric);
}

function report_blocks($templateId)
{
    $tree = App\Services\FormService::fieldTree((int) $templateId);
    $out = [];
    foreach ($tree as $f) {
        if ($f['field_type'] === 'table') {
            $out[] = $f;
        }
    }
    return $out;
}

function report_owner_name($reportId)
{
    $uid = App\Core\Db::value('SELECT user_id FROM reports WHERE id = ?', [(int) $reportId]);
    return $uid ? user_name($uid) : '';
}

function dept_name($id)
{
    return App\Services\OrgService::deptName($id);
}

function level_name($id)
{
    return App\Services\OrgService::levelName($id);
}

function user_name($id)
{
    return App\Services\OrgService::userName($id);
}

function report_status_label($status)
{
    $map = [
        'draft' => '草稿',
        'submitted' => '待审批',
        'approved' => '已通过',
        'rejected' => '已退回',
        'archived' => '历史导入',
    ];
    return isset($map[$status]) ? $map[$status] : $status;
}

function report_status_badge($status)
{
    $cls = [
        'draft' => 'badge-gray',
        'submitted' => 'badge-blue',
        'approved' => 'badge-green',
        'rejected' => 'badge-red',
        'archived' => 'badge-gray',
    ];
    return '<span class="badge ' . (isset($cls[$status]) ? $cls[$status] : 'badge-gray') . '">' . e(report_status_label($status)) . '</span>';
}

function period_status($period)
{
    return App\Services\PeriodService::displayStatus($period);
}

function setting($key, $default = null)
{
    if (!IS_INSTALLED) {
        return $default;
    }
    return App\Core\Settings::get($key, $default);
}

function now()
{
    return date('Y-m-d H:i:s');
}

function csrf_token()
{
    return App\Core\Csrf::token();
}

function csrf_field()
{
    return '<input type="hidden" name="_token" value="' . e(csrf_token()) . '">';
}

function old($key, $default = '')
{
    return isset($_SESSION['_old'][$key]) ? $_SESSION['_old'][$key] : $default;
}

function flash($key, $value = null)
{
    if ($value !== null) {
        $_SESSION['_flash'][$key] = $value;
        return null;
    }
    $v = isset($_SESSION['_flash'][$key]) ? $_SESSION['_flash'][$key] : null;
    unset($_SESSION['_flash'][$key]);
    return $v;
}

function avatar_color($name)
{
    $colors = ['#6366f1', '#0ea5e9', '#10b981', '#f59e0b', '#ef4444', '#8b5cf6', '#14b8a6', '#ec4899'];
    return $colors[abs(crc32((string) $name)) % count($colors)];
}