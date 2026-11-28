<?php
  $sel = function ($w) {
    $ids = array_filter(array_map('intval', explode(',', (string) $w['allowed_user_ids'])));
    $names = [];
    foreach ($ids as $id) { $names[] = user_name($id); }
    return $names;
  };
?>
<div class="toolbar no-print">
  <div class="toolbar-left">
    <form method="get" action="index.php" class="filters">
      <input type="hidden" name="m" value="works">
      <input type="hidden" name="a" value="index">
      <span class="muted">部门</span>
      <select class="input" name="dept_id" onchange="this.form.submit()">
        <?php foreach ($deptTree as $d): ?>
          <option value="<?= (int) $d['id'] ?>" <?= (int) $d['id'] === (int) $deptId ? 'selected' : '' ?>><?= str_repeat('　', (int) $d['depth']) . e($d['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </form>
  </div>
  <div class="toolbar-right muted small">工作大项只有一级：员工填周报时从这里选「工作大项」，具体做了什么写在「工作内容」里。</div>
</div>

<div class="two-col">
  <div class="panel">
    <h2 class="panel-title"><?= e($deptName) ?> 的工作大项（<?= count($cats) ?> 个）</h2>
    <table class="table">
      <thead><tr><th>工作大项</th><th>可选择的人</th><th style="width:120px">操作</th></tr></thead>
      <tbody>
      <?php if (!$cats): ?>
        <tr><td colspan="3" class="empty">还没有工作大项，右边先加一个（比如「设计工作」）。</td></tr>
      <?php endif; ?>
      <?php foreach ($cats as $c): ?>
        <?php $names = $sel($c); ?>
        <tr>
          <td><b><?= e($c['name']) ?></b></td>
          <td class="muted small"><?= $names ? e(implode('、', $names)) . ' 可选' : '<span class="badge badge-green">全部门可选</span>' ?></td>
          <td style="white-space:nowrap">
            <form method="post" action="<?= e(url('works', 'move')) ?>" class="inline">
              <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $c['id'] ?>"><input type="hidden" name="dir" value="up"><input type="hidden" name="dept_id" value="<?= (int) $deptId ?>">
              <button class="btn-link" type="submit" title="上移">↑</button>
            </form>
            <form method="post" action="<?= e(url('works', 'move')) ?>" class="inline">
              <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $c['id'] ?>"><input type="hidden" name="dir" value="down"><input type="hidden" name="dept_id" value="<?= (int) $deptId ?>">
              <button class="btn-link" type="submit" title="下移">↓</button>
            </form>
            <a class="btn-link" href="<?= e(url('works', 'index', ['dept_id' => $deptId, 'edit' => $c['id']])) ?>">编辑</a>
            <form method="post" action="<?= e(url('works', 'delete')) ?>" class="inline" onsubmit="return confirm('确认删除「<?= js_string($c['name']) ?>」？');">
              <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
              <button class="btn-link danger" type="submit">删除</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <div class="panel form-panel">
    <h2 class="panel-title"><?= $editing ? '编辑：' . e($editing['name']) : '新增工作大项' ?></h2>
    <form method="post" action="<?= e(url('works', 'save')) ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="id" value="<?= $editing ? (int) $editing['id'] : 0 ?>">
      <input type="hidden" name="dept_id" value="<?= (int) $deptId ?>">
      <div class="form-grid">
        <label class="field wide"><span>工作大项名称 *</span><input type="text" name="name" value="<?= e($editing ? $editing['name'] : '') ?>" placeholder="如：设计工作 / 生产类工作"></label>
      </div>
      <label class="field wide"><span>哪些员工可以选择这一项（不勾 = 全部门都能选）</span>
        <?php $selIds = $editing && $editing['allowed_user_ids'] !== '' && $editing['allowed_user_ids'] !== null ? array_map('intval', explode(',', $editing['allowed_user_ids'])) : []; ?>
        <select class="input" name="allowed_users[]" multiple size="8" style="height:auto">
          <?php foreach ($allUsers as $u): ?>
            <option value="<?= (int) $u['id'] ?>" <?= in_array((int) $u['id'], $selIds, true) ? 'selected' : '' ?>><?= e($u['name']) ?>（<?= e($u['dept_name']) ?>）</option>
          <?php endforeach; ?>
        </select>
      </label>
      <p class="muted small">勾了人以后，<b>没被勾的员工填周报时不会看到这一项</b>（他们的报告里也没有）。不勾就是全部门都能选。</p>
      <div class="form-actions">
        <button class="btn btn-primary" type="submit"><?= $editing ? '保存' : '添加' ?></button>
        <?php if ($editing): ?><a class="btn" href="<?= e(url('works', 'index', ['dept_id' => $deptId])) ?>">取消</a><?php endif; ?>
      </div>
    </form>
  </div>
</div>
