<?php
namespace App\Controllers\Admin;

use App\Core\Controller;
use App\Core\Db;
use App\Core\Logger;
use App\Services\OrgService;

class DeptController extends Controller
{
    public function index()
    {
        $this->needAdmin();
        OrgService::ensureTypeColumn();
        $tree = OrgService::deptTree();
        $counts = [];
        $leaderNames = [];
        foreach ($tree as $d) {
            $counts[(int) $d['id']] = OrgService::deptUserCount($d['id']);
            $leaderNames[(int) $d['id']] = OrgService::userName($d['leader_id']);
        }
        $this->view('admin/dept/index', [
            'title'  => '部门管理',
            'active' => 'dept',
            'tree'   => $tree,
            'counts' => $counts,
            'leaderNames' => $leaderNames,
        ], 'layouts/admin');
    }

    /** 批量调整本部门人员 */
    public function members()
    {
        $this->needAdmin();
        OrgService::ensureTypeColumn();
        $deptId = $this->int('id');
        $dept = $deptId ? Db::one('SELECT * FROM sys_departments WHERE id = ?', [$deptId]) : null;
        if (!$dept) {
            flash('error', '部门不存在');
            $this->redirect(admin_url('dept', 'index'));
        }
        $this->view('admin/dept/members', [
            'title'  => '批量调整人员 · ' . $dept['name'],
            'active' => 'dept',
            'dept'   => $dept,
            'orgNodeType' => OrgService::nodeType($dept),
            'users'  => Db::all('SELECT u.id, u.name, u.position, u.status, d.name AS dept_name FROM sys_users u LEFT JOIN sys_departments d ON d.id = u.dept_id WHERE u.status = 1 ORDER BY (u.dept_id = ?) DESC, d.sort_no, u.id', [(int) $deptId]),
            'memberIds' => array_map('intval', array_column(Db::all('SELECT id FROM sys_users WHERE dept_id = ?', [(int) $deptId]), 'id')),
        ], 'layouts/admin');
    }

    /** 保存批量调整结果 */
    public function saveMembers()
    {
        $this->needAdmin();
        if (!$this->isPost()) {
            $this->redirect(admin_url('dept', 'index'));
        }
        $this->checkCsrf();
        $deptId = $this->int('id');
        $ids = isset($_POST['user_ids']) && is_array($_POST['user_ids']) ? array_map('intval', $_POST['user_ids']) : [];
        $in = $ids ? implode(',', $ids) : '';
        $added = 0;
        $movedOut = 0;
        // 勾选的调入本部门
        if ($ids) {
            $added = Db::execute('UPDATE sys_users SET dept_id = ? WHERE id IN (' . $in . ') AND dept_id <> ?', [(int) $deptId, (int) $deptId]);
        }
        // 原属本部门但没勾选的 → 移出到「未分配」（避免误删，只置 0）
        $movedOut = Db::execute('UPDATE sys_users SET dept_id = 0 WHERE dept_id = ? AND (id NOT IN (' . ($in !== '' ? $in : '0') . '))', [(int) $deptId]);
        Logger::audit('dept_members', 'sys_departments', $deptId, ['in' => $added, 'out' => $movedOut]);
        flash('success', '已更新：调入 ' . $added . ' 人，移出 ' . $movedOut . ' 人');
        $this->redirect(admin_url('dept', 'members', ['id' => $deptId]));
    }

    public function form()
    {
        $this->needAdmin();
        $id = $this->int('id');
        $row = $id ? Db::one('SELECT * FROM sys_departments WHERE id = ?', [$id]) : null;
        $this->view('admin/dept/form', [
            'title'  => $id ? '编辑部门' : '新增部门',
            'active' => 'dept',
            'row'    => $row,
            'orgNodeType' => $row ? OrgService::nodeType($row) : 'dept',
            'tree'   => OrgService::deptTree(),
            'users'  => Db::all('SELECT id, name FROM sys_users WHERE status = 1 ORDER BY name'),
        ], 'layouts/admin');
    }

    public function save()
    {
        $this->needAdmin();
        if (!$this->isPost()) {
            $this->redirect(admin_url('dept', 'index'));
        }
        $this->checkCsrf();

        $id = $this->int('id');
        $name = $this->str('name');
        if ($name === '') {
            flash('error', '部门名称不能为空');
            $this->redirect(admin_url('dept', 'form', $id ? ['id' => $id] : []));
        }
        $data = [
            'name'      => $name,
            'parent_id' => $this->int('parent_id'),
            'node_type'  => in_array($this->str('node_type'), ['group', 'company', 'dept'], true) ? $this->str('node_type') : 'dept',
            'is_company' => in_array($this->str('node_type'), ['company', 'group'], true) ? 1 : 0,
            'leader_id' => $this->int('leader_id'),
            'sort_no'   => $this->int('sort_no'),
            'status'    => $this->int('status', 1) ? 1 : 0,
            'code'      => $this->str('code'),
            'alias'     => $this->str('alias'),
        ];
        if ($data['parent_id'] === $id) {
            $data['parent_id'] = 0;
        }

        if ($id) {
            Db::update('sys_departments', $data, 'id = ?', [$id]);
            Logger::audit('dept_update', 'department', $id, $data);
            flash('success', '部门「' . $name . '」已更新');
        } else {
            $id = Db::insert('sys_departments', $data);
            Logger::audit('dept_create', 'department', $id, $data);
            flash('success', '部门「' . $name . '」已创建');
        }
        $this->redirect(admin_url('dept', 'index'));
    }

    public function delete()
    {
        $this->needAdmin();
        if (!$this->isPost()) {
            $this->redirect(admin_url('dept', 'index'));
        }
        $this->checkCsrf();
        $id = $this->int('id');
        $child = Db::count('sys_departments', 'parent_id = ?', [$id]);
        $users = Db::count('sys_users', 'dept_id = ?', [$id]);
        if ($child > 0) {
            flash('error', '该部门下还有子部门，不能删除');
        } elseif ($users > 0) {
            flash('error', '该部门下还有 ' . $users . ' 名人员，请先调整人员归属');
        } else {
            Db::delete('sys_departments', 'id = ?', [$id]);
            Logger::audit('dept_delete', 'department', $id);
            flash('success', '部门已删除');
        }
        $this->redirect(admin_url('dept', 'index'));
    }
}
