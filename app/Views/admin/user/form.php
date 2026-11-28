<div class="panel form-panel">
  <form method="post" action="<?= e(admin_url('user', 'save')) ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="id" value="<?= $row ? (int) $row['id'] : 0 ?>">

    <h2 class="section-title">基本信息</h2>
    <div class="form-grid">
      <label class="field"><span>姓名 *</span><input type="text" name="name" value="<?= e($row ? $row['name'] : '') ?>" required></label>
      <label class="field"><span>登录账号 *</span><input type="text" name="username" value="<?= e($row ? $row['username'] : '') ?>" required></label>
      <label class="field"><span>手机号</span><input type="text" name="phone" value="<?= e($row ? $row['phone'] : '') ?>"></label>
      <label class="field"><span>邮箱</span><input type="text" name="email" value="<?= e($row ? $row['email'] : '') ?>"></label>
    </div>

    <h2 class="section-title">组织信息</h2>
    <div class="form-grid">
      <label class="field"><span>所属公司 / 集团（用来筛选部门）</span>
        <select id="companySel" onchange="filterDeptByCompany()">
          <option value="0">（全部显示）</option>
          <?php $curCompany = $row ? (isset($deptCompanyMap[(int) $row['dept_id']]) ? (int) $deptCompanyMap[(int) $row['dept_id']]['id'] : 0) : 0; ?>
          <?php foreach ($companies as $c): ?>
            <option value="<?= (int) $c['id'] ?>" <?= $curCompany === (int) $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?>（<?= e(org_node_type_name(isset($nodeTypes[(int) $c['id']]) ? $nodeTypes[(int) $c['id']] : 'company')) ?>）</option>
          <?php endforeach; ?>
        </select>
      </label>
      <label class="field"><span>所属部门 *</span>
        <select name="dept_id" id="deptSel">
          <option value="0" data-company="0">（未分配）</option>
          <?php foreach ($tree as $d): $dc = isset($deptCompanyMap[(int) $d['id']]) ? (int) $deptCompanyMap[(int) $d['id']]['id'] : 0; ?>
            <option value="<?= (int) $d['id'] ?>" data-company="<?= $dc ?>" data-type="<?= e(isset($nodeTypes[(int) $d['id']]) ? $nodeTypes[(int) $d['id']] : 'dept') ?>" <?= $row && (int) $row['dept_id'] === (int) $d['id'] ? 'selected' : '' ?>><?= str_repeat('　', (int) $d['depth']) . e($d['name']) . (isset($nodeTypes[(int) $d['id']]) && $nodeTypes[(int) $d['id']] !== 'dept' ? '（' . org_node_type_name($nodeTypes[(int) $d['id']]) . '）' : '') ?></option>
          <?php endforeach; ?>
        </select>
        <span class="muted small">只能选到「部门」；集团/公司节点用于筛选和归属显示。</span>
      </label>
      <script>
      function filterDeptByCompany() {
        var c = document.getElementById('companySel').value;
        var sel = document.getElementById('deptSel');
        var keep = 0;
        Array.prototype.forEach.call(sel.options, function (o) {
          var dc = o.getAttribute('data-company') || '0';
          var ty = o.getAttribute('data-type') || 'dept';
          var show = (c === '0') || (o.value === '0') || (dc === c);
          if (ty !== 'dept' && o.value !== '0') { show = false; }
          o.hidden = !show;
          o.disabled = !show;
          if (o.selected && show) { keep = 1; }
        });
        if (!keep) {
          Array.prototype.forEach.call(sel.options, function (o) { o.selected = (o.value === '0'); });
        }
      }
      document.addEventListener('DOMContentLoaded', filterDeptByCompany);
      </script>
      <label class="field"><span>岗位</span><input type="text" name="position" value="<?= e($row ? $row['position'] : '') ?>" placeholder="如：专员 / 经理 / 副总经理"></label>
      <label class="field"><span>岗位级别</span>
        <select name="level_id">
          <option value="0">（未设置）</option>
          <?php foreach ($levels as $lv): ?>
            <option value="<?= (int) $lv['id'] ?>" <?= $row && (int) $row['level_id'] === (int) $lv['id'] ? 'selected' : '' ?>><?= e($lv['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label class="field"><span>直属上级（汇报给谁）</span>
        <select name="manager_id">
          <option value="0">（不设置，用部门负责人兜底）</option>
          <?php foreach ($users as $u): if ($row && (int) $u['id'] === (int) $row['id']) continue; ?>
            <option value="<?= (int) $u['id'] ?>" <?= $row && (int) $row['manager_id'] === (int) $u['id'] ? 'selected' : '' ?>><?= e($u['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
    </div>

    <h2 class="section-title">汇报设置</h2>
    <div class="form-grid">
      <label class="field"><span>是否需要写汇报</span>
        <select name="need_report">
          <option value="1" <?= !$row || (int) $row['need_report'] === 1 ? 'selected' : '' ?>>需要写汇报</option>
          <option value="0" <?= $row && (int) $row['need_report'] === 0 ? 'selected' : '' ?>>不需要写汇报（不催办、不计未交）</option>
        </select>
      </label>
      <label class="field"><span>账号状态</span>
        <select name="status">
          <option value="1" <?= !$row || (int) $row['status'] === 1 ? 'selected' : '' ?>>在职</option>
          <option value="0" <?= $row && (int) $row['status'] === 0 ? 'selected' : '' ?>>离职（历史汇报保留）</option>
        </select>
      </label>
      <label class="field"><span>后台管理员</span>
        <select name="is_admin">
          <option value="0" <?= !$row || (int) $row['is_admin'] === 0 ? 'selected' : '' ?>>否</option>
          <option value="1" <?= $row && (int) $row['is_admin'] === 1 ? 'selected' : '' ?>>是</option>
        </select>
      </label>
      <label class="field"><span><?= $row ? '重置密码（留空不改）' : '初始密码 *' ?></span>
        <input type="password" name="password" <?= $row ? '' : 'required' ?>>
      </label>
    </div>

    <h2 class="section-title">变动记录（仅编辑时生效）</h2>
    <div class="form-grid">
      <label class="field"><span>生效日期</span><input type="date" name="effective_date" value="<?= e(date('Y-m-d')) ?>"></label>
      <label class="field"><span>变动类型</span>
        <select name="change_type">
          <option value="调岗">调岗</option>
          <option value="晋升">晋升</option>
          <option value="降级">降级</option>
          <option value="离职">离职</option>
          <option value="入职">入职</option>
          <option value="其他">其他</option>
        </select>
      </label>
      <label class="field wide"><span>备注</span><input type="text" name="remark" placeholder="如：2026-03-01 起调至新媒体管理部"></label>
    </div>
    <p class="muted small">说明：部门 / 岗位 / 级别 / 上级 发生变化时会自动写入组织履历；历史汇报显示的是提交当时的部门与上级，不受影响。</p>

    <div class="form-actions">
      <button class="btn btn-primary" type="submit">保存</button>
      <a class="btn" href="<?= e(admin_url('user', 'index')) ?>">返回</a>
    </div>
  </form>
</div>
