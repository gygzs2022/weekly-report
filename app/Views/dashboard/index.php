<div class="toolbar">
  <form class="filters" method="get" action="index.php">
    <input type="hidden" name="m" value="dashboard">
    <input type="hidden" name="a" value="index">
    <select class="input" name="period_id">
      <?php foreach ($periodList as $p): ?>
        <option value="<?= (int) $p['id'] ?>" <?= (int) $p['id'] === (int) $period['id'] ? 'selected' : '' ?>><?= e($p['name']) ?>（<?= e($p['start_date']) ?> ~ <?= e($p['end_date']) ?>）</option>
      <?php endforeach; ?>
    </select>
    <button class="btn btn-sm" type="submit">查看</button>
    <button class="btn btn-sm" type="button" onclick="window.print()">打印</button>
    <a class="btn btn-sm" href="<?= e(url('export', 'metrics', ['period_id' => $period['id']])) ?>">导出指标 CSV</a>
  </form>
  <div class="toolbar-right">
    <span class="muted small">数据口径：已提交的报告，按周期自动汇总</span>
  </div>
</div>

<?php if (!$cards): ?>
  <div class="panel">
    <p class="muted">还没有配置指标卡。到后台「指标卡」里点一下「按统计字段一键生成指标卡」就有了。</p>
  </div>
<?php endif; ?>

<div class="metric-grid">
  <?php foreach ($cards as $c): ?>
    <div class="metric-card">
      <?php if (can('admin.metric') || auth_is_admin()): ?>
        <a class="metric-edit no-print" href="<?= e(admin_url('metric', 'index', ['id' => $c['metric']['id']])) ?>" title="编辑这个指标卡">编辑</a>
      <?php endif; ?>
      <div class="metric-name"><?= e($c['metric']['name']) ?></div>
      <div class="metric-value">
        <?php if ($c['value'] !== null): ?>
          <?= e(metric_format($c['value'], $c['metric'])) ?>
          <span class="metric-unit"><?= e($c['metric']['unit']) ?></span>
        <?php else: ?>
          <span style="font-size:22px"><?= (int) $c['rows'] ?> 项填报</span>
        <?php endif; ?>
      </div>
      <div class="metric-foot">
        <?php if ($c['items']): ?>
          <?php foreach (array_slice($c['items'], 0, 4) as $it): ?>
            <div class="muted small"><?= e($it['user_name']) ?>：<?= e(metric_format($it['value'], $c['metric'])) ?><?= e($c['metric']['unit']) ?></div>
          <?php endforeach; ?>
          <?php if (count($c['items']) > 4): ?><div class="muted small">…还有 <?= count($c['items']) - 4 ?> 项</div><?php endif; ?>
        <?php else: ?>
          <span class="muted">本周期还没有人填</span>
        <?php endif; ?>
      </div>
    </div>
  <?php endforeach; ?>
</div>

<?php foreach ($cards as $c): ?>
  <?php if (!$c['items']) { continue; } ?>
  <div class="panel">
    <h2 class="panel-title"><?= e($c['metric']['name']) ?> · 本周填报明细（<?= count($c['items']) ?> 项，按填报原值列出）</h2>
    <table class="table">
      <thead><tr><th style="width:170px">部门</th><th style="width:150px">填报人</th><th style="width:170px">填报值</th><th>提交时间</th></tr></thead>
      <tbody>
      <?php foreach ($c['items'] as $it): ?>
        <tr>
          <td><?= e($it['dept_name']) ?></td>
          <td><?= e($it['user_name']) ?></td>
          <td><b><?= e(metric_format($it['value'], $c['metric'])) ?></b> <?= e($c['metric']['unit']) ?></td>
          <td class="muted small"><?= e($it['submitted_at']) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php endforeach; ?>

<div class="panel">
  <h2 class="panel-title">本期提交概况</h2>
  <div class="cards">
    <div class="stat-card"><div class="stat-label">应提交</div><div class="stat-value"><?= (int) $stat['total'] ?></div></div>
    <div class="stat-card"><div class="stat-label">已提交</div><div class="stat-value" style="color:#059669"><?= (int) $stat['submitted'] ?></div></div>
    <div class="stat-card"><div class="stat-label">未提交</div><div class="stat-value" style="color:#dc2626"><?= (int) $stat['missing'] ?></div></div>
  </div>
  <table class="table">
    <thead><tr><th style="width:200px">部门</th><th>进度</th><th style="width:120px">已交 / 应交</th></tr></thead>
    <tbody>
    <?php foreach ($deptProgress as $d): ?>
      <?php $pct = $d['total'] > 0 ? round($d['submitted'] / $d['total'] * 100) : 0; ?>
      <tr>
        <td><?= e($d['name']) ?></td>
        <td><div class="bar-wrap"><div class="bar <?= $pct === 100 ? 'bar-green' : '' ?>" style="width:<?= $pct ?>%"></div></div></td>
        <td class="muted"><?= (int) $d['submitted'] ?> / <?= (int) $d['total'] ?>（<?= $pct ?>%）</td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
