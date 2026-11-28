<?php
/**
 * 周报管理系统 · 安装向导
 * 安装完成后会在 install/ 目录写入 install.lock（安装锁），再次访问将拒绝重复安装。
 */
error_reporting(E_ALL);
ini_set('display_errors', '1');
@set_time_limit(600);

define('WR_VERSION', '1.1.0');
$BASE = dirname(__DIR__);
$configFile = $BASE . '/config/config.php';
$lockFile   = __DIR__ . '/install.lock';
$schemaFile = $BASE . '/sql/schema.sql';

// 删除环境探针（安装锁生效后仍可执行，只删文件、不动数据）
if (isset($_GET['delprobe'])) {
    $pf = __DIR__ . '/probe.php';
    if (is_file($pf)) { @unlink($pf); }
    header('Location: index.php');
    exit;
}

$lockInfo = null;
if (is_file($lockFile)) {
    $lockInfo = json_decode((string) file_get_contents($lockFile), true);
}
// 只要锁或配置任一存在，就认为已安装，避免误覆盖线上数据
$installed = is_file($lockFile) || is_file($configFile);

function h($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }

/** 按引号/注释规则安全拆分 SQL 语句 */
function splitSql($sql)
{
    $out = []; $buf = ''; $len = strlen($sql);
    $inS = false; $inD = false; $inB = false; $lineC = false; $blockC = false;
    for ($i = 0; $i < $len; $i++) {
        $ch = $sql[$i];
        $next = $i + 1 < $len ? $sql[$i + 1] : '';
        if ($lineC) { if ($ch === "\n") { $lineC = false; } continue; }
        if ($blockC) { if ($ch === '*' && $next === '/') { $blockC = false; $i++; } continue; }
        if (!$inS && !$inD && !$inB) {
            if ($ch === '-' && $next === '-') { $lineC = true; $i++; continue; }
            if ($ch === '#') { $lineC = true; continue; }
            if ($ch === '/' && $next === '*') { $blockC = true; $i++; continue; }
        }
        if ($ch === "'" && !$inD && !$inB) {
            if ($inS && $next === "'") { $buf .= "''"; $i++; continue; }
            $inS = !$inS;
        } elseif ($ch === '"' && !$inS && !$inB) { $inD = !$inD; }
        elseif ($ch === '`' && !$inS && !$inD) { $inB = !$inB; }
        elseif ($ch === ';' && !$inS && !$inD && !$inB) {
            $s = trim($buf);
            if ($s !== '') { $out[] = $s; }
            $buf = '';
            continue;
        }
        $buf .= $ch;
    }
    $s = trim($buf);
    if ($s !== '') { $out[] = $s; }
    return $out;
}

$errors = [];
$done = false;
$form = [
    'host' => '127.0.0.1', 'port' => '3306', 'name' => 'weekreport',
    'user' => 'root', 'pass' => '',
    'site_name' => '周报系统', 'company_name' => '',
    'admin_user' => 'admin', 'admin_pass' => '', 'admin_pass2' => '', 'admin_name' => '系统管理员',
];
foreach (array_keys($form) as $k) {
    if (isset($_POST[$k]) && is_string($_POST[$k])) { $form[$k] = trim($_POST[$k]); }
}

if (!$installed && isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($form['host'] === '') { $errors[] = '数据库地址不能为空'; }
    if (!preg_match('/^[A-Za-z0-9_.\-]+$/', $form['host'])) { $errors[] = '数据库地址只能包含字母、数字、点、下划线、连字符'; }
    if (!preg_match('/^[0-9]{2,5}$/', $form['port'])) { $errors[] = '数据库端口不正确'; }
    if (!preg_match('/^[A-Za-z0-9_]+$/', $form['name'])) { $errors[] = '数据库名只能包含字母、数字和下划线'; }
    if ($form['user'] === '') { $errors[] = '数据库用户名不能为空'; }
    if (!preg_match('/^[A-Za-z0-9_.@-]{3,32}$/', $form['admin_user'])) { $errors[] = '管理员账号 3-32 位，只能包含字母数字和 _ . @ -'; }
    if (strlen($form['admin_pass']) < 6) { $errors[] = '管理员密码至少 6 位'; }
    if ($form['admin_pass'] !== $form['admin_pass2']) { $errors[] = '两次输入的密码不一致'; }
    if (!extension_loaded('pdo_mysql')) { $errors[] = '当前 PHP 未安装 pdo_mysql 扩展'; }
    if (!is_file($schemaFile)) { $errors[] = '缺少 sql/schema.sql，请确认上传了完整源码'; }

    if (!$errors) {
        try {
            $pdo = new PDO(
                'mysql:host=' . $form['host'] . ';port=' . $form['port'] . ';charset=utf8mb4',
                $form['user'], $form['pass'],
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
            );
            $pdo->exec('CREATE DATABASE IF NOT EXISTS `' . $form['name'] . '` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci');
            $pdo->exec('USE `' . $form['name'] . '`');

            // ===== 安全闸：目标库里已有数据时，必须先明确确认 =====
            $existingReports = 0; $existingUsers = 0; $existingDepts = 0;
            try {
                if ($pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'reports'")->fetchColumn()) {
                    $existingReports = (int) $pdo->query('SELECT COUNT(*) FROM reports')->fetchColumn();
                }
                if ($pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'sys_users'")->fetchColumn()) {
                    $existingUsers = (int) $pdo->query('SELECT COUNT(*) FROM sys_users WHERE is_admin = 0')->fetchColumn();
                }
                if ($pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'sys_departments'")->fetchColumn()) {
                    $existingDepts = (int) $pdo->query('SELECT COUNT(*) FROM sys_departments')->fetchColumn();
                }
            } catch (Throwable $e) {}
            $hasData = ($existingReports > 0 || $existingUsers > 0 || $existingDepts > 0);
            $confirmed = isset($_POST['confirm_overwrite']) && (string) $_POST['confirm_overwrite'] === '1';
            if ($hasData && !$confirmed) {
                $needConfirm = ['db' => $form['name'], 'reports' => $existingReports, 'users' => $existingUsers, 'depts' => $existingDepts, 'cron_key' => $form['cron_marker']];
            } else {

            // 建表
            $statements = splitSql((string) file_get_contents($schemaFile));
            $executed = 0;
            foreach ($statements as $stmt) {
                $pdo->exec($stmt);
                $executed++;
            }

            // 岗位级别（重置自增，保证 ID 与旧数据一致）
            $pdo->exec('DELETE FROM sys_levels');
            try { $pdo->exec('ALTER TABLE sys_levels AUTO_INCREMENT = 1'); } catch (Throwable $e) {}
            $levels = [['员工', 0, 0], ['主管', 1, 1], ['经理', 2, 1], ['副总经理', 3, 1], ['总经理', 4, 1]];
            $st = $pdo->prepare('INSERT INTO sys_levels (name, weight, is_manager, sort_no) VALUES (?, ?, ?, ?)');
            $i = 0;
            foreach ($levels as $lv) { $st->execute([$lv[0], $lv[1], $lv[2], $i++]); }

            // 报表类型（默认只开周报）
            // 关键：重置自增，保证 daily=1/weekly=2/... 与旧数据一致，否则 periods/reports 的 type_id 会失配
            $pdo->exec('DELETE FROM report_types');
            try { $pdo->exec('ALTER TABLE report_types AUTO_INCREMENT = 1'); } catch (Throwable $e) {}
            $types = [
                ['daily', '日报', 0, 5, 0], ['weekly', '周报', 1, 5, 1], ['monthly', '月报', 0, 5, 2],
                ['quarterly', '季度报', 0, 5, 3], ['yearly', '年报', 0, 5, 4],
            ];
            $st = $pdo->prepare('INSERT INTO report_types (code, name, enabled, deadline_weekday, holiday_policy, allow_late, allow_withdraw, need_review, sort_no) VALUES (?, ?, ?, ?, ?, 1, 1, 1, ?)');
            foreach ($types as $t) { $st->execute([$t[0], $t[1], $t[2], $t[3], 'last_workday', $t[4]]); }

            // 角色与权限
            $pdo->exec('DELETE FROM sys_role_perms');
            $pdo->exec('DELETE FROM sys_roles');
            // 同样重置自增，保证 super=1/leader=2/... 与旧数据一致，员工角色绑定不会失效
            try { $pdo->exec('ALTER TABLE sys_roles AUTO_INCREMENT = 1'); } catch (Throwable $e) {}
            $roleDefs = [
                'super'   => ['超级管理员', ['*']],
                'leader'  => ['公司领导', ['dashboard.view', 'meeting.view', 'monitor.view', 'report.view_all', 'report.manage_dept']],
                'manager' => ['部门负责人', ['meeting.view', 'monitor.view', 'report.view_dept', 'report.manage_dept', 'works.manage']],
                'staff'   => ['普通员工', []],
            ];
            $st = $pdo->prepare('INSERT INTO sys_roles (name, code) VALUES (?, ?)');
            $stPerm = $pdo->prepare('INSERT INTO sys_role_perms (role_id, perm_code) VALUES (?, ?)');
            foreach ($roleDefs as $code => $def) {
                $st->execute([$def[0], $code]);
                $rid = (int) $pdo->lastInsertId();
                foreach ($def[1] as $perm) { $stPerm->execute([$rid, $perm]); }
            }

            // 工作大项：默认空，由各部门自行维护
            $pdo->exec('DELETE FROM works');
            $pdo->exec('DELETE FROM work_permissions');

            // 管理员账号
            $pdo->exec('DELETE FROM sys_users WHERE is_admin = 1');
            $st = $pdo->prepare('INSERT INTO sys_users (username, password_hash, name, is_admin, status, need_report, level_id) VALUES (?, ?, ?, 1, 1, 0, 5)');
            $st->execute([$form['admin_user'], password_hash($form['admin_pass'], PASSWORD_DEFAULT), $form['admin_name']]);
            $adminId = (int) $pdo->lastInsertId();
            $stRole = $pdo->prepare('INSERT INTO sys_user_roles (user_id, role_id) VALUES (?, ?)');
            $stRole->execute([$adminId, (int) $pdo->query("SELECT id FROM sys_roles WHERE code = 'super'")->fetchColumn()]);

            // 系统设置
            $settings = [
                'site_name' => $form['site_name'] !== '' ? $form['site_name'] : '周报系统',
                'company_name' => $form['company_name'],
                'theme_color' => '#2563eb',
                'multi_company' => '0',
                'site_url' => '',
                'deadline_policy' => 'last_workday',
                'deadline_time' => '23:59',
                'install_time' => date('Y-m-d H:i:s'),
                'cron_key' => bin2hex(random_bytes(12)),
                'default_password' => bin2hex(random_bytes(6)),
                'version' => WR_VERSION,
            ];
            $pdo->exec('DELETE FROM sys_settings');
            $st = $pdo->prepare('INSERT INTO sys_settings (setting_key, setting_value) VALUES (?, ?)');
            foreach ($settings as $k => $v) { $st->execute([$k, $v]); }

            // 写配置
            $config = [
                'db' => [
                    'host' => $form['host'], 'port' => (int) $form['port'], 'name' => $form['name'],
                    'user' => $form['user'], 'pass' => $form['pass'], 'charset' => 'utf8mb4',
                ],
                'app' => [
                    'name' => $settings['site_name'], 'timezone' => 'Asia/Shanghai',
                    'debug' => false, 'key' => bin2hex(random_bytes(16)),
                ],
            ];
            $php = "<?php\n/**\n * 安装向导自动生成，请勿手工改动\n * 生成时间：" . date('Y-m-d H:i:s') . "\n */\nreturn " . var_export($config, true) . ";\n";
            if (@file_put_contents($configFile, $php) === false) {
                throw new RuntimeException('无法写入 config/config.php，请给 config 目录写权限');
            }
            // 产生安装锁
            $lock = [
                'installed_at' => date('Y-m-d H:i:s'),
                'version'      => WR_VERSION,
                'site_name'    => $settings['site_name'],
                'db_name'      => $form['name'],
                'admin_user'   => $form['admin_user'],
                'default_password' => $settings['default_password'],
                'php_version'  => PHP_VERSION,
                'token'        => bin2hex(random_bytes(8)),
            ];
            if (@file_put_contents($lockFile, json_encode($lock, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)) === false) {
                throw new RuntimeException('无法写入 install/install.lock，请给 install 目录写权限');
            }
            @chmod($lockFile, 0644);
            // 安全：安装完成后删除环境探针（里面含服务器路径/版本等敏感信息）
            $probeFile = __DIR__ . '/probe.php';
            $probeDeleted = false;
            if (is_file($probeFile)) { $probeDeleted = @unlink($probeFile); }
            $done = true;
            $lockInfo = $lock;
            }   // end else（未触发安全闸）
        } catch (Throwable $e) {
            $errors[] = '安装失败：' . $e->getMessage();
        }
    }
}

$checks = [
    'PHP 版本 >= 7.4（当前 ' . PHP_VERSION . '）' => version_compare(PHP_VERSION, '7.4.0', '>='),
    'PDO 扩展' => extension_loaded('pdo'),
    'pdo_mysql 扩展' => extension_loaded('pdo_mysql'),
    'mbstring 扩展' => extension_loaded('mbstring'),
    'json 扩展' => extension_loaded('json'),
    'curl 扩展（飞书集成需要）' => extension_loaded('curl'),
    'sql/schema.sql 存在' => is_file($schemaFile),
    'config 目录可写' => is_writable($BASE . '/config'),
    'install 目录可写（写安装锁）' => is_writable(__DIR__),
    'data 目录可写（日志/备份）' => is_writable($BASE . '/data'),
];
$checkPass = true;
foreach ($checks as $ok) { if (!$ok) { $checkPass = false; } }
?>
<!doctype html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>安装向导 · 周报系统</title>
<style>
body{margin:0;background:#f5f7fb;font-family:-apple-system,"Segoe UI","Microsoft YaHei",system-ui,sans-serif;color:#1f2937}
.wrap{max-width:780px;margin:40px auto;padding:0 16px}
.card{background:#fff;border:1px solid #e5e8ef;border-radius:14px;padding:26px 28px;margin-bottom:16px}
h1{font-size:20px;margin:0 0 6px}
h2{font-size:15px;margin:0 0 14px}
p.lead{color:#6b7280;margin:0 0 18px}
label{display:block;margin-bottom:12px}
label span{display:block;font-size:13px;color:#6b7280;margin-bottom:5px}
input{width:100%;height:40px;border:1px solid #e5e8ef;border-radius:8px;padding:0 12px;font-size:14px;outline:none;box-sizing:border-box}
input:focus{border-color:#2563eb;box-shadow:0 0 0 3px rgba(37,99,235,.12)}
.grid{display:flex;gap:14px;flex-wrap:wrap}
.grid label{flex:1;min-width:200px}
.btn{display:inline-flex;align-items:center;justify-content:center;height:42px;padding:0 22px;border-radius:8px;border:none;background:#2563eb;color:#fff;font-size:15px;cursor:pointer;text-decoration:none}
.btn:hover{background:#1d4ed8}
.btn.ghost{background:#fff;color:#2563eb;border:1px solid #bfdbfe}
.alert{border-radius:8px;padding:10px 14px;margin-bottom:14px;font-size:13px}
.err{background:#fef2f2;color:#dc2626;border:1px solid #fecaca}
.ok{background:#ecfdf5;color:#059669;border:1px solid #a7f3d0}
.warn{background:#fffbeb;color:#b45309;border:1px solid #fde68a}
ul.checks{list-style:none;padding:0;margin:0}
ul.checks li{padding:6px 0;font-size:13px;border-bottom:1px dashed #eef0f4;display:flex;justify-content:space-between}
ul.checks li:last-child{border:none}
.pass{color:#059669}.fail{color:#dc2626;font-weight:600}
.tip{font-size:12px;color:#6b7280;margin-top:8px}
code{background:#f3f4f6;padding:1px 6px;border-radius:4px;font-size:12px}
.kv{font-size:13px;line-height:1.9}
.kv b{display:inline-block;min-width:110px;color:#6b7280;font-weight:400}
a{color:#2563eb}
</style>
</head>
<body>
<div class="wrap">
<?php if ($installed): ?>
  <div class="card">
    <h1>🔒 系统已安装（安装锁已生效）</h1>
    <p class="lead">检测到 <code>install/install.lock</code>，为防止覆盖线上数据，安装向导已停止。</p>
    <?php if ($lockInfo): ?>
    <div class="kv">
      <div><b>安装时间</b><?= h(isset($lockInfo['installed_at']) ? $lockInfo['installed_at'] : '-') ?></div>
      <div><b>系统版本</b><?= h(isset($lockInfo['version']) ? $lockInfo['version'] : '-') ?></div>
      <div><b>系统名称</b><?= h(isset($lockInfo['site_name']) ? $lockInfo['site_name'] : '-') ?></div>
      <div><b>安装时 PHP</b><?= h(isset($lockInfo['php_version']) ? $lockInfo['php_version'] : '-') ?></div>
    </div>
    <?php endif; ?>
<p style="margin-top:16px"><a class="btn" href="../index.php">进入系统</a>
  <?php if (is_file(__DIR__ . '/probe.php')): ?>
    <a class="btn ghost" href="?delprobe=1" onclick="return confirm('删除环境探针文件 install/probe.php？');">删除环境探针（敏感信息）</a>
  <?php else: ?>
    <span class="muted small">环境探针已删除 ✓</span>
  <?php endif; ?></p>
  </div>
  <div class="card">
    <h2>确实要重新安装？</h2>
    <div class="alert warn">
      <b>重新安装不会删除报告数据</b>（reports / report_entries / 人员 / 部门 / 周期 / 节假日 / 表单模板都会保留），
      但会<b>重置这 6 项配置</b>：岗位级别、报表类型、角色与权限、工作大项库、系统设置、管理员账号（会被删除后重建，ID 会变）。
    </div>
    <p class="tip">
      步骤：① 先到「后台 → 数据库管理」备份一次（强烈建议）；② 通过 FTP/宝塔删除
      <code>install/install.lock</code> 和 <code>config/config.php</code>；③ 再刷新本页面即可重新安装。<br>
      另外：安装时填的<b>数据库名必须和原来一致</b>，填错会装到一个新库里，看起来就像数据不见了。
    </p>
  </div>
<?php elseif (!empty($needConfirm)): ?>
  <div class="card">
    <h1>⚠️ 这个数据库里已经有数据</h1>
    <div class="alert warn">
      检测到数据库 <code><?= h($needConfirm['db']) ?></code> 里已经有：
      <b><?= (int) $needConfirm['reports'] ?></b> 份报告、
      <b><?= (int) $needConfirm['users'] ?></b> 名员工、
      <b><?= (int) $needConfirm['depts'] ?></b> 个组织节点。
    </div>
    <div class="kv">
      <div><b>报告数据</b><span style="color:#16a34a">不会被删除</span>（reports / report_entries 安装过程完全不碰）</div>
      <div><b>人员 / 部门 / 周期 / 节假日 / 表单模板</b><span style="color:#16a34a">不会被删除</span></div>
      <div><b>会被重置的配置</b><span style="color:#b45309">岗位级别、报表类型、角色与权限、工作大项库、系统设置、管理员账号</span></div>
    </div>
    <p class="tip">
      建议：先到「后台 → 数据库管理 → 立即备份」导出一份 .sql，再继续。备份文件在 <code>data/backups/</code>。
    </p>
    <form method="post" style="margin-top:16px">
      <?php foreach (['host', 'port', 'name', 'user', 'pass', 'site_name', 'company_name', 'admin_user', 'admin_name', 'admin_pass', 'admin_pass2'] as $k): ?>
        <input type="hidden" name="<?= h($k) ?>" value="<?= h(isset($_POST[$k]) ? $_POST[$k] : '') ?>">
      <?php endforeach; ?>
      <input type="hidden" name="confirm_overwrite" value="1">
      <label class="check"><input type="checkbox" required onclick="document.getElementById('go').disabled = !this.checked"> 我已备份，并确认继续安装（重置上面那 6 项配置）</label>
      <p style="margin-top:14px">
        <button class="btn" id="go" type="submit" disabled>继续安装</button>
        <a class="btn ghost" href="index.php">取消</a>
      </p>
    </form>
  </div>
<?php elseif ($done): ?>
  <div class="card">
    <h1>✅ 安装完成</h1>
    <div class="alert ok">数据库、管理员账号、初始配置都已就绪，安装锁已生成。</div>
    <div class="kv">
      <div><b>系统名称</b><?= h($lockInfo['site_name']) ?></div>
      <div><b>新用户初始密码</b><code><?= h(isset($lockInfo['default_password']) ? $lockInfo['default_password'] : '-') ?></code>（可在系统设置里改）</div>
      <div><b>管理员账号</b><?= h($lockInfo['admin_user']) ?></div>
      <div><b>安装锁文件</b><code>install/install.lock</code></div>
      <div><b>环境探针</b><?php if (!empty($probeDeleted)): ?><span style="color:#16a34a">已自动删除（安全）</span><?php elseif (is_file(__DIR__ . '/probe.php')): ?><span style="color:#b45309">仍在，请手动删除 install/probe.php</span><?php else: ?>已删除<?php endif; ?></div>
    </div>
    <div class="alert warn" style="margin-top:12px">
      <b>安全提醒</b>：install/ 目录里的文件只用于安装，安装完成后建议把整个 <code>install</code> 目录删掉（或至少删掉 probe.php）。
    </div>
<p style="margin-top:16px"><a class="btn" href="../index.php">进入系统</a> <a class="btn ghost" href="../admin.php?m=setting&a=index">去后台填备案/开发者信息</a></p>
  </div>
  <div class="card">
    <h2>接下来建议做 3 件事</h2>
    <p>1. <b>改管理员密码</b>：登录后 → 右上角头像 → 修改密码。</p>
    <p>2. <b>删掉或重命名 install 目录</b>（宝塔里直接删除即可）。安装锁已经挡住重复安装，但删掉 install 更彻底。</p>
    <p>3. <b>Nginx 环境加一条规则</b>，禁止直接下载备份和配置：<br><code>location ^~ /data/ { deny all; }</code> <code>location ^~ /config/ { deny all; }</code></p>
    <p>4. <b>配置定时提醒</b>：进入「后台 → 消息通知」，复制页面上的任务地址，到宝塔「计划任务」新建一个「访问 URL」任务，频率<b>每 10 分钟</b>。这样周五下午到点会自动在飞书提醒没交周报的人。</p>
  </div>
<?php else: ?>
  <div class="card">
    <h1>周报系统 · 安装向导</h1>
    <p class="lead">填写数据库与管理员信息，系统会自动建库、建表、写配置，并在完成后生成安装锁。不确定服务器环境是否达标？先看一眼 <a href="probe.php"><b>环境探针 / 系统比对</b></a>。</p>
    <ul class="checks">
      <?php foreach ($checks as $name => $pass): ?>
        <li><span><?= h($name) ?></span><span class="<?= $pass ? 'pass' : 'fail' ?>"><?= $pass ? '通过' : '未通过' ?></span></li>
      <?php endforeach; ?>
    </ul>
    <?php if (!$checkPass): ?>
      <div class="alert warn" style="margin-top:12px">有检查项未通过，请先在宝塔里把 PHP 版本/扩展/目录权限配好再安装。</div>
    <?php endif; ?>
  </div>
  <?php if ($errors): ?>
    <div class="card">
      <?php foreach ($errors as $err): ?><div class="alert err"><?= h($err) ?></div><?php endforeach; ?>
    </div>
  <?php endif; ?>
  <form class="card" method="post">
    <h1 style="font-size:17px;margin-bottom:16px">安装信息</h1>
    <h2>数据库信息</h2>
    <div class="grid">
      <label><span>数据库地址</span><input name="host" value="<?= h($form['host']) ?>"></label>
      <label><span>端口</span><input name="port" value="<?= h($form['port']) ?>"></label>
    </div>
    <label><span>数据库名（不存在会自动创建）</span><input name="name" value="<?= h($form['name']) ?>"></label>
    <div class="grid">
      <label><span>数据库用户名</span><input name="user" value="<?= h($form['user']) ?>"></label>
      <label><span>数据库密码</span><input type="password" name="pass" value="<?= h($form['pass']) ?>"></label>
    </div>
    <p class="tip">宝塔环境通常是 127.0.0.1 / 3306；数据库名、用户名、密码在宝塔「数据库」面板里可查。</p>
    <h2 style="margin-top:24px">站点与管理员</h2>
    <div class="grid">
      <label><span>系统名称（后台可改）</span><input name="site_name" value="<?= h($form['site_name']) ?>"></label>
      <label><span>公司/单位名称（报告抬头用）</span><input name="company_name" value="<?= h($form['company_name']) ?>" placeholder="如：示例集团"></label>
    </div>
    <div class="grid">
      <label><span>管理员账号</span><input name="admin_user" value="<?= h($form['admin_user']) ?>"></label>
      <label><span>管理员姓名</span><input name="admin_name" value="<?= h($form['admin_name']) ?>"></label>
    </div>
    <div class="grid">
      <label><span>管理员密码（至少 6 位）</span><input type="password" name="admin_pass"></label>
      <label><span>确认密码</span><input type="password" name="admin_pass2"></label>
    </div>
    <button class="btn" type="submit">开始安装</button>
    <p class="tip">安装完成后会生成 install/install.lock，之后再次访问本页将提示"系统已安装"。</p>
  </form>
<?php endif; ?>
</div>
</body>
</html>