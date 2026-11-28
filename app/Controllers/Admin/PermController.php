<?php
namespace App\Controllers\Admin;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Db;
use App\Core\Perms;
use App\Services\OrgService;

class PermController extends Controller
{
    public function index()
    {
        $this->needAdmin();
        $roleId = $this->int('role_id');
        $role = $roleId ? Perms::role($roleId) : null;

        $userId = $this->int('user_id');
        $user = $userId ? Db::one('SELECT * FROM sys_users WHERE id = ?', [$userId]) : null;

        $this->view('admin/perm/index', [
            'title'       => '权限设置',
            'active'      => 'perm',
            'catalog'     => Perms::catalog(),
            'roles'       => Perms::roles(),
            'role'        => $role,
            'rolePerms'   => $roleId ? Perms::rolePerms($roleId) : [],
            'roleMembers' => $roleId ? array_map('intval', array_column(Db::all('SELECT user_id FROM sys_user_roles WHERE role_id = ?', [$roleId]), 'user_id')) : [],
            'roleScope'   => $roleId ? Perms::roleScopeRow($roleId) : null,
            'users'       => Db::all('SELECT u.id, u.name, u.is_admin, d.name AS dept_name FROM sys_users u LEFT JOIN sys_departments d ON d.id = u.dept_id WHERE u.status = 1 ORDER BY u.dept_id, u.id'),
            'target'      => $user,
            'userRoles'   => $userId ? Perms::userRoles($userId) : [],
            'userPerms'   => $userId ? Perms::userExtraPerms($userId) : [],
            'userScope'   => $userId ? Perms::dataScopeRow($userId) : null,
            'effective'   => $userId ? Perms::effectivePerms($userId) : [],
            'scopes'      => Db::all('SELECT s.*, u.name AS user_name FROM sys_data_scopes s LEFT JOIN sys_users u ON u.id = s.user_id ORDER BY s.id'),
            'deptTree'    => OrgService::deptTree(),
            'deptNested'  => OrgService::deptNested(),
            'companyName' => setting('company_name', ''),
        ], 'layouts/admin');
    }

    public function saveRole()
    {
        $this->needAdmin();
        $this->checkCsrf();
        $id = $this->int('id');
        $name = $this->str('name');
        $code = $this->str('code');
        if ($name === '') {
            flash('error', '角色名称不能为空');
            $this->redirect(admin_url('perm', 'index'));
        }
        if ($code === '') {
            $code = 'role' . substr(md5($name . microtime()), 0, 6);
        }
        $perms = isset($_POST['perms']) && is_array($_POST['perms']) ? $_POST['perms'] : [];
        if (in_array('*', $perms, true)) {
            $perms = ['*'];
        }
        $scopeType = $this->str('scope_type');
        if (!in_array($scopeType, ['', 'all', 'dept_tree', 'dept', 'self'], true)) { $scopeType = ''; }
        $scopeDeptIds = (isset($_POST['scope_dept_ids']) && is_array($_POST['scope_dept_ids']))
            ? array_map('intval', $_POST['scope_dept_ids']) : [];
        $newId = Perms::saveRole($id ?: null, $name, $code, $perms, $scopeType, $scopeDeptIds);
        $scopeTxt = $scopeType === '' ? '未限定组织范围' : ('组织范围：' . $scopeType . '（' . count($scopeDeptIds) . ' 个节点）');
        flash('success', '角色「' . $name . '」已保存：' . count($perms) . ' 个权限点，' . $scopeTxt);
        $this->redirect(admin_url('perm', 'index', ['role_id' => $newId]));
    }

    /** 批量授权：把勾选的人加入角色，未勾选的移出该角色 */
    public function saveMembers()
    {
        $this->needAdmin();
        $this->checkCsrf();
        $roleId = $this->int('role_id');
        $role = Perms::role($roleId);
        if (!$role) {
            flash('error', '角色不存在');
            $this->redirect(admin_url('perm', 'index'));
        }
        $userIds = (isset($_POST['user_ids']) && is_array($_POST['user_ids']))
            ? array_values(array_unique(array_map('intval', $_POST['user_ids']))) : [];
        $current = array_map('intval', array_column(Db::all('SELECT user_id FROM sys_user_roles WHERE role_id = ?', [$roleId]), 'user_id'));
        $add = array_values(array_diff($userIds, $current));
        $del = array_values(array_diff($current, $userIds));
        if ($role['code'] === 'super' && count($userIds) === 0) {
            flash('error', '超级管理员角色至少要留一个人');
            $this->redirect(admin_url('perm', 'index', ['role_id' => $roleId]));
        }
        foreach ($add as $uid) {
            Db::insert('sys_user_roles', ['user_id' => $uid, 'role_id' => $roleId]);
        }
        foreach ($del as $uid) {
            Db::delete('sys_user_roles', 'role_id = ? AND user_id = ?', [$roleId, $uid]);
        }
        \App\Core\Logger::audit('role_members_save', 'role', $roleId, ['add' => $add, 'del' => $del]);
        flash('success', '「' . $role['name'] . '」人员已更新：新增 ' . count($add) . ' 人，移出 ' . count($del) . ' 人');
        $this->redirect(admin_url('perm', 'index', ['role_id' => $roleId]));
    }

    public function deleteRole()
    {
        $this->needAdmin();
        $this->checkCsrf();
        $id = $this->int('id');
        $role = Perms::role($id);
        if ($role && $role['code'] === 'super') {
            flash('error', '超级管理员角色不能删除');
            $this->redirect(admin_url('perm', 'index'));
        }
        Perms::deleteRole($id);
        flash('success', '角色已删除');
        $this->redirect(admin_url('perm', 'index'));
    }

    public function saveUser()
    {
        $this->needAdmin();
        $this->checkCsrf();
        $userId = $this->int('user_id');
        $user = Db::one('SELECT * FROM sys_users WHERE id = ?', [$userId]);
        if (!$user) {
            flash('error', '用户不存在');
            $this->redirect(admin_url('perm', 'index'));
        }
        $roles = isset($_POST['roles']) && is_array($_POST['roles']) ? $_POST['roles'] : [];
        $perms = isset($_POST['perms']) && is_array($_POST['perms']) ? $_POST['perms'] : [];
        $isAdmin = $this->int('is_admin') ? 1 : 0;
        Db::update('sys_users', ['is_admin' => $isAdmin], 'id = ?', [$userId]);
        Perms::setUserRoles($userId, $roles);
        Perms::setUserPerms($userId, $perms);
        $scopeType = $this->str('scope_type', 'self_tree');
        $deptIds = isset($_POST['scope_depts']) && is_array($_POST['scope_depts']) ? $_POST['scope_depts'] : [];
        Perms::setDataScope($userId, $scopeType, $deptIds);
        flash('success', $user['name'] . ' 的权限已保存（角色 ' . count($roles) . ' 个、个人权限 ' . count($perms) . ' 个）');
        $this->redirect(admin_url('perm', 'index', ['user_id' => $userId]));
    }
}
