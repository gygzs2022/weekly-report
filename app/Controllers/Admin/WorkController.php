<?php
namespace App\Controllers\Admin;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Db;
use App\Core\Logger;
use App\Services\OrgService;
use App\Services\PeriodService;

/**
 * 工作框架库：后台维护「各部门的工作方向/工作项」，员工填报时从这里勾选
 */
class WorkController extends Controller
{
    private function filters()
    {
        return [
            'dept_id' => $this->int('dept_id'),
            'keyword' => $this->str('keyword'),
            'type_id' => $this->int('type_id'),
            'created_by' => $this->int('created_by'),
        ];
    }

    /** 上移 / 下移（同一分组内重排 sort_no） */
    public function move()
    {
        $this->needAdmin();
        if (!$this->isPost()) { $this->redirect(admin_url('work', 'index')); }
        $this->checkCsrf();
        $id  = $this->int('id');
        $dir = $this->str('dir') === 'up' ? 'up' : 'down';
        $w = Db::one('SELECT * FROM works WHERE id = ?', [$id]);
        if (!$w) {
            flash('error', '工作大项不存在');
            $this->redirect(admin_url('work', 'index'));
        }
        $list = Db::all('SELECT id FROM works WHERE parent_id = ? AND dept_id = ? ORDER BY sort_no ASC, id ASC', [(int) $w['parent_id'], (int) $w['dept_id']]);
        $ids = array_map('intval', array_column($list, 'id'));
        $pos = array_search($id, $ids, true);
        $swap = $dir === 'up' ? $pos - 1 : $pos + 1;
        if ($pos === false || $swap < 0 || $swap >= count($ids)) {
            flash('error', '已经到' . ($dir === 'up' ? '最上面' : '最下面') . '了');
            $this->redirect(admin_url('work', 'index'));
        }
        $tmp = $ids[$pos]; $ids[$pos] = $ids[$swap]; $ids[$swap] = $tmp;
        foreach ($ids as $i => $wid) {
            Db::execute('UPDATE works SET sort_no = ? WHERE id = ?', [$i + 1, $wid]);
        }
        Logger::audit('work_move', 'works', $id, ['dir' => $dir]);
        flash('success', '排序已更新');
        $this->redirect(admin_url('work', 'index'));
    }

    public function index()
    {
        $this->needAdmin();
        $f = $this->filters();
        $where = [];
        $params = [];
        if ($f['dept_id']) {
            $ids = OrgService::deptAndChildren($f['dept_id']);
            $where[] = 'w.dept_id IN (' . implode(',', array_map('intval', $ids)) . ')';
        }
        if ($f['keyword'] !== '') {
            $where[] = '(w.name LIKE ? OR w.description LIKE ?)';
            $params[] = '%' . $f['keyword'] . '%';
            $params[] = '%' . $f['keyword'] . '%';
        }
        if ($f['type_id']) {
            $where[] = '(w.type_id = 0 OR w.type_id = ?)';
            $params[] = (int) $f['type_id'];
        }
        if ($this->int('created_by')) {
            $where[] = 'w.created_by = ?';
            $params[] = $this->int('created_by');
        }
        $whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';
        $rows = Db::all(
            'SELECT w.*, d.name AS dept_name, l.name AS level_name, rt.name AS type_name,
                    p.name AS parent_name, cu.name AS creator_name
             FROM works w
             LEFT JOIN sys_departments d ON d.id = w.dept_id
             LEFT JOIN sys_levels l ON l.id = w.level_min
             LEFT JOIN report_types rt ON rt.id = w.type_id
             LEFT JOIN works p ON p.id = w.parent_id
             LEFT JOIN sys_users cu ON cu.id = w.created_by
             ' . $whereSql . '
             ORDER BY w.dept_id ASC, w.sort_no ASC, w.id ASC',
            $params
        );
        $categories = Db::all('SELECT id, name, dept_id FROM works WHERE parent_id = 0 AND status = 1 ORDER BY dept_id, sort_no');
        $editing = null;
        if ($this->int('id')) {
            $editing = Db::one('SELECT * FROM works WHERE id = ?', [$this->int('id')]);
        }
        $this->view('admin/work/index', [
            'title'    => '工作框架库',
            'active'   => 'work',
            'rows'     => $rows,
            'filters'  => $f,
            'deptTree' => OrgService::deptTree(),
            'levels'   => OrgService::levels(),
            'types'    => PeriodService::types(),
            'editing'  => $editing,
            'total'    => count($rows),
            'categories' => $categories,
            'users'    => Db::all('SELECT u.id, u.name, d.name AS dept_name FROM sys_users u LEFT JOIN sys_departments d ON d.id = u.dept_id WHERE u.status = 1 ORDER BY u.dept_id, u.id'),
        ], 'layouts/admin');
    }

    public function save()
    {
        $this->needAdmin();
        if (!$this->isPost()) {
            $this->redirect(admin_url('work', 'index'));
        }
        $this->checkCsrf();
        $id = $this->int('id');
        $name = $this->str('name');
        if ($name === '') {
            flash('error', '工作项名称不能为空');
            $this->redirect(admin_url('work', 'index'));
        }
        $userIds = isset($_POST['allowed_users']) && is_array($_POST['allowed_users']) ? array_map('intval', $_POST['allowed_users']) : [];
        $data = [
            'name'        => $name,
            'parent_id'   => 0,
            'allowed_user_ids' => $userIds ? implode(',', array_unique($userIds)) : null,
            'dept_id'     => $this->int('dept_id'),
            'level_min'   => $this->int('level_min'),
            'type_id'     => $this->int('type_id'),
            'description' => $this->str('description'),
            'status'      => $this->int('status', 1) ? 1 : 0,
            'sort_no'     => $this->int('sort_no'),
        ];
        if ($id) {
            Db::update('works', $data, 'id = ?', [$id]);
            flash('success', '工作项「' . $name . '」已更新');
        } else {
            $data['created_by'] = Auth::id();
            $id = Db::insert('works', $data);
            flash('success', '工作项「' . $name . '」已新增');
        }
        Logger::audit($this->int('id') ? 'work_update' : 'work_create', 'work', $id, $data);
        $this->redirect(admin_url('work', 'index', ['dept_id' => $data['dept_id']]));
    }

    public function delete()
    {
        $this->needAdmin();
        if (!$this->isPost()) {
            $this->redirect(admin_url('work', 'index'));
        }
        $this->checkCsrf();
        $id = $this->int('id');
        Db::delete('works', 'id = ?', [$id]);
        Logger::audit('work_delete', 'work', $id);
        flash('success', '工作项已删除');
        $this->redirect(admin_url('work', 'index'));
    }

    /** 批量粘贴导入：每行一个工作项名称 */
    public function import()
    {
        $this->needAdmin();
        if (!$this->isPost()) {
            $this->redirect(admin_url('work', 'index'));
        }
        $this->checkCsrf();
        $deptId = $this->int('dept_id');
        $typeId = $this->int('type_id');
        $levelMin = $this->int('level_min');
        $parentId = $this->int('parent_id');
        $text = (string) $this->input('text', '');
        $lines = preg_split('/\r\n|\r|\n/u', $text);
        $sort = (int) Db::value('SELECT MAX(sort_no) FROM works WHERE dept_id = ?', [$deptId]);
        $ok = 0;
        foreach ($lines as $line) {
            $line = trim($line);
            $line = preg_replace('/^\\s*(\\d+\\s*[.、)）]|[-*·•—]+)\\s*/u', '', $line);
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $sort++;
            Db::insert('works', [
                'name' => mb_substr($line, 0, 120),
                'parent_id' => $parentId,
                'dept_id' => $deptId,
                'level_min' => $levelMin,
                'type_id' => $typeId,
                'status' => 1,
                'sort_no' => $sort,
            ]);
            $ok++;
        }
        Logger::audit('work_import', 'work', 0, ['dept_id' => $deptId, 'count' => $ok]);
        flash('success', '已导入 ' . $ok . ' 个工作项到「' . (OrgService::deptName($deptId) ?: '未指定部门') . '」');
        $this->redirect(admin_url('work', 'index', ['dept_id' => $deptId]));
    }
}
