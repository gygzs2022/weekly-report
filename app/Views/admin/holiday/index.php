<div class="toolbar">
  <form class="filters" method="get" action="admin.php">
    <input type="hidden" name="m" value="holiday">
    <input type="hidden" name="a" value="index">
    <label class="checkbox">年份
      <input class="input w120" type="number" name="year" value="<?= (int) $year ?>" min="2000" max="2100">
    </label>
    <button class="btn btn-sm" type="submit">切换</button>
  </form>
  <div class="toolbar-right">
    <?php foreach ($years as $y): ?>
      <a class="btn-link" href="<?= e(admin_url('holiday', 'index', ['year' => $y['year']])) ?>"><?= (int) $y['year'] ?>年(<?= (int) $y['cnt'] ?>)</a>
    <?php endforeach; ?>
  </div>
</div>

<div class="panel">
  <div class="mini-stats">
    <div class="mini-stat"><span class="mini-num"><?= (int) $holidayCnt ?></span><span class="mini-label">法定节假日</span></div>
    <div class="mini-stat"><span class="mini-num"><?= count($rows) - (int) $holidayCnt ?></span><span class="mini-label">调休上班日</span></div>
    <div class="mini-stat"><span class="mini-num"><?= (int) $workdays ?></span><span class="mini-label"><?= (int) $year ?> 年工作日</span></div>
  </div>
  <p class="muted small">系统按这张日历判断「工作日」：法定节假日算休息；调休上班日即使是周末也算工作日。周报默认截止时间 = 本周期最后一个工作日。</p>
</div>

<div class="two-col">
  <div class="panel">
    <h2 class="panel-title">添加假期 / 调休（支持时间范围）</h2>
    <form method="post" action="<?= e(admin_url('holiday', 'saveRange')) ?>">
      <?= csrf_field() ?>
      <div class="form-grid">
        <label class="field"><span>开始日期</span><input type="date" name="start_date" value="<?= (int) $year ?>-10-01" required></label>
        <label class="field"><span>结束日期（留空 = 只加一天）</span><input type="date" name="end_date"></label>
        <label class="field"><span>类型</span>
          <select name="day_type">
            <option value="holiday">法定节假日（休息）</option>
            <option value="workday">调休上班（周末上班）</option>
          </select>
        </label>
        <label class="field"><span>名称</span><input type="text" name="name" placeholder="如：国庆节 / 春节调休"></label>
      </div>
      <div class="form-actions"><button class="btn btn-primary" type="submit">保存</button></div>
      <p class="muted small">例：开始 <b>2026-10-01</b>、结束 <b>2026-10-07</b>、类型「法定节假日」、名称「国庆节」→ 一次写入 7 天。已存在的日期会被覆盖更新。</p>
    </form>
    <hr class="sep">
    <h2 class="panel-title">按范围删除</h2>
    <form method="post" action="<?= e(admin_url('holiday', 'deleteRange')) ?>" onsubmit="return confirm('确认删除该范围内的所有日期？');">
      <?= csrf_field() ?>
      <div class="form-grid">
        <label class="field"><span>开始日期</span><input type="date" name="start_date" required></label>
        <label class="field"><span>结束日期（留空 = 只删一天）</span><input type="date" name="end_date"></label>
      </div>
      <div class="form-actions"><button class="btn" type="submit">删除范围内记录</button></div>
    </form>
  </div>

  <div class="panel">
    <h2 class="panel-title">批量导入</h2>
    <form method="post" action="<?= e(admin_url('holiday', 'import')) ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="year" value="<?= (int) $year ?>">
      <p class="muted small">每行一条，格式：<b>日期 类型 名称</b>。类型写「假期」或「上班」。<br>例如：<br>2026-10-01 假期 国庆节<br>2026-10-10 上班 调休</p>
      <textarea name="text" rows="8" class="input textarea" placeholder="2026-10-01 假期 国庆节&#10;2026-10-10 上班 调休"></textarea>
      <div class="form-actions"><button class="btn btn-primary" type="submit">导入</button></div>
    </form>
  </div>
</div>

<div class="panel">
  <h2 class="panel-title"><?= (int) $year ?> 年日历明细（<?= count($rows) ?> 条）</h2>
  <table class="table">
    <thead>
      <tr><th style="width:130px">日期</th><th style="width:80px">星期</th><th style="width:130px">类型</th><th>名称</th><th style="width:90px">操作</th></tr>
    </thead>
    <tbody>
    <?php if (!$rows): ?>
      <tr><td colspan="5" class="empty"><?= (int) $year ?> 年还没有录入节假日和调休。建议按国务院公布的放假安排录入。</td></tr>
    <?php endif; ?>
    <?php foreach ($rows as $row): ?>
      <tr>
        <td><b><?= e($row['holiday_date']) ?></b></td>
        <td class="muted"><?= e(['', '周一', '周二', '周三', '周四', '周五', '周六', '周日'][(int) date('N', strtotime($row['holiday_date']))]) ?></td>
        <td>
          <?php if ($row['day_type'] === 'holiday'): ?>
            <span class="badge badge-red">法定节假日</span>
          <?php else: ?>
            <span class="badge badge-blue">调休上班</span>
          <?php endif; ?>
        </td>
        <td><?= e($row['name']) ?></td>
        <td>
          <form method="post" action="<?= e(admin_url('holiday', 'delete')) ?>" class="inline" onsubmit="return confirm('确认删除该日期？');">
            <?= csrf_field() ?>
            <input type="hidden" name="holiday_date" value="<?= e($row['holiday_date']) ?>">
            <button class="btn-link danger" type="submit">删除</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>