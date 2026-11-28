<?php $isDryHint = true; ?>
<div class="panel">
  <h2 class="panel-title">飞书多维表格 → 系统 自动同步</h2>
  <p class="muted small">
    多维表格里的周报记录会自动同步进本系统（按「汇报人 + 周」归并；同一个人同一周只保留一份，重复同步是<b>更新</b>而不是新增）。
    同步进来的报告状态为「历史归档」，会正常参与部门/公司汇总与例会看板。
  </p>
  <?php if ($result): ?><div class="alert alert-success" style="word-break:break-all"><?= e($result) ?></div><?php endif; ?>
  <div class="alert" style="background:#eff6ff;border:1px solid #bfdbfe;color:#1e40af">
    飞书集成：<?= $feishuOn ? '<b>已启用</b>' : '<b>未启用</b>（先到「系统设置 → 飞书集成」填 App ID / Secret 并启用）' ?>
    ｜ 本服务器出口 IP：<b><?= e($egressIp) ?></b>（配置飞书 IP 白名单时填这个）
    ｜ 上次同步：<b><?= $lastSync !== '' ? e($lastSync) : '还没同步过' ?></b>
    ｜ 已同步来源的报告：<?= (int) $srcCount ?> / <?= (int) $reportTotal ?> 份
  </div>
  <div class="form-actions">
    <form method="post" action="<?= e(admin_url('base', 'ping')) ?>" class="inline"><?= csrf_field() ?><button class="btn btn-sm" type="submit">测试连接多维表格</button></form>
    <form method="post" action="<?= e(admin_url('base', 'sync')) ?>" class="inline"><?= csrf_field() ?><input type="hidden" name="type" value="all"><input type="hidden" name="dry" value="1"><button class="btn btn-sm" type="submit">试算：会同步什么</button></form>
    <form method="post" action="<?= e(admin_url('base', 'sync')) ?>" class="inline" onsubmit="return confirm('正式同步：把多维表格里的最新内容写入系统（同人同周覆盖更新）。继续？');"><?= csrf_field() ?><input type="hidden" name="type" value="weekly"><button class="btn btn-sm btn-primary" type="submit">立即同步周报</button></form>
    <form method="post" action="<?= e(admin_url('base', 'sync')) ?>" class="inline" onsubmit="return confirm('同步团队成员（部门/岗位/飞书账号）？');"><?= csrf_field() ?><input type="hidden" name="type" value="members"><button class="btn btn-sm" type="submit">同步团队成员</button></form>
  </div>
</div>

<div class="panel">
  <h2 class="panel-title">定时自动同步（推荐：这样才不用人盯着）</h2>
  <p class="muted small">
    把下面这条地址加到宝塔「计划任务 → 访问 URL」，频率设 <b>每 5 分钟</b>，多维表格一有更新就会自动进系统。
    系统只处理最近 <?= (int) $cfg['lookback'] ?> 周的记录，重复运行不会产生重复报告。
  </p>
  <label class="field wide"><span>自动同步地址（含密钥，请勿外传）</span>
    <input type="text" id="syncUrl" value="<?= e($cronUrl) ?>" readonly onclick="this.select()">
  </label>
  <p class="muted small">Nginx 拦截 URL 时，也可以用宝塔「Shell 脚本」任务：<code>curl -s "<?= e($cronUrl) ?>" > /dev/null</code></p>
</div>

<div class="panel form-panel">
  <h2 class="panel-title">多维表格配置</h2>
  <form method="post" action="<?= e(admin_url('base', 'saveConfig')) ?>">
    <?= csrf_field() ?>
    <div class="form-grid">
      <label class="field wide"><span>多维表格 App Token</span><input type="text" name="base_app_token" value="<?= e($cfg['app_token']) ?>" placeholder="形如 "></label>
      <label class="field wide"><span>周报数据表 Table ID</span><input type="text" name="base_table_weekly" value="<?= e($cfg['table_weekly']) ?>" placeholder="形如 "></label>
      <label class="field wide"><span>团队成员数据表 Table ID</span><input type="text" name="base_table_members" value="<?= e($cfg['table_members']) ?>" placeholder="形如 "></label>
      <label class="field"><span>同步最近 N 周</span><input type="number" name="base_lookback_weeks" min="1" max="60" value="<?= (int) $cfg['lookback'] ?>"></label>
    </div>
    <div class="form-actions"><button class="btn btn-primary" type="submit">保存配置</button></div>
    <p class="muted small">
      多维表格地址形如 <code>https://xxx.feishu.cn/base/<b></b>?table=<b></b></span></code>，
      粗体部分分别是 App Token 和 Table ID。
    </p>
  </form>
</div>

<div class="panel">
  <h2 class="panel-title">同步前的三步准备（飞书侧，只需做一次）</h2>
  <table class="table">
    <thead><tr><th style="width:220px">要做的事</th><th>在哪里做</th></tr></thead>
    <tbody>
      <tr>
        <td><b>① 开通多维表格权限</b></td>
        <td>飞书开发者后台 → 你的应用 → <b>权限管理</b> → 搜索并开通 <code>bitable:app:readonly</code>（只读够用）→ 然后<b>创建版本并发布</b>，由企业管理员审批。<br><span class="muted small">否则调用会报 <code>99991672 ... One of the following scopes is required: [bitable:app:readonly]</code>。</span></td>
      </tr>
      <tr>
        <td><b>② 把服务器 IP 加进白名单</b></td>
        <td>飞书开发者后台 → 你的应用 → <b>安全设置 → IP 白名单</b>：把本服务器出口 IP <code><?= e($egressIp) ?></code> 加进去（或清空白名单）。<br><span class="muted small">否则调用会报 <code>99991401 ip ... is denied by app setting</code>。</span></td>
      </tr>
      <tr>
        <td><b>② 把应用加为表格协作者</b></td>
        <td>打开那个多维表格 → 右上角 <b>分享</b> → 添加协作者 → 搜索你的应用（机器人）→ 给「可编辑」或「可阅读」权限。<br><span class="muted small">同时确认开发者后台已开通 <code>bitable:app:readonly</code>（或 <code>bitable:app</code>）权限并发布版本。</span></td>
      </tr>
    </tbody>
  </table>
</div>

<div class="panel">
  <h2 class="panel-title">同步记录（最近 20 次）</h2>
  <table class="table">
    <thead><tr><th style="width:150px">时间</th><th style="width:180px">类型</th><th style="width:90px">结果</th><th>说明</th></tr></thead>
    <tbody>
    <?php if (!$logs): ?><tr><td colspan="4" class="empty">还没有同步记录。</td></tr><?php endif; ?>
    <?php foreach ($logs as $l): ?>
      <tr>
        <td class="muted small"><?= e($l['created_at']) ?></td>
        <td class="muted small"><?= e(str_replace('[飞书多维表格] ', '', $l['file_name'])) ?></td>
        <td><?= $l['status'] === 'success' ? '<span class="badge badge-green">成功</span>' : '<span class="badge badge-red">失败</span>' ?></td>
        <td class="muted small" style="word-break:break-all"><?= e(mb_substr((string) $l['log_json'], 0, 220)) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
