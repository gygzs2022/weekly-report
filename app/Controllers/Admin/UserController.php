<?php
namespace App\Controllers\Admin;

use App\Core\Controller;
use App\Core\Db;
use App\Core\Logger;
use App\Core\Paginator;
use App\Services\OrgService;

class UserController extends Controller
{
    private function filters()
    {
        return [
            'keyword'     => $this->str('keyword'),
            'dept_id'     => $this->int('dept_id'),
            'level_id'    => $this->input('level_id', ''),
            'need_report' => $this->input('need_report', ''),
            'status'      => $this->input('status', ''),
            'company_id'  => $this->int('company_id'),
        ];
    }

    public function index()
    {
        $this->needAdmin();
        $filters = $this->filters();
        $page = max(1, $this->int('page', 1));
        $pager = new Paginator(0, 20, $page);
        $result = OrgService::userList($filters, $pager);

        $this->view('admin/user/index', [
            'title'       => '人员管理',
            'active'      => 'user',
            'rows'        => $result['rows'],
            'pager'       => $result['pager'],
            'total'       => $result['total'],
            'filters'     => $filters,
            'tree'        => OrgService::deptTree(),
            'levels'      => OrgService::levels(),
            'noReporters' => Db::count('sys_users', 'need_report = 0 AND status = 1'),
            'companies'   => \App\Services\ReportService::companies(),
            'companyMap'  => OrgService::deptCompanyMap(),
        ], 'layouts/admin');
    }

    public function form()
    {
        $this->needAdmin();
        $id = $this->int('id');
        $row = $id ? Db::one('SELECT * FROM sys_users WHERE id = ?', [$id]) : null;
        $this->view('admin/user/form', [
            'title'  => $id ? '编辑人员' : '新增人员',
            'active' => 'user',
            'row'    => $row,
            'tree'   => OrgService::deptTree(),
            'companies' => \App\Services\ReportService::companies(),
            'deptCompanyMap' => OrgService::deptCompanyMap(),
            'nodeTypes' => array_reduce(OrgService::allDepts(), function ($carry, $d) { $carry[(int) $d['id']] = OrgService::nodeType($d); return $carry; }, []),
            'levels' => OrgService::levels(),
            'users'  => Db::all('SELECT id, name FROM sys_users WHERE status = 1 ORDER BY name'),
        ], 'layouts/admin');
    }

    public function save()
    {
        $this->needAdmin();
        if (!$this->isPost()) {
            $this->redirect(admin_url('user', 'index'));
        }
        $this->checkCsrf();

        $id = $this->int('id');
        $username = $this->str('username');
        $name = $this->str('name');
        $password = (string) $this->input('password', '');

        $errors = [];
        if ($username === '') {
            $errors[] = '账号不能为空';
        }
        if ($name === '') {
            $errors[] = '姓名不能为空';
        }
        $exists = Db::value('SELECT id FROM sys_users WHERE username = ? AND id <> ?', [$username, $id]);
        if ($exists) {
            $errors[] = '账号「' . $username . '」已被占用';
        }
        if (!$id && mb_strlen($password) < 6) {
            $errors[] = '初始密码至少 6 位';
        }
        if ($id && $password !== '' && mb_strlen($password) < 6) {
            $errors[] = '新密码至少 6 位';
        }
        if ($errors) {
            flash('error', implode('；', $errors));
            $this->redirect(admin_url('user', 'form', $id ? ['id' => $id] : []));
        }

        $data = [
            'username'    => $username,
            'name'        => $name,
            'phone'       => $this->str('phone'),
            'email'       => $this->str('email'),
            'dept_id'     => $this->int('dept_id'),
            'position'    => $this->str('position'),
            'level_id'    => $this->int('level_id'),
            'manager_id'  => $this->int('manager_id'),
            'need_report' => $this->int('need_report') ? 1 : 0,
            'status'      => $this->int('status', 1) ? 1 : 0,
            'is_admin'    => $this->int('is_admin') ? 1 : 0,
        ];
        $effectiveDate = $this->str('effective_date', date('Y-m-d'));
        $changeType = $this->str('change_type', '调岗');
        $remark = $this->str('remark');

        if ($id) {
            $before = Db::one('SELECT * FROM sys_users WHERE id = ?', [$id]);
            if ($password !== '') {
                $data['password_hash'] = password_hash($password, PASSWORD_DEFAULT);
            }
            Db::update('sys_users', $data, 'id = ?', [$id]);
            OrgService::recordOrgHistory($id, $before, $data, $effectiveDate, $changeType, $remark);
            Logger::audit('user_update', 'user', $id, $data);
            flash('success', '人员「' . $name . '」已保存' . ($before['need_report'] != $data['need_report'] ? '，是否写汇报已更新为「' . ($data['need_report'] ? '需要' : '不需要') . '」' : ''));
        } else {
            $data['password_hash'] = password_hash($password, PASSWORD_DEFAULT);
            $data['hire_date'] = $effectiveDate;
            $id = Db::insert('sys_users', $data);
            OrgService::recordOrgHistory($id, ['dept_id' => 0, 'position' => '', 'level_id' => 0, 'manager_id' => 0], $data, $effectiveDate, '入职', $remark);
            Logger::audit('user_create', 'user', $id, $data);
            flash('success', '人员「' . $name . '」已新增');
        }
        $this->redirect(admin_url('user', 'index'));
    }

    /** 单人切换：是否需要写汇报 */
    public function toggleReport()
    {
        $this->needAdmin();
        if (!$this->isPost()) {
            $this->redirect(admin_url('user', 'index'));
        }
        $this->checkCsrf();
        $id = $this->int('id');
        $value = $this->int('value') ? 1 : 0;
        Db::update('sys_users', ['need_report' => $value], 'id = ?', [$id]);
        Logger::audit('user_need_report', 'user', $id, ['need_report' => $value]);
        flash('success', '已设置为「' . ($value ? '需要写汇报' : '不需要写汇报') . '」');
        $this->back();
    }

    /** 批量设置：谁不需要写汇报 */
    public function bulkReport()
    {
        $this->needAdmin();
        if (!$this->isPost()) {
            $this->redirect(admin_url('user', 'index'));
        }
        $this->checkCsrf();
        $ids = isset($_POST['ids']) && is_array($_POST['ids']) ? $_POST['ids'] : [];
        $ids = array_values(array_filter(array_map('intval', $ids)));
        $value = $this->int('value') ? 1 : 0;
        if (!$ids) {
            flash('error', '请先勾选人员');
            $this->back();
        }
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $params = $ids;
        array_unshift($params, $value);
        Db::execute('UPDATE sys_users SET need_report = ? WHERE id IN (' . $placeholders . ')', $params);
        Logger::audit('user_need_report_bulk', 'user', 0, ['ids' => $ids, 'need_report' => $value]);
        flash('success', '已批量设置 ' . count($ids) . ' 人为「' . ($value ? '需要写汇报' : '不需要写汇报') . '」');
        $this->back();
    }

    public function resetPassword()
    {
        $this->needAdmin();
        if (!$this->isPost()) {
            $this->redirect(admin_url('user', 'index'));
        }
        $this->checkCsrf();
        $id = $this->int('id');
        $password = (string) $this->input('password', '');
        if (mb_strlen($password) < 6) {
            flash('error', '密码至少 6 位');
            $this->back();
        }
        Db::update('sys_users', ['password_hash' => password_hash($password, PASSWORD_DEFAULT)], 'id = ?', [$id]);
        Logger::audit('user_reset_password', 'user', $id);
        flash('success', '密码已重置');
        $this->back();
    }

    /** 删除用户（仅限没有任何报告的人；有报告的请用「离职」停用） */
    public function delete()
    {
        $this->needAdmin();
        $this->checkCsrf();
        $id = $this->int('id');
        $u = Db::one('SELECT * FROM sys_users WHERE id = ?', [$id]);
        if (!$u) {
            flash('error', '用户不存在');
            $this->redirect(admin_url('user', 'index'));
        }
        if ($id === (int) Auth::id()) {
            flash('error', '不能删除当前登录的自己');
            $this->redirect(admin_url('user', 'index'));
        }
        $reportCount = (int) Db::value('SELECT COUNT(*) FROM reports WHERE user_id = ?', [$id]);
        if ($reportCount > 0) {
            flash('error', '「' . $u['name'] . '」还有 ' . $reportCount . ' 份报告，不能删除（会丢失数据）。请改用「离职」停用。');
            $this->redirect(admin_url('user', 'index'));
        }
        // 清理关联数据，并把指向他的「上级 / 部门负责人 / 管理员」关系断开
        Db::execute('UPDATE sys_users SET manager_id = 0 WHERE manager_id = ?', [$id]);
        Db::execute('UPDATE sys_departments SET leader_id = 0 WHERE leader_id = ?', [$id]);
        Db::delete('sys_user_roles', 'user_id = ?', [$id]);
        Db::delete('sys_user_perms', 'user_id = ?', [$id]);
        Db::delete('sys_data_scopes', 'user_id = ?', [$id]);
        Db::delete('notifications', 'user_id = ?', [$id]);
        Db::delete('notify_logs', 'user_id = ?', [$id]);
        Db::delete('sys_users', 'id = ?', [$id]);
        \App\Core\Logger::audit('user_delete', 'user', $id, ['name' => $u['name'], 'username' => $u['username']]);
        flash('success', '已删除用户「' . $u['name'] . '」及其关联的授权/通知记录');
        $this->redirect(admin_url('user', 'index'));
    }

    public function toggleStatus()
    {
        $this->needAdmin();
        if (!$this->isPost()) {
            $this->redirect(admin_url('user', 'index'));
        }
        $this->checkCsrf();
        $id = $this->int('id');
        $user = Db::one('SELECT * FROM sys_users WHERE id = ?', [$id]);
        if (!$user) {
            flash('error', '人员不存在');
            $this->back();
        }
        $newStatus = (int) $user['status'] === 1 ? 0 : 1;
        $data = ['status' => $newStatus];
        if ($newStatus === 0) {
            $data['leave_date'] = date('Y-m-d');
        }
        Db::update('sys_users', $data, 'id = ?', [$id]);
        Logger::audit($newStatus ? 'user_enable' : 'user_disable', 'user', $id);
        flash('success', $newStatus ? '已恢复在职' : '已设为离职（历史汇报保留，不再进入未交名单）');
        $this->back();
    }

    private function back()
    {
        $referer = safe_url(isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '', admin_url('user', 'index'));
        $this->redirect($referer);
    }
}
