<div class="toolbar">
  <div class="toolbar-left"><span class="muted">这里是你提交过的所有报告，点开可以查看或继续修改。</span></div>
  <div class="toolbar-right"><a class="btn btn-primary btn-sm" href="<?= e(url('report', 'fill')) ?>">去填写本周</a></div>
</div>

<div class="panel">
  <table class="table">
    <thead>
      <tr><th>周期</th><th>类型</th><th>状态</th><th>提交时间</th><th>截止时间</th><th style="width:150px">操作</th></tr>
    </thead>
    <tbody>
    <?php if (!$rows): ?>
      <tr><td colspan="6" class="empty">还没有任何报告，点右上角「去填写本周」开始。</td></tr>
    <?php endif; ?>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td><b><?= e($r['period_name']) ?></b><div class="muted small"><?= e($r['start_date']) ?> ~ <?= e($r['end_date']) ?></div></td>
        <td><?= e($r['type_name']) ?></td>
        <td>
          <?= report_status_badge($r['status']) ?>
          <?php if ((int) $r['is_late'] === 1): ?><span class="badge badge-red">逾期</span><?php endif; ?>
        </td>
        <td class="muted"><?= e($r['submitted_at'] ?: '-') ?></td>
        <td class="muted"><?= e($r['deadline'] ?: '-') ?></td>
        <td>
          <a class="btn-link" href="<?= e(url('report', 'detail', ['id' => $r['id']])) ?>">查看</a>
          <a class="btn-link" href="<?= e(url('report', 'fill', ['period_id' => $r['period_id'], 'type' => $r['type_code']])) ?>"><?= $r['status'] === 'draft' ? '继续填写' : '修改' ?></a>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
