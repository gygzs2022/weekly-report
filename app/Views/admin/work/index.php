<div class="toolbar">
  <form class="filters" method="get" action="admin.php">
    <input type="hidden" name="m" value="work">
    <input type="hidden" name="a" value="index">
    <select class="input" name="dept_id">
      <option value="0">全部部门</option>
      <?php foreach ($deptTree as $d): ?>
        <option value="<?= (int) $d['id'] ?>" <?= (int) $filters['dept_id'] === (int) $d['id'] ? 'selected' : '' ?>><?= str_repeat('　', (int) $d['depth']) . e($d['name']) ?></option>
      <?php endforeach; ?>
    </select>
    <input class="input" type="text" name="keyword" value="<?= e($filters['keyword']) ?>" placeholder="工作项关键词">
    <select class="input" name="created_by">
      <option value="0">全部创建人</option>
      <?php foreach ($users as $u): ?><option value="<?= (int) $u['id'] ?>" <?= (int) $filters['created_by'] === (int) $u['id'] ? 'selected' : '' ?>><?= e($u['name']) ?></option><?php endforeach; ?>
    </select>
    <button class="btn btn-sm" type="submit">查询</button>
    <a class="btn-link" href="<?= e(admin_url('work', 'index')) ?>">重置</a>
  </form>
  <div class="toolbar-right"><span class="badge badge-gray">共 <?= (int) $total ?> 个工作项</span></div>
</div>

<div class="panel">
  <table class="table">
    <thead>
      <tr><th>工作大项</th><th style="width:150px">适用部门</th><th style="width:170px">可选择的人</th><th style="width:110px">创建人</th><th style="width:90px">报表类型</th><th style="width:80px">状态</th><th style="width:130px">操作</th></tr>
    </thead>
    <tbody>
    <?php if (!$rows): ?>
      <tr><td colspan="7" class="empty">还没有工作项。可以在下面「批量粘贴导入」里，把某个部门的工作清单一次性贴进来。</td></tr>
    <?php endif; ?>
    <?php foreach ($rows as $w): ?>
      <tr>
        <td><?= (int) $w['parent_id'] > 0 ? '<span class="tree-mark">└</span>' : '' ?><b><?= e($w['name']) ?></b><?php if ($w['description']): ?><div class="muted small"><?= e($w['description']) ?></div><?php endif; ?></td>
        <td><?= e($w['dept_name']) ?: '<span class="muted">通用</span>' ?></td>
        <td class="muted small">
          <?php $ids = array_filter(array_map('intval', explode(',', (string) $w['allowed_user_ids']))); $names = []; foreach ($ids as $uid) { $names[] = user_name($uid); } ?>
          <?= $names ? e(implode('、', $names)) : '<span class="badge badge-green">所有部门成员</span>' ?>
        </td>
        <td class="muted small"><?= e($w['creator_name']) ?: '<span class="muted">系统</span>' ?><?= $w['level_name'] ? '' : '' ?></td>
        <td><?= e($w['type_name']) ?: '<span class="muted">全部</span>' ?></td>
        <td><?= (int) $w['status'] === 1 ? '<span class="badge badge-green">启用</span>' : '<span class="badge badge-gray">停用</span>' ?></td>
        <td style="white-space:nowrap">
          <form method="post" action="<?= e(admin_url('work', 'move')) ?>" class="inline">
            <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $w['id'] ?>"><input type="hidden" name="dir" value="up">
            <button class="btn-link" type="submit" title="上移">↑</button>
          </form>
          <form method="post" action="<?= e(admin_url('work', 'move')) ?>" class="inline">
            <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $w['id'] ?>"><input type="hidden" name="dir" value="down">
            <button class="btn-link" type="submit" title="下移">↓</button>
          </form>
          <a class="btn-link" href="<?= e(admin_url('work', 'index', ['id' => $w['id'], 'dept_id' => $filters['dept_id']])) ?>">编辑</a>
          <form method="post" action="<?= e(admin_url('work', 'delete')) ?>" class="inline" onsubmit="return confirm('确认删除？');">
            <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $w['id'] ?>">
            <button class="btn-link danger" type="submit">删除</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>

<div class="two-col">
  <div class="panel form-panel">
    <h2 class="panel-title"><?= $editing ? '编辑工作项' : '新增工作项' ?></h2>
    <form method="post" action="<?= e(admin_url('work', 'save')) ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="id" value="<?= $editing ? (int) $editing['id'] : 0 ?>">
      <div class="form-grid">
        <label class="field wide"><span>工作项名称 *</span><input type="text" name="name" value="<?= e($editing ? $editing['name'] : '') ?>" placeholder="如：短视频内容产出 / 商超管理 / 直播场次" required></label>
        <label class="field"><span>适用部门</span>
          <select name="dept_id">
            <option value="0">通用（所有部门）</option>
            <?php foreach ($deptTree as $d): ?>
              <option value="<?= (int) $d['id'] ?>" <?= $editing && (int) $editing['dept_id'] === (int) $d['id'] ? 'selected' : '' ?>><?= str_repeat('　', (int) $d['depth']) . e($d['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label class="field"><span>最低可填级别</span>
          <select name="level_min">
            <option value="0">不限</option>
            <?php foreach ($levels as $lv): ?>
              <option value="<?= (int) $lv['id'] ?>" <?= $editing && (int) $editing['level_min'] === (int) $lv['id'] ? 'selected' : '' ?>><?= e($lv['name']) ?>及以上</option>
            <?php endforeach; ?>
          </select>
        </label>
        <label class="field"><span>适用报表类型</span>
          <select name="type_id">
            <option value="0">全部类型</option>
            <?php foreach ($types as $t): ?>
              <option value="<?= (int) $t['id'] ?>" <?= $editing && (int) $editing['type_id'] === (int) $t['id'] ? 'selected' : '' ?>><?= e($t['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label class="field"><span>状态</span>
          <select name="status">
            <option value="1" <?= !$editing || (int) $editing['status'] === 1 ? 'selected' : '' ?>>启用</option>
            <option value="0" <?= $editing && (int) $editing['status'] === 0 ? 'selected' : '' ?>>停用</option>
          </select>
        </label>
        <label class="field wide"><span>说明</span><input type="text" name="description" value="<?= e($editing ? $editing['description'] : '') ?>"></label>
        <label class="field wide"><span>哪些员工可以选择这一项（不勾 = 该部门所有人）</span>
          <?php $selU = $editing && $editing['allowed_user_ids'] !== '' && $editing['allowed_user_ids'] !== null ? array_map('intval', explode(',', $editing['allowed_user_ids'])) : []; ?>
          <select class="input" name="allowed_users[]" multiple size="7" style="height:auto">
            <?php foreach ($users as $u): ?>
              <option value="<?= (int) $u['id'] ?><?= '' ?>" <?= in_array((int) $u['id'], $selU, true) ? 'selected' : '' ?>><?= e($u['name']) ?>（<?= e($u['dept_name']) ?>）</option>
            <?php endforeach; ?>
          </select>
        </label>
      </div>
      <div class="form-actions">
        <button class="btn btn-primary" type="submit"><?= $editing ? '保存' : '新增' ?></button>
        <?php if ($editing): ?><a class="btn" href="<?= e(admin_url('work', 'index')) ?>">取消</a><?php endif; ?>
      </div>
    </form>
  </div>

  <div class="panel form-panel">
    <h2 class="panel-title">批量粘贴导入</h2>
    <form method="post" action="<?= e(admin_url('work', 'import')) ?>">
      <?= csrf_field() ?>
      <div class="form-grid">
        <label class="field"><span>导入到部门</span>
          <select name="dept_id">
            <option value="0">通用（所有部门）</option>
            <?php foreach ($deptTree as $d): ?>
              <option value="<?= (int) $d['id'] ?>" <?= (int) $filters['dept_id'] === (int) $d['id'] ? 'selected' : '' ?>><?= str_repeat('　', (int) $d['depth']) . e($d['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label class="field"><span>最低可填级别</span>
          <select name="level_min"><option value="0">不限</option>
            <?php foreach ($levels as $lv): ?><option value="<?= (int) $lv['id'] ?>"><?= e($lv['name']) ?>及以上</option><?php endforeach; ?>
          </select>
        </label>
      </div>
      <p class="muted small">每行一个工作项，支持直接粘贴带序号/项目符号的清单（会自动清理）。</p>
      <textarea class="input textarea" name="text" rows="9" placeholder="短视频内容产出&#10;直播场次与时长&#10;商超管理&#10;意向合作洽谈"></textarea>
      <div class="form-actions"><button class="btn btn-primary" type="submit">导入</button></div>
    </form>
  </div>
</div>