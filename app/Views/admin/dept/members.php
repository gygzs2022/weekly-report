<?php $nt = $orgNodeType; ?>
<div class="panel">
  <h2 class="panel-title">批量调整人员 · <?= e($dept['name']) ?>（<?= e(org_node_type_name($nt)) ?>）</h2>
  <p class="muted small">
    勾选 = 把这个人<b>调入</b>「<?= e($dept['name']) ?>」；取消勾选 = 把他从本节点<b>移出到「未分配」</b>（不会删除账号）。
    一个人只能属于一个部门节点，调整后他的汇报关系请到「人员管理 → 编辑」里确认。
  </p>
</div>
<form method="post" action="<?= e(admin_url('dept', 'saveMembers')) ?>">
  <?= csrf_field() ?>
  <input type="hidden" name="id" value="<?= (int) $dept['id'] ?>">
  <div class="panel">
    <div class="form-actions">
      <button class="btn btn-primary" type="submit">保存调整</button>
      <button class="btn btn-sm" type="button" onclick="document.querySelectorAll('input[name=\'user_ids[]\']').forEach(function(c){c.checked=true})">全选</button>
      <button class="btn btn-sm" type="button" onclick="document.querySelectorAll('input[name=\'user_ids[]\']').forEach(function(c){c.checked=false})">全不选</button>
      <span class="muted small">共 <?= count($users) ?> 人</span>
    </div>
    <table class="table">
      <thead><tr><th style="width:60px">选择</th><th>姓名</th><th>岗位</th><th>当前所属</th></tr></thead>
      <tbody>
      <?php foreach ($users as $u): $inDept = in_array((int) $u['id'], $memberIds, true); ?>
        <tr class="<?= $inDept ? 'row-active' : '' ?>">
          <td><input type="checkbox" name="user_ids[]" value="<?= (int) $u['id'] ?>" <?= $inDept ? 'checked' : '' ?>></td>
          <td><b><?= e($u['name']) ?></b></td>
          <td class="muted small"><?= e($u['position']) ?></td>
          <td class="muted small"><?= $inDept ? '<span class="badge badge-green">本节点</span>' : e($u['dept_name'] ?: '未分配') ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</form>