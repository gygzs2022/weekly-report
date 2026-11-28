<?php
namespace App\Core;

use App\Services\OrgService;

/**
 * 权限点与授权
 *
 * 两类权限：
 *   功能权限：能不能看到某个页面/功能（仪表盘、例会模式、提交监控等默认不对普通员工开放）
 *   数据权限：能看到哪些部门/哪些人的数据（全部 / 本部门及下级 / 本部门 / 本人及下属 / 指定部门）
 */
class Perms
{
    /** 权限点字典 */
    public static function catalog()
    {
        return [
            'dashboard.view'    => '查看仪表盘（管理驾驶舱）',
            'meeting.view'      => '查看例会模式',
            'monitor.view'      => '查看提交监控（已交/未交名单、催办）',
            'report.view_all'   => '查看全公司报告',
            'report.view_dept'  => '查看本部门及下级报告',
            'admin.access'      => '进入后台',
            'admin.org'         => '管理组织架构（部门/人员/级别/汇报线）',
            'admin.period'      => '管理报表类型、周期与节假日',
            'admin.form'        => '管理表单模板与工作框架',
            'works.manage'      => '管理部门工作大项（含哪些员工可以选择）',
            'report.manage_dept' => '管理部门/公司报告内容（增、改、删）',
            'admin.metric'      => '管理指标卡与看板',
            'admin.perm'        => '管理权限与授权',
            'admin.import'      => '数据导入与导出',
            'admin.setting'     => '系统设置',
        ];
    }

    /** 预置角色与其权限点 */
    public static function defaultRoles()
    {
        return [
            'super'     => ['name' => '超级管理员', 'perms' => ['*']],
            'leader'    => ['name' => '公司领导',   'perms' => ['dashboard.view', 'meeting.view', 'monitor.view', 'report.view_all', 'report.manage_dept']],
            'manager'   => ['name' => '部门负责人', 'perms' => ['meeting.view', 'monitor.view', 'report.view_dept', 'report.manage_dept', 'works.manage']],
            'staff'     => ['name' => '普通员工',   'perms' => []],
        ];
    }

    /** 某人的权限点集合 */
    public static function userPerms($userId)
    {
        $userId = (int) $userId;
        if ($userId <= 0) {
            return [];
        }
        $user = Db::one('SELECT id, is_admin FROM sys_users WHERE id = ?', [$userId]);
        if (!$user) {
            return [];
        }
        if ((int) $user['is_admin'] === 1) {
            return ['*'];
        }
        $perms = [];
        $rows = Db::all(
            'SELECT rp.perm_code FROM sys_user_roles ur
             JOIN sys_role_perms rp ON rp.role_id = ur.role_id
             WHERE ur.user_id = ?',
            [$userId]
        );
        foreach ($rows as $row) {
            $perms[$row['perm_code']] = true;
        }
        $rows = Db::all('SELECT perm_code FROM sys_user_perms WHERE user_id = ?', [$userId]);
        foreach ($rows as $row) {
            $perms[$row['perm_code']] = true;
        }
        return array_keys($perms);
    }

    public static function hasFor($userId, $code)
    {
        $perms = self::userPerms($userId);
        return in_array('*', $perms, true) || in_array($code, $perms, true);
    }

    public static function has($code)
    {
        return self::hasFor(Auth::id(), $code);
    }

    /** 页面守卫：没有权限直接 403 */
    public static function require_($code)
    {
        if (!self::has($code)) {
            http_response_code(403);
            echo '<!doctype html><html><head><meta charset="utf-8"><title>无权限</title></head><body style="font-family:system-ui;padding:60px;color:#334155">'
               . '<h2>403 无权访问</h2><p>该页面需要管理员授权，请联系系统管理员开通「' . e(isset(self::catalog()[$code]) ? self::catalog()[$code] : $code) . '」。</p>'
               . '<p><a href="index.php?m=home&a=index">返回工作台</a></p></body></html>';
            exit;
        }
    }

    /** 数据范围：all / dept_tree / dept / self_tree / self */
    public static function dataScope($userId)
    {
        $user = Db::one('SELECT * FROM sys_users WHERE id = ?', [(int) $userId]);
        if (!$user) {
            return ['type' => 'self', 'dept_ids' => []];
        }
        // 只有超级管理员才算「全局」——report.view_all 只是「能看到管辖范围内全部报告」，不等于全公司
        if ((int) $user['is_admin'] === 1 || self::hasFor($userId, '*')) {
            return ['type' => 'all', 'dept_ids' => []];
        }
        $scope = Db::one('SELECT * FROM sys_data_scopes WHERE user_id = ? LIMIT 1', [(int) $userId]);
        // 权限设置里显式配了「全部」，或负责的是根节点（集团）→ 全局
        if ($scope && $scope['scope_type'] === 'all') {
            return ['type' => 'all', 'dept_ids' => []];
        }
        foreach (Db::all('SELECT id, parent_id FROM sys_departments WHERE leader_id = ? AND status = 1', [$userId]) as $ld) {
            if ((int) $ld['parent_id'] === 0) {
                return ['type' => 'all', 'dept_ids' => []];
            }
        }
        if (!$scope) {
            // 没有个人范围时，继承「角色上配的组织范围」（多个角色取最宽的）
            $best = null;
            foreach (self::userRoles($userId) as $rid) {
                $rs = self::roleScopeRow($rid);
                if (!$rs) { continue; }
                if ($rs['type'] === 'all') { return ['type' => 'all', 'dept_ids' => []]; }
                if ($best === null && $rs['dept_ids']) { $best = $rs; }
            }
            if ($best) { return ['type' => $best['type'], 'dept_ids' => $best['dept_ids']]; }
            // 也没配角色范围：负责人按「我负责的节点及其下级」，普通员工只能看本部门
            $managed = array_merge(self::managedDeptIds($userId), self::managedCompanyIds($userId));
            if ($managed) {
                return ['type' => 'custom', 'dept_ids' => $managed];
            }
            return ['type' => 'self_tree', 'dept_ids' => [(int) $user['dept_id']]];
        }
        $ids = array_filter(array_map('intval', explode(',', (string) $scope['dept_ids'])));
        return ['type' => $scope['scope_type'], 'dept_ids' => $ids];
    }

    /**
     * 从选中的部门里剔除「是其它已选节点祖先」的，只保留最具体的那个。
     * 例：[集团总部, 示例集团, 人事行政] → [人事行政]（否则展开会变成全公司）
     */
    public static function mostSpecificDeptIds(array $ids)
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (count($ids) < 2) { return $ids; }
        $all = [];
        foreach (OrgService::allDepts() as $d) { $all[(int) $d['id']] = $d; }
        $keep = [];
        foreach ($ids as $id) {
            $isAncestor = false;
            foreach ($ids as $other) {
                if ($other === $id) { continue; }
                $cur = isset($all[$other]) ? $all[$other] : null;
                $guard = 0;
                while ($cur && $guard++ < 30) {
                    $pid = (int) $cur['parent_id'];
                    if ($pid <= 0 || !isset($all[$pid])) { break; }
                    if ($pid === $id) { $isAncestor = true; break; }
                    $cur = $all[$pid];
                }
                if ($isAncestor) { break; }
            }
            if (!$isAncestor) { $keep[] = $id; }
        }
        return $keep;
    }

    /** 权限可见的部门 id 列表（用于报告与看板过滤） */
    public static function visibleDeptIds($userId)
    {
        $scope = self::dataScope($userId);
        if ($scope['type'] === 'all') {
            return null; // 全部
        }
        // 我负责的部门（含下级）与我负责的公司（含下级）：兼职时自动合并
        $managed = array_merge(self::managedDeptIds($userId), self::managedCompanyIds($userId));
        if ($scope['type'] === 'dept_tree' || $scope['type'] === 'custom') {
            $ids = [];
            foreach (self::mostSpecificDeptIds($scope['dept_ids']) as $id) {
                foreach (OrgService::deptAndChildren($id) as $child) {
                    $ids[] = $child;
                }
            }
            return array_values(array_unique($ids));
        }
        if ($scope['type'] === 'dept') {
            return self::mostSpecificDeptIds($scope['dept_ids']);
        }
        // self_tree：本部门及下级
        $ids = [];
        foreach (self::mostSpecificDeptIds($scope['dept_ids']) as $id) {
            foreach (OrgService::deptAndChildren($id) as $child) {
                $ids[] = $child;
            }
        }
        foreach (Db::all('SELECT id, dept_id FROM sys_users WHERE manager_id = ?', [(int) $userId]) as $s) {
            $ids[] = (int) $s['dept_id'];
            foreach (OrgService::deptAndChildren((int) $s['dept_id']) as $child) {
                $ids[] = (int) $child;
            }
        }
        $ids = array_merge($ids, $managed);
        return array_values(array_unique(array_filter(array_map('intval', $ids))));
    }

    /** 我负责的部门（部门负责人）+ 其下级部门（兼职 = 多个） */
    public static function managedDeptIds($userId)
    {
        $userId = (int) $userId;
        if ($userId <= 0) {
            return [];
        }
        $ids = [];
        foreach (Db::all('SELECT id FROM sys_departments WHERE leader_id = ? AND status = 1', [$userId]) as $d) {
            foreach (OrgService::deptAndChildren((int) $d['id']) as $id) {
                $ids[] = (int) $id;
            }
        }
        // 权限设置里指定了「负责的部门」（自定义数据范围）也算
        // 注意：配置里常把「根节点 + 上级 + 本部门」一起存进来（如 集团总部、示例集团、人事行政），
        // 若直接展开会变成「全公司」。这里先剔除「是其它已选节点祖先」的节点，只保留最具体的那个。
        $scope = Db::one('SELECT * FROM sys_data_scopes WHERE user_id = ? LIMIT 1', [$userId]);
        if ($scope && in_array($scope['scope_type'], ['custom', 'dept_tree'], true)) {
            $sel = array_values(array_unique(array_filter(array_map('intval', explode(',', (string) $scope['dept_ids'])))));
            $all = [];
            foreach (OrgService::allDepts() as $d) { $all[(int) $d['id']] = $d; }
            $keep = [];
            foreach ($sel as $id) {
                $isAncestor = false;
                foreach ($sel as $other) {
                    if ($other === $id) { continue; }
                    $cur = isset($all[$other]) ? $all[$other] : null;
                    $guard = 0;
                    while ($cur && $guard++ < 30) {
                        $pid = (int) $cur['parent_id'];
                        if ($pid <= 0 || !isset($all[$pid])) { break; }
                        if ($pid === $id) { $isAncestor = true; break; }
                        $cur = $all[$pid];
                    }
                    if ($isAncestor) { break; }
                }
                if (!$isAncestor) { $keep[] = $id; }
            }
            foreach ($keep as $id) {
                foreach (OrgService::deptAndChildren((int) $id) as $child) {
                    $ids[] = (int) $child;
                }
            }
        }
        return array_values(array_unique($ids));
    }

    /** 我负责的公司（is_company = 1 的部门，且我是它的负责人） */
    public static function managedCompanyIds($userId)
    {
        $userId = (int) $userId;
        if ($userId <= 0) {
            return [];
        }
        $ids = [];
        foreach (Db::all('SELECT id FROM sys_departments WHERE leader_id = ? AND is_company = 1 AND status = 1', [$userId]) as $d) {
            $ids[] = (int) $d['id'];
            foreach (OrgService::deptAndChildren((int) $d['id']) as $id) {
                $ids[] = (int) $id;
            }
        }
        return array_values(array_unique($ids));
    }

    /** 我是不是这个部门（含上级链）的负责人 */
    public static function isDeptLeaderOf($userId, $deptId)
    {
        $managed = self::managedDeptIds($userId);
        if (!$managed) {
            return false;
        }
        // 兼职/多部门：只要这个部门或其任何一个上级在我的范围内即可
        $cur = (int) $deptId;
        $guard = 0;
        while ($cur > 0 && $guard++ < 20) {
            if (in_array($cur, $managed, true)) {
                return true;
            }
            $parent = (int) Db::value('SELECT parent_id FROM sys_departments WHERE id = ?', [$cur]);
            if ($parent === $cur) { break; }
            $cur = $parent;
        }
        return false;
    }

    /** 能不能看例会看板：有权限点，或者是部门/公司负责人、带下属的人（范围会被限定） */
    public static function canViewMeeting($userId)
    {
        if (self::hasFor($userId, 'meeting.view') || self::hasFor($userId, 'report.view_all') || self::hasFor($userId, '*')) {
            return true;
        }
        if (self::managedDeptIds($userId) || self::managedCompanyIds($userId)) {
            return true;
        }
        return self::managesAnyone($userId);
    }

    /** 我有没有管理报告内容的授权（权限点 / 负责人 / 带人） */
    public static function canManageReports($userId)
    {
        if (self::hasFor($userId, 'report.manage_dept') || self::hasFor($userId, 'report.view_all') || self::hasFor($userId, '*')) {
            return true;
        }
        if (self::managedDeptIds($userId) || self::managedCompanyIds($userId)) {
            return true;
        }
        return self::managesAnyone($userId);
    }

    /** 我能不能改这份报告的内容（本人 / 上级 / 部门或公司负责人 / 授权） */
    public static function canManageReport(array $report, $userId)
    {
        $userId = (int) $userId;
        if ($userId <= 0) {
            return false;
        }
        if ((int) $report['user_id'] === $userId || (int) $report['approver_id'] === $userId) {
            return true;
        }
        $owner = Db::one('SELECT id, dept_id, manager_id FROM sys_users WHERE id = ?', [(int) $report['user_id']]);
        if ($owner && (int) $owner['manager_id'] === $userId) {
            return true;
        }
        if (self::hasFor($userId, '*') || self::hasFor($userId, 'report.view_all')) {
            return true;
        }
        if (!$owner) {
            return false;
        }
        // 两条认定路径：① 权限设置里勾了「管理部门/公司报告内容」 ② 部门管理里被设为负责人
        $byPerm = self::hasFor($userId, 'report.manage_dept');
        $byLeader = (bool) (self::managedDeptIds($userId) || self::managedCompanyIds($userId));
        if (!$byPerm && !$byLeader) {
            return false;
        }
        // 权限设置授权的，按他的数据范围来；负责人按负责范围来
        $visible = self::visibleDeptIds($userId);
        if ($visible === null) {
            return true;
        }
        return in_array((int) $owner['dept_id'], $visible, true);
    }

    /** 这个人有没有下属（有没有人把他设为直属上级） */
    public static function managesAnyone($userId)
    {
        return (int) Db::value('SELECT COUNT(*) FROM sys_users WHERE manager_id = ? AND status = 1', [(int) $userId]) > 0;
    }

    /** 能不能管理（某个）部门的工作大项：管理员/授权，或者自己是负责人 */
    public static function canManageWorks($userId)
    {
        if (self::has('*') || self::has('works.manage') || self::has('admin.form')) {
            return true;
        }
        if (self::managesAnyone($userId)) {
            return true;
        }
        return (int) Db::value('SELECT COUNT(*) FROM sys_departments WHERE leader_id = ?', [(int) $userId]) > 0;
    }

    /** 我能管的部门范围（用于工作大项设置） */
    public static function manageableDeptIds($userId, $myDeptId)
    {
        if (self::has('*') || self::has('admin.form') || self::has('report.view_all')) {
            $rows = Db::all('SELECT id FROM sys_departments WHERE status = 1 ORDER BY sort_no, id');
            $out = [];
            foreach ($rows as $r) { $out[] = (int) $r['id']; }
            return $out;
        }
        $mine = \App\Services\OrgService::deptAndChildren((int) $myDeptId);
        $led = Db::all('SELECT id FROM sys_departments WHERE leader_id = ?', [(int) $userId]);
        $out = [];
        foreach ($led as $l) {
            foreach (\App\Services\OrgService::deptAndChildren((int) $l['id']) as $id) {
                $out[] = (int) $id;
            }
        }
        foreach ($mine as $id) {
            $out[] = (int) $id;
        }
        return array_values(array_unique($out));
    }

    /** 能不能看部门报告：有权限，或者自己是带人的负责人 */
    public static function canViewDeptReport($userId)
    {
        // 授权路径：查看本部门报告 / 查看全公司 / 管理部门报告内容
        foreach (['report.view_dept', 'report.view_all', 'report.manage_dept'] as $code) {
            if (self::hasFor($userId, $code) || self::has($code)) {
                return true;
            }
        }
        // 负责人路径：带下属 / 部门负责人 / 公司负责人
        if (self::managesAnyone($userId)) {
            return true;
        }
        if (self::managedDeptIds($userId) || self::managedCompanyIds($userId)) {
            return true;
        }
        return (int) Db::value('SELECT COUNT(*) FROM sys_departments WHERE leader_id = ?', [(int) $userId]) > 0;
    }

    // ========== 角色与授权管理（后台用） ==========

    /** 角色表补「授权组织范围」字段（安全自迁移，运行一次即跳过） */
    public static function ensureRoleScopeColumns()
    {
        static $done = false;
        if ($done) { return; }
        $done = true;
        try {
            $names = array_column(Db::all('SHOW COLUMNS FROM sys_roles'), 'Field');
            if (!in_array('scope_type', $names, true)) {
                Db::execute("ALTER TABLE sys_roles ADD COLUMN scope_type VARCHAR(20) NOT NULL DEFAULT ''");
            }
            if (!in_array('scope_dept_ids', $names, true)) {
                Db::execute('ALTER TABLE sys_roles ADD COLUMN scope_dept_ids TEXT NULL');
            }
        } catch (\Throwable $e) {
            // 表结构已就绪或无权限时忽略
        }
    }

    /** 角色上配的组织范围 */
    public static function roleScopeRow($roleId)
    {
        self::ensureRoleScopeColumns();
        $r = Db::one('SELECT id, scope_type, scope_dept_ids FROM sys_roles WHERE id = ?', [(int) $roleId]);
        if (!$r || (string) $r['scope_type'] === '') { return null; }
        $ids = array_filter(array_map('intval', explode(',', (string) $r['scope_dept_ids'])));
        return ['type' => (string) $r['scope_type'], 'dept_ids' => array_values($ids)];
    }

    public static function roles()
    {
        self::ensureRoleScopeColumns();
        return Db::all('SELECT r.*, (SELECT COUNT(*) FROM sys_user_roles ur WHERE ur.role_id = r.id) AS user_count FROM sys_roles r ORDER BY r.id');
    }

    public static function role($id)
    {
        return Db::one('SELECT * FROM sys_roles WHERE id = ?', [(int) $id]);
    }

    public static function rolePerms($roleId)
    {
        $rows = Db::all('SELECT perm_code FROM sys_role_perms WHERE role_id = ?', [(int) $roleId]);
        $out = [];
        foreach ($rows as $r) {
            $out[] = $r['perm_code'];
        }
        return $out;
    }

    public static function saveRole($id, $name, $code, array $perms, $scopeType = '', array $scopeDeptIds = [])
    {
        self::ensureRoleScopeColumns();
        $data = ['name' => $name, 'code' => $code, 'scope_type' => (string) $scopeType, 'scope_dept_ids' => implode(',', array_map('intval', $scopeDeptIds))];
        if ($id) {
            Db::update('sys_roles', $data, 'id = ?', [(int) $id]);
        } else {
            $id = Db::insert('sys_roles', $data);
        }
        Db::delete('sys_role_perms', 'role_id = ?', [(int) $id]);
        foreach ($perms as $p) {
            Db::insert('sys_role_perms', ['role_id' => (int) $id, 'perm_code' => $p]);
        }
        Logger::audit('role_save', 'role', $id, ['perms' => count($perms)]);
        return $id;
    }

    public static function deleteRole($id)
    {
        Db::delete('sys_role_perms', 'role_id = ?', [(int) $id]);
        Db::delete('sys_user_roles', 'role_id = ?', [(int) $id]);
        Db::delete('sys_roles', 'id = ?', [(int) $id]);
        Logger::audit('role_delete', 'role', $id);
    }

    public static function userRoles($userId)
    {
        $rows = Db::all('SELECT role_id FROM sys_user_roles WHERE user_id = ?', [(int) $userId]);
        $out = [];
        foreach ($rows as $r) {
            $out[] = (int) $r['role_id'];
        }
        return $out;
    }

    public static function setUserRoles($userId, array $roleIds)
    {
        Db::delete('sys_user_roles', 'user_id = ?', [(int) $userId]);
        foreach (array_unique(array_map('intval', $roleIds)) as $rid) {
            if ($rid > 0) {
                Db::insert('sys_user_roles', ['user_id' => (int) $userId, 'role_id' => $rid]);
            }
        }
    }

    public static function userExtraPerms($userId)
    {
        $rows = Db::all('SELECT perm_code FROM sys_user_perms WHERE user_id = ?', [(int) $userId]);
        $out = [];
        foreach ($rows as $r) {
            $out[] = $r['perm_code'];
        }
        return $out;
    }

    /** 覆盖式保存个人权限点 */
    public static function setUserPerms($userId, array $codes)
    {
        Db::delete('sys_user_perms', 'user_id = ?', [(int) $userId]);
        foreach (array_unique($codes) as $code) {
            if ($code !== '') {
                Db::insert('sys_user_perms', ['user_id' => (int) $userId, 'perm_code' => $code, 'granted_by' => Auth::id()]);
            }
        }
        Logger::audit('perm_set', 'user', $userId, ['perms' => $codes]);
    }

    public static function dataScopeRow($userId)
    {
        return Db::one('SELECT * FROM sys_data_scopes WHERE user_id = ? LIMIT 1', [(int) $userId]);
    }

    public static function setDataScope($userId, $type, array $deptIds)
    {
        $allowed = ['all', 'dept_tree', 'dept', 'self_tree', 'self', 'custom'];
        if (!in_array($type, $allowed, true)) {
            $type = 'self_tree';
        }
        $val = implode(',', array_map('intval', $deptIds));
        $exists = self::dataScopeRow($userId);
        if ($exists) {
            Db::update('sys_data_scopes', ['scope_type' => $type, 'dept_ids' => $val], 'id = ?', [(int) $exists['id']]);
        } else {
            Db::insert('sys_data_scopes', ['user_id' => (int) $userId, 'scope_type' => $type, 'dept_ids' => $val]);
        }
        Logger::audit('scope_set', 'user', $userId, ['type' => $type, 'depts' => $val]);
    }

    /** 角色 + 个人权限合并后的实际权限 */
    public static function effectivePerms($userId)
    {
        return self::userPerms($userId);
    }

    public static function grant($userId, $code, $operatorId = 0)
    {
        $exists = Db::value('SELECT perm_code FROM sys_user_perms WHERE user_id = ? AND perm_code = ?', [(int) $userId, $code]);
        if (!$exists) {
            Db::insert('sys_user_perms', [
                'user_id'    => (int) $userId,
                'perm_code'   => $code,
                'granted_by' => (int) $operatorId,
            ]);
        }
        Logger::audit('perm_grant', 'user', $userId, ['perm' => $code]);
    }

    public static function revoke($userId, $code)
    {
        Db::delete('sys_user_perms', 'user_id = ? AND perm_code = ?', [(int) $userId, $code]);
        Logger::audit('perm_revoke', 'user', $userId, ['perm' => $code]);
    }
}
