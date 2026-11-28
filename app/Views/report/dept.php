<?php
  $catOf = function (array $block) {
    foreach ($block['columns'] as $c) {
      if ($c['field_type'] === 'work_category') { return $c['field_key']; }
    }
    return null;
  };
  // 找出「内容列 / 完成情况列」
  $keysOf = function (array $block, $catKey) {
    $contentKeys = ['work_content', 'next_plan', 'extra_content', 'content', 'f_f651ad73'];
    $resultKeys  = ['work_result', 'next_expect', 'extra_result', 'result', 'f_ca68cd6b'];
    $c = null; $r = null;
    foreach ($block['columns'] as $col) {
      if ($col['field_key'] === $catKey) { continue; }
      if ($c === null && in_array($col['field_key'], $contentKeys, true)) { $c = $col['field_key']; }
      if ($r === null && in_array($col['field_key'], $resultKeys, true)) { $r = $col['field_key']; }
    }
    // 兜底：用列顺序（大项后第一列=内容，第二列=完成情况）
    if ($c === null) {
      foreach ($block['columns'] as $col) {
        if ($col['field_key'] !== $catKey) { $c = $col['field_key']; break; }
      }
    }
    return [$c, $r];
  };
  // 按「工作大项」全局合并：相同大项的内容并到一起
  $groupRows = function (array $block, $catKey, $cKey, $rKey) {
    $groups = [];
    $index = [];
    foreach ($block['rows'] as $row) {
      $parts = doc_row_parts(isset($row['values']) ? $row['values'] : [], $catKey, $cKey, $rKey);
      $row['__parts'] = $parts;
      $cat = $parts[0];
      // 大项为空时，按「工作内容」列的值分组合并
      $key = $cat !== '' ? $cat : ($parts[1] !== '' ? 'C:' . $parts[1] : '__none__' . count($groups));
      if (isset($index[$key])) {
        $groups[$index[$key]]['rows'][] = $row;
      } else {
        $index[$key] = count($groups);
        $groups[] = ['cat' => $cat, 'rows' => [$row]];
      }
    }
    return $groups;
  };
  $totalRows = 0;
  foreach ($merged as $b) { $totalRows += count($b['rows']); }
?>
<div class="toolbar no-print">
  <div class="toolbar-left">
    <form method="get" action="index.php" class="filters">
      <input type="hidden" name="m" value="report">
      <input type="hidden" name="a" value="dept">
      <select class="input" name="dept_id" onchange="this.form.submit()">
        <?php foreach ($deptTree as $d): ?>
          <option value="<?= (int) $d['id'] ?>" <?= (int) $d['id'] === (int) $deptId ? 'selected' : '' ?>><?= str_repeat('　', (int) $d['depth']) . e($d['name']) ?></option>
        <?php endforeach; ?>
      </select>
      <select class="input" name="period_id" onchange="this.form.submit()">
        <?php foreach ($periodList as $p): ?>
          <option value="<?= (int) $p['id'] ?>" <?= (int) $p['id'] === (int) $period['id'] ? 'selected' : '' ?>><?= e($p['name']) ?></option>
        <?php endforeach; ?>
      </select>
      <select class="input" name="only_approved" onchange="this.form.submit()">
        <option value="0" <?= $onlyApproved ? '' : 'selected' ?>>含待审批</option>
        <option value="1" <?= $onlyApproved ? 'selected' : '' ?>>只看已通过</option>
      </select>
    </form>
  </div>
  <div class="toolbar-right">
    <span class="muted small">共 <?= (int) $totalRows ?> 条工作内容</span>
    <button class="btn btn-sm" type="button" onclick="window.print()">打印 / 导出 PDF</button>
  </div>
</div>

<?php if (!empty($canManage)): ?>
<div class="alert no-print" style="background:#eff6ff;border:1px solid #bfdbfe;color:#1e40af">
  你是本部门/公司的负责人：可以直接在下面这些内容上点「<b>修改</b>」进入编辑页，<b>新增行、修改、删除</b>都可以；也可以点「<b>点击「+ 添加一行」</b>」给某个人补一条。所有改动都会留痕。
</div>
<?php endif; ?>

<div class="doc">
  <div class="doc-title"><?= e($companyName) ?><?= $deptName !== '' ? ' ' . e($deptName) : '' ?> 工作周报（部门汇总）</div>
  <table class="doc-table doc-meta">
    <tr>
      <td style="width:34%">部门：<?= e($deptName !== '' ? $deptName : '全公司') ?><?= $deptName !== '' && count($missing) >= 0 ? '' : '' ?></td>
      <td>时间：<?= e($period['name']) ?>（<?= e($period['start_date']) ?> ~ <?= e($period['end_date']) ?>）</td>
      <td style="width:24%">口径：<?= $onlyApproved ? '只含审批通过' : '含待审批' ?></td>
    </tr>
  </table>

  <?php if (!$merged): ?>
    <table class="doc-table"><tr><td style="text-align:center;color:#98a2b3;padding:24px">本周期该部门还没有已提交的汇报内容。</td></tr></table>
  <?php endif; ?>

  <?php foreach ($merged as $blockKey => $block): ?>
    <?php
      $catKey = $catOf($block);
      list($blockCKey, $blockRKey) = $keysOf($block, $catKey);
      $groups = sort_groups_by_library($groupRows($block, $catKey, $blockCKey, $blockRKey));
      // 本表整列都没有「工作大项」→ 隐藏该列；部分有则显示、没有的显示空
      $hasCat = false;
      foreach ($groups as $gx) { if ($gx['cat'] !== '') { $hasCat = true; break; } }
      $dataCols = 0;
      foreach ($block['columns'] as $c) { if ($c['field_key'] === $catKey && !$hasCat) { continue; } $dataCols++; }
      $cols = $dataCols;
    ?>
    <table class="doc-table">
      <thead>
        <tr><th colspan="<?= $cols + (!empty($canManage) ? 1 : 0) ?>"><?= e($block['label']) ?></th></tr>
        <tr>
          <?php foreach ($block['columns'] as $c): ?><?php if ($c['field_key'] === $catKey && !$hasCat) { continue; } ?><th><?= e($c['label']) ?></th><?php endforeach; ?>
          <?php if (!empty($canManage)): ?><th class="no-print" style="width:110px">操作</th><?php endif; ?>
        </tr>
      </thead>
      <tbody>
      <?php if (!$groups): ?>
        <tr><td colspan="<?= $cols + (!empty($canManage) ? 1 : 0) ?>" style="text-align:center;color:#98a2b3">（无）</td></tr>
      <?php endif; ?>
      <?php foreach ($groups as $g): $span = count($g['rows']); ?>
        <?php foreach ($g['rows'] as $ri => $row): ?>
          <?php list($rCat, $rC, $rR) = $row['__parts']; ?>
          <tr>
            <?php foreach ($block['columns'] as $c): ?>
              <?php if ($c['field_key'] === $catKey): ?>
                <?php if ($hasCat && $ri === 0): ?><td class="doc-cat" rowspan="<?= $span ?>" style="text-align:center"><?= e($rCat) ?></td><?php endif; ?>
              <?php elseif ($c['field_key'] === $blockCKey): ?>
                <td><?= nl2br(e($rC)) ?></td>
              <?php elseif ($blockRKey !== null && $c['field_key'] === $blockRKey): ?>
                <td><?= nl2br(e($rR)) ?></td>
              <?php else: ?>
                <td><?= e(isset($row['values'][$c['field_key']]) ? $row['values'][$c['field_key']] : '') ?></td>
              <?php endif; ?>
            <?php endforeach; ?>
            <?php if (!empty($canManage)): ?>
              <td class="no-print">
                <?php $rid = !empty($row['report_id']) ? (int) $row['report_id'] : 0; ?>
                <?php if ($rid): ?>
                  <a class="btn-link" href="<?= e(url('report', 'edit', ['id' => $rid])) ?>">修改</a>
                  <a class="btn-link" href="<?= e(url('report', 'detail', ['id' => $rid])) ?>">来源</a>
                  <form method="post" action="<?= e(url('report', 'remove')) ?>" class="inline" onsubmit="return confirm('确认删除这份报告？会删除该人该周期的全部明细，无法恢复。');">
                    <?= csrf_field() ?>
                    <input type="hidden" name="id" value="<?= $rid ?>">
                    <input type="hidden" name="back" value="<?= e(admin_self_url()) ?>">
                    <button class="btn-link danger" type="submit">删除</button>
                  </form>
                <?php else: ?><span class="muted small">-</span><?php endif; ?>
              </td>
            <?php endif; ?>
          </tr>
        <?php endforeach; ?>
      <?php endforeach; ?>
      </tbody>
    </table>
  <?php endforeach; ?>
</div>

<?php if ($missing): ?>
<div class="panel no-print">
  <h2 class="panel-title">本期还没有提交的人（<?= count($missing) ?> 人，仅管理员参考，不打印）</h2>
  <p class="muted small">
    <?php $names = []; foreach ($missing as $m) { if (!in_array($m['report_status'], ['submitted', 'approved'], true)) { $names[] = $m['name']; } } ?>
    <?= $names ? e(implode('、', $names)) : '全部都提交了 👍' ?>
  </p>
</div>
<?php endif; ?>