<!doctype html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="format-detection" content="telephone=no,email=no,address=no">
<meta name="theme-color" content="#2563eb">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<title><?= e(isset($title) ? $title : '') ?> · <?= e($siteName) ?></title>
<link rel="stylesheet" href="public/assets/css/app.css">
</head>
<body class="app-body">
<div class="layout">
  <aside class="sidebar">
    <div class="brand">
      <div class="brand-logo">周</div>
      <div class="brand-name"><?= e($siteName) ?></div>
    </div>
    <nav class="nav">
      <a class="nav-item <?= (isset($active) && $active === 'home') ? 'active' : '' ?>" href="<?= e(url('home', 'index')) ?>">我的工作台</a>
      <?php if (can('dashboard.view')): ?>
        <a class="nav-item <?= (isset($active) && $active === 'dashboard') ? 'active' : '' ?>" href="<?= e(url('dashboard', 'index')) ?>">仪表盘</a>
      <?php endif; ?>
      <a class="nav-item <?= (isset($active) && $active === 'fill') ? 'active' : '' ?>" href="<?= e(url('report', 'fill')) ?>">填写汇报</a>
      <a class="nav-item <?= (isset($active) && $active === 'report') ? 'active' : '' ?>" href="<?= e(url('report', 'index')) ?>">我的报告</a>
      <a class="nav-item <?= (isset($active) && $active === 'dept') ? 'active' : '' ?>" href="<?= e(url('report', 'dept')) ?>">部门报告</a>
      <a class="nav-item <?= (isset($active) && $active === 'company') ? 'active' : '' ?>" href="<?= e(url('report', 'company')) ?>">公司整体报告</a>
      <?php $pendingApprovals = pending_approval_count(); ?>
      <a class="nav-item <?= (isset($active) && $active === 'approval') ? 'active' : '' ?>" href="<?= e(url('approval', 'index')) ?>">待我审批<?php if ($pendingApprovals > 0): ?> <span class="tag tag-alert"><?= (int) $pendingApprovals ?></span><?php endif; ?></a>
      <a class="nav-item <?= (isset($active) && $active === 'rollup') ? 'active' : '' ?>" href="<?= e(url('rollup', 'index')) ?>">上级汇总台</a>
      <?php if (can_manage_works()): ?>
        <a class="nav-item <?= (isset($active) && $active === 'works') ? 'active' : '' ?>" href="<?= e(url('works', 'index')) ?>">工作大项设置</a>
      <?php endif; ?>
      <?php if (can('meeting.view')): ?>
        <a class="nav-item <?= (isset($active) && $active === 'meeting') ? 'active' : '' ?>" href="<?= e(url('meeting', 'index')) ?>">例会模式</a>
      <?php endif; ?>
      <?php if (can('monitor.view')): ?>
        <a class="nav-item <?= (isset($active) && $active === 'monitor') ? 'active' : '' ?>" href="<?= e(url('monitor', 'index')) ?>">提交监控</a>
      <?php endif; ?>
    </nav>
    <?php if (!empty($user) && (int) $user['is_admin'] === 1): ?>
    <div class="nav-group-title">管理</div>
    <nav class="nav">
      <a class="nav-item <?= (isset($active) && $active === 'admin') ? 'active' : '' ?>" href="<?= e(admin_url('home', 'index')) ?>">后台管理</a>
    </nav>
    <?php endif; ?>
  </aside>
  <div class="sidebar-backdrop" onclick="wrToggleNav(false)"></div>
  <main class="main">
    <header class="topbar">
      <button class="nav-toggle" type="button" aria-label="打开菜单" onclick="wrToggleNav()">☰</button>
      <div class="topbar-title"><?= e(isset($title) ? $title : '') ?></div>
      <div class="topbar-right">
        <?php if (!empty($user)): $unread = unread_notice_count(); ?>
          <a class="notice-bell" href="<?= e(url('notice', 'index')) ?>" title="站内通知">🔔<?php if ($unread > 0): ?><span class="notice-dot"><?= $unread > 99 ? '99+' : (int) $unread ?></span><?php endif; ?></a>
          <span class="avatar" style="background:<?= e(avatar_color($user['name'])) ?>"><?= e(mb_substr($user['name'], 0, 1)) ?></span>
          <span class="user-name"><?= e($user['name']) ?></span>
          <span class="topbar-ver">v<?= e(defined('WR_VERSION') ? WR_VERSION : '1.0.0') ?><?= defined('WR_BUILD') ? ' ' . e(WR_BUILD) : '' ?></span>
          <a class="btn-link" href="<?= e(url('auth', 'password')) ?>">修改密码</a>
          <a class="btn-link" href="<?= e(url('auth', 'logout')) ?>">退出</a>
        <?php endif; ?>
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
<script src="public/assets/js/report.js"></script>
<script src="public/assets/js/pinyin-map.js"></script>
<script src="public/assets/js/searchable-select.js"></script>
</body>
</html>
