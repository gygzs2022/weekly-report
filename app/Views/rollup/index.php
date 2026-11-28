<?php
  $periodStatus = period_status($period);
  $subReportMap = [];
  foreach ($subReports as $sr) { $subReportMap[(int) $sr['user_id']] = $sr; }
  $blockLabels = [];
  foreach ($blocks as $b) { $blockLabels[$b['field_key']] = $b; }
  $categories = [];
  foreach ($workTree as $cat) { $categories[] = $cat['name']; }
  $scalarFields = [];
  foreach ($fields as $f) {
    if ($f['field_type'] === 'table' || in_array($f['field_type'], ['notice', 'formula'], true)) { continue; }
    $scalarFields[] = $f;
  }
  $totalEntries = 0;
  foreach ($myEntries as $rows) { $totalEntries += count($rows); }
?>
<div class="panel report-head">
  <div class="report-head-left">
    <h2 class="panel-title" style="margin:0 0 6px"><?= e($period['name']) ?> · 上级汇总台</h2>
    <div class="muted small">
      周期 <?= e($period['start_date']) ?> ~ <?= e($period['end_date']) ?>
      ｜ 截止 <b><?= e($period['deadline']) ?></b>
      ｜ <span class="badge <?= $periodStatus === '进行中' ? 'badge-green' : ($periodStatus === '已截止' ? 'badge-red' : 'badge-gray') ?>"><?= e($periodStatus) ?></span>
      ｜ 我的汇总状态 <?= report_status_badge($report['status']) ?>
      ｜ 共 <?= (int) $totalEntries ?> 条
    </div>
  </div>
  <div class="report-head-right">
    <select class="input period-select" onchange="location.href='<?= e(url('rollup', 'index')) ?>&period_id='+this.value">
      <?php foreach ($periodList as $p): ?>
        <option value="<?= (int) $p['id'] ?>" <?= (int) $p['id'] === (int) $period['id'] ? 'selected' : '' ?>><?= e($p['name']) ?>（截止 <?= e(substr((string) $p['deadline'], 5, 11)) ?>）</option>
      <?php endforeach; ?>
    </select>
  </div>
</div>

<div class="panel">
  <h2 class="panel-title">下级提交情况（共 <?= count($subs) ?> 人）</h2>
  <table class="table">
    <thead><tr><th>姓名</th><th>部门</th><th>岗位</th><th>状态</th><th>提交时间</th><th style="width:210px">操作</th></tr></thead>
    <tbody>
    <?php if (!$subs): ?>
      <tr><td colspan="6" class="empty">没有人在汇报线上指向你。汇报线可在后台「人员管理 → 直属上级」里设置。</td></tr>
    <?php endif; ?>
    <?php foreach ($subs as $s): ?>
      <?php $sr = isset($subReportMap[(int) $s['id']]) ? $subReportMap[(int) $s['id']] : null; ?>
      <tr>
        <td><b><?= e($s['name']) ?></b></td>
        <td><?= e(dept_name($s['dept_id'])) ?></td>
        <td><?= e($s['position']) ?></td>
        <td><?= $sr ? report_status_badge($sr['status']) : '<span class="badge badge-red">未开始</span>' ?></td>
        <td class="muted"><?= e($sr && $sr['submitted_at'] ? $sr['submitted_at'] : '-') ?></td>
        <td>
          <?php if ($sr): ?><a class="btn-link" href="<?= e(url('report', 'detail', ['id' => $sr['id']])) ?>">查看报告</a><?php endif; ?>
          <?php if ($sr): ?><a class="btn-link" href="<?= e(url('report', 'edit', ['id' => $sr['id']])) ?>">修改/审批</a><?php endif; ?>
          <?php if (!$sr || !in_array($sr['status'], ['submitted', 'approved', 'archived'], true)): ?>
            <form method="post" action="<?= e(url('rollup', 'remind')) ?>" class="inline">
              <?= csrf_field() ?>
              <input type="hidden" name="user_id" value="<?= (int) $s['id'] ?>">
              <input type="hidden" name="period_id" value="<?= (int) $period['id'] ?>">
              <button class="btn-link" type="submit">催办</button>
            </form>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>

<div class="panel">
  <div class="toolbar" style="margin-bottom:6px">
    <div class="toolbar-left">
      <h2 class="panel-title" style="margin:0">待纳入的下级内容（<?= count($pending) ?> 条）</h2>
      <div class="muted small">不用重写一遍：把下级的内容「纳入」进来，之后改写、合并、删除都可以，原始报告不受影响。</div>
    </div>
    <div class="toolbar-right">
      <form method="post" action="<?= e(url('rollup', 'pullAll')) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="period_id" value="<?= (int) $period['id'] ?>">
        <button class="btn btn-primary btn-sm" type="submit">一键纳入全部</button>
      </form>
    </div>
  </div>
  <?php if (!$pending): ?>
    <p class="muted small">没有待纳入的内容（下级还没提交，或者都已经纳入了）。</p>
  <?php else: ?>
    <table class="table">
      <thead><tr><th style="width:110px">来源</th><th style="width:140px">属于</th><th>内容</th><th style="width:80px">操作</th></tr></thead>
      <tbody>
      <?php foreach ($pending as $e): ?>
        <?php $bl = isset($blockLabels[$e['block_type']]) ? $blockLabels[$e['block_type']]['label'] : $e['block_type']; ?>
        <tr>
          <td><b><?= e($e['owner_name']) ?></b></td>
          <td class="muted"><?= e($bl) ?></td>
          <td>
            <?php $parts = []; foreach ($e['values'] as $k => $v) { if ($v !== '' && $v !== null) { $parts[] = e((string) $v); } } ?>
            <?= implode('<span class="muted"> ｜ </span>', $parts) ?>
          </td>
          <td>
            <form method="post" action="<?= e(url('rollup', 'pullOne')) ?>" class="inline">
              <?= csrf_field() ?>
              <input type="hidden" name="entry_id" value="<?= (int) $e['id'] ?>">
              <input type="hidden" name="period_id" value="<?= (int) $period['id'] ?>">
              <button class="btn-link" type="submit">纳入</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
</div>

<?php if ($workTree): ?>
<div class="panel work-picker">
  <h2 class="panel-title">部门工作大项（点一下直接加到表里）</h2>
  <div class="work-chips">
    <?php foreach ($workTree as $cat): ?>
      <div class="work-chip">
        <span class="work-chip-name"><?= e($cat['name']) ?></span>
        <button type="button" class="chip-btn chip-cat" onclick='addRowValues("block_done", <?= js_encode(['work_category' => $cat['name']]) ?>)'>+ 本周</button>
        <button type="button" class="chip-btn" onclick='addRowValues("block_next", <?= js_encode(['next_category' => $cat['name']]) ?>)'>+ 下周计划</button>
      </div>
    <?php endforeach; ?>
  </div>
  <p class="muted small">这些是部门配给你的工作大项：点一下会新增一行并选好大项，你只要写内容。</p>
</div>
<?php endif; ?>

<form method="post" action="<?= e(url('rollup', 'saveAll')) ?>" id="report-form">
  <?= csrf_field() ?>
  <input type="hidden" name="period_id" value="<?= (int) $period['id'] ?>">
  <input type="hidden" name="action" id="submit-action" value="save">

  <div class="panel">
    <h2 class="panel-title">我的汇总报告（<?= (int) $totalEntries ?> 条）</h2>
    <p class="muted small">「来源」标明这条是从谁的原始报告纳进来的；你改过的会显示「已修改」，下级也能看到。删除只影响你的汇总，原报告不动。</p>

    <?php foreach ($blocks as $f): ?>
      <?php $rows = isset($myEntries[$f['field_key']]) ? $myEntries[$f['field_key']] : []; ?>
      <?php $catChild = null; foreach ($f['children'] as $c) { if ($c['field_type'] === 'work_category') { $catChild = $c['field_key']; } } ?>
      <div class="block-wrap">
        <div class="block-head">
          <span class="block-title"><?= e($f['label']) ?>（<?= count($rows) ?> 条）</span>
          <span class="block-actions">
            <?php if ($catChild && $categories): ?>
              <select class="input" id="catsel-<?= e($f['field_key']) ?>" style="max-width:170px;display:inline-block">
                <option value="">（选工作大项）</option>
                <?php foreach ($categories as $catName): ?><option value="<?= e($catName) ?>"><?= e($catName) ?></option><?php endforeach; ?>
              </select>
              <button type="button" class="btn btn-sm" onclick="addRowWithCategory('<?= e($f['field_key']) ?>', '<?= e($catChild) ?>', 'catsel-<?= e($f['field_key']) ?>')">+ 按大项添加</button>
            <?php endif; ?>
            <button type="button" class="btn btn-sm" onclick="wrSortBlock('<?= e($f['field_key']) ?>')" title="按工作大项排序，相同的保持原顺序">按工作大项排序</button>
            <button type="button" class="btn btn-sm" onclick="addRow('<?= e($f['field_key']) ?>')">+ 添加一行</button>
          </span>
        </div>
        <table class="doc-table edit-table">
          <thead>
            <tr>
              <th style="width:46px">序号</th>
              <?php foreach ($f['children'] as $c): ?>
                <th<?= $c['field_key'] === 'work_result' ? ' style="width:34%"' : '' ?>><?= e($c['label']) ?></th>
              <?php endforeach; ?>
              <th style="width:130px">来源</th>
              <th style="width:64px">操作</th>
            </tr>
          </thead>
          <tbody id="tbody-<?= e($f['field_key']) ?>">
            <?php $i = 0; foreach ($rows as $row): $i++; ?>
              <tr>
                <td class="doc-idx"><?= $i ?></td>
                <?php foreach ($f['children'] as $c): ?>
                  <?php $cv = isset($row['values'][$c['field_key']]) ? $row['values'][$c['field_key']] : ''; ?>
                  <?php $nm = 'blocks[' . $f['field_key'] . '][' . (int) $row['id'] . '][' . $c['field_key'] . ']'; ?>
                  <td>
                    <?php if ($c['field_type'] === 'work_category'): ?>
                      <select class="input" name="<?= e($nm) ?>">
                        <option value="">（不用大项）</option>
                        <?php foreach ($categories as $catName): ?>
                          <option value="<?= e($catName) ?>" <?= (string) $cv === (string) $catName ? 'selected' : '' ?>><?= e($catName) ?></option>
                        <?php endforeach; ?>
                        <?php if ($cv !== '' && !in_array($cv, $categories, true)): ?><option value="<?= e($cv) ?>" selected><?= e($cv) ?></option><?php endif; ?>
                      </select>
                    <?php elseif ($c['field_type'] === 'textarea'): ?>
                      <textarea class="input textarea" rows="2" name="<?= e($nm) ?>"><?= e($cv) ?></textarea>
                    <?php else: ?>
                      <input class="input" type="text" name="<?= e($nm) ?>" value="<?= e($cv) ?>">
                    <?php endif; ?>
                  </td>
                <?php endforeach; ?>
                <td>
                  <?php if ((int) $row['source_report_id'] > 0): ?>
                    <span class="badge badge-blue"><?= e(report_owner_name($row['source_report_id'])) ?></span>
                    <?php if ((int) $row['is_edited_by_manager'] === 1): ?><span class="badge badge-gray">已修改</span><?php endif; ?>
                  <?php else: ?>
                    <span class="badge badge-gray">我添加</span>
                  <?php endif; ?>
                </td>
                <td style="white-space:nowrap">
                  <button type="button" class="btn-link" onclick="wrMoveRow(this, -1)" title="上移">↑</button>
                  <button type="button" class="btn-link" onclick="wrMoveRow(this, 1)" title="下移">↓</button>
                  <button type="button" class="btn-link danger" onclick="removeRow(this)">删除</button>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
        <template id="tpl-<?= e($f['field_key']) ?>">
          <tr>
            <td class="doc-idx"></td>
            <?php foreach ($f['children'] as $c): ?>
              <td>
                <?php $nm = 'blocks[' . $f['field_key'] . '][new_' . '__K__][' . $c['field_key'] . ']'; ?>
                <?php if ($c['field_type'] === 'work_category'): ?>
                  <select class="input" name="<?= e($nm) ?>">
                    <option value="">（不用大项）</option>
                    <?php foreach ($categories as $catName): ?><option value="<?= e($catName) ?>"><?= e($catName) ?></option><?php endforeach; ?>
                  </select>
                <?php elseif ($c['field_type'] === 'textarea'): ?>
                  <textarea class="input textarea" rows="2" name="<?= e($nm) ?>"></textarea>
                <?php else: ?>
                  <input class="input" type="text" name="<?= e($nm) ?>">
                <?php endif; ?>
              </td>
            <?php endforeach; ?>
            <td><span class="badge badge-gray">我添加</span></td>
            <td style="white-space:nowrap">
              <button type="button" class="btn-link" onclick="wrMoveRow(this, -1)">↑</button>
              <button type="button" class="btn-link" onclick="wrMoveRow(this, 1)">↓</button>
              <button type="button" class="btn-link danger" onclick="removeRow(this)">删除</button>
            </td>
          </tr>
        </template>
      </div>
    <?php endforeach; ?>
  </div>

  <?php if ($scalarFields): ?>
  <div class="panel">
    <h2 class="panel-title">我自己的数据（只代表你自己，不含下级汇总的合计）</h2>
    <?php foreach ($scalarFields as $f): ?>
      <?php
        $key = $f['field_key'];
        if (isset($lockedFields[$key]) && !in_array((int) $user['id'], $lockedFields[$key], true)) { continue; }
        $val = isset($values[$key]) && $values[$key] !== '' ? $values[$key] : '';
        $opts = [];
        if (!empty($f['options_json'])) { $tmp = json_decode($f['options_json'], true); if (is_array($tmp)) { $opts = $tmp; } }
      ?>
      <div class="field-row">
        <label class="field-label"><?= e($f['label']) ?><?= (int) $f['required'] === 1 ? ' <span class="req">*</span>' : '' ?></label>
        <div class="field-input">
          <?php if ($f['field_type'] === 'textarea'): ?>
            <textarea class="input textarea" rows="2" name="values[<?= e($key) ?>]"><?= e($val) ?></textarea>
          <?php elseif ($f['field_type'] === 'select'): ?>
            <select class="input" name="values[<?= e($key) ?>]"><option value="">请选择</option>
              <?php foreach ($opts as $o): ?><option value="<?= e($o) ?>" <?= (string) $val === (string) $o ? 'selected' : '' ?>><?= e($o) ?></option><?php endforeach; ?>
            </select>
          <?php elseif (in_array($f['field_type'], ['number', 'money', 'percent'], true)): ?>
            <input class="input" type="number" step="<?= $f['field_type'] === 'money' ? '0.01' : '1' ?>" name="values[<?= e($key) ?>]" value="<?= e($val) ?>">
          <?php elseif ($f['field_type'] === 'date'): ?>
            <?php if ($val === '' && $f['default_value'] === 'period_deadline_date') { $val = substr((string) $period['deadline'], 0, 10); } ?>
            <input class="input" type="date" name="values[<?= e($key) ?>]" value="<?= e(substr((string) $val, 0, 10)) ?>">
          <?php elseif (in_array($f['field_type'], ['user', 'dept'], true)): ?>
            <input class="input readonly" type="text" value="<?= e($f['field_type'] === 'user' ? $user['name'] : dept_name($user['dept_id'])) ?>" readonly>
            <input type="hidden" name="values[<?= e($key) ?>]" value="<?= (int) ($f['field_type'] === 'user' ? $user['id'] : $user['dept_id']) ?>">
          <?php else: ?>
            <input class="input" type="text" name="values[<?= e($key) ?>]" value="<?= e($val) ?>">
          <?php endif; ?>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <div class="form-actions sticky-actions">
    <button class="btn" type="submit" onclick="document.getElementById('submit-action').value='save'">保存汇总</button>
    <button class="btn btn-primary" type="submit" onclick="document.getElementById('submit-action').value='submit'">提交汇总给我的上级（<?= e(user_name($user['manager_id']) ?: '未设置上级') ?>）</button>
    <span class="muted small">提交后下级原报告不受影响；你的修改会留痕。</span>
  </div>
</form>

<?php if (isset($_GET['autosort']) && (int) $_GET['autosort'] === 1): ?>
<script>
/* 纳入下级内容后：自动按工作大项排序（可再手动 ↑↓ 调整） */
document.addEventListener('DOMContentLoaded', function () {
  if (typeof wrSortAllBlocks === 'function') { wrSortAllBlocks(); }
});
</script>
<?php endif; ?>
