<div class="two-col">
  <div class="panel form-panel">
    <h2 class="panel-title">站点设置</h2>
    <form method="post" action="<?= e(admin_url('setting', 'saveSite')) ?>">
      <?= csrf_field() ?>
      <div class="form-grid">
        <label class="field wide"><span>系统名称（登录页、页面标题）</span><input type="text" name="site_name" value="<?= e($siteName) ?>"></label>
        <label class="field wide"><span>公司/单位名称（报告抬头用）</span><input type="text" name="company_name" value="<?= e($companyName) ?>" placeholder="如：示例集团"></label>
        <label class="field wide"><span>新用户初始密码（飞书/多维表格同步新建账号时使用）</span>
        <input type="text" name="default_password" value="<?= e($defaultPassword) ?>">
        <span class="muted small" style="color:#b45309">安全提示：这是自动导入员工账号的默认登录密码，请设置成随机、不易猜的值，并提醒员工尽快改用飞书登录或在「人员管理」里改密。</span>
      </label>
      <label class="field wide"><span>网站地址 / 域名（对外链接用，如飞书回调地址）</span>
          <input type="text" name="site_url" value="<?= e($siteUrl) ?>" placeholder="留空 = 自动识别当前访问地址">
          <span class="muted small">
            当前自动识别：<b><?= e($detected) ?></b>；保存后生效：<b><?= e($effective) ?></b><br>
            留空即可（系统会跟着你访问的域名自动变）；只有在服务器前面有代理、或想让链接固定成某个正式域名时才需要填。例：<code>https://zhibao.gongmi.com</code>
          </span>
        </label>
        <label class="field"><span>多公司模式</span>
          <select name="multi_company">
            <option value="0" <?= setting('multi_company', '0') !== '1' ? 'selected' : '' ?>>关闭（一家公司，公司报告 = 全公司汇总）</option>
            <option value="1" <?= setting('multi_company', '0') === '1' ? 'selected' : '' ?>>开启（公司报告按「公司」分别汇总）</option>
          </select>
        </label>
        <label class="field"><span>主题色</span><input type="text" name="theme_color" value="<?= e(setting('theme_color', '#2563eb')) ?>"></label>
      </div>

      <h3 class="panel-title" style="margin-top:18px;font-size:15px">备案与版权信息<span class="muted small" style="font-weight:400">（显示在所有页面页脚）</span></h3>
      <div class="form-grid">
        <label class="field"><span>ICP 备案号</span><input type="text" name="icp_number" value="<?= e($icpNumber) ?>" placeholder="如：吉ICP备2026xxxxxx号"></label>
        <label class="field"><span>公安备案号</span><input type="text" name="police_number" value="<?= e($policeNumber) ?>" placeholder="如：吉公网安备2201xxxxxxxxxx号"></label>
        <label class="field wide"><span>版权信息</span><input type="text" name="copyright" value="<?= e($copyright) ?>" placeholder="如：© 2026 示例集团有限公司　版权所有"></label>
        <label class="field wide"><span>页脚署名</span><input type="text" value="Vfeel studio" disabled></label>
      </div>
      <p class="muted small">留空则页脚不显示对应内容。ICP 备案号会自动链接到工信部查询页，公安备案号链接到全国互联网安全管理服务平台。</p>
      <div class="form-actions"><button class="btn btn-primary" type="submit">保存</button></div>
    </form>
  </div>

  <div class="panel form-panel">
    <h2 class="panel-title">飞书集成</h2>
    <?php if ($testResult): ?><div class="alert alert-<?= strpos($testResult, '✅') === 0 ? 'success' : 'error' ?>"><?= e($testResult) ?></div><?php endif; ?>
    <?php if ($syncResult): ?><div class="alert alert-<?= strpos($syncResult, '✅') === 0 ? 'success' : 'error' ?>"><?= e($syncResult) ?></div><?php endif; ?>
    <form method="post" action="<?= e(admin_url('setting', 'saveFeishu')) ?>">
      <?= csrf_field() ?>
      <div class="form-grid">
        <label class="field"><span>App ID</span><input type="text" name="app_id" value="<?= e($fs['app_id']) ?>" placeholder="cli_xxxxxxxx"></label>
        <label class="field"><span>App Secret<?= $fs['app_id'] ? '（留空表示不修改）' : '' ?></span><input type="password" name="app_secret" placeholder="<?= $fs['app_id'] ? '已保存，留空即可' : '应用凭证里的 App Secret' ?>"></label>
        <label class="field"><span>是否启用飞书集成</span>
          <select name="enabled">
            <option value="1" <?= (int) $fs['enabled'] === 1 ? 'selected' : '' ?>>启用（登录页出现飞书登录、催办走飞书消息）</option>
            <option value="0" <?= (int) $fs['enabled'] === 0 ? 'selected' : '' ?>>停用</option>
          </select>
        </label>
      </div>
      <div class="form-actions">
        <button class="btn btn-primary" type="submit">保存配置</button>
      </div>
    </form>
    <hr class="sep">
    <div class="filters">
      <form method="post" action="<?= e(admin_url('setting', 'testFeishu')) ?>" class="inline">
        <?= csrf_field() ?><button class="btn btn-sm" type="submit">测试连接</button>
      </form>
      <form method="post" action="<?= e(admin_url('setting', 'testMessage')) ?>" class="inline">
        <?= csrf_field() ?><button class="btn btn-sm" type="submit">发送测试消息（发给自己）</button>
      </form>
      <form method="post" action="<?= e(admin_url('setting', 'syncFeishu')) ?>" class="inline" onsubmit="return confirm('同步会用飞书通讯录更新本地部门和人员（同名的人会被关联，不会删除本地数据）。继续？');">
        <?= csrf_field() ?><button class="btn btn-sm" type="submit">立即同步通讯录</button>
      </form>
      <span class="muted small">已绑定飞书：<?= (int) $feishuUsers ?> / <?= (int) $totalUsers ?> 人<?= $fs['last_sync_at'] ? ' ｜ 上次同步 ' . e($fs['last_sync_at']) : '' ?></span>
    </div>
    <hr class="sep">
    <p class="muted small">
      <b>需要你在飞书开放平台做的准备：</b><br>
      1. 在 <a href="https://open.feishu.cn/app" target="_blank">开发者后台</a> 创建「企业自建应用」，拿到 App ID / App Secret；<br>
      2. 开通权限：<code>contact:user.base:readonly</code>、<code>contact:department.base:readonly</code>、<code>contact:user.employee_id:readonly</code>、<code>im:message</code>（发消息）、<code>contact:user.id:readonly</code>；<br>
      3. 「安全设置 → 重定向 URL」里填入：<br><code><?= e($redirect) ?></code><br>
      4. 发布应用版本并由企业管理员审批通过后，再回到这里「测试连接 → 立即同步通讯录」。
    </p>
  </div>
</div>
