<!doctype html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="format-detection" content="telephone=no,email=no,address=no">
<meta name="theme-color" content="#2563eb">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<title><?= e(isset($title) ? $title : '') ?> · <?= e($siteName) ?> 后台</title>
<link rel="stylesheet" href="public/assets/css/app.css">
</head>
<body class="app-body">
<div class="layout">
  <aside class="sidebar">
    <div class="brand">
      <div class="brand-logo">后</div>
      <div class="brand-name"><?= e($siteName) ?></div>
    </div>
    <nav class="nav">
      <a class="nav-item" href="<?= e(url('home', 'index')) ?>">返回前台</a>
      <a class="nav-item active" href="<?= e(admin_url('home', 'index')) ?>">后台首页</a>
    </nav>
    <div class="nav-group-title">组织架构</div>
    <nav class="nav">
      <a class="nav-item <?= (isset($active) && $active === 'dept') ? 'active' : '' ?>" href="<?= e(admin_url('dept', 'index')) ?>">部门管理</a>
      <a class="nav-item <?= (isset($active) && $active === 'user') ? 'active' : '' ?>" href="<?= e(admin_url('user', 'index')) ?>">人员管理</a>
      <a class="nav-item <?= (isset($active) && $active === 'level') ? 'active' : '' ?>" href="<?= e(admin_url('level', 'index')) ?>">岗位级别</a>
    </nav>
    <div class="nav-group-title">报表配置</div>
    <nav class="nav">
      <a class="nav-item <?= (isset($active) && $active === 'setting') ? 'active' : '' ?>" href="<?= e(admin_url('setting', 'index')) ?>">系统设置</a>
      <a class="nav-item <?= (isset($active) && $active === 'period') ? 'active' : '' ?>" href="<?= e(admin_url('period', 'index')) ?>">报表类型与周期</a>
      <a class="nav-item <?= (isset($active) && $active === 'holiday') ? 'active' : '' ?>" href="<?= e(admin_url('holiday', 'index')) ?>">节假日日历</a>
      <a class="nav-item <?= (isset($active) && $active === 'form') ? 'active' : '' ?>" href="<?= e(admin_url('form', 'index')) ?>">表单模板</a>
      <a class="nav-item <?= (isset($active) && $active === 'work') ? 'active' : '' ?>" href="<?= e(admin_url('work', 'index')) ?>">工作框架库</a>
      <a class="nav-item <?= (isset($active) && $active === 'perm') ? 'active' : '' ?>" href="<?= e(admin_url('perm', 'index')) ?>">权限设置</a>
      <a class="nav-item <?= (isset($active) && $active === 'metric') ? 'active' : '' ?>" href="<?= e(admin_url('metric', 'index')) ?>">指标卡</a>
      <a class="nav-item <?= (isset($active) && $active === 'notify') ? 'active' : '' ?>" href="<?= e(admin_url('notify', 'index')) ?>">消息通知</a>
      <a class="nav-item <?= (isset($active) && $active === 'import') ? 'active' : '' ?>" href="<?= e(admin_url('import', 'index')) ?>">数据导入</a>
      <a class="nav-item <?= (isset($active) && $active === 'base') ? 'active' : '' ?>" href="<?= e(admin_url('base', 'index')) ?>">数据同步</a>
      <a class="nav-item <?= (isset($active) && $active === 'fsorg') ? 'active' : '' ?>" href="<?= e(admin_url('fs-org', 'index')) ?>">飞书同步</a>
      <a class="nav-item <?= (isset($active) && $active === 'db') ? 'active' : '' ?>" href="<?= e(admin_url('db', 'index')) ?>">数据库管理</a>
    </nav>
  </aside>
  <div class="sidebar-backdrop" onclick="wrToggleNav(false)"></div>
  <main class="main">
    <header class="topbar">
      <button class="nav-toggle" type="button" aria-label="打开菜单" onclick="wrToggleNav()">☰</button>
      <div class="topbar-title"><?= e(isset($title) ? $title : '') ?></div>
      <div class="topbar-right">
        <?php if (!empty($user)): ?>
          <span class="avatar" style="background:<?= e(avatar_color($user['name'])) ?>"><?= e(mb_substr($user['name'], 0, 1)) ?></span>
          <span class="user-name"><?= e($user['name']) ?></span>
        <?php endif; ?>
        <span class="topbar-ver">v<?= e(defined('WR_VERSION') ? WR_VERSION : '1.0.0') ?><?= defined('WR_BUILD') ? ' ' . e(WR_BUILD) : '' ?></span>
        <a class="btn-link" href="<?= e(url('auth', 'password')) ?>">修改密码</a>
        <a class="btn-link" href="<?= e(url('auth', 'logout')) ?>">退出</a>
      </div>
    </header>
    <div class="page">
      <?php if (!empty($flashSuccess)): ?><div class="alert alert-success"><?= e($flashSuccess) ?></div><?php endif; ?>
      <?php if (!empty($flashError)): ?><div class="alert alert-error"><?= e($flashError) ?></div><?php endif; ?>
      <?= $content ?>
    </div>
  </main>
</div>
<?php include APP_PATH . '/Views/partials/footer.php'; ?>
<script src="public/assets/js/app.js"></script>
<script src="public/assets/js/pinyin-map.js"></script>
<script src="public/assets/js/searchable-select.js"></script>
</body>
</html>