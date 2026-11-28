<?php
/**
 * 环境探针 / 系统比对
 * 未安装时可直接访问（部署前自检）；已安装后仅管理员可见。
 */
error_reporting(E_ALL);
ini_set('display_errors', '1');
@set_time_limit(120);

$BASE = dirname(__DIR__);
$configFile = $BASE . '/config/config.php';
$lockFile = __DIR__ . '/install.lock';
$installed = is_file($lockFile) || is_file($configFile);

if ($installed) {
    // 已安装：仅管理员可见，且只显示「该删了」的极简页（不再暴露服务器路径/版本/扩展等信息）
    require $BASE . '/app/bootstrap.php';
    if (!\App\Core\Auth::check() || !\App\Core\Auth::isAdmin()) {
        http_response_code(403);
        echo '<!doctype html><meta charset="utf-8"><div style="font-family:system-ui;padding:40px">';
        echo '<h2>403 无权访问</h2><p>系统已安装，环境探针仅管理员可见。</p>';
        echo '<p><a href="../index.php">去登录</a></p></div>';
        exit;
    }
    // 一键删除自己
    if (isset($_GET['del'])) {
        @unlink(__FILE__);
        header('Location: ../admin.php?m=setting&a=index');
        exit;
    }
    $tables = [];
    try {
        $pdo0 = \App\Core\Db::pdo();
        $tables = $pdo0->query('SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE()')->fetchAll(PDO::FETCH_COLUMN);
    } catch (Throwable $e) {}
    $expected = [];
    $schemaPath = $BASE . '/sql/schema.sql';
    if (is_file($schemaPath)) {
        if (preg_match_all('/CREATE TABLE IF NOT EXISTS\s+([a-z0-9_]+)/i', (string) file_get_contents($schemaPath), $mm)) {
            $expected = $mm[1];
        }
    }
    $missing = array_values(array_diff($expected, $tables));
    $extra = array_values(array_diff($tables, $expected));
    echo '<!doctype html><html lang="zh-CN"><head><meta charset="utf-8"><meta name="robots" content="noindex,nofollow">';
    echo '<title>安装已生效</title><style>body{font-family:system-ui,-apple-system,sans-serif;background:#f1f5f9;margin:0;padding:40px;color:#0f172a}';
    echo '.c{max-width:680px;margin:0 auto;background:#fff;border-radius:12px;padding:28px 32px;box-shadow:0 2px 12px rgba(0,0,0,.06)}';
    echo 'h1{font-size:22px;margin:0 0 8px}.ok{color:#16a34a}.warn{color:#b45309}.btn{display:inline-block;margin-top:16px;background:#dc2626;color:#fff;padding:10px 18px;border-radius:8px;text-decoration:none}';
    echo '.btn2{background:#e2e8f0;color:#0f172a;margin-left:8px}code{background:#f1f5f9;padding:2px 6px;border-radius:4px}</style></head><body><div class="c">';
    echo '<h1>系统已安装，这个探针文件该删了</h1>';
    echo '<p>本文件（<code>install/probe.php</code>）里有服务器环境信息，安装完成后就不需要它了，建议立即删除。</p>';
    echo '<p>数据表：共 <b>' . count($tables) . '</b> 张';
    if (!$missing && !$extra) { echo ' <span class="ok">（结构完整 ✓）</span>'; }
    else { echo ' <span class="warn">';
        if ($missing) { echo '缺少 ' . count($missing) . ' 张：' . implode('、', array_slice($missing, 0, 8)); }
        if ($extra) { echo ($missing ? '；' : '') . '多出 ' . count($extra) . ' 张'; }
        echo '</span>';
    }
    echo '</p>';
    echo '<p><a class="btn" href="?del=1" onclick="return confirm(\'确认删除 install/probe.php？\');">删除本文件（推荐）</a>';
    echo '<a class="btn btn2" href="../admin.php?m=setting&a=index">去系统设置</a></p>';
    echo '</div></body></html>';
    exit;
}

function h($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }

function dirSize($dir)
{
    $size = 0;
    if (!is_dir($dir)) { return 0; }
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) as $f) {
        $size += $f->getSize();
    }
    return $size;
}

function human($b)
{
    $b = (float) $b;
    if ($b >= 1073741824) { return round($b / 1073741824, 2) . ' GB'; }
    if ($b >= 1048576) { return round($b / 1048576, 2) . ' MB'; }
    if ($b >= 1024) { return round($b / 1024, 1) . ' KB'; }
    return round($b) . ' B';
}

/** 系统比对：要求 vs 当前 */
function cmpVersion($need, $cur)
{
    return version_compare((string) $cur, (string) $need, '>=');
}

$requires = [];
$requires[] = ['PHP 版本', '>= 7.4（推荐 8.1+）', PHP_VERSION, version_compare(PHP_VERSION, '7.4.0', '>=')];
foreach ([
    'pdo' => 'PDO 扩展（数据库）',
    'pdo_mysql' => 'pdo_mysql（MySQL 连接，必须）',
    'mbstring' => 'mbstring（中文处理，必须）',
    'json' => 'json（数据存储，必须）',
    'curl' => 'curl（飞书接口，必须）',
    'openssl' => 'openssl（https/加密）',
    'fileinfo' => 'fileinfo',
    'zip' => 'zip（可选，导入导出）',
    'gd' => 'gd（可选，验证码/缩略图）',
] as $ext => $label) {
    $requires[] = ['扩展 ' . $label, '必须安装', extension_loaded($ext) ? '已安装' : '未安装', extension_loaded($ext)];
}
foreach ([
    'file_put_contents' => '写文件',
    'json_encode' => 'JSON 编码',
    'mb_substr' => '中文字符串',
    'password_hash' => '密码加密',
    'random_bytes' => '随机数',
    'hash_equals' => '安全比较',
    'curl_init' => 'HTTP 请求',
] as $fn => $label) {
    $ok = function_exists($fn);
    $requires[] = ['函数 ' . $label, '可用', $ok ? '可用' : '被禁用', $ok];
}
$requires[] = ['内存限制', '>= 128M', ini_get('memory_limit'), (function () {
    $m = ini_get('memory_limit');
    $bytes = (int) $m * 1048576;
    if (stripos($m, 'g') !== false) { $bytes = (int) $m * 1073741824; }
    return $m === '-1' ? true : $bytes >= 134217728;
})()];
$requires[] = ['最大执行时间', '>= 60 秒', ini_get('max_execution_time') . ' 秒', (int) ini_get('max_execution_time') === 0 || (int) ini_get('max_execution_time') >= 60];
$requires[] = ['上传文件大小', '>= 8M', ini_get('upload_max_filesize'), true];
foreach (['config', 'data', 'data/logs', 'data/backups', 'install'] as $d) {
    $p = $BASE . '/' . $d;
    $ok = is_dir($p) ? is_writable($p) : false;
    $requires[] = ['目录可写 ' . $d, '需要写入权限', is_dir($p) ? ($ok ? '可写' : '不可写') : '不存在', $ok];
}
$requires[] = ['sql/schema.sql', '必须存在', is_file($BASE . '/sql/schema.sql') ? '存在' : '缺失', is_file($BASE . '/sql/schema.sql')];
$requires[] = ['时区', '建议 Asia/Shanghai', date_default_timezone_get(), true];
$requires[] = ['HTTPS', '建议开启', (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? '已开启' : '未开启', true];

$fail = 0;
foreach ($requires as $r) { if (!$r[3]) { $fail++; } }

/** 关键文件完整性 */
$keyFiles = [
    'index.php', 'admin.php', 'cron.php', 'robots.txt',
    'app/bootstrap.php', 'app/helpers.php',
    'app/Core/Db.php', 'app/Core/Auth.php', 'app/Core/Perms.php',
    'app/Services/ReportService.php', 'app/Services/NotifyService.php', 'app/Services/FeishuService.php',
    'app/Views/layouts/main.php',
    'public/assets/css/app.css', 'public/assets/js/app.js',
    'public/assets/js/pinyin-map.js', 'public/assets/js/searchable-select.js',
    'sql/schema.sql', 'install/index.php',
];

/** 数据库检测 */
$dbInfo = null;
$dbError = '';
if (is_file($configFile)) {
    $cfg = include $configFile;
    if (is_array($cfg) && isset($cfg['db'])) {
        try {
            $pdo = new PDO(
                'mysql:host=' . $cfg['db']['host'] . ';port=' . $cfg['db']['port'] . ';dbname=' . $cfg['db']['name'] . ';charset=utf8mb4',
                $cfg['db']['user'], $cfg['db']['pass'],
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5]
            );
            $tables = $pdo->query('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = ' . $pdo->quote($cfg['db']['name']))->fetchColumn();
            $size = $pdo->query('SELECT ROUND(SUM(data_length + index_length) / 1024 / 1024, 2) FROM information_schema.tables WHERE table_schema = ' . $pdo->quote($cfg['db']['name']))->fetchColumn();
            $reports = ($tables > 0) ? $pdo->query('SELECT COUNT(*) FROM reports')->fetchColumn() : 0;
            $users = ($tables > 0) ? $pdo->query('SELECT COUNT(*) FROM sys_users')->fetchColumn() : 0;
            $dbInfo = [
                'version' => $pdo->query('SELECT VERSION()')->fetchColumn(),
                'name' => $cfg['db']['name'],
                'host' => $cfg['db']['host'] . ':' . $cfg['db']['port'],
                'tables' => $tables,
                'size' => $size,
                'reports' => $reports,
                'users' => $users,
                'charset' => $pdo->query('SELECT @@character_set_database')->fetchColumn(),
            ];
        } catch (Throwable $e) {
            $dbError = $e->getMessage();
        }
    }
}

$exts = get_loaded_extensions();
sort($exts);
?>
<!doctype html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>环境探针 · 系统比对</title>
<style>
body{margin:0;background:#f5f7fb;font-family:-apple-system,"Segoe UI","Microsoft YaHei",system-ui,sans-serif;color:#1f2937}
.wrap{max-width:1080px;margin:32px auto;padding:0 16px}
.card{background:#fff;border:1px solid #e5e8ef;border-radius:14px;padding:22px 24px;margin-bottom:16px}
h1{font-size:20px;margin:0 0 6px}
h2{font-size:15px;margin:0 0 14px}
p.lead{color:#6b7280;margin:0 0 16px;font-size:13px}
table{width:100%;border-collapse:collapse;font-size:13px}
th,td{padding:8px 10px;border-bottom:1px solid #eef1f6;text-align:left}
th{background:#f8fafc;color:#64748b;font-weight:600;font-size:12px}
td.mono{font-family:Consolas,Monaco,monospace;font-size:12px;color:#334155;word-break:break-all}
.ok{color:#059669;font-weight:600}
.no{color:#dc2626;font-weight:600}
.badge{display:inline-block;padding:2px 8px;border-radius:20px;font-size:12px}
.badge-green{background:#ecfdf5;color:#059669;border:1px solid #a7f3d0}
.badge-red{background:#fef2f2;color:#dc2626;border:1px solid #fecaca}
.grid{display:grid;grid-template-columns:repeat(3,1fr);gap:12px}
.kv{background:#f8fafc;border:1px solid #eef1f6;border-radius:10px;padding:10px 12px}
.kv .k{font-size:12px;color:#64748b}
.kv .v{font-size:15px;font-weight:600;margin-top:2px;word-break:break-all}
.chips span{display:inline-block;background:#f1f5f9;border:1px solid #e2e8f0;border-radius:6px;padding:2px 8px;margin:3px 4px 0 0;font-size:12px}
a{color:#2563eb}
.btn{display:inline-flex;align-items:center;height:36px;padding:0 16px;border-radius:8px;background:#2563eb;color:#fff;text-decoration:none;font-size:14px}
.btn.ghost{background:#fff;color:#2563eb;border:1px solid #bfdbfe}
</style>
</head>
<body>
<div class="wrap">
  <div class="card">
    <h1>环境探针 · 系统比对</h1>
    <p class="lead">
      当前状态：<b><?= $installed ? '已安装' : '未安装' ?></b>
      ｜比对结果：<span class="<?= $fail === 0 ? 'ok' : 'no' ?>"><?= $fail === 0 ? '全部通过（' . count($requires) . ' 项）' : $fail . ' / ' . count($requires) . ' 项未通过' ?></span>
      ｜检测时间：<?= date('Y-m-d H:i:s') ?>
    </p>
    <a class="btn" href="index.php">返回安装向导</a>
    <a class="btn ghost" href="../index.php">进入系统</a>
  </div>

  <div class="card">
    <h2>一、系统比对（要求 vs 当前）</h2>
    <table>
      <thead><tr><th style="width:240px">检测项</th><th style="width:180px">要求</th><th>当前值</th><th style="width:80px">结果</th></tr></thead>
      <tbody>
      <?php foreach ($requires as $r): ?>
        <tr>
          <td><?= h($r[0]) ?></td>
          <td class="mono"><?= h($r[1]) ?></td>
          <td class="mono"><?= h($r[2]) ?></td>
          <td class="<?= $r[3] ? 'ok' : 'no' ?>"><?= $r[3] ? '通过' : '未通过' ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <div class="card">
    <h2>二、服务器与 PHP 环境</h2>
    <div class="grid">
      <div class="kv"><div class="k">操作系统</div><div class="v"><?= h(PHP_OS_FAMILY . ' / ' . php_uname('r')) ?></div></div>
      <div class="kv"><div class="k">Web 服务器</div><div class="v"><?= h(isset($_SERVER['SERVER_SOFTWARE']) ? $_SERVER['SERVER_SOFTWARE'] : 'CLI') ?></div></div>
      <div class="kv"><div class="k">PHP 版本</div><div class="v"><?= h(PHP_VERSION) ?>（<?= h(PHP_SAPI) ?>）</div></div>
      <div class="kv"><div class="k">站点根目录</div><div class="v mono"><?= h($BASE) ?></div></div>
      <div class="kv"><div class="k">php.ini</div><div class="v mono"><?= h(php_ini_loaded_file() ?: '未加载') ?></div></div>
      <div class="kv"><div class="k">磁盘剩余</div><div class="v"><?= h(human(@disk_free_space($BASE))) ?> / <?= h(human(@disk_total_space($BASE))) ?></div></div>
      <div class="kv"><div class="k">内存限制</div><div class="v"><?= h(ini_get('memory_limit')) ?></div></div>
      <div class="kv"><div class="k">上传限制</div><div class="v"><?= h(ini_get('upload_max_filesize')) ?> / POST <?= h(ini_get('post_max_size')) ?></div></div>
      <div class="kv"><div class="k">程序目录占用</div><div class="v"><?= h(human(dirSize($BASE . '/app') + dirSize($BASE . '/public'))) ?></div></div>
    </div>
  </div>

  <div class="card">
    <h2>三、数据库</h2>
    <?php if ($dbInfo): ?>
      <div class="grid">
        <div class="kv"><div class="k">MySQL 版本</div><div class="v"><?= h($dbInfo['version']) ?></div></div>
        <div class="kv"><div class="k">连接</div><div class="v mono"><?= h($dbInfo['host']) ?> / <?= h($dbInfo['name']) ?></div></div>
        <div class="kv"><div class="k">字符集</div><div class="v"><?= h($dbInfo['charset']) ?></div></div>
        <div class="kv"><div class="k">数据表</div><div class="v"><?= (int) $dbInfo['tables'] ?> 张</div></div>
        <div class="kv"><div class="k">数据大小</div><div class="v"><?= h($dbInfo['size']) ?> MB</div></div>
        <div class="kv"><div class="k">业务数据</div><div class="v"><?= (int) $dbInfo['users'] ?> 人 / <?= (int) $dbInfo['reports'] ?> 份报告</div></div>
      </div>
    <?php elseif ($dbError !== ''): ?>
      <p class="no">数据库连接失败：<?= h($dbError) ?></p>
    <?php else: ?>
      <p class="lead">还没有 config/config.php（系统未安装），安装完成后这里会显示数据库版本、表数量和数据量。</p>
    <?php endif; ?>
  </div>

  <div class="card">
    <h2>四、数据库结构比对（和 sql/schema.sql 对照）</h2>
    <?php
    $schemaDiff = null;
    if ($dbInfo) {
        try {
            $pdo2 = new PDO(
                'mysql:host=' . $cfg['db']['host'] . ';port=' . $cfg['db']['port'] . ';dbname=' . $cfg['db']['name'] . ';charset=utf8mb4',
                $cfg['db']['user'], $cfg['db']['pass'],
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5]
            );
            $sqlText = (string) @file_get_contents($BASE . '/sql/schema.sql');
            $wantTables = [];
            if (preg_match_all('/CREATE TABLE IF NOT EXISTS\s+([a-zA-Z0-9_]+)\s*\((.*?)\n\)\s*ENGINE/s', $sqlText, $mm, PREG_SET_ORDER)) {
                foreach ($mm as $m) {
                    $cols = [];
                    foreach (explode("\n", $m[2]) as $line) {
                        if (preg_match('/^\s*([a-zA-Z0-9_]+)\s+(int|bigint|varchar|text|mediumtext|longtext|tinyint|smallint|datetime|date|time|decimal|double|float|char|enum|json)/i', $line, $c)) {
                            $cols[] = $c[1];
                        }
                    }
                    $wantTables[$m[1]] = $cols;
                }
            }
            $have = [];
            foreach ($pdo2->query('SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.columns WHERE table_schema = DATABASE()')->fetchAll(PDO::FETCH_NUM) as $row) {
                $have[$row[0]][$row[1]] = true;
            }
            $missTables = [];
            $missCols = [];
            foreach ($wantTables as $t => $cols) {
                if (!isset($have[$t])) { $missTables[] = $t; continue; }
                foreach ($cols as $c) {
                    if (!isset($have[$t][$c])) { $missCols[] = $t . '.' . $c; }
                }
            }
            $schemaDiff = ['want' => count($wantTables), 'have' => count($have), 'missTables' => $missTables, 'missCols' => $missCols];
        } catch (Throwable $e) {
            $schemaDiff = ['error' => $e->getMessage()];
        }
    }
    ?>
    <?php if (!$dbInfo): ?>
      <p class="lead">系统还没安装（缺少 config/config.php），安装后这里会列出结构与 sql/schema.sql 的差异。</p>
    <?php elseif (isset($schemaDiff['error'])): ?>
      <p class="no">比对失败：<?= h($schemaDiff['error']) ?></p>
    <?php else: ?>
      <p class="lead">
        源码要求 <b><?= (int) $schemaDiff['want'] ?></b> 张表；数据库当前有 <b><?= (int) $schemaDiff['have'] ?></b> 张表。
        <?php if (!$schemaDiff['missTables'] && !$schemaDiff['missCols']): ?>
          <span class="ok">结构一致 ✓</span>
        <?php else: ?>
          <span class="no">发现差异，系统部分功能可能报错</span>
        <?php endif; ?>
      </p>
      <?php if ($schemaDiff['missTables']): ?>
        <p><b>缺少数据表（<?= count($schemaDiff['missTables']) ?>）：</b><span class="mono"><?= h(implode('、', $schemaDiff['missTables'])) ?></span></p>
      <?php endif; ?>
      <?php if ($schemaDiff['missCols']): ?>
        <p><b>缺少字段（<?= count($schemaDiff['missCols']) ?>）：</b><span class="mono"><?= h(implode('、', array_slice($schemaDiff['missCols'], 0, 30))) ?><?= count($schemaDiff['missCols']) > 30 ? ' …' : '' ?></span></p>
        <p class="lead">说明：你上传了新版程序，但数据库还是旧结构。补齐方式：<br>
          ① 重新执行 <span class="mono">sql/schema.sql</span>（里面用的是 CREATE TABLE IF NOT EXISTS，不会删数据，只会补缺失的表）；<br>
          ② 或者按提示手工加字段，例如：<span class="mono">ALTER TABLE reports ADD COLUMN source_ref varchar(128) DEFAULT NULL;</span><br>
          ③ 新版本里「数据同步」页面在打开时会自动补 <span class="mono">reports.source_ref</span>，所以只差这个字段的话直接打开后台「数据同步」即可。
        </p>
      <?php endif; ?>
    <?php endif; ?>
  </div>

  <div class="card">
    <h2>五、关键文件完整性（<?= count($keyFiles) ?> 项）</h2>
    <table>
      <thead><tr><th>文件</th><th style="width:120px">大小</th><th style="width:100px">状态</th></tr></thead>
      <tbody>
      <?php $missing = 0; foreach ($keyFiles as $f): $p = $BASE . '/' . $f; $ok = is_file($p); if (!$ok) { $missing++; } ?>
        <tr>
          <td class="mono"><?= h($f) ?></td>
          <td class="mono"><?= $ok ? h(human(filesize($p))) : '-' ?></td>
          <td class="<?= $ok ? 'ok' : 'no' ?>"><?= $ok ? '存在' : '缺失' ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <p class="lead" style="margin-top:12px">
      缺失 <?= (int) $missing ?> 个文件。<?= $missing > 0 ? '请确认上传了完整源码包（web 目录里的全部内容）。' : '源码完整，可以正常安装。' ?>
    </p>
  </div>

  <div class="card">
    <h2>六、已安装的 PHP 扩展（<?= count($exts) ?> 个）</h2>
    <div class="chips">
      <?php foreach ($exts as $e): ?><span><?= h($e) ?></span><?php endforeach; ?>
    </div>
  </div>

  <div class="card">
    <h2>七、安全建议</h2>
    <table>
      <tbody>
        <tr><td>是否已安装</td><td class="mono"><?= $installed ? '是（install/install.lock 存在）' : '否' ?></td><td><?= $installed ? '建议安装后删除整个 install 目录' : '安装完成后会自动生成安装锁' ?></td></tr>
        <tr><td>Nginx 是否禁止访问敏感目录</td><td class="mono">location ^~ /data/ { deny all; }</td><td>请在宝塔站点配置里确认</td></tr>
        <tr><td>robots.txt</td><td class="mono"><?= is_file($BASE . '/robots.txt') ? '已放置（禁止抓取）' : '缺失' ?></td><td>内部系统建议保留</td></tr>
        <tr><td>目录权限</td><td class="mono">config / data 需可写，其他只读</td><td>Linux 下建议 755 / 文件 644</td></tr>
      </tbody>
    </table>
  </div>
</div>
</body>
</html>