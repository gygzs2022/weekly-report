<?php
  $report['entries'] = $entries;
  $report['values'] = $values;
  $scalarFields = [];
  foreach ($fields as $f) {
    if ($f['field_type'] === 'table' || in_array($f['field_type'], ['notice', 'formula'], true)) { continue; }
    $scalarFields[] = $f;
  }
  $docTitle = setting('company_name', setting('site_name', '周报系统')) . '工作周报';
  $status = report_status_label($report['status']);
?>
<div class="toolbar no-print">
  <div class="toolbar-left">
    <a class="btn-link" href="<?= e(url('report', 'index')) ?>">← 返回我的报告</a>
  </div>
  <div class="toolbar-right">
    <span class="muted small">
      状态 <b><?= e($status) ?></b> <?= report_status_badge($report['status']) ?>
      <?php if ((int) $report['is_late'] === 1): ?><span class="badge badge-red">逾期提交</span><?php endif; ?>
      ｜ 提交于 <?= e($report['submitted_at'] ?: '-') ?>
    </span>
    <?php if ($mine): ?>
      <a class="btn btn-sm" href="<?= e(url('report', 'fill', ['period_id' => $report['period_id']])) ?>"><?= $report['status'] === 'submitted' ? '修改这份报告' : '继续填写' ?></a>
    <?php elseif (can('report.view_all') || auth_is_admin()): ?>
      <a class="btn btn-sm btn-primary" href="<?= e(url('report', 'edit', ['id' => $report['id']])) ?>">修改这份报告（管理员）</a>
    <?php endif; ?>
    <button class="btn btn-sm" type="button" onclick="window.print()">打印 / 导出 PDF</button>
    <?php if (can('report.view_all') || auth_is_admin()): ?>
      <form method="post" action="<?= e(url('report', 'remove')) ?>" class="inline" onsubmit="return confirm('确认删除这份报告？内容、版本和审批记录都会一起删除，无法恢复。');">
        <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $report['id'] ?>">
        <button class="btn btn-sm btn-danger" type="submit">删除这份报告</button>
      </form>
    <?php endif; ?>
  </div>
</div>

<?php include APP_PATH . '/Views/report/_doc.php'; ?>

<div class="panel no-print">
  <h2 class="panel-title">填报信息</h2>
  <table class="table">
    <tr><th style="width:140px">报告标题</th><td><?= e($report['title']) ?></td></tr>
    <tr><th>周期</th><td><?= e($report['period_name']) ?>（<?= e($report['start_date']) ?> ~ <?= e($report['end_date']) ?>）</td></tr>
    <tr><th>截止 / 提交</th><td>截止 <?= e($report['deadline'] ?: '-') ?> ｜ 提交 <?= e($report['submitted_at'] ?: '未提交') ?></td></tr>
    <tr><th>组织快照</th><td><?= e($report['dept_name']) ?> · <?= e($report['level_name']) ?> <span class="muted small">（提交当时的部门与级别，之后调岗不影响本报告）</span></td></tr>
  </table>
</div>

<?php if ($versions): ?>
<div class="panel no-print">
  <h2 class="panel-title">修改记录（共 <?= count($versions) ?> 个版本）</h2>
  <table class="table">
    <thead><tr><th style="width:80px">版本</th><th style="width:110px">动作</th><th>操作人</th><th>时间</th></tr></thead>
    <tbody>
    <?php foreach ($versions as $v): ?>
      <tr>
        <td>v<?= (int) $v['version_no'] ?></td>
        <td><?= e($v['action'] === 'submit' ? '提交' : '保存') ?></td>
        <td><?= e($v['operator_name']) ?></td>
        <td class="muted"><?= e($v['created_at']) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php endif; ?>
