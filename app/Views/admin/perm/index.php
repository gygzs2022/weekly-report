<?php
  $scopeLabels = ['all' => '全部（全公司）', 'dept_tree' => '指定部门及下级', 'dept' => '仅指定部门', 'self_tree' => '本人及下属', 'self' => '仅本人', 'custom' => '自定义部门集合'];
  $selectedDepts = ($userScope && $userScope['dept_ids'] !== '') ? array_map('intval', explode(',', $userScope['dept_ids'])) : [];
?>
<div class="toolbar">
  <div class="toolbar-left">
    <span class="muted">权限 = <b>角色</b>（一组权限点）+ <b>个人额外授权</b>；再叠加<b>数据范围</b>决定能看到哪些部门的数据。超管（is_admin）拥有全部权限。</span>
  </div>
</div>

<div class="two-col">
  <div class="panel">
    <h2 class="panel-title">角色（<?= count($roles) ?> 个）</h2>
    <table class="table">
      <thead><tr><th>角色</th><th>标识</th><th>权限点</th><th>人数</th><th style="width:110px">操作</th></tr></thead>
      <tbody>
      <?php foreach ($roles as $r): ?>
        <tr>
          <td><b><?= e($r['name']) ?></b></td>
          <td class="muted small"><?= e($r['code']) ?></td>
          <td><?= (int) $r['user_count'] ?> 人使用</td>
          <td class="muted small"><?= (int) role_perm_count($r['id']) ?> 个</td>
          <td>
            <a class="btn-link" href="<?= e(admin_url('perm', 'index', ['role_id' => $r['id']])) ?>">编辑</a>
            <?php if ($r['code'] !== 'super'): ?>
              <form method="post" action="<?= e(admin_url('perm', 'deleteRole')) ?>" class="inline" onsubmit="return confirm('确认删除该角色？使用该角色的人会失去对应权限。');">
                <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                <button class="btn-link danger" type="submit">删除</button>
              </form>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>

    <hr class="sep">
    <h2 class="panel-title"><?= $role ? '编辑角色：' . e($role['name']) : '新建角色' ?></h2>
    <form method="post" action="<?= e(admin_url('perm', 'saveRole')) ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="id" value="<?= $role ? (int) $role['id'] : 0 ?>">
      <div class="form-grid">
        <label class="field"><span>角色名称 *</span><input type="text" name="name" value="<?= e($role ? $role['name'] : '') ?>" placeholder="如：部门负责人"></label>
        <label class="field"><span>标识（英文，可空自动生成）</span><input type="text" name="code" value="<?= e($role ? $role['code'] : '') ?>"></label>
      </div>
      <div class="perm-grid">
        <?php foreach ($catalog as $code => $label): ?>
          <label class="checkbox"><input type="checkbox" name="perms[]" value="<?= e($code) ?>" <?= in_array($code, $rolePerms, true) ? 'checked' : '' ?>> <?= e($label) ?></label>
        <?php endforeach; ?>
        <label class="checkbox"><input type="checkbox" name="perms[]" value="*" <?= in_array('*', $rolePerms, true) ? 'checked' : '' ?>> <b>全部权限（超级权限）</b></label>
      </div>
      <hr class="sep">
      <h2 class="panel-title">授权组织范围（该角色下所有人默认可见）</h2>
      <?php
        $rsType = $roleScope ? $roleScope['type'] : '';
        $rsDepts = $roleScope ? $roleScope['dept_ids'] : [];
        $renderDeptTree = function ($nodes, $depth = 0) use (&$renderDeptTree, $rsDepts) {
            foreach ($nodes as $n) {
                $nid = (int) $n['id'];
                $kids = !empty($n['children']);
                $type = isset($n['node_type']) ? (string) $n['node_type'] : '';
                echo '<div class="tree-node">';
                echo '<div class="tree-item" data-type="' . e($type) . '" data-id="' . $nid . '" style="padding-left:' . (6 + $depth * 20) . 'px">';
                echo $kids
                    ? '<span class="tree-toggle" onclick="wrTreeToggle(this)">-</span>'
                    : '<span class="tree-toggle is-leaf">·</span>';
                echo '<label class="tree-label">';
                echo '<input type="checkbox" name="scope_dept_ids[]" value="' . $nid . '"'
                   . (in_array($nid, $rsDepts, true) ? ' checked' : '') . ' onclick="wrTreeCheck(this)">';
                echo '<span>' . e((string) $n['name']) . '</span>';
                if ($type === 'group') { echo '<span class="badge">集团</span>'; }
                elseif ($type === 'company') { echo '<span class="badge badge-green">公司</span>'; }
                echo '</label>';
                if ($kids) { echo '<button type="button" class="tree-pick" onclick="wrTreePickNode(this)">选整棵</button>'; }
                echo '</div>';
                if ($kids) {
                    echo '<div class="tree-kids">';
                    $renderDeptTree($n['children'], $depth + 1);
                    echo '</div>';
                }
                echo '</div>';
            }
        };
      ?>
      <div class="form-row">
        <label>范围类型</label>
        <select name="scope_type" style="min-width:280px">
          <option value="" <?= $rsType === '' ? 'selected' : '' ?>>不限定（各人按自己的数据范围）</option>
          <option value="all" <?= $rsType === 'all' ? 'selected' : '' ?>>全部（全公司，慎用）</option>
          <option value="dept_tree" <?= $rsType === 'dept_tree' ? 'selected' : '' ?>>指定节点及其下级</option>
          <option value="dept" <?= $rsType === 'dept' ? 'selected' : '' ?>>仅指定节点（不含下级）</option>
          <option value="self" <?= $rsType === 'self' ? 'selected' : '' ?>>仅本人</option>
        </select>
        <div class="muted small" style="margin-top:4px">下面勾选组织节点；配合「指定节点及其下级」= 该节点整棵树。</div>
      </div>
      <div class="filters" style="margin-bottom:6px">
        <button type="button" class="btn" onclick="wrTreePickType('company')">全选公司</button>
        <button type="button" class="btn" onclick="wrTreePickType('dept')">全选部门</button>
        <button type="button" class="btn" onclick="wrTreePickType('group')">只选集团</button>
        <button type="button" class="btn" onclick="wrTreeExpandAll(true)">展开全部</button>
        <button type="button" class="btn" onclick="wrTreeExpandAll(false)">收起全部</button>
        <button type="button" class="btn" onclick="wrTreeCheckAll(false)">全不选</button>
        <span class="muted small" id="treeStat"></span>
      </div>
      <div class="org-tree" style="max-height:360px;overflow:auto;border:1px solid var(--border);border-radius:8px;padding:8px;margin-bottom:12px">
        <?php $renderDeptTree($deptNested); ?>
      </div>
      <script>
      function wrTreeToggle(el) {
        var node = el.closest('.tree-node');
        var kids = node ? node.querySelector(':scope > .tree-kids') : null;
        if (!kids) { return; }
        if (kids.style.display === 'none') { kids.style.display = ''; el.textContent = '-'; }
        else { kids.style.display = 'none'; el.textContent = '+'; }
      }
      function wrTreeExpandAll(on) {
        var boxes = document.querySelectorAll('.org-tree .tree-kids');
        for (var i = 0; i < boxes.length; i++) { boxes[i].style.display = on ? '' : 'none'; }
        var toggles = document.querySelectorAll('.org-tree .tree-toggle');
        for (var j = 0; j < toggles.length; j++) { if (!toggles[j].classList.contains('is-leaf')) { toggles[j].textContent = on ? '-' : '+'; } }
      }
      function wrTreeCheck(cb) {
        var node = cb.closest('.tree-node');
        if (!node) { return; }
        var kids = node.querySelectorAll('.tree-kids input[type=checkbox]');
        for (var i = 0; i < kids.length; i++) { kids[i].checked = cb.checked; }
        // 往上：父节点是否该选中
        var p = node.parentElement ? node.parentElement.closest('.tree-node') : null;
        while (p) {
          var mine = p.querySelector(':scope > .tree-item input[type=checkbox]');
          var sub = p.querySelectorAll(':scope > .tree-kids input[type=checkbox]');
          var all = sub.length > 0, any = false;
          for (var k = 0; k < sub.length; k++) { if (!sub[k].checked) { all = false; } else { any = true; } }
          if (mine) { mine.checked = all; mine.indeterminate = (!all && any); }
          p = p.parentElement ? p.parentElement.closest('.tree-node') : null;
        }
        wrTreeStat();
      }
      function wrTreePickType(type) {
        var items = document.querySelectorAll('.org-tree .tree-item');
        for (var i = 0; i < items.length; i++) {
          if (items[i].getAttribute('data-type') === type) {
            wrTreeSetSubtree(items[i], true);
          }
        }
        wrTreeStat();
      }
      function wrTreePickNode(btn) {
        var item = btn.closest('.tree-item');
        if (item) { wrTreeSetSubtree(item, true); wrTreeStat(); }
      }
      // 勾选/取消某个节点及其整棵子树
      function wrTreeSetSubtree(item, on) {
        var cb = item.querySelector('input[type=checkbox]');
        if (cb) { cb.checked = on; cb.indeterminate = false; }
        var node = item.closest('.tree-node');
        if (!node) { return; }
        var kids = node.querySelectorAll(':scope > .tree-kids input[type=checkbox]');
        for (var i = 0; i < kids.length; i++) { kids[i].checked = on; kids[i].indeterminate = false; }
      }
      function wrTreeCheckAll(on) {
        var cbs = document.querySelectorAll('.org-tree input[type=checkbox]');
        for (var i = 0; i < cbs.length; i++) { cbs[i].checked = on; cbs[i].indeterminate = false; }
        wrTreeStat();
      }
      function wrTreeStat() {
        var cbs = document.querySelectorAll('.org-tree input[type=checkbox]');
        var n = 0;
        for (var i = 0; i < cbs.length; i++) { if (cbs[i].checked) { n++; } }
        var s = document.getElementById('treeStat');
        if (s) { s.textContent = '已勾选 ' + n + ' / ' + cbs.length + ' 个组织节点'; }
      }
      wrTreeStat();
      </script>
      <div class="form-actions">
        <button class="btn btn-primary" type="submit">保存角色</button>
        <?php if ($role): ?><a class="btn" href="<?= e(admin_url('perm', 'index')) ?>">取消</a><?php endif; ?>
      </div>
    </form>

    <?php if ($role): ?>
    <hr class="sep">
    <h2 class="panel-title">该角色的人员（<?= count($roleMembers) ?> 人）· 批量授权</h2>
    <form method="post" action="<?= e(admin_url('perm', 'saveMembers')) ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="role_id" value="<?= (int) $role['id'] ?>">
      <div class="muted small" style="margin-bottom:8px">
        勾选 = 加入「<?= e($role['name']) ?>」，取消勾选 = 移出该角色。可以按姓名或部门搜索后批量勾选。
      </div>
      <div class="filters" style="margin-bottom:8px">
        <input type="text" id="memberSearch" class="input" placeholder="搜索姓名 / 部门…" style="min-width:220px" oninput="wrFilterMembers(this.value)">
        <button type="button" class="btn" onclick="wrCheckAllMembers(true)">全选</button>
        <button type="button" class="btn" onclick="wrCheckAllMembers(false)">全不选</button>
        <span class="muted small" id="memberStat"></span>
      </div>
      <div style="max-height:340px;overflow:auto;border:1px solid var(--border);border-radius:8px;padding:6px">
        <?php foreach ($users as $u): ?>
          <label class="member-row" data-key="<?= e(mb_strtolower($u['name'] . ' ' . (string) $u['dept_name'])) ?>">
            <input type="checkbox" name="user_ids[]" value="<?= (int) $u['id'] ?>" <?= in_array((int) $u['id'], $roleMembers, true) ? 'checked' : '' ?>>
            <span><?= e($u['name']) ?></span>
            <span class="muted small"><?= e((string) $u['dept_name']) ?></span>
            <?php if ((int) $u['is_admin'] === 1): ?><span class="badge badge-green">超管</span><?php endif; ?>
          </label>
        <?php endforeach; ?>
      </div>
      <div class="form-actions">
        <button class="btn btn-primary" type="submit">保存该角色人员（<?= count($users) ?> 人可选）</button>
      </div>
    </form>
    <script>
    function wrFilterMembers(q) {
      q = (q || '').toLowerCase();
      var rows = document.querySelectorAll('.member-row'), n = 0;
      for (var i = 0; i < rows.length; i++) {
        var hit = q === '' || (rows[i].getAttribute('data-key') || '').indexOf(q) >= 0;
        rows[i].style.display = hit ? '' : 'none';
        if (hit) { n++; }
      }
      var s = document.getElementById('memberStat');
      if (s) { s.textContent = '显示 ' + n + ' 人'; }
    }
    function wrCheckAllMembers(on) {
      var rows = document.querySelectorAll('.member-row');
      for (var i = 0; i < rows.length; i++) {
        if (rows[i].style.display === 'none') { continue; }
        var cb = rows[i].querySelector('input[type=checkbox]');
        if (cb) { cb.checked = on; }
      }
    }
    </script>
    <?php endif; ?>
  </div>

  <div class="panel">
    <h2 class="panel-title">按人授权</h2>
    <form method="get" action="admin.php" class="filters">
      <input type="hidden" name="m" value="perm">
      <input type="hidden" name="a" value="index">
      <select class="input" name="user_id" onchange="this.form.submit()">
        <option value="0">— 选择人员 —</option>
        <?php foreach ($users as $u): ?>
          <option value="<?= (int) $u['id'] ?>" <?= $target && (int) $target['id'] === (int) $u['id'] ? 'selected' : '' ?>><?= e($u['name']) ?>（<?= e($u['dept_name']) ?>）<?= (int) $u['is_admin'] === 1 ? ' · 超管' : '' ?></option>
        <?php endforeach; ?>
      </select>
    </form>

    <?php if (!$target): ?>
      <p class="muted small">选择一个人，就能给他配角色、单独开权限、设数据范围。</p>
    <?php else: ?>
      <form method="post" action="<?= e(admin_url('perm', 'saveUser')) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="user_id" value="<?= (int) $target['id'] ?>">
        <div class="form-grid">
          <label class="field"><span>是否超级管理员</span>
            <select name="is_admin">
              <option value="1" <?= (int) $target['is_admin'] === 1 ? 'selected' : '' ?>>是（拥有全部权限）</option>
              <option value="0" <?= (int) $target['is_admin'] === 0 ? 'selected' : '' ?>>否</option>
            </select>
          </label>
          <label class="field"><span>数据范围</span>
            <select name="scope_type">
              <?php foreach ($scopeLabels as $k => $v): ?>
                <option value="<?= e($k) ?>" <?= $userScope && $userScope['scope_type'] === $k ? 'selected' : '' ?>><?= e($v) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
        </div>

        <h2 class="section-title">角色</h2>
        <div class="perm-grid">
          <?php foreach ($roles as $r): ?>
            <label class="checkbox"><input type="checkbox" name="roles[]" value="<?= (int) $r['id'] ?>" <?= in_array((int) $r['id'], $userRoles, true) ? 'checked' : '' ?>> <?= e($r['name']) ?></label>
          <?php endforeach; ?>
        </div>

        <h2 class="section-title">个人额外权限（叠加在角色之上）</h2>
        <div class="perm-grid">
          <?php foreach ($catalog as $code => $label): ?>
            <label class="checkbox"><input type="checkbox" name="perms[]" value="<?= e($code) ?>" <?= in_array($code, $userPerms, true) ? 'checked' : '' ?>> <?= e($label) ?></label>
          <?php endforeach; ?>
        </div>

<?php $tree = $deptNested; $name = 'scope_depts[]'; $selected = $selectedDepts; $treeKey = 'perm-scope'; include APP_PATH . '/Views/partials/dept_tree.php'; ?>

        <p class="muted small">当前实际权限：<?= $effective ? e(implode('、', array_map(function ($c) use ($catalog) { return $c === '*' ? '全部权限' : (isset($catalog[$c]) ? $catalog[$c] : $c); }, $effective))) : '（无）' ?></p>

        <div class="form-actions"><button class="btn btn-primary" type="submit">保存该用户的权限</button></div>
      </form>
    <?php endif; ?>
  </div>
</div>

<div class="panel">
  <h2 class="panel-title">已有的数据范围设置</h2>
  <table class="table">
    <thead><tr><th>人员</th><th>范围</th><th>指定部门</th></tr></thead>
    <tbody>
    <?php if (!$scopes): ?>
      <tr><td colspan="3" class="empty">还没有单独设置过数据范围（默认：本人及下属）</td></tr>
    <?php endif; ?>
    <?php foreach ($scopes as $s): ?>
      <tr>
        <td><?= e($s['user_name']) ?></td>
        <td><?= e(isset($scopeLabels[$s['scope_type']]) ? $scopeLabels[$s['scope_type']] : $s['scope_type']) ?></td>
        <td class="muted small">
          <?php
            $ids = array_filter(array_map('intval', explode(',', (string) $s['dept_ids'])));
            $names = [];
            foreach ($ids as $id) { $names[] = dept_name($id); }
            echo e(implode('、', $names));
          ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>