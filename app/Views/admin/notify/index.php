<?php $isEdit = (bool) $editing; ?>
<script>
function copyEl(id, btn) {
  var el = document.getElementById(id);
  el.select();
  try { document.execCommand('copy'); } catch (e) {}
  if (navigator.clipboard) { try { navigator.clipboard.writeText(el.value); } catch (e) {} }
  var old = btn.textContent;
  btn.textContent = '已复制';
  setTimeout(function () { btn.textContent = old; }, 1500);
}
</script>
<script>
function notifyScopeToggle() {
  var t = document.getElementById('scopeType');
  var d = document.getElementById('scopeDeptBox');
  var u = document.getElementById('scopeUserBox');
  if (!t) { return; }
  d.style.display = (t.value === 'dept') ? '' : 'none';
  u.style.display = (t.value === 'user') ? '' : 'none';
}
document.addEventListener('DOMContentLoaded', notifyScopeToggle);
</script>
<div class="panel">
  <h2 class="panel-title">消息通知 · 自动化规则</h2>
  <p class="muted small">
    规则分两类：<b>定时提醒</b>（到点检查谁还没交，自动在飞书/站内提醒他）和 <b>实时提醒</b>（下属提交后立刻通知上级、审批结果通知本人）。消息里会自动带上网站地址。
  </p>
  <?php if ($lastRun): ?><div class="alert alert-success"><?= e($lastRun) ?></div><?php endif; ?>
  <div class="alert" style="background:#eff6ff;border:1px solid #bfdbfe;color:#1e40af">
    飞书通道：<?= $feishuOk ? '<b>已启用</b>' : '<b>未启用</b>（到「系统设置 → 飞书集成」开启）' ?>；
    已绑定飞书的人员：<b><?= (int) $feishuBound ?></b> 人（未绑定的人只会收到站内通知）。
  </div>
  <?php $hasSummary = false; foreach ($rules as $rr) { if ($rr['rule_type'] === 'weekly_summary') { $hasSummary = true; } } ?>
  <?php if (!$hasSummary): ?>
    <div class="alert" style="background:#fffbeb;border:1px solid #fde68a;color:#b45309">
      还没有「每周汇总」规则。点右边按钮可一键创建<b>每周日 18:00 给领导发公司汇总</b>的规则（创建后在下面的表单里勾选收件人）。
    </div>
    <form method="post" action="<?= e(admin_url('notify', 'createSummary')) ?>" class="inline" onsubmit="return confirm('创建「每周日 18:00 公司汇总」规则？创建后请在下面的表单里勾选收件人（领导）并保存。');">
      <?= csrf_field() ?>
      <button class="btn btn-sm btn-primary" type="submit">一键创建每周汇总规则</button>
    </form>
  <?php endif; ?>
  <div class="form-actions">
    <form method="post" action="<?= e(admin_url('notify', 'test')) ?>" class="inline"><?= csrf_field() ?><button class="btn btn-sm" type="submit">给自己发一条测试通知</button></form>
    <form method="post" action="<?= e(admin_url('notify', 'run')) ?>" class="inline"><?= csrf_field() ?><input type="hidden" name="dry" value="1"><button class="btn btn-sm" type="submit">试算：现在会提醒谁</button></form>
    <form method="post" action="<?= e(admin_url('notify', 'run')) ?>" class="inline" onsubmit="return confirm('立即执行一次定时提醒？会真的给未提交的人发飞书/站内消息。');"><?= csrf_field() ?><button class="btn btn-sm btn-primary" type="submit">立即执行一次</button></form>
  </div>
</div>

<div class="panel">
  <h2 class="panel-title">已配置的规则（<?= count($rules) ?> 条）</h2>
  <table class="table">
    <thead><tr><th>规则名称</th><th style="width:130px">类型</th><th style="width:150px">触发时机</th><th style="width:110px">通知对象</th><th style="width:170px">通知范围</th><th style="width:120px">渠道</th><th style="width:70px">状态</th><th style="width:150px">操作</th></tr></thead>
    <tbody>
    <?php if (!$rules): ?><tr><td colspan="8" class="empty">还没有规则，用下面的表单新建一条。</td></tr><?php endif; ?>
    <?php foreach ($rules as $r): ?>
      <tr>
        <td><b><?= e($r['name']) ?></b></td>
        <td class="muted small"><?= e(isset($types[$r['rule_type']]) ? $types[$r['rule_type']] : $r['rule_type']) ?></td>
        <td class="muted small">
          <?php if ($r['rule_type'] === 'pending_reminder'): ?>
            <?php $wd = ['', '周一', '周二', '周三', '周四', '周五', '周六', '周日']; ?>
            <?= (int) $r['trigger_day'] >= 1 ? e($wd[(int) $r['trigger_day']]) . ' ' . e($r['trigger_time']) : '截止前 ' . (int) $r['offset_hours'] . ' 小时' ?>
          <?php else: ?>
            提交/审批时实时
          <?php endif; ?>
        </td>
        <td class="muted small">
          <?php if ($r['rule_type'] === 'weekly_summary'): ?>
            收件人：<?= (int) count(array_filter(explode(',', (string) $r['receiver_user_ids']))) ?> 人
          <?php else: ?>
            <?= e(isset($targets[$r['target']]) ? $targets[$r['target']] : $r['target']) ?>
          <?php endif; ?>
        </td>
        <td class="muted small"><?= e(\App\Services\NotifyService::scopeLabel($r)) ?></td>
        <td class="muted small"><?= e(implode(' + ', array_map(function ($c) use ($channels) { return isset($channels[$c]) ? $channels[$c] : $c; }, explode(',', (string) $r['channels'])))) ?></td>
        <td><?= (int) $r['enabled'] === 1 ? '<span class="badge badge-green">启用</span>' : '<span class="badge">停用</span>' ?></td>
        <td>
          <a class="btn-link" href="<?= e(admin_url('notify', 'index', ['id' => (int) $r['id']])) ?>">编辑</a>
          <form method="post" action="<?= e(admin_url('notify', 'toggle')) ?>" class="inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><button class="btn-link" type="submit"><?= (int) $r['enabled'] === 1 ? '停用' : '启用' ?></button></form>
          <form method="post" action="<?= e(admin_url('notify', 'delete')) ?>" class="inline" onsubmit="return confirm('删除这条通知规则？');"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><button class="btn-link danger" type="submit">删除</button></form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>

<div class="panel form-panel">
    <h2 class="panel-title"><?= $isEdit ? '编辑规则' : '新建规则' ?></h2>
    <form method="post" action="<?= e(admin_url('notify', 'save')) ?>">
      <?= csrf_field() ?>
      <?php if ($isEdit): ?><input type="hidden" name="id" value="<?= (int) $editing['id'] ?>"><?php endif; ?>
      <div class="form-grid">
        <label class="field wide"><span>规则名称</span><input type="text" name="name" value="<?= e($isEdit ? $editing['name'] : '') ?>" placeholder="如：周五 15:00 未提交提醒"></label>
        <label class="field wide"><span>规则类型</span>
          <select name="rule_type">
            <?php foreach ($types as $k => $label): ?>
              <option value="<?= e($k) ?>" <?= $isEdit && $editing['rule_type'] === $k ? 'selected' : (! $isEdit && $k === 'pending_reminder' ? 'selected' : '') ?>><?= e($label) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label class="field wide"><span>适用报表类型</span>
          <select name="type_id">
            <option value="0">全部已启用的报表</option>
            <?php foreach ($reportTypes as $rt): ?>
              <option value="<?= (int) $rt['id'] ?>" <?= $isEdit && (int) $editing['type_id'] === (int) $rt['id'] ? 'selected' : '' ?>><?= e($rt['name']) ?><?= (int) $rt['enabled'] === 1 ? '' : '（未启用）' ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label class="field"><span>周期内第几天触发</span>
          <select name="trigger_day">
            <option value="0" <?= $isEdit && (int) $editing['trigger_day'] === 0 ? 'selected' : '' ?>>不用（改用下面的"截止前 N 小时"）</option>
            <?php foreach ([1 => '周一', 2 => '周二', 3 => '周三', 4 => '周四', 5 => '周五', 6 => '周六', 7 => '周日'] as $d => $label): ?>
              <option value="<?= $d ?>" <?= (! $isEdit && $d === 5) || ($isEdit && (int) $editing['trigger_day'] === $d) ? 'selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label class="field"><span>触发时刻</span><input type="time" name="trigger_time" value="<?= e($isEdit ? $editing['trigger_time'] : '15:00') ?>"></label>
        <label class="field"><span>或：截止前 N 小时</span><input type="number" name="offset_hours" min="0" max="240" value="<?= (int) ($isEdit ? $editing['offset_hours'] : 0) ?>"></label>
        <label class="field"><span>通知对象</span>
          <select name="target">
            <?php foreach ($targets as $k => $label): ?>
              <option value="<?= e($k) ?>" <?= $isEdit && $editing['target'] === $k ? 'selected' : (! $isEdit && $k === 'missing' ? 'selected' : '') ?>><?= e($label) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <?php $isSummary = $isEdit ? ($editing['rule_type'] === 'weekly_summary') : false; ?>
        <?php if (!$isSummary): ?>
        <div class="field wide"><span>收件人</span>
          <div class="muted small" style="padding:8px 0">本规则的收件人由上面的「<b>通知对象</b>」自动决定（如：还没提交的人本人／其上级／管理员），<b>不需要再选人</b>。<br>只有「每周汇总」这类需要发给固定几个人的规则，才会显示收件人选择。</div>
        </div>
        <?php endif; ?>
        <div class="field wide" style="display:<?= $isSummary ? '' : 'none' ?>" id="rcvBoxStep1"><span>汇总收件人 · 第 1 步：选角色（可多选；选了角色下面会自动勾上这些人）</span>
          <select name="receiver_role_ids[]" multiple size="4" style="height:auto" id="rcvRoles" onchange="wrFillRoleUsers()">
            <?php foreach ($roles as $r): ?>
              <option value="<?= (int) $r['id'] ?>" <?= in_array((int) $r['id'], $rcvRoleIds, true) ? 'selected' : '' ?>><?= e($r['name']) ?>（<?= (int) $r['user_count'] ?> 人）</option>
            <?php endforeach; ?>
          </select>
          <span class="muted small">例如选「公司领导」「部门负责人」；改了角色后，下面的人员会自动勾上（可再手动加减）。</span>
        </div>
        <div class="field wide" style="display:<?= $isSummary ? '' : 'none' ?>"><span>汇总收件人 · 第 2 步：具体人员（可多选；上面选角色会自动勾选）</span>
          <div style="margin-bottom:6px"><button type="button" class="btn" onclick="wrFillRoleUsers()">按所选角色刷新人员</button> <button type="button" class="btn" onclick="wrClearRcvUsers()">清空人员</button></div>
          <select name="receiver_user_ids[]" multiple size="6" style="height:auto" id="rcvUsers">
            <?php $rcv = $isEdit && !empty($editing['receiver_user_ids']) ? array_map('intval', explode(',', $editing['receiver_user_ids'])) : []; ?>
            <?php foreach ($allUsers as $u): ?>
              <option value="<?= (int) $u['id'] ?>" <?= in_array((int) $u['id'], $rcv, true) ? 'selected' : '' ?>><?= e($u['name']) ?>（<?= e($u['dept_name'] ?: '未分配') ?>）</option>
            <?php endforeach; ?>
          </select>
          <span class="muted small">消息里会自动带本周应交/已交/未交名单/指标和网站链接。</span>
        </div>
        <script>
        var WR_ROLE_USERS = <?= js_encode($roleUserMap) ?>;
        function wrFillRoleUsers() {
          var sel = document.getElementById('rcvRoles');
          var users = document.getElementById('rcvUsers');
          if (!sel || !users) { return; }
          var picked = [];
          for (var i = 0; i < sel.options.length; i++) { if (sel.options[i].selected) { picked.push(sel.options[i].value); } }
          if (!picked.length) { return; }
          for (var j = 0; j < users.options.length; j++) {
            var uid = parseInt(users.options[j].value, 10);
            for (var k = 0; k < picked.length; k++) {
              var list = WR_ROLE_USERS[picked[k]] || [];
              if (list.indexOf(uid) >= 0) { users.options[j].selected = true; break; }
            }
          }
        }
        function wrClearRcvUsers() {
          var users = document.getElementById('rcvUsers');
          if (!users) { return; }
          for (var i = 0; i < users.options.length; i++) { users.options[i].selected = false; }
        }
        </script>
        <label class="field wide"><span>通知范围</span>
          <select name="scope_type" id="scopeType" onchange="notifyScopeToggle()">
            <option value="all" <?= ! $isEdit || $editing['scope_type'] === 'all' ? 'selected' : '' ?>>全公司（所有部门、所有人）</option>
            <option value="dept" <?= $isEdit && $editing['scope_type'] === 'dept' ? 'selected' : '' ?>>仅指定部门（含下面的子部门）</option>
            <option value="user" <?= $isEdit && $editing['scope_type'] === 'user' ? 'selected' : '' ?>>仅指定人员</option>
          </select>
        </label>
        <div class="field wide" id="scopeDeptBox">
          <span>选择部门（可多选，勾公司=包含它下面所有部门）</span>
          <?php $tree = $deptNested; $name = 'scope_dept_ids[]'; $selected = $scopeDepts; $treeKey = 'notify-scope'; ?>
          <?php include APP_PATH . '/Views/partials/dept_tree.php'; ?>
        </div>
        <label class="field wide" id="scopeUserBox"><span>选择人员（可多选，按住 Ctrl / ⌘ 点选；上方有筛选框可搜索）</span>
          <select name="scope_user_ids[]" multiple size="8" style="height:auto">
            <?php foreach ($allUsers as $u): ?>
              <option value="<?= (int) $u['id'] ?>" <?= in_array((int) $u['id'], $scopeUsers, true) ? 'selected' : '' ?>><?= e($u['name']) ?>（<?= e($u['dept_name'] ?: '未分配') ?>）</option>
            <?php endforeach; ?>
          </select>
        </label>
        <label class="field wide"><span>通知渠道</span>
          <span class="check-row">
            <?php $chs = $isEdit ? explode(',', (string) $editing['channels']) : ['feishu', 'site']; ?>
            <?php foreach ($channels as $k => $label): ?>
              <label class="checkbox"><input type="checkbox" name="channels[]" value="<?= e($k) ?>" <?= in_array($k, $chs, true) ? 'checked' : '' ?>> <?= e($label) ?></label>
            <?php endforeach; ?>
          </span>
        </label>
        <label class="field wide"><span>消息内容（支持变量）</span>
          <textarea name="template" rows="4"><?= e($isEdit ? $editing['template'] : $defaultTpl) ?></textarea>
          <span class="muted small">可用变量：<code>{姓名}</code> <code>{周期}</code> <code>{截止时间}</code> <code>{链接}</code>（网站地址） <code>{公司}</code> <code>{部门}</code> <code>{意见}</code><br>
          每周汇总专用：<code>{应交}</code> <code>{已交}</code> <code>{完成率}</code> <code>{未交人数}</code> <code>{未交名单}</code> <code>{指标}</code></span>
        </label>
        <label class="field"><span>是否启用</span>
          <select name="enabled">
            <option value="1" <?= ! $isEdit || (int) $editing['enabled'] === 1 ? 'selected' : '' ?>>启用</option>
            <option value="0" <?= $isEdit && (int) $editing['enabled'] === 0 ? 'selected' : '' ?>>停用</option>
          </select>
        </label>
      </div>
      <div class="form-actions">
        <button class="btn btn-primary" type="submit"><?= $isEdit ? '保存修改' : '创建规则' ?></button>
        <?php if ($isEdit): ?><a class="btn" href="<?= e(admin_url('notify', 'index')) ?>">取消</a><?php endif; ?>
      </div>
    </form>
  </div>

</div>

<div class="panel">
  <h2 class="panel-title">定时任务地址（宝塔计划任务）</h2>
    <p class="muted small">
      在宝塔「计划任务 → 访问 URL」里加一条即可，频率建议 <b>每 5~10 分钟</b>。三条地址的区别：
    </p>
    <table class="table" style="margin-bottom:12px">
      <thead><tr><th style="width:190px">用途</th><th>地址</th><th style="width:90px">操作</th></tr></thead>
      <tbody>
        <tr>
          <td><b>推荐：一条搞定全部</b><br><span class="muted small">既同步多维表格，也发提醒</span></td>
          <td><input type="text" id="cronAll" value="<?= e($cronUrlAll) ?>" readonly onclick="this.select()" style="width:100%"></td>
          <td><button class="btn btn-sm" type="button" onclick="copyEl('cronAll', this)">复制</button></td>
        </tr>
        <tr>
          <td>只发提醒<br><span class="muted small">未提交提醒 / 提交后通知上级</span></td>
          <td><input type="text" id="cronNotify" value="<?= e($cronUrl) ?>" readonly onclick="this.select()" style="width:100%"></td>
          <td><button class="btn btn-sm" type="button" onclick="copyEl('cronNotify', this)">复制</button></td>
        </tr>
        <tr>
          <td>只同步多维表格<br><span class="muted small">把飞书表格里的周报/人员拉进来</span></td>
          <td><input type="text" id="cronSync" value="<?= e($cronUrlSync) ?>" readonly onclick="this.select()" style="width:100%"></td>
          <td><button class="btn btn-sm" type="button" onclick="copyEl('cronSync', this)">复制</button></td>
        </tr>
      </tbody>
    </table>
    <div class="form-actions">
      <form method="post" action="<?= e(admin_url('notify', 'resetKey')) ?>" class="inline" onsubmit="return confirm('重新生成密钥后，旧的计划任务地址会失效，需要到宝塔更新。继续？');"><?= csrf_field() ?><button class="btn btn-sm" type="submit">重新生成密钥</button></form>
      <form method="post" action="<?= e(admin_url('notify', 'run')) ?>" class="inline"><?= csrf_field() ?><input type="hidden" name="dry" value="1"><button class="btn btn-sm" type="submit">试算提醒</button></form>
    </div>
    <p class="muted small" style="margin-top:10px">
      Nginx 下如果 URL 访问被拦，可临时用宝塔的「Shell 脚本」任务执行：<br>
      <code>curl -s "<?= e($cronUrl) ?>" > /dev/null</code>
    </p>
</div>

<div class="panel">
  <h2 class="panel-title">最近发送记录（最新 30 条）</h2>
  <table class="table">
    <thead><tr><th style="width:150px">时间</th><th style="width:170px">规则</th><th style="width:110px">收件人</th><th style="width:110px">渠道</th><th style="width:80px">结果</th><th>说明</th></tr></thead>
    <tbody>
    <?php if (!$logs): ?><tr><td colspan="6" class="empty">还没有发送记录。</td></tr><?php endif; ?>
    <?php foreach ($logs as $l): ?>
      <tr>
        <td class="muted small"><?= e($l['created_at']) ?></td>
        <td class="muted small"><?= e($l['rule_name'] ?: ($l['rule_type'] ?: '-')) ?></td>
        <td><?= e($l['user_name'] ?: ('#' . $l['user_id'])) ?></td>
        <td class="muted small"><?= e($l['channel']) ?></td>
        <td><?= $l['status'] === 'ok' ? '<span class="badge badge-green">成功</span>' : '<span class="badge badge-red">失败</span>' ?></td>
        <td class="muted small"><?= e($l['message']) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>