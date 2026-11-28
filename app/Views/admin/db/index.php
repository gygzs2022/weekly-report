<?php $t = $info; ?>
<div class="panel">
  <h2 class="panel-title">数据库概况</h2>
  <div class="cards">
    <div class="stat-card"><div class="stat-label">数据库</div><div class="stat-value" style="font-size:18px"><?= e($t['db']) ?></div></div>
    <div class="stat-card"><div class="stat-label">MySQL 版本</div><div class="stat-value" style="font-size:18px"><?= e($t['version']) ?></div></div>
    <div class="stat-card"><div class="stat-label">数据总大小</div><div class="stat-value" style="font-size:22px"><?= e($sizeText) ?></div></div>
    <div class="stat-card"><div class="stat-label">数据表</div><div class="stat-value"><?= count($t['tables']) ?></div></div>
  </div>
  <p class="muted small">备份目录：<code><?= e($dir) ?></code>（已在目录内放置 .htaccess 禁止直接访问；<b>Nginx 环境请在站点配置里加 <code>location ^~ /data/ { deny all; }</code></b>）</p>
</div>

<?php if ($last): ?>
  <div class="alert alert-success"><?= e($last) ?></div>
<?php endif; ?>

<div class="two-col">
  <div class="panel form-panel">
    <h2 class="panel-title">备份 / 恢复</h2>
    <form method="post" action="<?= e(admin_url('db', 'backup')) ?>">
      <?= csrf_field() ?>
      <div class="form-grid">
        <label class="field wide"><span>备份备注（可空）</span><input type="text" name="note" placeholder="如：上线前备份 / 导入数据前"></label>
      </div>
      <div class="form-actions"><button class="btn btn-primary" type="submit">立即备份整库（.sql）</button></div>
    </form>

    <hr class="sep">
    <h2 class="panel-title">恢复 / 导入</h2>
    <form method="post" action="<?= e(admin_url('db', 'restore')) ?>" enctype="multipart/form-data" onsubmit="return confirm('恢复会用备份文件里的数据覆盖当前数据库，确定继续？建议先做一次备份。');">
      <?= csrf_field() ?>
      <div class="form-grid">
        <label class="field wide"><span>从已有备份恢复</span>
          <select name="file">
            <option value="">（不选，改用下面上传）</option>
            <?php foreach ($backups as $b): ?>
              <option value="<?= e($b['name']) ?>"><?= e($b['name']) ?>（<?= e(db_size($b['size'])) ?>）</option>
            <?php endforeach; ?>
          </select>
        </label>
        <label class="field wide"><span>或上传 .sql 文件</span><input type="file" name="sqlfile" accept=".sql"></label>
        <label class="field wide"><span>执行方式</span>
          <select name="mode">
            <option value="dry">只试算（统计有多少条 SQL，不执行）</option>
            <option value="run">正式执行（覆盖当前数据）</option>
          </select>
        </label>
      </div>
      <div class="form-actions"><button class="btn" type="submit">开始恢复</button></div>
    </form>

    <hr class="sep">
    <h2 class="panel-title">优化</h2>
    <form method="post" action="<?= e(admin_url('db', 'optimize')) ?>" onsubmit="return confirm('对全部数据表执行 OPTIMIZE TABLE（清理碎片、回收空间）？大表可能需要几秒。');">
      <?= csrf_field() ?>
      <div class="form-actions">
        <button class="btn" type="submit">优化所有表</button>
        <span class="muted small">定期优化可回收删除数据占用的空间；不会改动数据。</span>
      </div>
    </form>
  </div>

  <div class="panel">
    <h2 class="panel-title">备份文件（<?= count($backups) ?> 个）</h2>
    <table class="table">
      <thead><tr><th>文件名</th><th style="width:100px">大小</th><th style="width:150px">时间</th><th style="width:150px">操作</th></tr></thead>
      <tbody>
      <?php if (!$backups): ?>
        <tr><td colspan="4" class="empty">还没有备份，点左边「立即备份整库」生成一个。</td></tr>
      <?php endif; ?>
      <?php foreach ($backups as $b): ?>
        <tr>
          <td><code><?= e($b['name']) ?></code></td>
          <td class="muted"><?= e(db_size($b['size'])) ?></td>
          <td class="muted small"><?= e($b['time']) ?></td>
          <td>
            <a class="btn-link" href="<?= e(admin_url('db', 'download', ['file' => $b['name']])) ?>">下载</a>
            <form method="post" action="<?= e(admin_url('db', 'delete')) ?>" class="inline" onsubmit="return confirm('删除这个备份文件？');">
              <?= csrf_field() ?><input type="hidden" name="file" value="<?= e($b['name']) ?>">
              <button class="btn-link danger" type="submit">删除</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<div class="panel">
  <h2 class="panel-title">数据表（按占用空间排序，可单独导出 CSV）</h2>
  <table class="table">
    <thead><tr><th>表名</th><th style="width:110px">行数</th><th style="width:110px">数据</th><th style="width:110px">索引</th><th style="width:110px">合计</th><th style="width:90px">引擎</th><th style="width:90px">导出</th></tr></thead>
    <tbody>
    <?php foreach ($t['tables'] as $tb): ?>
      <tr>
        <td><code><?= e($tb['name']) ?></code></td>
        <td class="muted"><?= number_format($tb['rows']) ?></td>
        <td class="muted"><?= e(db_size($tb['data'])) ?></td>
        <td class="muted"><?= e(db_size($tb['index'])) ?></td>
        <td><b><?= e(db_size($tb['size'])) ?></b></td>
        <td class="muted small"><?= e($tb['engine']) ?></td>
        <td><a class="btn-link" href="<?= e(admin_url('db', 'export', ['table' => $tb['name']])) ?>">CSV</a></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>