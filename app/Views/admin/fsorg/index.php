<?php $nt = function ($t) { return org_node_type_name($t); }; ?>
<div class="panel">
  <h2 class="panel-title">飞书组织架构同步</h2>
  <p class="muted small">流程：<b>测试连接</b> → 显示飞书部门树 → 勾选要导入的公司/部门 → 查看并勾选人员 → 同步进系统。同步是"匹配后更新"，不会重复建部门/人员。</p>
  <?php if ($msg): ?><div class="alert alert-success" style="word-break:break-all"><?= e($msg) ?></div><?php endif; ?>
  <div class="alert" style="background:#eff6ff;border:1px solid #bfdbfe;color:#1e40af">
    飞书集成：<?= $feishuOn ? '<b>已启用</b>' : '<b>未启用</b>（先到「系统设置 → 飞书集成」配置）' ?>
    ｜ App ID：<code><?= e($appId !== '' ? $appId : '未配置') ?></code>
    ｜ 服务器出口 IP：<b><?= e($egress) ?></b>
    ｜ 本地现有：<?= (int) $localDepts ?> 个部门/公司、<?= (int) $localUsers ?> 名在职人员
  </div>
  <?php if ($stage === 'start'): ?>
    <div class="form-actions">
      <form method="post" action="<?= e(admin_url('fs-org', 'load')) ?>" class="inline"><?= csrf_field() ?><button class="btn btn-primary" type="submit">测试连接并加载组织架构</button></form>
    </div>
    <p class="muted small">如果提示 40004，说明应用没有通讯录权限或「数据权限范围」没设置；提示 99991401 说明 IP 白名单没加服务器 IP。</p>
  <?php endif; ?>
</div>

<?php if ($stage === 'tree' && !empty($tree)): ?>
<form method="post" action="<?= e(admin_url('fs-org', 'preview')) ?>">
  <?= csrf_field() ?>
  <div class="panel">
    <h2 class="panel-title">飞书组织架构（共 <?= count($tree) ?> 个部门，勾选要同步的）</h2>
    <div class="form-actions">
      <button class="btn btn-sm" type="button" onclick="document.querySelectorAll('input[name=\'dept_open_ids[]\']').forEach(function(c){c.checked=true})">全选</button>
      <button class="btn btn-sm" type="button" onclick="document.querySelectorAll('input[name=\'dept_open_ids[]\']').forEach(function(c){c.checked=false})">全不选</button>
      <span class="muted small">勾选公司/部门后点下一步，会读取这些节点下的人员</span>
    </div>
    <div class="dept-tree" style="max-height:420px">
      <?php foreach ($tree as $i => $d): ?>
        <div class="dt-row" style="padding-left:<?= 6 + (int) $d['depth'] * 22 ?>px">
          <label class="dt-label">
            <input type="checkbox" name="dept_open_ids[]" value="<?= e($d['open_department_id']) ?>">
            <span><?= e($d['name']) ?></span>
            <span class="muted small"><?= e($d['open_department_id']) ?></span>
          </label>
        </div>
      <?php endforeach; ?>
    </div>
    <div class="form-grid" style="margin-top:14px">
      <label class="field wide"><span>导入到本地哪个节点下（集团/公司/部门都可以）</span>
        <select name="local_parent">
          <option value="0">（顶级）</option>
          <?php foreach ($deptTree as $d): ?>
            <option value="<?= (int) $d['id'] ?>"><?= str_repeat('　', (int) $d['depth']) . e($d['name']) ?>（<?= e($nt(isset($d['node_type']) ? $d['node_type'] : 'dept')) ?>）</option>
          <?php endforeach; ?>
        </select>
      </label>
    </div>
    <div class="form-actions"><button class="btn btn-primary" type="submit">下一步：查看人员</button></div>
    <p class="muted small">说明：勾选的部门会按飞书里的层级自动挂到上面选的节点下面；已存在同名或已同步过的部门会直接复用。</p>
  </div>
</form>
<?php endif; ?>

<?php if ($stage === 'users'): ?>
<form method="post" action="<?= e(admin_url('fs-org', 'sync')) ?>">
  <?= csrf_field() ?>
  <div class="panel">
    <h2 class="panel-title">人员（共 <?= count($users) ?> 人，勾选要同步的）</h2>
    <div class="form-actions">
      <button class="btn btn-sm" type="button" onclick="document.querySelectorAll('input[name=\'user_open_ids[]\']').forEach(function(c){c.checked=true})">全选</button>
      <button class="btn btn-sm" type="button" onclick="document.querySelectorAll('input[name=\'user_open_ids[]\']').forEach(function(c){c.checked=false})">全不选</button>
      <span class="muted small">将导入部门：<?php foreach ($selected as $s): ?><span class="badge badge-blue"><?= e($s['name']) ?></span><?php endforeach; ?></span>
    </div>
    <table class="table">
      <thead><tr><th style="width:60px">选择</th><th>姓名</th><th>岗位</th><th>手机号</th><th>飞书部门</th></tr></thead>
      <tbody>
      <?php
      $nameOfOpen = [];
      foreach ($selected as $s) { $nameOfOpen[$s['open_department_id']] = $s['name']; }
      foreach ($users as $u):
      ?>
        <tr>
          <td><input type="checkbox" name="user_open_ids[]" value="<?= e($u['open_id'] !== '' ? $u['open_id'] : $u['name']) ?>" checked></td>
          <td><b><?= e($u['name']) ?></b></td>
          <td class="muted small"><?= e($u['job_title']) ?></td>
          <td class="muted small"><?= e($u['mobile']) ?></td>
          <td class="muted small"><?= e(isset($nameOfOpen[$u['feishu_dept_open_id']]) ? $nameOfOpen[$u['feishu_dept_open_id']] : '') ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <div class="form-actions">
      <button class="btn" type="submit" name="dry" value="1">先试算（不写入）</button>
      <button class="btn btn-primary" type="submit">确认同步进系统</button>
    </div>
    <p class="muted small">人员按「飞书 open_id → 本地账号」匹配；没有的会新建（初始密码为系统设置里配置的「新用户初始密码」），已有的会更新姓名/岗位/手机号/所属部门。</p>
  </div>
</form>
<?php endif; ?>