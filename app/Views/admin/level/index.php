<div class="toolbar">
  <div class="toolbar-left">
    <span class="muted">级别用于「工作项填写权限」（例如：只有经理级及以上能填某项）和汇报线兜底。weight 越大级别越高。</span>
  </div>
</div>

<div class="panel">
  <table class="table">
    <thead>
      <tr><th>级别名称</th><th>权重</th><th>属于管理岗</th><th>人数</th><th>排序</th><th style="width:150px">操作</th></tr>
    </thead>
    <tbody>
    <?php foreach ($levels as $lv): ?>
      <tr>
        <form method="post" action="<?= e(admin_url('level', 'save')) ?>">
          <?= csrf_field() ?>
          <input type="hidden" name="id" value="<?= (int) $lv['id'] ?>">
          <td><input class="input-inline" type="text" name="name" value="<?= e($lv['name']) ?>"></td>
          <td><input class="input-inline w80" type="number" name="weight" value="<?= (int) $lv['weight'] ?>"></td>
          <td><input type="checkbox" name="is_manager" value="1" <?= (int) $lv['is_manager'] === 1 ? 'checked' : '' ?>></td>
          <td><?= (int) $counts[(int) $lv['id']] ?></td>
          <td><input class="input-inline w80" type="number" name="sort_no" value="<?= (int) $lv['sort_no'] ?>"></td>
          <td>
            <button class="btn-link" type="submit">保存</button>
        </form>
            <form method="post" action="<?= e(admin_url('level', 'delete')) ?>" class="inline" onsubmit="return confirm('确认删除？');">
              <?= csrf_field() ?>
              <input type="hidden" name="id" value="<?= (int) $lv['id'] ?>">
              <button class="btn-link danger" type="submit">删除</button>
            </form>
          </td>
      </tr>
    <?php endforeach; ?>
      <tr class="new-row">
        <form method="post" action="<?= e(admin_url('level', 'save')) ?>">
          <?= csrf_field() ?>
          <td><input class="input-inline" type="text" name="name" placeholder="新增级别名称"></td>
          <td><input class="input-inline w80" type="number" name="weight" value="0"></td>
          <td><input type="checkbox" name="is_manager" value="1"></td>
          <td>-</td>
          <td><input class="input-inline w80" type="number" name="sort_no" value="99"></td>
          <td><button class="btn btn-primary btn-sm" type="submit">新增</button></td>
        </form>
      </tr>
    </tbody>
  </table>
</div>
