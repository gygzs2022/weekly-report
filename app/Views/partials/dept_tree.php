<?php
/**
 * 树状多选部门（可展开/收起、可多选、父子联动）
 * 用法：<?php $tree = $deptNested; $name = 'scope_depts[]'; $selected = [1,2]; $treeKey = 'x'; include APP_PATH . '/Views/partials/dept_tree.php'; ?>
 */
$treeName = isset($name) ? $name : 'dept_ids[]';
$treeSelected = isset($selected) && is_array($selected) ? array_values(array_map('intval', $selected)) : [];
$treeId = isset($treeKey) ? $treeKey : 'dt' . substr(md5($treeName), 0, 6);

// 选中项的父链默认展开
$parentOf = [];
foreach (\App\Services\OrgService::allDepts() as $d) {
    $parentOf[(int) $d['id']] = (int) $d['parent_id'];
}
$treeOpen = [];
foreach ($treeSelected as $sid) {
    $cur = (int) $sid;
    $guard = 0;
    while ($cur > 0 && $guard++ < 20) {
        $treeOpen[$cur] = true;
        if (!isset($parentOf[$cur]) || $parentOf[$cur] === $cur) { break; }
        $cur = $parentOf[$cur];
    }
}

$renderNode = function ($node, $depth) use (&$renderNode, $treeName, $treeSelected, $treeOpen) {
    $id = (int) $node['id'];
    $hasKids = !empty($node['children']);
    $checked = in_array($id, $treeSelected, true);
    $open = $hasKids && (!empty($treeOpen[$id]) || $depth < 1);
    echo '<li class="dt-node" data-id="' . $id . '">';
    echo '<div class="dt-row">';
    if ($hasKids) {
        echo '<button type="button" class="dt-toggle' . ($open ? ' open' : '') . '">' . ($open ? '▾' : '▸') . '</button>';
    } else {
        echo '<span class="dt-dot">·</span>';
    }
    $nt = \App\Services\OrgService::nodeType($node);
    echo '<label class="dt-label' . ($nt !== 'dept' ? ' dt-company' : '') . '">';
    echo '<input type="checkbox" name="' . e($treeName) . '" value="' . $id . '"' . ($checked ? ' checked' : '') . '>';
    echo ' <span>' . e($node['name']) . '</span>';
    if ($nt === 'group') {
        echo ' <span class="badge badge-blue">集团</span>';
    } elseif ($nt === 'company') {
        echo ' <span class="badge badge-blue">公司</span>';
    }
    echo '</label>';
    echo '</div>';
    if ($hasKids) {
        echo '<ul class="dt-children"' . ($open ? '' : ' style="display:none"') . '>';
        foreach ($node['children'] as $child) {
            $renderNode($child, $depth + 1);
        }
        echo '</ul>';
    }
    echo '</li>';
};

// 已勾选的数量提示
$countAll = 0;
foreach (\App\Services\OrgService::allDepts() as $d) { $countAll++; }
?>
<div class="dept-tree" id="<?= e($treeId) ?>">
  <div class="dt-tools">
    <button type="button" class="btn-link" data-dt="expand">全部展开</button>
    <button type="button" class="btn-link" data-dt="collapse">全部收起</button>
    <button type="button" class="btn-link" data-dt="clear">清空</button>
    <span class="muted small">已选 <b class="dt-count"><?= count($treeSelected) ?></b> 个部门（勾选公司会自动包含它下面的部门）</span>
  </div>
  <ul class="dt-root">
    <?php foreach ($tree as $node) { $renderNode($node, 0); } ?>
  </ul>
</div>
