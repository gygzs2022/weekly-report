<?php
namespace App\Controllers\Admin;

use App\Core\Controller;
use App\Core\Db;
use App\Core\Logger;
use App\Services\FeishuOrgService;
use App\Services\OrgService;

/**
 * 飞书组织架构同步：测试连接 → 展示飞书部门树/人员 → 勾选 → 导入系统
 */
class FsOrgController extends Controller
{
    public function index()
    {
        $this->needAdmin();
        FeishuOrgService::ensureSchema();
        $this->render('start', []);
    }

    /** 测试连接并读取组织架构 */
    public function load()
    {
        $this->needAdmin();
        $this->checkCsrf();
        @set_time_limit(300);
        FeishuOrgService::ensureSchema();
        $ping = FeishuOrgService::ping();
        if (!$ping['ok']) {
            flash('fsorg_msg', $ping['msg']);
            $this->redirect(admin_url('fs-org', 'index'));
        }
        try {
            $tree = FeishuOrgService::deptTree();
            $_SESSION['fsorg_tree'] = $tree;
            $this->render('tree', ['tree' => $tree, 'pingMsg' => $ping['msg']]);
        } catch (\Throwable $e) {
            flash('fsorg_msg', '❌ 读取失败：' . $e->getMessage());
            $this->redirect(admin_url('fs-org', 'index'));
        }
    }

    /** 读取选中部门下的人员 */
    public function preview()
    {
        $this->needAdmin();
        $this->checkCsrf();
        @set_time_limit(300);
        $openIds = isset($_POST['dept_open_ids']) && is_array($_POST['dept_open_ids']) ? $_POST['dept_open_ids'] : [];
        $parentLocal = $this->int('local_parent');
        $tree = isset($_SESSION['fsorg_tree']) ? $_SESSION['fsorg_tree'] : [];
        if (!$openIds) {
            flash('fsorg_msg', '请至少勾选一个部门');
            $this->redirect(admin_url('fs-org', 'index'));
        }
        $selected = [];
        foreach ($tree as $node) {
            if (in_array($node['open_department_id'], $openIds, true)) { $selected[] = $node; }
        }
        $users = [];
        foreach ($openIds as $oid) {
            foreach (FeishuOrgService::usersOfDept($oid) as $u) {
                $u['feishu_dept_open_id'] = $oid;
                $users[$u['open_id'] !== '' ? $u['open_id'] : $u['name']] = $u;
            }
        }
        $_SESSION['fsorg_sel'] = ['depts' => $selected, 'parent' => $parentLocal, 'open_ids' => $openIds];
        $this->render('users', ['selected' => $selected, 'users' => array_values($users), 'parentLocal' => $parentLocal, 'openIds' => $openIds]);
    }

    /** 执行同步 */
    public function sync()
    {
        $this->needAdmin();
        $this->checkCsrf();
        @set_time_limit(600);
        $sel = isset($_SESSION['fsorg_sel']) ? $_SESSION['fsorg_sel'] : [];
        if (!$sel || empty($sel['depts'])) {
            flash('fsorg_msg', '会话已过期，请重新测试连接');
            $this->redirect(admin_url('fs-org', 'index'));
        }
        $dry = $this->int('dry') === 1;
        $tree = isset($_SESSION['fsorg_tree']) ? $_SESSION['fsorg_tree'] : [];
        $selectedOpen = array_map(function ($d) { return $d['open_department_id']; }, $sel['depts']);
        $parentLocal = (int) $sel['parent'];
        $chosenUsers = isset($_POST['user_open_ids']) && is_array($_POST['user_open_ids']) ? $_POST['user_open_ids'] : [];
        try {
            // 1) 部门：按树的顺序，父节点先建，子节点挂到父节点下
            $deptMap = [];
            $deptPayload = [];
            foreach ($tree as $node) {
                if (!in_array($node['open_department_id'], $selectedOpen, true)) { continue; }
                $parent = isset($deptMap[$node['parent']]) ? $deptMap[$node['parent']] : $parentLocal;
                $node['parent_local'] = $parent;
                $deptPayload[] = $node;
            }
            $dres = FeishuOrgService::syncDepts($deptPayload, $parentLocal, $dry);
            $deptMap = $dres['map'] + $deptMap;
            // 2) 人员：只同步勾选的人，落到其飞书部门对应的本地部门
            $userPayload = [];
            foreach ($sel['open_ids'] as $oid) {
                foreach (FeishuOrgService::usersOfDept($oid) as $u) {
                    $key = $u['open_id'] !== '' ? $u['open_id'] : $u['name'];
                    if (!in_array($key, $chosenUsers, true)) { continue; }
                    $u['local_dept_id'] = isset($deptMap[$oid]) ? $deptMap[$oid] : $parentLocal;
                    $userPayload[] = $u;
                }
            }
            $ures = $dry ? FeishuOrgService::syncUsers($userPayload, $deptMap, true) : FeishuOrgService::syncUsers($userPayload, $deptMap, false);
            $msg = ($dry ? '【试算】' : '【已同步】') . '部门：新增 ' . $dres['created'] . '、更新 ' . $dres['updated'] . '；人员：新增 ' . $ures['users_created'] . '、更新 ' . $ures['users_updated'];
            Logger::audit('feishu_org_sync', 'sys_departments', $parentLocal, ['depts' => count($deptPayload), 'users' => count($userPayload), 'dry' => $dry]);
            flash('fsorg_msg', ($dry ? '🧪 ' : '✅ ') . $msg);
        } catch (\Throwable $e) {
            Logger::error('飞书组织同步失败：' . $e->getMessage());
            flash('fsorg_msg', '❌ 同步失败：' . $e->getMessage());
        }
        $this->redirect(admin_url('fs-org', 'index'));
    }

    private function render($stage, array $data)
    {
        $this->view('admin/fsorg/index', array_merge([
            'title'  => '飞书同步',
            'active' => 'fsorg',
            'stage'  => $stage,
            'msg'    => flash('fsorg_msg'),
            'feishuOn' => \App\Services\FeishuService::enabled(),
            'appId'  => \App\Services\FeishuService::cfg()['app_id'],
            'egress' => \App\Services\BaseSyncService::egressIp(),
            'deptTree' => OrgService::deptTree(),
            'localDepts' => Db::count('sys_departments'),
            'localUsers' => Db::count('sys_users', 'status = 1'),
        ], $data), 'layouts/admin');
    }
}