<?php
  $status = report_status_label($report['status']);
  $isLate = (int) $report['is_late'] === 1;
  $periodStatus = period_status($period);
  $categories = [];
  foreach ($workTree as $cat) { $categories[] = $cat['name']; }
  $defaultFor = function ($f) use ($period, $user) {
    $dv = (string) $f['default_value'];
    if ($dv === 'current_user') { return $user['name']; }
    if ($dv === 'current_dept') { return dept_name($user['dept_id']); }
    if ($dv === 'period_deadline_date') { return substr((string) $period['deadline'], 0, 10); }
    return $dv;
  };
?>
<div class="panel report-head">
  <div class="report-head-left">
    <h2 class="panel-title" style="margin:0 0 6px"><?= e($period['name']) ?> · <?= e($type['name']) ?></h2>
    <div class="muted small">
      周期 <?= e($period['start_date']) ?> ~ <?= e($period['end_date']) ?>
      ｜ 截止 <b><?= e($period['deadline']) ?></b>
      ｜ <span class="badge <?= $periodStatus === '进行中' ? 'badge-green' : ($periodStatus === '已截止' ? 'badge-red' : 'badge-gray') ?>"><?= e($periodStatus) ?></span>
      ｜ 当前状态 <?= report_status_badge($report['status']) ?>
      <?php if ($isLate): ?><span class="badge badge-red">逾期提交</span><?php endif; ?>
    </div>
  </div>
  <div class="report-head-right">
    <?php if (empty($asManager) && count($types) > 1): ?>
      <div class="chips" style="margin-bottom:8px;justify-content:flex-end">
        <?php foreach ($types as $t): ?>
          <a class="chip-btn <?= (int) $t['id'] === (int) $type['id'] ? 'chip-active' : '' ?>" href="<?= e(url('report', 'fill', ['type' => $t['code']])) ?>"><?= e($t['name']) ?></a>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
    <?php if (empty($asManager)): ?>
      <select class="input period-select" onchange="location.href='<?= e(url('report', 'fill', ['type' => $type['code']])) ?>&period_id='+this.value">
        <?php foreach ($periodList as $p): ?>
          <option value="<?= (int) $p['id'] ?>" <?= (int) $p['id'] === (int) $period['id'] ? 'selected' : '' ?>>
            <?= e($p['name']) ?>（截止 <?= e(substr((string) $p['deadline'], 5, 11)) ?>）
          </option>
        <?php endforeach; ?>
      </select>
    <?php else: ?>
      <span class="badge badge-blue">上级代改模式</span>
    <?php endif; ?>
  </div>
</div>

<?php if (!empty($asManager)): ?>
  <div class="alert" style="background:#fff7e6;border:1px solid #f0c36d;color:#7a4b00">
    你正在以【<?= e($operator['name']) ?>】的身份修改 <b><?= e($owner['name']) ?></b>（<?= e(dept_name($owner['dept_id'])) ?>）的「<?= e($period['name']) ?>」报告。
    你可以**新增行、修改内容、删除行**；所有改动都会留痕（记录谁改了哪一行）。点「保存并通过」后，内容就进入部门汇报。
  </div>
<?php endif; ?>

<?php if ($report['status'] === 'rejected'): ?>
  <div class="alert alert-error"><b>这份报告被 <?= e(user_name($report['approver_id'])) ?> 退回了：</b><?= e($report['review_comment']) ?><br>改完重新提交即可。</div>
<?php elseif ($report['status'] === 'submitted'): ?>
  <div class="panel"><p class="muted small" style="margin:0">已提交，等待 <b><?= e(user_name($report['approver_id'])) ?></b> 审批；审批前你仍然可以修改并重新提交。</p></div>
<?php endif; ?>

<?php if ($workTree): ?>
<div class="panel work-picker">
  <h2 class="panel-title">部门工作大项（点一下直接加到表里，不用也行）</h2>
  <div class="work-chips">
    <?php foreach ($workTree as $cat): ?>
      <div class="work-chip">
        <span class="work-chip-name"><?= e($cat['name']) ?></span>
        <button type="button" class="chip-btn chip-cat" onclick='addRowValues("block_done", <?= js_encode(['work_category' => $cat['name']]) ?>)'>+ 本周</button>
        <button type="button" class="chip-btn" onclick='addRowValues("block_next", <?= js_encode(['next_category' => $cat['name']]) ?>)'>+ 下周计划</button>
      </div>
    <?php endforeach; ?>
  </div>
  <p class="muted small">这些是部门配给你的工作大项：点「+ 本周」会新增一行并选好大项，你只要写具体做了什么、完成情况；点「+ 下周计划」同理。<b>不用它们、完全自己写也可以。</b></p>
</div>
<?php endif; ?>

<?php if (!$fields): ?>
  <div class="panel"><p class="muted">这个报表类型还没有配置表单模板。请管理员到后台「表单模板」为「<?= e($type['name']) ?>」创建模板（可用「为已启用报表类型补模板」一键生成）。</p></div>
<?php endif; ?>

<form method="post" action="<?= e(isset($formAction) ? $formAction : url('report', 'save')) ?>" id="report-form">
  <?= csrf_field() ?>
  <input type="hidden" name="report_id" value="<?= (int) $report['id'] ?>">
  <input type="hidden" name="action" id="submit-action" value="draft">

  <div class="panel">
    <?php $lastGroup = null; ?>
    <?php foreach ($fields as $f): ?>
      <?php if ($f['group_name'] !== '' && $f['group_name'] !== $lastGroup): $lastGroup = $f['group_name']; ?>
        <h2 class="section-title"><?= e($f['group_name']) ?></h2>
      <?php endif; ?>

      <?php if ($f['field_type'] === 'notice'): ?>
        <div class="notice-line"><?= e($f['default_value']) ?></div>

      <?php elseif ($f['field_type'] === 'table'): ?>
        <?php $rows = isset($entries[$f['field_key']]) ? $entries[$f['field_key']] : []; ?>
        <?php $catChild = null; foreach ($f['children'] as $c) { if ($c['field_type'] === 'work_category') { $catChild = $c['field_key']; } } ?>
        <div class="block-wrap">
          <div class="block-head">
            <span class="block-title"><?= e($f['label']) ?><?= (int) $f['required'] === 1 ? ' <span class="req">*</span>' : '' ?>（<?= count($rows) ?> 行）</span>
            <span class="block-actions">
              <?php if ($catChild && $categories): ?>
                <select class="input" id="catsel-<?= e($f['field_key']) ?>" style="max-width:170px;display:inline-block">
                  <option value="">（选工作大项）</option>
                  <?php foreach ($categories as $catName): ?><option value="<?= e($catName) ?>"><?= e($catName) ?></option><?php endforeach; ?>
                </select>
                <button type="button" class="btn btn-sm" onclick="addRowWithCategory('<?= e($f['field_key']) ?>', '<?= e($catChild) ?>', 'catsel-<?= e($f['field_key']) ?>')">+ 按大项添加</button>
              <?php endif; ?>
              <button type="button" class="btn btn-sm" onclick="addRow('<?= e($f['field_key']) ?>')">+ 添加一行</button>
            </span>
          </div>
          <table class="doc-table edit-table">
            <thead>
              <tr>
                <th style="width:46px">序号</th>
                <?php foreach ($f['children'] as $c): ?>
                  <th<?= $c['field_key'] === 'work_result' ? ' style="width:38%"' : '' ?>><?= e($c['label']) ?><?= (int) $c['required'] === 1 ? ' <span class="req">*</span>' : '' ?></th>
                <?php endforeach; ?>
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
                    <td data-label="<?= e($c['label']) ?>">
                      <?php if ($c['field_type'] === 'work_category'): ?>
                        <select class="input" name="<?= e($nm) ?>">
                          <option value="">（不用大项）</option>
                          <?php foreach ($categories as $catName): ?>
                            <option value="<?= e($catName) ?>" <?= (string) $cv === (string) $catName ? 'selected' : '' ?>><?= e($catName) ?></option>
                          <?php endforeach; ?>
                          <?php if ($cv !== '' && !in_array($cv, $categories, true)): ?>
                            <option value="<?= e($cv) ?>" selected><?= e($cv) ?></option>
                          <?php endif; ?>
                        </select>
                      <?php elseif ($c['field_type'] === 'textarea'): ?>
                        <textarea class="input textarea" rows="3" name="<?= e($nm) ?>"><?= e($cv) ?></textarea>
                      <?php else: ?>
                        <input class="input" type="text" name="<?= e($nm) ?>" value="<?= e($cv) ?>">
                      <?php endif; ?>
                    </td>
                  <?php endforeach; ?>
                  <td data-label="操作"><button type="button" class="btn-link danger" onclick="removeRow(this)">删除本行</button></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
          <template id="tpl-<?= e($f['field_key']) ?>">
            <tr>
              <td class="doc-idx"></td>
              <?php foreach ($f['children'] as $c): ?>
                <td data-label="<?= e($c['label']) ?>">
                  <?php $nm = 'blocks[' . $f['field_key'] . '][__K__][' . $c['field_key'] . ']'; ?>
                  <?php if ($c['field_type'] === 'work_category'): ?>
                    <select class="input" name="<?= e($nm) ?>">
                      <option value="">（不用大项）</option>
                      <?php foreach ($categories as $catName): ?><option value="<?= e($catName) ?>"><?= e($catName) ?></option><?php endforeach; ?>
                    </select>
                  <?php elseif ($c['field_type'] === 'textarea'): ?>
                    <textarea class="input textarea" rows="3" name="<?= e($nm) ?>"></textarea>
                  <?php else: ?>
                    <input class="input" type="text" name="<?= e($nm) ?>">
                  <?php endif; ?>
                </td>
              <?php endforeach; ?>
              <td data-label="操作"><button type="button" class="btn-link danger" onclick="removeRow(this)">删除本行</button></td>
            </tr>
          </template>
        </div>

      <?php else: ?>
        <?php
          $key = $f['field_key'];
          if (isset($lockedFields[$key]) && !in_array((int) $user['id'], $lockedFields[$key], true)) { continue; }
          $val = isset($values[$key]) && $values[$key] !== '' ? $values[$key] : $defaultFor($f);
          if ($f['field_type'] === 'user' && is_numeric($val)) { $val = user_name((int) $val); }
          if ($f['field_type'] === 'dept' && is_numeric($val)) { $val = dept_name((int) $val); }
          $ro = in_array($f['field_type'], ['user', 'dept'], true);
          $opts = [];
          if (!empty($f['options_json'])) { $tmp = json_decode($f['options_json'], true); if (is_array($tmp)) { $opts = $tmp; } }
        ?>
        <div class="field-row">
          <label class="field-label"><?= e($f['label']) ?><?= (int) $f['required'] === 1 ? ' <span class="req">*</span>' : '' ?></label>
          <div class="field-input">
            <?php if ($f['field_type'] === 'textarea'): ?>
              <textarea class="input textarea" rows="3" name="values[<?= e($key) ?>]"><?= e($val) ?></textarea>
            <?php elseif ($f['field_type'] === 'select'): ?>
              <select class="input" name="values[<?= e($key) ?>]">
                <option value="">请选择</option>
                <?php foreach ($opts as $o): ?><option value="<?= e($o) ?>" <?= (string) $val === (string) $o ? 'selected' : '' ?>><?= e($o) ?></option><?php endforeach; ?>
              </select>
            <?php elseif ($f['field_type'] === 'multiselect'): ?>
              <div class="chips">
                <?php $selected = array_filter(explode(',', (string) $val)); foreach ($opts as $o): ?>
                  <label class="checkbox"><input type="checkbox" name="values[<?= e($key) ?>][]" value="<?= e($o) ?>" <?= in_array($o, $selected, true) ? 'checked' : '' ?>> <?= e($o) ?></label>
                <?php endforeach; ?>
              </div>
            <?php elseif (in_array($f['field_type'], ['number', 'money', 'percent'], true)): ?>
              <input class="input" type="number" step="<?= $f['field_type'] === 'money' ? '0.01' : '1' ?>" name="values[<?= e($key) ?>]" value="<?= e($val) ?>">
            <?php elseif ($f['field_type'] === 'date'): ?>
              <input class="input" type="date" name="values[<?= e($key) ?>]" value="<?= e(substr((string) $val, 0, 10)) ?>">
            <?php elseif ($ro): ?>
              <?php
                $idVal = $val;
                if ($f['field_type'] === 'user') { $idVal = isset($values[$key]) && $values[$key] !== '' ? $values[$key] : $user['id']; }
                if ($f['field_type'] === 'dept') { $idVal = isset($values[$key]) && $values[$key] !== '' ? $values[$key] : $user['dept_id']; }
              ?>
              <input class="input readonly" type="text" value="<?= e($val) ?>" readonly>
              <input type="hidden" name="values[<?= e($key) ?>]" value="<?= e($idVal) ?>">
            <?php else: ?>
              <input class="input" type="text" name="values[<?= e($key) ?>]" value="<?= e($val) ?>">
            <?php endif; ?>
          </div>
        </div>
      <?php endif; ?>
    <?php endforeach; ?>
  </div>

  <div class="form-actions sticky-actions">
    <?php if (!empty($asManager)): ?>
      <input class="input" type="text" name="comment" placeholder="审批意见（通过可空，退回必填）" style="max-width:280px">
      <button class="btn" type="submit" onclick="document.getElementById('submit-action').value='save'">保存修改</button>
      <button class="btn btn-primary" type="submit" onclick="document.getElementById('submit-action').value='approve'">保存并通过</button>
      <button class="btn" type="submit" onclick="document.getElementById('submit-action').value='reject'">保存并退回</button>
      <span class="muted small">通过后，这份内容直接进入部门汇报。</span>
    <?php else: ?>
      <button class="btn" type="submit" onclick="document.getElementById('submit-action').value='draft'">保存草稿</button>
      <button class="btn btn-primary" type="submit" onclick="document.getElementById('submit-action').value='submit'">提交</button>
      <span class="muted small">提交后仍然可以修改，修改会留下记录。</span>
    <?php endif; ?>
  </div>
</form>