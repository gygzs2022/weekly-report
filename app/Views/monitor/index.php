<?php
  $periodStatus = period_status($period);
  $missCount = $stat['draft'] + $stat['none'];
?>
<div class="toolbar">
  <form class="filters" method="get" action="index.php">
    <input type="hidden" name="m" value="monitor">
    <input type="hidden" name="a" value="index">
    <select class="input" name="period_id">
      <?php foreach ($periodList as $p): ?>
        <option value="<?= (int) $p['id'] ?>" <?= (int) $p['id'] === (int) $period['id'] ? 'selected' : '' ?>><?= e($p['name']) ?>（截止 <?= e(substr((string) $p['deadline'], 0, 16)) ?>）</option>
      <?php endforeach; ?>
    </select>
    <button class="btn btn-sm" type="submit">查看</button>
  </form>
  <div class="toolbar-right">
    <?php if ($missCount > 0): ?>
      <a class="btn btn-sm" href="<?= e(url('export', 'missing', ['period_id' => $period['id']])) ?>">导出未交名单</a>
      <form method="post" action="<?= e(url('monitor', 'remindAll')) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="period_id" value="<?= (int) $period['id'] ?>">
        <button class="btn btn-primary btn-sm" type="submit" onclick="return confirm('向所有未提交的人发送催办提醒？');">一键催办全部（<?= (int) $missCount ?> 人）</button>
      </form>
    <?php endif; ?>
  </div>
</div>

<div class="cards">
  <div class="stat-card"><div class="stat-label">应提交</div><div class="stat-value"><?= (int) $stat['total'] ?></div></div>
  <div class="stat-card"><div class="stat-label">已提交</div><div class="stat-value" style="color:#059669"><?= (int) $stat['submitted'] ?></div></div>
  <div class="stat-card"><div class="stat-label">未提交</div><div class="stat-value" style="color:#dc2626"><?= (int) $missCount ?></div>
    <div class="muted small">草稿 <?= (int) $stat['draft'] ?> · 未开始 <?= (int) $stat['none'] ?></div>
  </div>
  <div class="stat-card"><div class="stat-label">逾期提交</div><div class="stat-value"><?= (int) $stat['late'] ?></div></div>
  <div class="stat-card"><div class="stat-label">周期状态</div><div class="stat-value small"><?= e($periodStatus) ?></div>
    <div class="muted small">截止 <?= e($period['deadline']) ?></div>
  </div>
</div>

<?php if (!$byDept): ?>
  <div class="panel"><p class="muted">还没有需要填报的人员（后台给人员设置「需要写汇报」后才会出现在这里）。</p></div>
<?php endif; ?>

<?php foreach ($byDept as $deptId => $d): ?>
  <div class="panel">
    <div class="toolbar" style="margin-bottom:8px">
      <div class="toolbar-left">
        <h2 class="panel-title" style="margin:0"><?= e($d['name']) ?></h2>
        <div class="muted small">应提交 <?= (int) $d['total'] ?> 人 · 已提交 <b><?= (int) $d['submitted'] ?></b> 人 · 未提交 <b style="color:#dc2626"><?= count($d['missing']) ?></b> 人</div>
      </div>
      <div class="toolbar-right">
        <span class="badge <?= $d['submitted'] === $d['total'] ? 'badge-green' : 'badge-red' ?>">
          <?= $d['total'] > 0 ? round($d['submitted'] / $d['total'] * 100) : 0 ?>% 已交
        </span>
      </div>
    </div>
    <?php if ($d['missing']): ?>
      <table class="table">
        <thead><tr><th>姓名</th><th>岗位</th><th>级别</th><th>状态</th><th style="width:170px">操作</th></tr></thead>
        <tbody>
        <?php foreach ($d['missing'] as $m): ?>
          <tr>
            <td><b><?= e($m['name']) ?></b></td>
            <td><?= e($m['position']) ?></td>
            <td><?= e($m['level_name']) ?></td>
            <td><?= $m['_status'] === 'draft' ? '<span class="badge badge-gray">草稿未提交</span>' : '<span class="badge badge-red">未开始</span>' ?></td>
            <td>
              <form method="post" action="<?= e(url('monitor', 'remind')) ?>" class="inline">
                <?= csrf_field() ?>
                <input type="hidden" name="user_id" value="<?= (int) $m['id'] ?>">
                <input type="hidden" name="period_id" value="<?= (int) $period['id'] ?>">
                <button class="btn-link" type="submit">催办</button>
              </form>
              <a class="btn-link" href="<?= e(url('report', 'fill', ['period_id' => $period['id']])) ?>#<?= (int) $m['id'] ?>" style="display:none">-</a>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    <?php else: ?>
      <p class="muted small">该部门本期全部提交完成 ✅</p>
    <?php endif; ?>
  </div>
<?php endforeach; ?>
