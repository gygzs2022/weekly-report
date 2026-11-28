<div class="panel">
  <h2 class="panel-title">从飞书多维表格导入历史周报</h2>
  <p class="muted small">
    1）在多维表格里「导出为 Excel(.xlsx) 或 CSV」→ 2）在这里上传 → 3）确认字段对应 → 4）导入。<br>
    导入规则：一行 = 一条工作内容；系统按「<b>部门 + 日期 + 汇报人</b>」自动聚合成一份报告，状态标记为<b>已归档</b>（不参与未交统计、不发催办），保留批次可一键回滚。汇报人按姓名匹配系统人员。
  </p>
  <form method="post" action="<?= e(admin_url('import', 'upload')) ?>" enctype="multipart/form-data" class="filters">
    <?= csrf_field() ?>
    <input class="input" type="file" name="file" accept=".xlsx,.csv,.txt" required>
    <button class="btn btn-primary btn-sm" type="submit">上传并解析</button>
  </form>
</div>

<?php if ($importData): ?>
<div class="panel">
  <h2 class="panel-title">第 2 步：确认字段对应（文件：<?= e($importData['name']) ?>，<?= count($importData['rows']) ?> 行）</h2>
  <form method="post" action="<?= e(admin_url('import', 'run')) ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="token" value="<?= e($token) ?>">
    <div class="form-grid">
      <label class="field"><span>导入成哪种报表</span>
        <select name="type_id">
          <?php foreach ($types as $t): ?>
            <option value="<?= (int) $t['id'] ?>" <?= $t['code'] === 'weekly' ? 'selected' : '' ?>><?= e($t['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
    </div>
    <table class="table">
      <thead><tr><th style="width:260px">系统字段</th><th>对应文件里的列</th><th>样例数据</th></tr></thead>
      <tbody>
      <?php foreach ($targets as $key => $label): ?>
        <?php $sel = isset($guess[$key]) ? $guess[$key] : ''; ?>
        <tr>
          <td><b><?= e($label) ?></b></td>
          <td>
            <select class="input" name="map_<?= e($key) ?>">
              <option value="">（不导入）</option>
              <?php foreach ($importData['header'] as $i => $col): ?>
                <option value="<?= (int) $i ?>" <?= (string) $sel === (string) $i ? 'selected' : '' ?>><?= e($col !== '' ? $col : ('第 ' . ($i + 1) . ' 列')) ?></option>
              <?php endforeach; ?>
            </select>
          </td>
          <td class="muted small">
            <?php
              $sample = [];
              for ($r = 0; $r < min(3, count($importData['rows'])); $r++) {
                  $i = $sel !== '' ? (int) $sel : -1;
                  if ($i >= 0 && isset($importData['rows'][$r][$i]) && $importData['rows'][$r][$i] !== '') {
                      $sample[] = $importData['rows'][$r][$i];
                  }
              }
              echo e(implode(' / ', $sample));
            ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <div class="form-actions">
      <button class="btn" type="submit" formaction="<?= e(admin_url('import', 'preview')) ?>">先试算一下</button>
      <button class="btn btn-primary" type="submit">确认导入</button>
    </div>
  </form>
</div>

<div class="panel">
  <h2 class="panel-title">文件预览（前 5 行）</h2>
  <table class="table">
    <thead><tr><?php foreach ($importData['header'] as $col): ?><th><?= e($col) ?></th><?php endforeach; ?></tr></thead>
    <tbody>
    <?php for ($r = 0; $r < min(5, count($importData['rows'])); $r++): ?>
      <tr><?php foreach ($importData['header'] as $i => $col): ?><td class="muted small"><?= e(isset($importData['rows'][$r][$i]) ? mb_substr((string) $importData['rows'][$r][$i], 0, 40) : '') ?></td><?php endforeach; ?></tr>
    <?php endfor; ?>
    </tbody>
  </table>
</div>
<?php endif; ?>

<div class="panel">
  <h2 class="panel-title">导入批次</h2>
  <table class="table">
    <thead><tr><th>批次</th><th>文件</th><th>行数</th><th>生成条目</th><th>未匹配</th><th>状态</th><th>时间</th><th style="width:110px">操作</th></tr></thead>
    <tbody>
    <?php if (!$batches): ?>
      <tr><td colspan="8" class="empty">还没有导入过</td></tr>
    <?php endif; ?>
    <?php foreach ($batches as $b): ?>
      <tr>
        <td>#<?= (int) $b['id'] ?></td>
        <td class="muted small"><?= e($b['file_name']) ?></td>
        <td><?= (int) $b['total_rows'] ?></td>
        <td><?= (int) $b['ok_rows'] ?></td>
        <td><?= (int) $b['fail_rows'] ?></td>
        <td><?= $b['status'] === 'done' ? '<span class="badge badge-green">已完成</span>' : ($b['status'] === 'rolled_back' ? '<span class="badge badge-gray">已回滚</span>' : '<span class="badge badge-blue">' . e($b['status']) . '</span>') ?></td>
        <td class="muted small"><?= e($b['created_at']) ?></td>
        <td>
          <?php if ($b['status'] === 'done'): ?>
            <form method="post" action="<?= e(admin_url('import', 'rollback')) ?>" class="inline" onsubmit="return confirm('确认回滚该批次？导入生成的报告会被删除。');">
              <?= csrf_field() ?>
              <input type="hidden" name="batch_id" value="<?= (int) $b['id'] ?>">
              <button class="btn-link danger" type="submit">回滚</button>
            </form>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
