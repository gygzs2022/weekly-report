<?php
  $editing = $editing ?: null;
  $editOptions = '';
  if ($editing && !empty($editing['options_json'])) {
    $arr = json_decode($editing['options_json'], true);
    if (is_array($arr)) { $editOptions = implode("
", $arr); }
  }
  $topFields = [];
  foreach ($tree as $f) {
    if ($f['field_type'] === 'table') { $topFields[] = $f; }
  }
?>
<div class="toolbar">
  <div class="toolbar-left">
    <a class="btn-link" href="<?= e(admin_url('form', 'index')) ?>">← 返回模板列表</a>
  </div>
  <div class="toolbar-right">
    <span class="muted small">模板 ID <?= (int) $tpl['id'] ?> · 共 <?= count($tree) ?> 个顶级字段</span>
  </div>
</div>

<div class="panel">
  <h2 class="panel-title">模板信息</h2>
  <form method="post" action="<?= e(admin_url('form', 'saveTemplate')) ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="id" value="<?= (int) $tpl['id'] ?>">
    <div class="form-grid">
      <label class="field"><span>模板名称</span><input type="text" name="name" value="<?= e($tpl['name']) ?>"></label>
      <label class="field"><span>报表类型</span>
        <select name="type_id">
          <?php foreach ($types as $t): ?>
            <option value="<?= (int) $t['id'] ?>" <?= (int) $t['id'] === (int) $tpl['type_id'] ? 'selected' : '' ?>><?= e($t['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label class="field"><span>适用部门</span>
        <select name="dept_id">
          <option value="0">全部部门</option>
          <?php foreach ($deptTree as $d): ?>
            <option value="<?= (int) $d['id'] ?>" <?= (int) $d['id'] === (int) $tpl['dept_id'] ? 'selected' : '' ?>><?= str_repeat('　', (int) $d['depth']) . e($d['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label class="field"><span>适用级别</span>
        <select name="level_id">
          <option value="0">不限</option>
          <?php foreach ($levels as $lv): ?>
            <option value="<?= (int) $lv['id'] ?>" <?= (int) $lv['id'] === (int) $tpl['level_id'] ? 'selected' : '' ?>><?= e($lv['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label class="field"><span>默认模板</span>
        <select name="is_default">
          <option value="1" <?= (int) $tpl['is_default'] === 1 ? 'selected' : '' ?>>是</option>
          <option value="0" <?= (int) $tpl['is_default'] === 0 ? 'selected' : '' ?>>否</option>
        </select>
      </label>
      <label class="field"><span>状态</span>
        <select name="status">
          <option value="1" <?= (int) $tpl['status'] === 1 ? 'selected' : '' ?>>启用</option>
          <option value="0" <?= (int) $tpl['status'] === 0 ? 'selected' : '' ?>>停用</option>
        </select>
      </label>
    </div>
    <div class="form-actions"><button class="btn btn-primary" type="submit">保存模板信息</button></div>
  </form>
</div>

<div class="panel">
  <h2 class="panel-title">字段设计</h2>
  <table class="table">
    <thead>
      <tr>
        <th style="width:70px">排序</th><th>字段名称</th><th style="width:130px">类型</th>
        <th style="width:70px">必填</th><th style="width:130px">分组</th><th style="width:150px">标识 key</th>
        <th style="width:70px">统计</th><th style="width:150px">操作</th>
      </tr>
    </thead>
    <tbody>
    <?php foreach ($tree as $f): ?>
      <tr>
        <td class="nowrap">
          <form method="post" action="<?= e(admin_url('form', 'moveField')) ?>" class="inline">
            <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $f['id'] ?>"><input type="hidden" name="dir" value="up">
            <button class="btn-link" type="submit">↑</button>
          </form>
          <form method="post" action="<?= e(admin_url('form', 'moveField')) ?>" class="inline">
            <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $f['id'] ?>"><input type="hidden" name="dir" value="down">
            <button class="btn-link" type="submit">↓</button>
          </form>
        </td>
        <td><b><?= e($f['label']) ?></b></td>
        <td><?= e(isset($fieldTypes[$f['field_type']]) ? $fieldTypes[$f['field_type']] : $f['field_type']) ?></td>
        <td><?= (int) $f['required'] === 1 ? '<span class="badge badge-red">必填</span>' : '<span class="muted">-</span>' ?></td>
        <td class="muted"><?= e($f['group_name']) ?></td>
        <td class="muted small"><?= e($f['field_key']) ?></td>
        <td><?= (int) $f['stat_enabled'] === 1 ? '<span class="badge badge-blue">参与</span>' : '<span class="muted">-</span>' ?></td>
        <td>
          <a class="btn-link" href="<?= e(admin_url('form', 'edit', ['id' => $tpl['id'], 'field_id' => $f['id']])) ?>">编辑</a>
          <form method="post" action="<?= e(admin_url('form', 'deleteField')) ?>" class="inline" onsubmit="return confirm('确认删除字段「<?= js_string($f['label']) ?>」？');">
            <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $f['id'] ?>">
            <button class="btn-link danger" type="submit">删除</button>
          </form>
        </td>
      </tr>
      <?php foreach ($f['children'] as $c): ?>
        <tr class="child-row">
          <td class="nowrap">
            <form method="post" action="<?= e(admin_url('form', 'moveField')) ?>" class="inline">
              <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $c['id'] ?>"><input type="hidden" name="dir" value="up">
              <button class="btn-link" type="submit">↑</button>
            </form>
            <form method="post" action="<?= e(admin_url('form', 'moveField')) ?>" class="inline">
              <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $c['id'] ?>"><input type="hidden" name="dir" value="down">
              <button class="btn-link" type="submit">↓</button>
            </form>
          </td>
          <td><span class="tree-mark">└</span><?= e($c['label']) ?></td>
          <td><?= e(isset($fieldTypes[$c['field_type']]) ? $fieldTypes[$c['field_type']] : $c['field_type']) ?></td>
          <td><?= (int) $c['required'] === 1 ? '<span class="badge badge-red">必填</span>' : '<span class="muted">-</span>' ?></td>
          <td class="muted">-</td>
          <td class="muted small"><?= e($c['field_key']) ?></td>
          <td><?= (int) $c['stat_enabled'] === 1 ? '<span class="badge badge-blue">参与</span>' : '<span class="muted">-</span>' ?></td>
          <td>
            <a class="btn-link" href="<?= e(admin_url('form', 'edit', ['id' => $tpl['id'], 'field_id' => $c['id']])) ?>">编辑</a>
            <form method="post" action="<?= e(admin_url('form', 'deleteField')) ?>" class="inline" onsubmit="return confirm('确认删除该子字段？');">
              <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
              <button class="btn-link danger" type="submit">删除</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>

<div class="panel form-panel">
  <h2 class="panel-title"><?= $editing ? '编辑字段：' . e($editing['label']) : '新增字段' ?></h2>
  <form method="post" action="<?= e(admin_url('form', 'saveField')) ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="template_id" value="<?= (int) $tpl['id'] ?>">
    <input type="hidden" name="id" value="<?= $editing ? (int) $editing['id'] : 0 ?>">
    <div class="form-grid">
      <label class="field"><span>字段名称 *</span><input type="text" name="label" value="<?= e($editing ? $editing['label'] : '') ?>" required></label>
      <label class="field"><span>字段类型</span>
        <select name="field_type">
          <?php foreach ($fieldTypes as $k => $v): ?>
            <option value="<?= e($k) ?>" <?= $editing && $editing['field_type'] === $k ? 'selected' : '' ?>><?= e($v) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label class="field"><span>所属明细表（做子字段时选）</span>
        <select name="parent_field_id">
          <option value="0">（顶级字段）</option>
          <?php foreach ($topFields as $tf): if ($editing && (int) $tf['id'] === (int) $editing['id']) continue; ?>
            <option value="<?= (int) $tf['id'] ?>" <?= $editing && (int) $editing['parent_field_id'] === (int) $tf['id'] ? 'selected' : '' ?>><?= e($tf['label']) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label class="field"><span>分组标题（可空）</span><input type="text" name="group_name" value="<?= e($editing ? $editing['group_name'] : '') ?>" placeholder="如：本周数据"></label>
      <label class="field"><span>单选/多选 选项（每行一个）</span>
        <textarea class="input textarea" name="options_text" rows="3"><?= e($editOptions) ?></textarea>
      </label>
      <label class="field"><span>默认值 / 自动带出</span>
        <input type="text" name="default_value" value="<?= e($editing ? $editing['default_value'] : '') ?>" placeholder="current_user / current_dept / period_deadline_date">
      </label>
      <label class="field"><span>公式（可选）</span><input type="text" name="formula" value="<?= e($editing ? $editing['formula'] : '') ?>"></label>
      <label class="field"><span>列宽(px)</span><input type="number" name="col_width" value="<?= (int) ($editing ? $editing['col_width'] : 160) ?>"></label>
      <label class="field"><span>必填</span>
        <select name="required">
          <option value="0" <?= $editing && (int) $editing['required'] === 0 ? 'selected' : '' ?>>否</option>
          <option value="1" <?= $editing && (int) $editing['required'] === 1 ? 'selected' : '' ?>>是</option>
        </select>
      </label>
      <label class="field"><span>参与统计（做指标卡时可求和）</span>
        <select name="stat_enabled">
          <option value="0" <?= !$editing || (int) $editing['stat_enabled'] === 0 ? 'selected' : '' ?>>否</option>
          <option value="1" <?= $editing && (int) $editing['stat_enabled'] === 1 ? 'selected' : '' ?>>是</option>
        </select>
      </label>
    </div>
    <div class="form-actions">
      <button class="btn btn-primary" type="submit"><?= $editing ? '保存字段' : '添加字段' ?></button>
      <?php if ($editing): ?>
        <a class="btn" href="<?= e(admin_url('form', 'edit', ['id' => $tpl['id']])) ?>">取消编辑</a>
      <?php endif; ?>
    </div>
  </form>
</div>
