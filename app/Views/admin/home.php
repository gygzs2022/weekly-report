<div class="cards">
  <div class="stat-card" style="border-left:4px solid #2563eb">
    <div class="stat-label">本周应交</div>
    <div class="stat-value"><?= (int) $due ?><span style="font-size:14px;color:#64748b"> 人</span></div>
  </div>
  <div class="stat-card" style="border-left:4px solid #16a34a">
    <div class="stat-label">本周已交</div>
    <div class="stat-value" style="color:#16a34a"><?= (int) $submitted ?><span style="font-size:14px;color:#64748b"> 人</span></div>
  </div>
  <div class="stat-card" style="border-left:4px solid <?= $missing > 0 ? '#dc2626' : '#16a34a' ?>">
    <div class="stat-label">本周未交</div>
    <div class="stat-value" style="color:<?= $missing > 0 ? '#dc2626' : '#16a34a' ?>"><?= (int) $missing ?><span style="font-size:14px;color:#64748b"> 人</span></div>
  </div>
  <div class="stat-card" style="border-left:4px solid #f59e0b">
    <div class="stat-label">待我审批</div>
    <div class="stat-value" style="color:#f59e0b"><?= (int) $pendingApproval ?><span style="font-size:14px;color:#64748b"> 份</span></div>
  </div>
</div>

<div class="panel">
  <h2 class="panel-title">本周提交进度<?= $period ? '（' . e($period['name']) . '）' : '' ?></h2>
  <div style="display:flex;align-items:center;gap:14px;margin:8px 0 14px">
    <div style="flex:1;height:14px;background:#e2e8f0;border-radius:8px;overflow:hidden">
      <div style="width:<?= (int) $rate ?>%;height:100%;background:<?= $rate >= 90 ? '#16a34a' : ($rate >= 60 ? '#f59e0b' : '#dc2626') ?>"></div>
    </div>
    <b style="font-size:20px;color:<?= $rate >= 90 ? '#16a34a' : ($rate >= 60 ? '#f59e0b' : '#dc2626') ?>"><?= (int) $rate ?>%</b>
  </div>
  <p class="muted small">
    共 <?= (int) $due ?> 人应交，已交 <?= (int) $submitted ?> 人，未交 <b><?= (int) $missing ?></b> 人
    <?php if ($period): ?>｜截止：<?= e($period['end_date']) ?><?php endif; ?>
  </p>
  <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:10px">
    <a class="btn btn-sm" href="<?= e(url('monitor', 'index', $period ? ['period_id' => $period['id']] : [])) ?>">查看未交名单 / 一键催办</a>
    <a class="btn btn-sm" href="<?= e(url('approval', 'index')) ?>">去审批（<?= (int) $pendingApproval ?>）</a>
    <a class="btn btn-sm" href="<?= e(url('report', 'company', $period ? ['period_id' => $period['id']] : [])) ?>">公司整体报告</a>
    <a class="btn btn-sm" href="<?= e(url('meeting', 'index', $period ? ['period_id' => $period['id']] : [])) ?>">例会看板</a>
  </div>
</div>

<?php if ($unassigned > 0 || $noLeader > 0): ?>
<div class="panel">
  <h2 class="panel-title">需要处理</h2>
  <ul class="checklist">
    <?php if ($unassigned > 0): ?><li>有 <b><?= (int) $unassigned ?></b> 名在职人员<strong>没有分配部门</strong>，会导致汇总统计不到 —— <a href="<?= e(admin_url('user', 'index')) ?>">去人员管理</a></li><?php endif; ?>
    <?php if ($noLeader > 0): ?><li>有 <b><?= (int) $noLeader ?></b> 个部门<strong>没有设置负责人</strong>，例会/部门报告无人可管 —— <a href="<?= e(admin_url('dept', 'index')) ?>">去部门管理</a></li><?php endif; ?>
  </ul>
</div>
<?php endif; ?>

<div class="cards">
  <div class="stat-card"><div class="stat-label">部门 / 组织节点</div><div class="stat-value"><?= (int) $stats['dept'] ?></div></div>
  <div class="stat-card"><div class="stat-label">在职人员</div><div class="stat-value"><?= (int) $stats['user'] ?></div></div>
  <div class="stat-card"><div class="stat-label">累计报告</div><div class="stat-value"><?= (int) $stats['report'] ?></div></div>
  <div class="stat-card"><div class="stat-label">近 7 天新增</div><div class="stat-value"><?= (int) $weekReports ?></div></div>
  <div class="stat-card"><div class="stat-label">今日提交</div><div class="stat-value"><?= (int) $todayReports ?></div></div>
  <div class="stat-card"><div class="stat-label">飞书同步来源</div><div class="stat-value"><?= (int) $sourceReports ?></div></div>
  <div class="stat-card"><div class="stat-label">工作大项</div><div class="stat-value"><?= (int) $stats['work'] ?></div></div>
  <div class="stat-card"><div class="stat-label">启用报表类型</div><div class="stat-value"><?= (int) $stats['type'] ?></div></div>
</div>

<div class="panel">
  <h2 class="panel-title">最近同步记录</h2>
  <?php if ($syncs): ?>
    <table class="table">
      <thead><tr><th>时间</th><th>类型</th><th>结果</th><th>成功 / 失败</th></tr></thead>
      <tbody>
      <?php foreach ($syncs as $s): ?>
        <tr>
          <td class="muted small"><?= e($s['created_at']) ?></td>
          <td><?= e(str_replace('[飞书多维表格] ', '', $s['file_name'])) ?></td>
          <td><?= $s['status'] === 'success' ? '<span class="badge badge-green">成功</span>' : '<span class="badge badge-red">失败</span>' ?></td>
          <td><?= (int) $s['ok_rows'] ?> / <?= (int) $s['fail_rows'] ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  <?php else: ?>
    <p class="muted small">还没有同步记录。<?php if ($cronKey !== ''): ?>计划任务地址：<code><?= e(site_base_url() . '/cron.php' . '?key=' . $cronKey . '&sync=base') ?></code><?php endif; ?></p>
  <?php endif; ?>
  <p class="muted small" style="margin-top:8px">
    上次同步：<b><?= $lastSyncAt !== '' ? e($lastSyncAt) : '从未同步' ?></b>
    <?php if ($lastCron !== ''): ?>｜上次计划任务执行：<?= e($lastCron) ?><?php endif; ?>
    —— <a href="<?= e(admin_url('base', 'index')) ?>">去数据同步</a>
  </p>
</div>

<div class="panel">
  <h2 class="panel-title">快捷入口</h2>
  <div style="display:flex;gap:8px;flex-wrap:wrap">
    <a class="btn btn-sm" href="<?= e(admin_url('user', 'index')) ?>">人员管理</a>
    <a class="btn btn-sm" href="<?= e(admin_url('dept', 'index')) ?>">部门管理</a>
    <a class="btn btn-sm" href="<?= e(admin_url('level', 'index')) ?>">岗位级别</a>
    <a class="btn btn-sm" href="<?= e(admin_url('period', 'index')) ?>">报表周期</a>
    <a class="btn btn-sm" href="<?= e(admin_url('work', 'index')) ?>">工作大项库</a>
    <a class="btn btn-sm" href="<?= e(admin_url('metric', 'index')) ?>">指标卡</a>
    <a class="btn btn-sm" href="<?= e(admin_url('perm', 'index')) ?>">权限设置</a>
    <a class="btn btn-sm" href="<?= e(admin_url('notify', 'index')) ?>">消息通知</a>
    <a class="btn btn-sm" href="<?= e(admin_url('base', 'index')) ?>">数据同步</a>
    <a class="btn btn-sm" href="<?= e(admin_url('fs-org', 'index')) ?>">飞书组织架构</a>
    <a class="btn btn-sm" href="<?= e(admin_url('db', 'index')) ?>">数据库管理</a>
    <a class="btn btn-sm" href="<?= e(admin_url('setting', 'index')) ?>">系统设置</a>
  </div>
</div>

<div class="panel">
  <h2 class="panel-title">系统信息</h2>
  <table class="table">
    <tr><th style="width:180px">系统版本</th><td>v<?= e($version) ?>　<?php if ($installedAt !== ''): ?><span class="muted small">（安装于 <?= e($installedAt) ?>）</span><?php endif; ?></td></tr>
    <tr><th>运行环境</th><td>PHP <?= e(PHP_VERSION) ?>　｜　MySQL <?= e($mysqlVersion) ?>　｜　<?= e(PHP_OS_FAMILY) ?></td></tr>
    <tr><th>数据库大小</th><td><?= e($dbSize) ?></td></tr>
    <tr><th>计划任务</th><td>
      <?php if ($cronKey !== ''): ?>
        <code style="font-size:12px"><?= e(site_base_url() . '/cron.php' . '?key=' . $cronKey . '&sync=base') ?></code>
        <span class="muted small">（建议每 5 分钟一次；上次执行：<?= $lastCron !== '' ? e($lastCron) : '未记录' ?>）</span>
      <?php else: ?>
        <span class="muted small">未生成密钥</span>
      <?php endif; ?>
    </td></tr>
    <tr><th>技术支持</th><td>Vfeel studio</td></tr>
  </table>
</div>