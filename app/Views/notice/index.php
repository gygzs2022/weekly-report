<div class="panel">
  <h2 class="panel-title">站内通知<?php if ($unread > 0): ?>（未读 <?= (int) $unread ?> 条）<?php endif; ?></h2>
  <div class="form-actions">
    <form method="post" action="<?= e(url('notice', 'readAll')) ?>"><?= csrf_field() ?><button class="btn btn-sm" type="submit">全部标记为已读</button></form>
  </div>
</div>

<div class="panel">
  <?php if (!$rows): ?>
    <p class="empty">还没有通知。系统会在「没提交周报」或者「下属提交了周报」时给你发提醒。</p>
  <?php endif; ?>
  <div class="notice-list">
    <?php foreach ($rows as $n): ?>
      <div class="notice-item <?= (int) $n['is_read'] === 0 ? 'unread' : '' ?>">
        <div class="notice-main">
          <div class="notice-title">
            <?php if ((int) $n['is_read'] === 0): ?><span class="badge badge-blue">新</span><?php endif; ?>
            <?= e($n['title']) ?>
          </div>
          <div class="notice-content"><?= nl2br(e($n['content'])) ?></div>
          <div class="muted small"><?= e($n['created_at']) ?></div>
        </div>
        <div class="notice-actions">
          <a class="btn btn-sm" href="<?= e(url('notice', 'open', ['id' => (int) $n['id']])) ?>">查看</a>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
</div>
