<?php
  $currentType = null;
  foreach ($types as $t) { if ((int) $t['id'] === (int) $typeId) { $currentType = $t; } }
  $weekdayNames = [1 => '周一', 2 => '周二', 3 => '周三', 4 => '周四', 5 => '周五', 6 => '周六', 7 => '周日'];
?>
<div class="tabs">
  <?php foreach ($types as $t): ?>
    <a class="tab <?= (int) $t['id'] === (int) $typeId ? 'active' : '' ?>" href="<?= e(admin_url('period', 'index', ['type_id' => $t['id'], 'year' => $year])) ?>">
      <?= e($t['name']) ?><?= (int) $t['enabled'] === 1 ? '' : '<span class="tab-off">未启用</span>' ?>
    </a>
  <?php endforeach; ?>
</div>

<div class="panel">
  <h2 class="panel-title"><?= e($currentType ? $currentType['name'] : '') ?> · 规则设置</h2>
  <form method="post" action="<?= e(admin_url('period', 'saveType')) ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="id" value="<?= (int) $typeId ?>">
    <input type="hidden" name="year" value="<?= (int) $year ?>">
    <div class="form-grid">
      <label class="field"><span>是否启用该报表类型</span>
        <select name="enabled">
          <option value="1" <?= $currentType && (int) $currentType['enabled'] === 1 ? 'selected' : '' ?>>启用</option>
          <option value="0" <?= $currentType && (int) $currentType['enabled'] === 0 ? 'selected' : '' ?>>停用</option>
        </select>
      </label>
      <label class="field"><span>截止时间规则</span>
        <select name="holiday_policy">
          <?php foreach (['last_workday' => '本周期最后一个工作日（默认，遇节假日自动提前）', 'keep' => '固定星期几（不随节假日调整）', 'next_workday' => '周期结束后第一个工作日（顺延）', 'post_holiday' => '假期最后一天'] as $k => $v): ?>
            <option value="<?= e($k) ?>" <?= $currentType && $currentType['holiday_policy'] === $k ? 'selected' : '' ?>><?= e($v) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label class="field"><span>固定截止星期（仅"固定星期几"时生效）</span>
        <select name="deadline_weekday">
          <?php foreach ($weekdayNames as $k => $v): ?>
            <option value="<?= (int) $k ?>" <?= $currentType && (int) $currentType['deadline_weekday'] === (int) $k ? 'selected' : '' ?>><?= e($v) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label class="field"><span>截止时刻</span>
        <input type="text" name="deadline_time" value="<?= e($currentType ? $currentType['deadline_time'] : '23:59') ?>" placeholder="23:59">
      </label>
      <label class="field"><span>逾期后是否允许补交</span>
        <select name="allow_late">
          <option value="1" <?= $currentType && (int) $currentType['allow_late'] === 1 ? 'selected' : '' ?>>允许补交（标记逾期）</option>
          <option value="0" <?= $currentType && (int) $currentType['allow_late'] === 0 ? 'selected' : '' ?>>截止后不能再交</option>
        </select>
      </label>
      <label class="field"><span>提交后是否允许本人撤回</span>
        <select name="allow_withdraw">
          <option value="1" <?= $currentType && (int) $currentType['allow_withdraw'] === 1 ? 'selected' : '' ?>>允许撤回（本人可改）</option>
          <option value="0" <?= $currentType && (int) $currentType['allow_withdraw'] === 0 ? 'selected' : '' ?>>不允许撤回</option>
        </select>
      </label>
      <label class="field"><span>是否需要上级审阅</span>
        <select name="need_review">
          <option value="1" <?= $currentType && (int) $currentType['need_review'] === 1 ? 'selected' : '' ?>>需要</option>
          <option value="0" <?= $currentType && (int) $currentType['need_review'] === 0 ? 'selected' : '' ?>>不需要</option>
        </select>
      </label>
    </div>
    <div class="form-actions">
      <button class="btn btn-primary" type="submit">保存规则并按新规则重算本年度周期</button>
    </div>
    <p class="muted small">规则改变后，系统会重算 <?= (int) $year ?> 年所有<strong>未被手工改过</strong>的周期截止时间。</p>
  </form>
</div>

<div class="two-col">
  <div class="panel">
    <h2 class="panel-title">周期生成</h2>
    <form method="post" action="<?= e(admin_url('period', 'generate')) ?>" class="filters">
      <?= csrf_field() ?>
      <input type="hidden" name="type_id" value="<?= (int) $typeId ?>">
      <label class="field inline-field"><span>年份</span>
        <input class="input w120" type="number" name="year" value="<?= (int) $year ?>" min="2000" max="2100">
      </label>
      <button class="btn btn-primary" type="submit">生成 / 刷新该年周期</button>
    </form>
    <p class="muted small">周报按 ISO 周（周一~周日）；月报/季报/年报按自然月季年。重复生成不会覆盖手工调整过的截止时间。</p>
    <hr class="sep">
    <h2 class="panel-title">按日期查周期</h2>
    <form method="get" action="admin.php" class="filters">
      <input type="hidden" name="m" value="period">
      <input type="hidden" name="a" value="index">
      <input type="hidden" name="type_id" value="<?= (int) $typeId ?>">
      <input type="hidden" name="year" value="<?= (int) $year ?>">
      <input class="input" type="date" name="lookup_date" value="<?= e($lookupDate) ?>">
      <button class="btn btn-sm" type="submit">查询</button>
    </form>
    <?php if ($lookupDate): ?>
      <?php if ($lookup): ?>
        <table class="table">
          <tr><th style="width:96px">周期</th><td><?= e($lookup['name']) ?></td></tr>
          <tr><th>起止</th><td><?= e($lookup['start_date']) ?> ~ <?= e($lookup['end_date']) ?></td></tr>
          <tr><th>截止</th><td><b><?= e($lookup['deadline']) ?></b> <?= (int) $lookup['is_manual_deadline'] === 1 ? '<span class="badge badge-gray">手工调整</span>' : '' ?></td></tr>
          <tr><th>状态</th><td><?= e(period_status($lookup)) ?></td></tr>
        </table>
      <?php else: ?>
        <p class="muted">该日期没有对应周期，请先在上方生成 <?= (int) $year ?> 年的周期。</p>
      <?php endif; ?>
    <?php endif; ?>
    <hr class="sep">
    <p class="muted small">节假日日历（<?= (int) $year ?> 年）：已录入 <b><?= (int) $holidayCnt ?></b> 条 · <a href="<?= e(admin_url('holiday', 'index', ['year' => $year])) ?>">去维护节假日</a></p>
  </div>

  <div class="panel">
    <h2 class="panel-title">本年度周期概览</h2>
    <div class="mini-stats">
      <div class="mini-stat"><span class="mini-num"><?= count($periods) ?></span><span class="mini-label">周期总数</span></div>
      <div class="mini-stat"><span class="mini-num"><?= (int) $stat['进行中'] ?></span><span class="mini-label">进行中</span></div>
      <div class="mini-stat"><span class="mini-num"><?= (int) $stat['未开始'] ?></span><span class="mini-label">未开始</span></div>
      <div class="mini-stat"><span class="mini-num"><?= (int) $stat['已截止'] ?></span><span class="mini-label">已截止</span></div>
    </div>
  </div>
</div>

<div class="panel">
  <h2 class="panel-title"><?= (int) $year ?> 年 <?= e($currentType ? $currentType['name'] : '') ?> 周期列表</h2>
  <table class="table">
    <thead>
      <tr>
        <th style="width:60px">序号</th>
        <th>周期名称</th>
        <th>起止日期</th>
        <th>截止时间</th>
        <th style="width:90px">状态</th>
        <th style="width:330px">操作</th>
      </tr>
    </thead>
    <tbody>
    <?php if (!$periods): ?>
      <tr><td colspan="6" class="empty">还没有周期，点上方「生成 / 刷新该年周期」。</td></tr>
    <?php endif; ?>
    <?php foreach ($periods as $p): ?>
      <tr>
        <td><?= (int) $p['seq_no'] ?></td>
        <td><b><?= e($p['name']) ?></b></td>
        <td class="muted"><?= e($p['start_date']) ?> ~ <?= e($p['end_date']) ?></td>
        <td>
          <b><?= e($p['deadline']) ?></b>
          <?php if ((int) $p['is_manual_deadline'] === 1): ?><span class="badge badge-gray">手工</span><?php endif; ?>
        </td>
        <td>
          <?php $st = period_status($p); ?>
          <span class="badge <?= $st === '进行中' ? 'badge-green' : ($st === '已截止' ? 'badge-red' : 'badge-gray') ?>"><?= e($st) ?></span>
        </td>
        <td>
          <form method="post" action="<?= e(admin_url('period', 'updateDeadline')) ?>" class="inline-form">
            <?= csrf_field() ?>
            <input type="hidden" name="period_id" value="<?= (int) $p['id'] ?>">
            <input class="input-inline" type="datetime-local" name="deadline" value="<?= e(str_replace(' ', 'T', substr($p['deadline'], 0, 16))) ?>">
            <button class="btn btn-sm" type="submit">改截止</button>
          </form>
          <?php if ((int) $p['is_manual_deadline'] === 1): ?>
            <form method="post" action="<?= e(admin_url('period', 'resetDeadline')) ?>" class="inline">
              <?= csrf_field() ?>
              <input type="hidden" name="period_id" value="<?= (int) $p['id'] ?>">
              <button class="btn-link" type="submit" title="按规则重新计算">恢复自动</button>
            </form>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
