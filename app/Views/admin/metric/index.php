<div class="toolbar">
  <div class="toolbar-left">
    <span class="muted">指标卡就是仪表盘上的数字。数据来源是模板里标了「参与统计」的字段，按 <b>周期 + 部门</b> 自动汇总。</span>
  </div>
  <div class="toolbar-right">
    <form method="post" action="<?= e(admin_url('metric', 'generate')) ?>">
      <?= csrf_field() ?>
      <button class="btn btn-primary btn-sm" type="submit">按统计字段一键生成指标卡</button>
    </form>
  </div>
</div>

<div class="panel">
  <table class="table">
    <thead><tr><th>指标名称</th><th>字段</th><th style="width:130px">当前值</th><th>范围</th><th>单位/格式</th><th>状态</th><th style="width:130px">操作</th></tr></thead>
    <tbody>
    <?php if (!$rows): ?>
      <tr><td colspan="7" class="empty">还没有指标卡，点右上角「一键生成」或手动新增。</td></tr>
    <?php endif; ?>
    <?php foreach ($rows as $m): ?>
      <tr>
        <td><b><?= e($m['name']) ?></b></td>
        <td class="muted small"><?= e($m['field_key']) ?><?= $m['scope'] === 'entry' ? '（明细行）' : '（报告级）' ?></td>
        <td class="muted small"><?= $m['dept_ids'] ? '指定部门' : '全公司' ?><?= !empty($m['user_ids']) ? ' · 仅 ' . count(explode(',', $m['user_ids'])) . ' 人可填' : '' ?></td>
        <?php $cur = isset($current[(int) $m['id']]) ? $current[(int) $m['id']] : null; ?>
        <td>
          <?php if ($cur && $cur['rows'] === 1): ?><b><?= e(metric_format($cur['value'], $m)) ?></b> <span class="muted small"><?= e($m['unit']) ?></span><div class="muted small">1 人填报</div>
          <?php elseif ($cur && $cur['rows'] > 1): ?><b><?= (int) $cur['rows'] ?> 人填报</b><div class="muted small">按原值列出</div>
          <?php else: ?><span class="muted">本周期无人填</span><?php endif; ?>
        </td>
        <td><?= e($m['unit']) ?: '-' ?> / <?= e($m['format']) ?></td>
        <td><?= (int) $m['status'] === 1 ? '<span class="badge badge-green">启用</span>' : '<span class="badge badge-gray">停用</span>' ?></td>
        <td>
          <a class="btn btn-sm" href="<?= e(admin_url('metric', 'index', ['id' => $m['id']])) ?>">编辑</a>
          <form method="post" action="<?= e(admin_url('metric', 'delete')) ?>" class="inline" onsubmit="return confirm('确认删除该指标？');">
            <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $m['id'] ?>">
            <button class="btn-link danger" type="submit">删除</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>

<div class="panel form-panel">
  <h2 class="panel-title"><?= $editing ? '编辑指标：' . e($editing['name']) : '新增指标' ?></h2>
    <?php if ($editing): ?><a class="btn-link" style="float:right;font-weight:400" href="<?= e(admin_url('metric', 'index')) ?>">← 返回指标卡列表</a><?php endif; ?>
  <form method="post" action="<?= e(admin_url('metric', 'save')) ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="id" value="<?= $editing ? (int) $editing['id'] : 0 ?>">
    <div class="form-grid">
      <label class="field"><span>指标名称 *</span><input type="text" name="name" value="<?= e($editing ? $editing['name'] : '') ?>" placeholder="如：短视频播放量" required></label>
      <label class="field"><span>统计字段 *</span>
        <select name="field_key">
          <option value="">请选择（模板里标记为参与统计的字段）</option>
          <?php foreach ($candidates as $c): ?>
            <option value="<?= e($c['field_key']) ?>" <?= $editing && $editing['field_key'] === $c['field_key'] ? 'selected' : '' ?>>
              <?= e($c['label']) ?>（<?= e($c['template_name']) ?><?= (int) $c['parent_field_id'] > 0 ? ' · 明细行' : '' ?>）
            </option>
          <?php endforeach; ?>
        </select>
      </label>
      <input type="hidden" name="agg" value="value">
      <label class="field"><span>取值方式</span>
        <input class="input readonly" type="text" value="直接取每周填报值（不求和、不求平均）" readonly>
      </label>
      <label class="field"><span>数据位置</span>
        <select name="scope">
          <option value="report" <?= !$editing || $editing['scope'] === 'report' ? 'selected' : '' ?>>报告级字段（如本周播放量）</option>
          <option value="entry" <?= $editing && $editing['scope'] === 'entry' ? 'selected' : '' ?>>明细行字段</option>
        </select>
      </label>
      <label class="field"><span>单位</span><input type="text" name="unit" value="<?= e($editing ? $editing['unit'] : '') ?>" placeholder="如：元 / 条 / 次"></label>
      <label class="field"><span>显示格式</span>
        <select name="format">
          <?php foreach (['number' => '数字（千分位）', 'money' => '金额（两位小数）', 'percent' => '百分比'] as $k => $v): ?>
            <option value="<?= e($k) ?>" <?= $editing && $editing['format'] === $k ? 'selected' : '' ?>><?= e($v) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label class="field"><span>是否环比上期</span>
        <select name="compare_last">
          <option value="1" <?= !$editing || (int) $editing['compare_last'] === 1 ? 'selected' : '' ?>>是</option>
          <option value="0" <?= $editing && (int) $editing['compare_last'] === 0 ? 'selected' : '' ?>>否</option>
        </select>
      </label>
      <label class="field"><span>排序</span><input type="number" name="sort_no" value="<?= (int) ($editing ? $editing['sort_no'] : 10) ?>"></label>
      <label class="field"><span>状态</span>
        <select name="status">
          <option value="1" <?= !$editing || (int) $editing['status'] === 1 ? 'selected' : '' ?>>启用</option>
          <option value="0" <?= $editing && (int) $editing['status'] === 0 ? 'selected' : '' ?>>停用</option>
        </select>
      </label>
    </div>
    <div class="form-grid">
<h2 class="section-title">适用部门范围（不选 = 全公司）</h2>
      <?php $tree = $deptNested; $name = 'dept_ids[]'; $selected = ($editing && !empty($editing['dept_ids'])) ? array_map('intval', explode(',', $editing['dept_ids'])) : []; $treeKey = 'metric-dept'; ?>
      <?php include APP_PATH . '/Views/partials/dept_tree.php'; ?>

            <label class="field wide"><span>可以填写这一项的人（可多选；留空 = 所有人都能填）</span>
        <?php $selUsers = ($editing && !empty($editing['user_ids'])) ? array_map('intval', explode(',', $editing['user_ids'])) : []; ?>
        <select class="input" name="user_ids[]" multiple size="6" style="height:auto">
          <?php foreach ($users as $u): ?>
            <option value="<?= (int) $u['id'] ?>" <?= in_array((int) $u['id'], $selUsers, true) ? 'selected' : '' ?>><?= e($u['name']) ?>（<?= e($u['dept_name']) ?>）</option>
          <?php endforeach; ?>
        </select>
      </label>
    </div>
    <p class="muted small">规则：<b>选了人 = 这一项只有这些人能在自己的报告里看到并填写</b>，其他人的报告里不显示这一项；仪表盘上这个数字自动汇总这些人的填报。留空 = 所有人可见可填；部门范围留空 = 全公司。</p>
    <div class="form-actions">
      <button class="btn btn-primary" type="submit">保存</button>
      <?php if ($editing): ?><a class="btn" href="<?= e(admin_url('metric', 'index')) ?>">取消</a><?php endif; ?>
    </div>
  </form>
</div>