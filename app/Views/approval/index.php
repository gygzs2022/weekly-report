<div class="cards">
  <div class="stat-card"><div class="stat-label">待我审批</div><div class="stat-value" style="color:#2563eb"><?= count($pending) ?></div></div>
  <div class="stat-card"><div class="stat-label">我提交被退回</div><div class="stat-value" style="color:#dc2626"><?= count($rejected) ?></div></div>
</div>

<?php if ($rejected): ?>
<div class="panel">
  <h2 class="panel-title">我提交的报告被退回了（<?= count($rejected) ?> 份）</h2>
  <table class="table">
    <thead><tr><th>周期</th><th>退回人</th><th>退回意见</th><th>时间</th><th style="width:120px">操作</th></tr></thead>
    <tbody>
    <?php foreach ($rejected as $r): ?>
      <tr>
        <td><b><?= e($r['period_name']) ?></b></td>
        <td><?= e(user_name($r['approver_id'])) ?></td>
        <td class="muted"><?= e($r['review_comment']) ?></td>
        <td class="muted small"><?= e($r['reviewed_at']) ?></td>
        <td><a class="btn-link" href="<?= e(url('report', 'fill', ['period_id' => $r['period_id']])) ?>">去修改并重新提交</a></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php endif; ?>

<div class="panel">
  <h2 class="panel-title">待我审批（<?= count($pending) ?> 份）</h2>
  <table class="table">
    <thead><tr><th>汇报人</th><th>部门</th><th>周期</th><th>提交时间</th><th>状态</th><th style="width:300px">操作</th></tr></thead>
    <tbody>
    <?php if (!$pending): ?>
      <tr><td colspan="6" class="empty">没有待审批的报告。下级提交后会出现在这里。</td></tr>
    <?php endif; ?>
    <?php foreach ($pending as $r): ?>
      <tr>
        <td><b><?= e($r['user_name']) ?></b><div class="muted small"><?= e($r['position']) ?></div></td>
        <td><?= e($r['dept_name']) ?></td>
        <td><?= e($r['period_name']) ?></td>
        <td class="muted small"><?= e($r['submitted_at']) ?><?= (int) $r['is_late'] === 1 ? ' <span class="badge badge-red">逾期</span>' : '' ?></td>
        <td><?= report_status_badge($r['status']) ?></td>
        <td>
          <form method="post" action="<?= e(url('approval', 'approve')) ?>" class="inline-form">
            <?= csrf_field() ?>
            <input type="hidden" name="report_id" value="<?= (int) $r['id'] ?>">
            <input class="input" type="text" name="comment" placeholder="审批意见（可空）" style="width:130px">
            <button class="btn btn-sm btn-primary" type="submit">通过</button>
            <button class="btn btn-sm" type="submit" formaction="<?= e(url('approval', 'reject')) ?>">退回</button>
          </form>
          <a class="btn-link" href="<?= e(url('report', 'detail', ['id' => $r['id']])) ?>" target="_blank">查看报告</a>
          <a class="btn-link" href="<?= e(url('report', 'edit', ['id' => $r['id']])) ?>"><b>修改后通过</b></a>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>

<div class="panel">
  <h2 class="panel-title">我的审批记录</h2>
  <table class="table">
    <thead><tr><th>汇报人</th><th>周期</th><th>动作</th><th>意见</th><th>时间</th><th>操作</th></tr></thead>
    <tbody>
    <?php if (!$history): ?>
      <tr><td colspan="6" class="empty">还没有审批记录</td></tr>
    <?php endif; ?>
    <?php foreach ($history as $a): ?>
      <tr>
        <td><?= e($a['user_name']) ?></td>
        <td><?= e($a['period_name']) ?></td>
        <td><?= $a['action'] === 'approve' ? '<span class="badge badge-green">通过</span>' : '<span class="badge badge-red">退回</span>' ?></td>
        <td class="muted"><?= e($a['comment']) ?></td>
        <td class="muted small"><?= e($a['created_at']) ?></td>
        <td style="white-space:nowrap">
          <a class="btn-link" href="<?= e(url('report', 'detail', ['id' => $a['report_id']])) ?>">查看</a>
          <a class="btn-link" href="<?= e(url('report', 'edit', ['id' => $a['report_id']])) ?>" title="代替对方修改这份报告"><b>代改</b></a>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
