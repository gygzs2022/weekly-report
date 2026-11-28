<?php
  $catOf = function (array $block) {
    foreach ($block['columns'] as $c) {
      if ($c['field_type'] === 'work_category') { return $c['field_key']; }
    }
    return null;
  };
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
?>
<div class="meeting-top">
  <div class="meeting-brand">
    <span class="meeting-logo">周</span>
    <span class="meeting-title"><?= e($siteName) ?> · 例会看板</span>
    <span class="meeting-period"><?= e($period['name']) ?>（<?= e($period['start_date']) ?> ~ <?= e($period['end_date']) ?>）</span>
  </div>
  <div class="meeting-actions no-print">
    <?php if (!empty($multiCompany)): ?>
      <select class="input" onchange="location.href='<?= e(url('meeting', 'index')) ?>&company_id='+this.value+'&period_id=<?= (int) $period['id'] ?>'">
        <?php foreach ($companies as $c): ?>
          <option value="<?= (int) $c['id'] ?>" <?= (int) $c['id'] === (int) $companyId ? 'selected' : '' ?>><?= e($c['name']) ?></option>
        <?php endforeach; ?>
      </select>
    <?php endif; ?>
    <select class="input" onchange="location.href='<?= e(url('meeting', 'index')) ?>&dept_id=<?= (int) $deptId ?>&company_id=<?= (int) $companyId ?>&period_id='+this.value">
      <?php foreach ($periodList as $p): ?>
        <option value="<?= (int) $p['id'] ?>" <?= (int) $p['id'] === (int) $period['id'] ? 'selected' : '' ?>><?= e($p['name']) ?></option>
      <?php endforeach; ?>
    </select>
    <button class="btn btn-sm" type="button" onclick="toggleFullscreen()">全屏（F）</button>
    <button class="btn btn-sm" type="button" onclick="window.print()">打印</button>
  </div>
</div>

<div class="meeting-chips no-print">
  <?php foreach ($depts as $d): ?>
    <?php $n = isset($deptStats[(int) $d['id']]) ? (int) $deptStats[(int) $d['id']] : 0; ?>
    <a class="meeting-chip <?= (int) $d['id'] === (int) $deptId ? 'active' : '' ?> <?= $n === 0 ? 'empty-dept' : '' ?>"
       href="<?= e(url('meeting', 'index', ['dept_id' => $d['id'], 'period_id' => $period['id'], 'company_id' => $companyId])) ?>"><?= e($d['name']) ?><?= $n === 0 ? '（无）' : '' ?></a>
  <?php endforeach; ?>
</div>

<?php if ($metrics): ?>
<div class="meeting-metrics">
  <?php foreach ($metrics as $m): ?>
    <div class="meeting-metric">
      <div class="mm-name"><?= e($m['metric']['name']) ?></div>
      <div class="mm-value">
        <?php if ($m['value'] !== null): ?><?= e(metric_format($m['value'], $m['metric'])) ?><span class="mm-unit"><?= e($m['metric']['unit']) ?></span>
        <?php else: ?><span style="font-size:20px"><?= (int) $m['rows'] ?> 项填报</span><?php endif; ?>
      </div>
      <div class="mm-foot"><?php if ($m['rows'] > 1): ?><?php foreach (array_slice($m['items'], 0, 3) as $it): ?><div><?= e($it['user_name']) ?> <?= e(metric_format($it['value'], $m['metric'])) ?></div><?php endforeach; ?><?php else: ?><?= (int) $m['rows'] ?> 人填报<?php endif; ?></div>
    </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<div class="meeting-doc">
  <div class="doc">
    <div class="doc-title"><?= e($deptName) ?> 工作周报（部门汇总）</div>
    <table class="doc-table doc-meta">
      <tr>
        <td style="width:34%">部门：<?= e($deptName) ?></td>
        <td>时间：<?= e($period['name']) ?>（<?= e($period['start_date']) ?> ~ <?= e($period['end_date']) ?>）</td>
        <td style="width:24%">已交：<?= (int) $submittedCount ?> 人 / 共 <?= (int) $rowTotal ?> 条</td>
      </tr>
    </table>

    <?php if (!$merged): ?>
      <table class="doc-table"><tr><td style="text-align:center;color:#98a2b3;padding:24px">本周期这个部门还没有提交任何内容。</td></tr></table>
    <?php endif; ?>

    <?php foreach ($merged as $blockKey => $block): ?>
      <?php
        $catKey = $catOf($block);
        list($blockCKey, $blockRKey) = $keysOf($block, $catKey);
        $groups = sort_groups_by_library($groupRows($block, $catKey, $blockCKey, $blockRKey));
        // 当前看的是「公司/集团」节点时，前面加「部门」列
        $showDept = !empty($scopeIsCompanyNode);
        // 没有「工作大项」值就不显示这一列
        $hasCat = false;
        foreach ($groups as $gg) { if ($gg['cat'] !== '') { $hasCat = true; break; } }
        $blockSpan = count($groups);
        $dataCols = 0;
        foreach ($block['columns'] as $c) { if ($c['field_key'] === $catKey && !$hasCat) { continue; } $dataCols++; }
        $cols = $dataCols + ($showDept ? 1 : 0);
        $deptRowDone = false;
      ?>
      <table class="doc-table">
        <thead>
          <tr><th colspan="<?= $cols ?>"><?= e($block['label']) ?></th></tr>
          <tr>
            <?php if ($showDept): ?><th style="width:120px">部门</th><?php endif; ?>
            <?php foreach ($block['columns'] as $c): ?><?php if ($c['field_key'] === $catKey && !$hasCat) { continue; } ?><th><?= e($c['label']) ?></th><?php endforeach; ?>
          </tr>
        </thead>
        <tbody>
        <?php if (!$groups): ?>
          <tr><td colspan="<?= $cols ?>" style="text-align:center;color:#98a2b3">（无）</td></tr>
        <?php endif; ?>
        <?php foreach ($groups as $g): $span = count($g['rows']); ?>
          <?php foreach ($g['rows'] as $ri => $row): ?>
          <?php list($rCat, $rC, $rR) = $row['__parts']; ?>
          <tr>
            <?php if ($showDept): ?>
              <?php
                $gDept = isset($row['dept_name']) ? (string) $row['dept_name'] : '';
                $gCo = org_company_name(isset($row['dept_id']) ? (int) $row['dept_id'] : 0);
              ?>
              <?php if ($ri === 0): ?><td class="doc-cat" rowspan="<?= $span ?>" style="text-align:center;vertical-align:middle"><?php if (!empty($scopeIsGroupNode) && $gCo !== '' && $gCo !== $gDept): ?><div class="muted small" style="font-weight:400"><?= e($gCo) ?></div><?php endif; ?><?= e($gDept) ?></td><?php endif; ?>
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

      </table>
    <?php endforeach; ?>
  </div>
</div>

<?php if ($missing): ?>
  <div class="meeting-missing no-print">本期未提交（<?= count($missing) ?> 人）：<?php foreach ($missing as $m): ?><span class="meeting-miss-tag"><?= e($m['name']) ?></span><?php endforeach; ?></div>
<?php endif; ?>

<div class="meeting-hint no-print">← → 切换部门 · F 全屏 · Ctrl/Cmd + P 打印</div>