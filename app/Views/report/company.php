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
    if ($c === null) {
      foreach ($block['columns'] as $col) {
        if ($col['field_key'] !== $catKey) { $c = $col['field_key']; break; }
      }
    }
    return [$c, $r];
  };
  // 先按部门分组，再按「归一化后的工作大项」全局合并：部门、大项各占一格（rowspan）
  $groupRows = function (array $block, $catKey, $cKey, $rKey) {
    $byDept = [];
    $deptIds = [];
    foreach ($block['rows'] as $row) {
      $dept = isset($row['dept_name']) ? (string) $row['dept_name'] : '';
      $parts = doc_row_parts(isset($row['values']) ? $row['values'] : [], $catKey, $cKey, $rKey);
      $row['__parts'] = $parts;
      $byDept[$dept][] = $row;
      if (!isset($deptIds[$dept]) && isset($row['dept_id'])) { $deptIds[$dept] = (int) $row['dept_id']; }
    }
    $groups = [];
    foreach ($byDept as $dept => $rows) {
      $sub = [];
      $index = [];
      // 按「工作内容」列的值合并（大项为空时它就是大项）
      $index2 = [];
      foreach ($rows as $row) {
        $catG = $row['__parts'][0];
        $partC = isset($row['__parts'][1]) ? $row['__parts'][1] : '';
        $keyG = $catG !== '' ? $catG : ($partC !== '' ? 'C:' . $partC : '__none__' . count($sub));
        if (isset($index2[$keyG])) { $sub[$index2[$keyG]]['rows'][] = $row; }
        else { $index2[$keyG] = count($sub); $sub[] = ['cat' => $catG, 'rows' => [$row]]; }
      }
      $groups[] = ['dept' => $dept, 'dept_id' => isset($deptIds[$dept]) ? $deptIds[$dept] : 0, 'groups' => $sub];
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
      <input type="hidden" name="a" value="company">
      <?php if ($multiCompany): ?>
        <span class="muted">公司</span>
        <select class="input" name="company_id" onchange="this.form.submit()">
          <?php foreach ($companies as $c): ?>
            <option value="<?= (int) $c['id'] ?>" <?= (int) $c['id'] === (int) $companyId ? 'selected' : '' ?>><?= e($c['name']) ?></option>
          <?php endforeach; ?>
        </select>
      <?php endif; ?>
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
    <a class="btn btn-sm" href="<?= e(url('export', 'detail', ['period_id' => $period['id']])) ?>">导出明细 CSV</a>
  </div>
</div>

<div class="doc">
  <div class="doc-title"><?= e($scopeName) ?> 工作周报（<?= $multiCompany ? '公司整体' : '全公司汇总' ?>）</div>
  <table class="doc-table doc-meta">
    <tr>
      <td style="width:34%">单位：<?= e($scopeName) ?></td>
      <td>时间：<?= e($period['name']) ?>（<?= e($period['start_date']) ?> ~ <?= e($period['end_date']) ?>）</td>
      <td style="width:24%">口径：<?= $onlyApproved ? '只含审批通过' : '含待审批' ?></td>
    </tr>
  </table>

  <?php if (!$merged): ?>
    <table class="doc-table"><tr><td style="text-align:center;color:#98a2b3;padding:24px">本周期还没有已提交的汇报内容。</td></tr></table>
  <?php endif; ?>

  <?php foreach ($merged as $blockKey => $block): ?>
    <?php
      $catKey = $catOf($block);
      list($blockCKey, $blockRKey) = $keysOf($block, $catKey);
      $groups = sort_groups_by_library($groupRows($block, $catKey, $blockCKey, $blockRKey));
      // 选「全部」或「集团」时，前面加「公司」列；若整表都取不到公司名则不显示该列
      $showCompany = !empty($scopeIsGroup);
      if ($showCompany) {
          $anyCo = false;
          foreach ($groups as $dgx) { if (org_company_name($dgx['dept_id']) !== '') { $anyCo = true; break; } }
          if (!$anyCo) { $showCompany = false; }
      }
      // 本 block 有没有「工作大项」值：没有就不显示这一列
      $hasCat = false; $blockRows = 0;
      foreach ($groups as $dg0) {
          foreach ($dg0['groups'] as $g0) {
              $blockRows += count($g0['rows']);
              if (!$hasCat && $g0['cat'] !== '') { $hasCat = true; }
          }
      }
      $dataCols = 0;
      foreach ($block['columns'] as $c) {
          if ($c['field_key'] === $catKey && !$hasCat) { continue; }
          $dataCols++;
      }
      $totalCols = (1 + ($showCompany ? 1 : 0)) + $dataCols;
      $companyRowDone = false;
    ?>
    <table class="doc-table">
      <thead>
        <tr><th colspan="<?= $totalCols ?>"><?= e($block['label']) ?></th></tr>
        <tr>
          <?php if ($showCompany): ?><th style="width:130px">公司</th><?php endif; ?>
          <th style="width:120px">部门</th>
          <?php foreach ($block['columns'] as $c): ?><?php if ($c['field_key'] === $catKey && !$hasCat) { continue; } ?><th><?= e($c['label']) ?></th><?php endforeach; ?>
        </tr>
      </thead>
      <tbody>
      <?php if (!$groups): ?>
        <tr><td colspan="<?= $totalCols ?>" style="text-align:center;color:#98a2b3">（无）</td></tr>
      <?php endif; ?>
      <?php foreach ($groups as $dg): ?>
        <?php
          // 该部门总行数（用于「部门」格 rowspan）
          $deptRows = 0;
          foreach ($dg['groups'] as $g0) { $deptRows += count($g0['rows']); }
          $firstRow = true;
        ?>
        <?php foreach ($dg['groups'] as $g): $span = count($g['rows']); ?>
          <?php foreach ($g['rows'] as $ri => $row): ?>
          <?php list($rCat, $rC, $rR) = $row['__parts']; ?>
          <tr>
            <?php if ($showCompany && !$companyRowDone): ?>
              <td class="doc-cat" rowspan="<?= $blockRows ?>" style="text-align:center;vertical-align:middle"><?= e(org_company_name($dg['dept_id'])) ?></td>
              <?php $companyRowDone = true; ?>
            <?php endif; ?>
            <?php if ($ri === 0): ?>
              <?php if ($firstRow): ?>
                <td class="doc-cat" rowspan="<?= $deptRows ?>" style="text-align:center;vertical-align:middle"><?= e($dg['dept']) ?></td>
                <?php $firstRow = false; ?>
              <?php endif; ?>
            <?php endif; ?>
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
          </tr>
          <?php endforeach; ?>
        <?php endforeach; ?>
      <?php endforeach; ?>
      </tbody>
    </table>
  <?php endforeach; ?>
</div>

<?php if ($missing): ?>
<div class="panel no-print">
  <h2 class="panel-title">本期未提交名单（<?= count($missing) ?> 人，仅管理员参考，不打印）</h2>
  <p class="muted small">
    <?php
      $byDept = [];
      foreach ($missing as $m) { $byDept[$m['dept_name']][] = $m['name']; }
      $parts = [];
      foreach ($byDept as $d => $names) { $parts[] = $d . '：' . implode('、', $names); }
      echo $parts ? e(implode('　｜　', $parts)) : '全部都提交了 👍';
    ?>
  </p>
</div>
<?php endif; ?>