<div class="login-wrap">
  <form class="login-card" method="post" action="<?= e(url('auth', 'doLogin')) ?>">
    <?= csrf_field() ?>
    <div class="login-brand">
      <div class="brand-logo big">周</div>
      <h1><?= e($siteName) ?></h1>
      <p class="muted">请使用管理员分配的账号登录</p>
    </div>
    <?php if (!empty($flashError)): ?><div class="alert alert-error"><?= e($flashError) ?></div><?php endif; ?>
    <?php if (!empty($flashSuccess)): ?><div class="alert alert-success"><?= e($flashSuccess) ?></div><?php endif; ?>
    <label class="field">
      <span>账号</span>
      <input type="text" name="username" value="<?= e($username) ?>" autocomplete="username" autofocus>
    </label>
    <label class="field">
      <span>密码</span>
      <input type="password" name="password" autocomplete="current-password">
    </label>
    <button class="btn btn-primary btn-block" type="submit">登录</button>
    <?php if (feishu_enabled()): ?>
      <a class="btn btn-block" href="<?= e(url('auth', 'feishu')) ?>" style="margin-top:10px">飞书登录</a>
    <?php else: ?>
      <p class="muted small">飞书登录未启用（管理员可在后台「系统设置 → 飞书集成」里配置）</p>
    <?php endif; ?>
  </form>
</div>
