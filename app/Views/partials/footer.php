<?php
  // 页脚：版权 / ICP备案 / 公安备案 / 署名（固定 Vfeel studio）
  $fIcp     = trim((string) setting('icp_number', ''));
  $fPolice  = trim((string) setting('police_number', ''));
  $fCopy    = trim((string) setting('copyright', ''));
  if ($fCopy === '') {
      $fCopy = '© ' . date('Y') . ' ' . (setting('company_name', '') !== '' ? setting('company_name') : setting('site_name', '周报系统')) . '　版权所有';
  }
?>
<?php if ($fIcp !== '' || $fPolice !== '' || $fCopy !== ''): ?>
<footer class="site-footer no-print">
  <div class="site-footer-inner">
    <?php if ($fCopy !== ''): ?><span><?= e($fCopy) ?></span><?php endif; ?>
    <?php if ($fIcp !== ''): ?>
      <span><a href="https://beian.miit.gov.cn/" target="_blank" rel="noopener noreferrer"><?= e($fIcp) ?></a></span>
    <?php endif; ?>
    <?php if ($fPolice !== ''): ?>
      <span><a href="https://beian.mps.gov.cn/" target="_blank" rel="noopener noreferrer"><?= e($fPolice) ?></a></span>
    <?php endif; ?>
    <span>技术支持：Vfeel studio</span>
    <span class="site-footer-ver">v<?= e(defined('WR_VERSION') ? WR_VERSION : '1.0.0') ?><?= defined('WR_BUILD') ? ' (' . e(WR_BUILD) . ')' : '' ?></span>
  </div>
</footer>
<?php endif; ?>
