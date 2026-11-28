<?php
  $period = $pending ? $pending['period'] : null;
  $report = $pending ? $pending['report'] : null;
  $pStatus = $period ? period_status($period) : '';
?>
<?php if (!$needReport): ?>
  <div class="panel">
    <h2 class="panel-title">你当前不需要填写汇报</h2>
    <p class="muted">管理员把你的「是否需要写汇报」设成了「不需要」，所以你不会出现在未交名单里、也不会收到催办。如果这是误设，请联系管理员调整。</p>
  </div>
<?php elseif (!$period): ?>
  <div class="panel">
    <h2 class="panel-title">暂无可填报的周期</h2>
    <p class="muted">请让管理员到后台「报表类型与周期」生成当前年度的周报周期。</p>
  </div>
<?php else: ?>
  <div class="cards">
    <div class="stat-card period-card">
      <div class="stat-label">本期周报</div>
      <div class="stat-value small"><?= e($period['name']) ?></div>
      <div class="muted small"><?= e($period['start_date']) ?> ~ <?= e($period['end_date']) ?></div>
      <div class="muted small">截止 <b><?= e($period['deadline']) ?></b>
        <span class="badge <?= $pStatus === '进行中' ? 'badge-green' : ($pStatus === '已截止' ? 'badge-red' : 'badge-gray') ?>"><?= e($pStatus) ?></span>
      </div>
    </div>
    <div class="stat-card">
      <div class="stat-label">我的状态</div>
      <div class="stat-value small">
        <?php if (!$report || $report['status'] !== 'submitted'): ?>
          未提交
        <?php elseif ((int) $report['is_late'] === 1): ?>
          逾期提交
        <?php else: ?>
          已提交
        <?php endif; ?>
      </div>
      <div class="muted small"><?= $report && $report['submitted_at'] ? '提交于 ' . e($report['submitted_at']) : '还没有提交' ?></div>
      <div style="margin-top:10px">
        <a class="btn btn-primary btn-sm" href="<?= e(url('report', 'fill', ['period_id' => $period['id']])) ?>">
          <?= $report && $report['status'] === 'submitted' ? '修改本期' : ($report ? '继续填写' : '去填写') ?>
        </a>
      </div>
    </div>
    <div class="stat-card">
      <div class="stat-label">在职人员 / 部门</div>
      <div class="stat-value"><?= (int) $userCount ?> <span class="muted" style="font-size:16px">/ <?= (int) $deptCount ?></span></div>
    </div>
  </div>
<?php endif; ?>

<div class="panel">
  <h2 class="panel-title">我最近的报告</h2>
  <table class="table">
    <thead><tr><th>周期</th><th>状态</th><th>提交时间</th><th style="width:120px">操作</th></tr></thead>
    <tbody>
    <?php if (!$myReports): ?>
      <tr><td colspan="4" class="empty">还没有报告</td></tr>
    <?php endif; ?>
    <?php foreach ($myReports as $r): ?>
      <tr>
        <td><b><?= e($r['period_name']) ?></b></td>
        <td>
          <?= report_status_badge($r['status']) ?>
          <?php if ((int) $r['is_late'] === 1): ?><span class="badge badge-red">逾期</span><?php endif; ?>
        </td>
        <td class="muted"><?= e($r['submitted_at'] ?: '-') ?></td>
        <td>
          <a class="btn-link" href="<?= e(url('report', 'detail', ['id' => $r['id']])) ?>">查看</a>
          <a class="btn-link" href="<?= e(url('report', 'fill', ['period_id' => $r['period_id']])) ?>">修改</a>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <p class="muted small"><a href="<?= e(url('report', 'index')) ?>">查看全部报告 →</a></p>
</div>
