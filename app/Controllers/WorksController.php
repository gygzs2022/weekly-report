<?php
namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Db;
use App\Core\Logger;
use App\Core\Perms;
use App\Services\OrgService;

/**
 * 部门工作大项设置（部门经理用）
 * 管理本部门的大项 / 细分项，并可指定「哪些员工可以选择」某条
 */
class WorksController extends Controller
{
    private function guard()
    {
        $this->needLogin();
        if (!Perms::canManageWorks(Auth::id())) {
            http_response_code(403);
            echo '<p style="padding:40px;font-family:system-ui">这个页面是给部门负责人用的（需要"管理部门工作大项"权限或带下属）。</p>';
            exit;
        }
        return Perms::manageableDeptIds(Auth::id(), (int) $this->user['dept_id']);
    }

    public function index()
    {
        $allowed = $this->guard();
        $deptId = $this->int('dept_id');
        if (!$deptId || !in_array($deptId, $allowed, true)) {
            $deptId = in_array((int) $this->user['dept_id'], $allowed, true) ? (int) $this->user['dept_id'] : (isset($allowed[0]) ? (int) $allowed[0] : 0);
        }
        $rows = Db::all(
            'SELECT w.*, p.name AS parent_name FROM works w LEFT JOIN works p ON p.id = w.parent_id
             WHERE w.dept_id = ? ORDER BY IF(w.parent_id = 0, w.id, w.parent_id), w.parent_id ASC, w.sort_no ASC, w.id ASC',
            [$deptId]
        );
        $cats = [];
        foreach ($rows as $r) {
            if ((int) $r['parent_id'] === 0) {
                $cats[] = $r;
            }
        }
        $editing = $this->int('edit') ? Db::one('SELECT * FROM works WHERE id = ?', [$this->int('edit')]) : null;

        $this->view('works/index', [
            'title'      => '工作大项设置',
            'active'     => 'works',
            'deptId'     => $deptId,
            'deptName'   => dept_name($deptId),
            'cats'       => $cats,
            'editing'    => $editing,
            'allowed'    => $allowed,
            'deptTree'   => OrgService::deptListForIds($allowed),
            'users'      => Db::all('SELECT id, name, position FROM sys_users WHERE dept_id = ? AND status = 1 ORDER BY id', [$deptId]),
            'allUsers'   => Db::all('SELECT u.id, u.name, d.name AS dept_name FROM sys_users u LEFT JOIN sys_departments d ON d.id = u.dept_id WHERE u.status = 1 ORDER BY u.dept_id, u.id'),
        ]);
    }

    /** 上移 / 下移本部门的工作大项（部门负责人自己调顺序） */
    public function move()
    {
        $allowed = $this->guard();
        if (!$this->isPost()) { $this->redirect(url('works', 'index')); }
        $this->checkCsrf();
        $id  = $this->int('id');
        $dir = $this->str('dir') === 'up' ? 'up' : 'down';
        $back = url('works', 'index', ['dept_id' => $this->int('dept_id')]);
        $w = Db::one('SELECT * FROM works WHERE id = ?', [$id]);
        if (!$w || !in_array((int) $w['dept_id'], $allowed, true)) {
            flash('error', '没有权限调整这个部门的工作大项');
            $this->redirect($back);
        }
        $list = Db::all('SELECT id FROM works WHERE parent_id = ? AND dept_id = ? ORDER BY sort_no ASC, id ASC', [(int) $w['parent_id'], (int) $w['dept_id']]);
        $ids = array_map('intval', array_column($list, 'id'));
        $pos = array_search($id, $ids, true);
        $swap = $dir === 'up' ? $pos - 1 : $pos + 1;
        if ($pos === false || $swap < 0 || $swap >= count($ids)) {
            flash('error', '已经到' . ($dir === 'up' ? '最上面' : '最下面') . '了');
            $this->redirect($back);
        }
        $tmp = $ids[$pos]; $ids[$pos] = $ids[$swap]; $ids[$swap] = $tmp;
        foreach ($ids as $i => $wid) {
            Db::execute('UPDATE works SET sort_no = ? WHERE id = ?', [$i + 1, $wid]);
        }
        Logger::audit('work_move', 'works', $id, ['dir' => $dir]);
        flash('success', '顺序已调整');
        $this->redirect($back);
    }

    public function save()
    {
        $allowed = $this->guard();
        if (!$this->isPost()) {
            $this->redirect(url('works', 'index'));
        }
        $this->checkCsrf();
        $id = $this->int('id');
        $deptId = $this->int('dept_id');
        $name = trim($this->str('name'));
        if ($name === '') {
            flash('error', '名称不能为空');
            $this->redirect(url('works', 'index', ['dept_id' => $deptId]));
        }
        if (!in_array($deptId, $allowed, true)) {
            flash('error', '你只能设置自己负责的部门');
            $this->redirect(url('works', 'index'));
        }
        $userIds = isset($_POST['allowed_users']) && is_array($_POST['allowed_users']) ? array_map('intval', $_POST['allowed_users']) : [];
        $data = [
            'name'             => mb_substr($name, 0, 60),
            'dept_id'          => $deptId,
            'parent_id'        => 0,
            'allowed_user_ids' => $userIds ? implode(',', array_unique($userIds)) : null,
            'status'           => 1,
        ];
        if (!$id) {
            $data['created_by'] = Auth::id();
        }
        if ($id) {
            $old = Db::one('SELECT * FROM works WHERE id = ?', [$id]);
            if (!$old || !in_array((int) $old['dept_id'], $allowed, true)) {
                flash('error', '找不到这一条或没有权限');
                $this->redirect(url('works', 'index', ['dept_id' => $deptId]));
            }
            Db::update('works', $data, 'id = ?', [$id]);
            flash('success', '已保存');
        } else {
            $max = (int) Db::value('SELECT MAX(sort_no) FROM works WHERE dept_id = ? AND parent_id = 0', [$deptId]);
            $data['sort_no'] = $max + 10;
            Db::insert('works', $data);
            flash('success', '已添加工作大项');
        }
        Logger::audit('work_save', 'work', $id, ['dept' => $deptId, 'users' => $data['allowed_user_ids']]);
        $this->redirect(url('works', 'index', ['dept_id' => $deptId]));
    }

    public function delete()
    {
        $allowed = $this->guard();
        if (!$this->isPost()) {
            $this->redirect(url('works', 'index'));
        }
        $this->checkCsrf();
        $id = $this->int('id');
        $work = Db::one('SELECT * FROM works WHERE id = ?', [$id]);
        if (!$work || !in_array((int) $work['dept_id'], $allowed, true)) {
            flash('error', '找不到这一条或没有权限');
            $this->redirect(url('works', 'index'));
        }
        Db::delete('works', 'id = ?', [$id]);
        Logger::audit('work_delete', 'work', $id);
        flash('success', '已删除「' . $work['name'] . '」');
        $this->redirect(url('works', 'index', ['dept_id' => (int) $work['dept_id']]));
    }
}
