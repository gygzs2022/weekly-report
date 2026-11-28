<div class="panel form-panel" style="max-width:560px;margin:0 auto">
  <h2 class="panel-title">修改密码</h2>
  <p class="muted small">当前账号：<b><?= e($user['name']) ?></b>（<?= e($user['username']) ?>）。修改后下次登录请使用新密码。</p>
  <form method="post" action="<?= e(url('auth', 'savePassword')) ?>">
    <?= csrf_field() ?>
    <div class="form-grid">
      <label class="field wide"><span>当前密码</span><input type="password" name="old_password" required autocomplete="current-password"></label>
      <label class="field wide"><span>新密码（至少 6 位）</span><input type="password" name="new_password" required minlength="6" autocomplete="new-password"></label>
      <label class="field wide"><span>确认新密码</span><input type="password" name="new_password2" required minlength="6" autocomplete="new-password"></label>
    </div>
    <div class="form-actions">
      <button class="btn btn-primary" type="submit">保存新密码</button>
      <a class="btn" href="<?= e(url('home', 'index')) ?>">返回工作台</a>
    </div>
  </form>
  <p class="muted small" style="margin-top:14px">安全建议：使用 8 位以上、包含字母数字的密码；不要和其他系统用同一个密码。</p>
</div>
