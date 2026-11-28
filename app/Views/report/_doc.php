<?php
  $blocks = report_blocks((int) $report['template_id']);
  $entries = isset($report['entries']) ? $report['entries'] : [];
  $values = isset($report['values']) ? $report['values'] : [];
  $snapshot = json_decode((string) $report['snapshot_json'], true);
  $deptShow = ($snapshot && !empty($snapshot['dept_name'])) ? $snapshot['dept_name'] : $report['dept_name'];
  $numPairs = [];
  foreach ($scalarFields as $sf) {
    $v = isset($values[$sf['field_key']]) ? $values[$sf['field_key']] : '';
    if ($sf['field_type'] === 'user' && is_numeric($v) && $v !== '') { $v = user_name((int) $v); }
    if ($sf['field_type'] === 'dept' && is_numeric($v) && $v !== '') { $v = dept_name((int) $v); }
    if ($v === '' || $v === null) { continue; }
    $numPairs[] = [$sf['label'], is_numeric($v) && $v >= 1000 ? number_format((float) $v) : (string) $v];
  }
  $numChunks = array_chunk($numPairs, 4);
?>
<div class="doc">
  <div class="doc-title"><?= e($docTitle) ?></div>
  <table class="doc-table doc-meta">
    <tr>
      <td style="width:30%">部门：<?= e($deptShow) ?></td>
      <td style="width:34%">汇报人：<?= e($report['user_name']) ?><?= $report['position'] ? '（' . e($report['position']) . '）' : '' ?></td>
      <td>时间：<?= e($report['period_name']) ?>（<?= e($report['start_date']) ?> ~ <?= e($report['end_date']) ?>）</td>
    </tr>
  </table>

  <?php if ($numPairs): ?>
    <table class="doc-table">
      <?php foreach ($numChunks as $chunk): $chunk = array_pad($chunk, 4, null); ?>
        <tr><?php foreach ($chunk as $cell): ?><th style="width:25%"><?= $cell ? e($cell[0]) : '&nbsp;' ?></th><?php endforeach; ?></tr>
        <tr><?php foreach ($chunk as $cell): ?><td style="text-align:center"><?= $cell ? '<b>' . e($cell[1]) . '</b>' : '&nbsp;' ?></td><?php endforeach; ?></tr>
      <?php endforeach; ?>
    </table>
  <?php endif; ?>

  <?php foreach ($blocks as $b): ?>
    <?php
      $rows = isset($entries[$b['field_key']]) ? $entries[$b['field_key']] : [];
      $catKey = null;
      foreach ($b['children'] as $c) {
          if ($c['field_type'] === 'work_category') { $catKey = $c['field_key']; }
      }
      // 内容列 / 完成情况列
      $contentKeys = ['work_content', 'next_plan', 'extra_content', 'content', 'f_f651ad73'];
      $resultKeys  = ['work_result', 'next_expect', 'extra_result', 'result', 'f_ca68cd6b'];
      $cKey = null; $rKey = null;
      foreach ($b['children'] as $c) {
          if ($c['field_key'] === $catKey) { continue; }
          if ($cKey === null && in_array($c['field_key'], $contentKeys, true)) { $cKey = $c['field_key']; }
          if ($rKey === null && in_array($c['field_key'], $resultKeys, true)) { $rKey = $c['field_key']; }
      }
      if ($cKey === null) {
          foreach ($b['children'] as $c) { if ($c['field_key'] !== $catKey) { $cKey = $c['field_key']; break; } }
      }
      // 按「工作大项」全局合并成组（同一个大项只显示一行，内容自动编号 1、2、3…）
      $groups = [];
      $index = [];
      foreach ($rows as $row) {
          $parts = doc_row_parts(isset($row['values']) ? $row['values'] : [], $catKey, $cKey, $rKey);
          $row['__parts'] = $parts;
          $cat = $parts[0];
          $key = $cat === '' ? '__none__' . count($groups) : $cat;
          if (isset($index[$key])) {
              $groups[$index[$key]]['rows'][] = $row;
          } else {
              $index[$key] = count($groups);
              $groups[] = ['cat' => $cat, 'rows' => [$row]];
          }
      }
    ?>
    <table class="doc-table">
      <thead>
        <tr><th colspan="<?= count($b['children']) ?>"><?= e($b['label']) ?></th></tr>
        <tr>
          <?php foreach ($b['children'] as $c): ?><th><?= e($c['label']) ?></th><?php endforeach; ?>
        </tr>
      </thead>
      <tbody>
      <?php if (!$groups): ?>
        <tr><td colspan="<?= count($b['children']) ?>" style="text-align:center;color:#98a2b3">（无）</td></tr>
      <?php endif; ?>
      <?php foreach ($groups as $g): ?>
        <?php $norm = []; foreach ($g['rows'] as $row) { $norm[] = $row['__parts']; } list($groupCat, $cHtml, $rHtml) = doc_group_html($norm); ?>
        <tr>
          <?php foreach ($b['children'] as $c): ?>
            <?php if ($c['field_key'] === $catKey): ?>
              <td class="doc-cat" style="text-align:center"><?= e($groupCat) ?></td>
            <?php elseif ($c['field_key'] === $cKey): ?>
              <td><?= $cHtml ?></td>
            <?php elseif ($rKey !== null && $c['field_key'] === $rKey): ?>
              <td><?= $rHtml ?></td>
            <?php else: ?>
              <td><?php $vals = []; foreach ($g['rows'] as $row) { $v = isset($row['values'][$c['field_key']]) ? trim((string) $row['values'][$c['field_key']]) : ''; if ($v !== '') { $vals[] = e($v); } } echo implode('<br>', $vals); ?></td>
            <?php endif; ?>
          <?php endforeach; ?>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  <?php endforeach; ?>
</div>
