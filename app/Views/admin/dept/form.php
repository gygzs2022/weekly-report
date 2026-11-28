<div class="panel form-panel">
  <form method="post" action="<?= e(admin_url('dept', 'save')) ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="id" value="<?= $row ? (int) $row['id'] : 0 ?>">
    <div class="form-grid">
      <label class="field"><span>部门名称 *</span>
        <input type="text" name="name" value="<?= e($row ? $row['name'] : '') ?>" required>
      </label>
      <label class="field"><span>部门编码（可空）</span>
        <input type="text" name="code" value="<?= e($row ? $row['code'] : '') ?>">
      </label>
      <label class="field wide"><span>别名（外部系统里的叫法，用逗号分隔）</span>
        <input type="text" name="alias" value="<?= e($row && isset($row['alias']) ? $row['alias'] : '') ?>" placeholder="如：研发中心,研发,研发部">
        <span class="muted small">多维表格 / 飞书通讯录里如果用的是简称，填在这里，同步时就能自动对应到本部门。例如「旅投公司」→ 本部门。</span>
      </label>
      <label class="field"><span>上级部门</span>
        <select name="parent_id">
          <option value="0">（顶级部门）</option>
          <?php foreach ($tree as $d): if ($row && (int) $d['id'] === (int) $row['id']) continue; ?>
            <option value="<?= (int) $d['id'] ?>" <?= ($row && (int) $row['parent_id'] === (int) $d['id']) || (!$row && isset($_GET['parent_id']) && (int) $_GET['parent_id'] === (int) $d['id']) ? 'selected' : '' ?>>
              <?= str_repeat('　', (int) $d['depth']) . e($d['name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </label>
      <label class="field"><span>部门负责人</span>
        <select name="leader_id">
          <option value="0">（不设置）</option>
          <?php foreach ($users as $u): ?>
            <option value="<?= (int) $u['id'] ?>" <?= $row && (int) $row['leader_id'] === (int) $u['id'] ? 'selected' : '' ?>><?= e($u['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label class="field"><span>排序（数字越小越靠前）</span>
        <input type="number" name="sort_no" value="<?= $row ? (int) $row['sort_no'] : 0 ?>">
      </label>
      <label class="field"><span>节点类型</span>
        <?php $nt = $row ? $orgNodeType : 'dept'; ?>
        <select name="node_type">
          <option value="group" <?= $nt === 'group' ? 'selected' : '' ?>>集团（汇总下面所有公司）</option>
          <option value="company" <?= $nt === 'company' ? 'selected' : '' ?>>公司（单独出一份公司报告）</option>
          <option value="dept" <?= $nt === 'dept' ? 'selected' : '' ?>>普通部门</option>
        </select>
        <span class="muted small">三级结构：集团 → 公司 → 部门。集团/公司的下级自动包含在汇总范围内。</span>
      </label>
      <label class="field"><span>状态</span>
        <select name="status">
          <option value="1" <?= !$row || (int) $row['status'] === 1 ? 'selected' : '' ?>>启用</option>
          <option value="0" <?= $row && (int) $row['status'] === 0 ? 'selected' : '' ?>>停用</option>
        </select>
      </label>
    </div>
    <div class="form-actions">
      <button class="btn btn-primary" type="submit">保存</button>
      <a class="btn" href="<?= e(admin_url('dept', 'index')) ?>">返回</a>
    </div>
  </form>
</div>
