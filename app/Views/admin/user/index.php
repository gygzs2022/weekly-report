<div class="toolbar">
  <form class="filters" method="get" action="admin.php">
    <input type="hidden" name="m" value="user">
    <select class="input" name="company_id">
      <option value="0">全部公司</option>
      <?php foreach ($companies as $c): ?>
        <option value="<?= (int) $c['id'] ?>" <?= (int) $filters['company_id'] === (int) $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
      <?php endforeach; ?>
    </select>
    <input type="hidden" name="a" value="index">
    <input class="input" type="text" name="keyword" value="<?= e($filters['keyword']) ?>" placeholder="姓名 / 账号 / 岗位">
    <select class="input" name="dept_id">
      <option value="0">全部部门</option>
      <?php foreach ($tree as $d): ?>
        <option value="<?= (int) $d['id'] ?>" <?= (int) $filters['dept_id'] === (int) $d['id'] ? 'selected' : '' ?>><?= str_repeat('　', (int) $d['depth']) . e($d['name']) ?></option>
      <?php endforeach; ?>
    </select>
    <select class="input" name="level_id">
      <option value="">全部级别</option>
      <?php foreach ($levels as $lv): ?>
        <option value="<?= (int) $lv['id'] ?>" <?= (string) $filters['level_id'] === (string) $lv['id'] ? 'selected' : '' ?>><?= e($lv['name']) ?></option>
      <?php endforeach; ?>
    </select>
    <select class="input" name="need_report">
      <option value="">是否写汇报</option>
      <option value="1" <?= (string) $filters['need_report'] === '1' ? 'selected' : '' ?>>需要写汇报</option>
      <option value="0" <?= (string) $filters['need_report'] === '0' ? 'selected' : '' ?>>不需要写汇报</option>
    </select>
    <select class="input" name="status">
      <option value="">全部状态</option>
      <option value="1" <?= (string) $filters['status'] === '1' ? 'selected' : '' ?>>在职</option>
      <option value="0" <?= (string) $filters['status'] === '0' ? 'selected' : '' ?>>离职</option>
    </select>
    <button class="btn btn-sm" type="submit">查询</button>
    <a class="btn-link" href="<?= e(admin_url('user', 'index')) ?>">重置</a>
  </form>
  <div class="toolbar-right">
    <span class="badge badge-gray">不需要写汇报：<?= (int) $noReporters ?> 人</span>
    <a class="btn btn-primary btn-sm" href="<?= e(admin_url('user', 'form')) ?>">+ 新增人员</a>
  </div>
</div>

<form method="post" action="<?= e(admin_url('user', 'bulkReport')) ?>" id="bulk-form">
  <?= csrf_field() ?>
  <input type="hidden" name="value" id="bulk-value" value="0">
  <div class="bulk-bar">
    <label class="checkbox"><input type="checkbox" id="check-all"> 全选本页</label>
    <button class="btn btn-sm" type="button" onclick="submitBulk(1)">把选中的人设为「需要写汇报」</button>
    <button class="btn btn-sm" type="button" onclick="submitBulk(0)">把选中的人设为「不需要写汇报」</button>
    <span class="muted small">不需要写汇报的人：不会出现在未交名单、不会收到提醒，也可以随时改回来。</span>
  </div>

  <div class="panel">
    <table class="table">
      <thead>
        <tr>
          <th style="width:36px"></th>
          <th>姓名</th>
          <th>账号</th>
          <th style="width:170px">公司</th><th>部门</th>
          <th>岗位</th>
          <th>级别</th>
          <th>直属上级</th>
          <th>需要写汇报</th>
          <th>状态</th>
          <th style="width:190px">操作</th>
        </tr>
      </thead>
      <tbody>
      <?php if (!$rows): ?>
        <tr><td colspan="11" class="empty">没有符合条件的人员。</td></tr>
      <?php endif; ?>
      <?php foreach ($rows as $u): ?>
        <tr class="<?= (int) $u['need_report'] === 0 ? 'row-muted' : '' ?>">
          <td><input type="checkbox" name="ids[]" value="<?= (int) $u['id'] ?>" class="row-check"></td>
          <td><b><?= e($u['name']) ?></b><?php if ((int) $u['is_admin'] === 1): ?> <span class="badge badge-blue">管理员</span><?php endif; ?></td>
          <td class="muted"><?= e($u['username']) ?></td>
          <td class="muted small"><?= e(isset($companyMap[(int) $u['dept_id']]) ? $companyMap[(int) $u['dept_id']]['name'] : '未分配') ?></td>
          <td><?= e($u['dept_name']) ?: '<span class="muted">未分配</span>' ?></td>
          <td><?= e($u['position']) ?></td>
          <td><?= e($u['level_name']) ?></td>
          <td><?= e($u['manager_name']) ?: '<span class="muted">-</span>' ?></td>
          <td>
            <?php if ((int) $u['need_report'] === 1): ?>
              <span class="badge badge-green">需要</span>
            <?php else: ?>
              <span class="badge badge-gray">不需要</span>
            <?php endif; ?>
          </td>
          <td><?= (int) $u['status'] === 1 ? '<span class="badge badge-green">在职</span>' : '<span class="badge badge-red">离职</span>' ?></td>
          <td>
            <a class="btn-link" href="<?= e(admin_url('user', 'form', ['id' => $u['id']])) ?>">编辑</a>
            <button class="btn-link" type="submit" form="toggle-<?= (int) $u['id'] ?>"><?= (int) $u['need_report'] === 1 ? '设为不写汇报' : '设为要写汇报' ?></button>
            <button class="btn-link" type="submit" form="status-<?= (int) $u['id'] ?>"><?= (int) $u['status'] === 1 ? '离职' : '恢复' ?></button>
            <form id="del-<?= (int) $u['id'] ?>" method="post" action="<?= e(admin_url('user', 'delete')) ?>" class="inline" onsubmit="return confirm('确认彻底删除用户「<?= js_string($u['name']) ?>」？\n\n只能删除没有任何报告的人；删除后其账号、角色、数据范围、通知记录都会一并清除，不可恢复。');">
              <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
            </form>
            <button class="btn-link danger" type="submit" form="del-<?= (int) $u['id'] ?>">删除</button>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</form>

<?php foreach ($rows as $u): ?>
  <form id="toggle-<?= (int) $u['id'] ?>" method="post" action="<?= e(admin_url('user', 'toggleReport')) ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
    <input type="hidden" name="value" value="<?= (int) $u['need_report'] === 1 ? 0 : 1 ?>">
  </form>
  <form id="status-<?= (int) $u['id'] ?>" method="post" action="<?= e(admin_url('user', 'toggleStatus')) ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
  </form>
<?php endforeach; ?>

<div class="pager">
  <span class="muted small"><?= e($pager->summary()) ?></span>
  <span class="pager-links">
    <?php foreach ($pager->pages() as $p): ?>
      <a class="page-link <?= $p === $pager->page ? 'active' : '' ?>" href="<?= e(admin_self_url(['page' => $p])) ?>"><?= (int) $p ?></a>
    <?php endforeach; ?>
  </span>
</div>