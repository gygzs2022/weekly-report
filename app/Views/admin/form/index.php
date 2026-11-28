<div class="toolbar">
  <div class="toolbar-left">
    <span class="muted">模板决定「员工填报时长什么样」。不同部门/级别可以用不同模板；同一报表类型只能有一个「默认模板」。</span>
    <form method="post" action="<?= e(admin_url('form', 'seedTypes')) ?>" style="display:inline;margin-left:12px">
      <?= csrf_field() ?>
      <button class="btn btn-sm" type="submit">为已启用报表类型补模板</button>
    </form>
  </div>
</div>

<div class="panel">
  <table class="table">
    <thead>
      <tr>
        <th>模板名称</th><th>报表类型</th><th>适用部门</th><th>适用级别</th>
        <th>默认</th><th>字段数</th><th>状态</th><th style="width:220px">操作</th>
      </tr>
    </thead>
    <tbody>
    <?php if (!$templates): ?>
      <tr><td colspan="8" class="empty">还没有模板，用下面的表单新建一个。</td></tr>
    <?php endif; ?>
    <?php foreach ($templates as $t): ?>
      <tr>
        <td><b><?= e($t['name']) ?></b></td>
        <td><?= e($t['type_name']) ?></td>
        <td><?= $t['dept_id'] ? e($t['dept_name']) : '<span class="muted">全部部门</span>' ?></td>
        <td><?= $t['level_id'] ? e($t['level_name']) : '<span class="muted">不限</span>' ?></td>
        <td><?= (int) $t['is_default'] === 1 ? '<span class="badge badge-blue">默认</span>' : '' ?></td>
        <td><?= (int) $t['field_count'] ?></td>
        <td><?= (int) $t['status'] === 1 ? '<span class="badge badge-green">启用</span>' : '<span class="badge badge-gray">停用</span>' ?></td>
        <td>
          <a class="btn-link" href="<?= e(admin_url('form', 'edit', ['id' => $t['id']])) ?>">设计字段</a>
          <form method="post" action="<?= e(admin_url('form', 'duplicate')) ?>" class="inline">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= (int) $t['id'] ?>">
            <button class="btn-link" type="submit">复制</button>
          </form>
          <form method="post" action="<?= e(admin_url('form', 'deleteTemplate')) ?>" class="inline" onsubmit="return confirm('确认删除该模板及其字段？');">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= (int) $t['id'] ?>">
            <button class="btn-link danger" type="submit">删除</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>

<div class="panel form-panel">
  <h2 class="panel-title">新建模板</h2>
  <form method="post" action="<?= e(admin_url('form', 'saveTemplate')) ?>">
    <?= csrf_field() ?>
    <div class="form-grid">
      <label class="field"><span>模板名称 *</span><input type="text" name="name" placeholder="如：新媒体管理部周报模板" required></label>
      <label class="field"><span>报表类型</span>
        <select name="type_id">
          <?php foreach ($types as $t): ?>
            <option value="<?= (int) $t['id'] ?>" <?= $t['code'] === 'weekly' ? 'selected' : '' ?>><?= e($t['name']) ?><?= (int) $t['enabled'] === 1 ? '' : '（未启用）' ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label class="field"><span>适用部门（可空 = 全部部门）</span>
        <select name="dept_id">
          <option value="0">全部部门</option>
          <?php foreach ($deptTree as $d): ?>
            <option value="<?= (int) $d['id'] ?>"><?= str_repeat('　', (int) $d['depth']) . e($d['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label class="field"><span>适用级别（可空 = 不限）</span>
        <select name="level_id">
          <option value="0">不限</option>
          <?php foreach ($levels as $lv): ?>
            <option value="<?= (int) $lv['id'] ?>"><?= e($lv['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label class="field"><span>设为默认模板</span>
        <select name="is_default">
          <option value="0">否</option>
          <option value="1">是</option>
        </select>
      </label>
      <label class="field"><span>排序</span><input type="number" name="sort_no" value="10"></label>
    </div>
    <div class="form-actions"><button class="btn btn-primary" type="submit">创建并设计字段</button></div>
  </form>
</div>
