<div class="toolbar">
  <div class="toolbar-left">
    <span class="muted">共 <?= count($tree) ?> 个部门。部门的「负责人」用于汇报线兜底：没有设置直属上级的人，汇报给所在部门负责人。</span>
  </div>
  <div class="toolbar-right">
    <a class="btn btn-primary btn-sm" href="<?= e(admin_url('dept', 'form')) ?>">+ 新增顶级部门</a>
  </div>
</div>

<div class="panel">
  <table class="table">
    <thead>
      <tr>
        <th style="width:32%">部门名称</th>
        <th style="width:90px">单位类型</th>
        <th>负责人</th>
        <th>在职人数</th>
        <th>排序</th>
        <th>状态</th>
        <th style="width:210px">操作</th>
      </tr>
    </thead>
    <tbody>
    <?php if (!$tree): ?>
      <tr><td colspan="7" class="empty">还没有部门，先点右上角「新增顶级部门」。</td></tr>
    <?php endif; ?>
    <?php foreach ($tree as $d): ?>
      <tr>
        <td>
          <span class="indent" style="padding-left:<?= (int) $d['depth'] * 22 ?>px"></span>
          <?php if ((int) $d['depth'] > 0): ?><span class="tree-mark">└</span><?php endif; ?>
          <b><?= e($d['name']) ?></b>
          <?php if ($d['code']): ?><span class="muted small">（<?= e($d['code']) ?>）</span><?php endif; ?>
        </td>
        <td><?php $nt = \App\Services\OrgService::nodeType($d); ?><?= $nt === 'group' ? '<span class="badge badge-blue">集团</span>' : ($nt === 'company' ? '<span class="badge badge-blue">公司</span>' : ''); ?><?= (int) $d['is_company'] === 1 ? '' : '<span class="muted small">部门</span>' ?></td>
        <?php $leaderName = isset($leaderNames[(int) $d['id']]) ? $leaderNames[(int) $d['id']] : ''; ?>
        <td><?= $leaderName !== '' ? e($leaderName) : '<span class="muted">未设置</span>' ?></td>
        <td><?= (int) $counts[(int) $d['id']] ?></td>
        <td><?= (int) $d['sort_no'] ?></td>
        <td><?= (int) $d['status'] === 1 ? '<span class="badge badge-green">启用</span>' : '<span class="badge badge-gray">停用</span>' ?></td>
        <td>
          <a class="btn-link" href="<?= e(admin_url('dept', 'form', ['id' => $d['id']])) ?>">编辑</a>
          <a class="btn-link" href="<?= e(admin_url('dept', 'members', ['id' => (int) $d['id']])) ?>">批量加人</a>
          <a class="btn-link" href="<?= e(admin_url('dept', 'form', ['parent_id' => $d['id']])) ?>">加子部门</a>
          <form method="post" action="<?= e(admin_url('dept', 'delete')) ?>" class="inline" onsubmit="return confirm('确认删除该部门？');">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= (int) $d['id'] ?>">
            <button class="btn-link danger" type="submit">删除</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
