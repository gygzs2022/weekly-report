<?php
namespace App\Services;

use App\Core\Db;
use App\Core\Logger;

/**
 * 飞书通讯录（组织架构）同步：读取飞书部门树/人员，按用户勾选导入系统
 */
class FeishuOrgService
{
    /** 测试：能否读取通讯录 */
    public static function ping()
    {
        $t = FeishuService::tenantToken();
        if (empty($t['token'])) {
            return ['ok' => false, 'msg' => '无法获取 tenant_access_token，请检查 App ID / Secret'];
        }
        $r = FeishuService::request('GET', '/contact/v3/departments?parent_department_id=0&page_size=20&department_id_type=open_department_id&user_id_type=open_id', null, $t['token']);
        $code = isset($r['code']) ? (int) $r['code'] : -1;
        if ($code === 0) {
            $n = isset($r['data']['items']) ? count($r['data']['items']) : 0;
            return ['ok' => true, 'msg' => '✅ 通讯录连接成功，读到 ' . $n . ' 个顶级部门'];}
        $hint = '';
        if ($code === 40004) {
            $hint = '【原因】应用没有通讯录权限或数据权限范围未设置。到开发者后台开通 contact:department.base:readonly、contact:user.base:readonly，并在「数据权限范围」选全部员工或指定部门，然后发布版本。';
        } elseif ($code === 99991401) {
            $hint = '【原因】应用设了 IP 白名单，当前服务器出口 IP（' . BaseSyncService::egressIp() . '）不在名单里。';
        }
        return ['ok' => false, 'msg' => '❌ 连接失败 code=' . $code . ' ' . (isset($r['msg']) ? $r['msg'] : '') . ($hint !== '' ? '；' . $hint : '')];
    }

    /** 拉取部门树（递归） */
    public static function deptTree($parentOpenId = '0', $depth = 0, &$out = null, $maxDepth = 5)
    {
        if ($out === null) { $out = []; }
        if ($depth > $maxDepth || count($out) > 500) { return $out; }
        $t = FeishuService::tenantToken();
        if (empty($t['token'])) { return $out; }
        $pageToken = '';
        $guard = 0;
        while ($guard++ < 20) {
            $path = '/contact/v3/departments?parent_department_id=' . urlencode($parentOpenId) . '&page_size=50&department_id_type=open_department_id&user_id_type=open_id' . ($pageToken !== '' ? '&page_token=' . urlencode($pageToken) : '');
            $r = FeishuService::request('GET', $path, null, $t['token']);
            if (!isset($r['code']) || (int) $r['code'] !== 0) { break; }
            $items = isset($r['data']['items']) ? $r['data']['items'] : [];
            foreach ($items as $it) {
                $out[] = [
                    'open_department_id' => isset($it['open_department_id']) ? $it['open_department_id'] : '',
                    'name'      => isset($it['name']) ? $it['name'] : '',
                    'parent'    => $it['parent_department_id'] !== '' ? $it['parent_department_id'] : $parentOpenId,
                    'depth'     => $depth,
                    'leader'    => isset($it['leader_user_id']) ? $it['leader_user_id'] : '',
                ];
                $childOpen = isset($it['open_department_id']) ? $it['open_department_id'] : '';
                if ($childOpen !== '') {
                    self::deptTree($childOpen, $depth + 1, $out, $maxDepth);
                }
            }
            $pageToken = isset($r['data']['page_token']) ? (string) $r['data']['page_token'] : '';
            if (empty($r['data']['has_more']) || $pageToken === '') { break; }
        }
        return $out;
    }

    /** 某部门下的人员 */
    public static function usersOfDept($openDeptId, $max = 200)
    {
        $t = FeishuService::tenantToken();
        if (empty($t['token'])) { return []; }
        $out = [];
        $pageToken = '';
        $guard = 0;
        while ($guard++ < 10 && count($out) < $max) {
            $path = '/contact/v3/users?department_id=' . urlencode($openDeptId) . '&page_size=50&department_id_type=open_department_id&user_id_type=open_id' . ($pageToken !== '' ? '&page_token=' . urlencode($pageToken) : '');
            $r = FeishuService::request('GET', $path, null, $t['token']);
            if (!isset($r['code']) || (int) $r['code'] !== 0) { break; }
            foreach ((isset($r['data']['items']) ? $r['data']['items'] : []) as $u) {
                $out[] = [
                    'open_id'   => isset($u['open_id']) ? $u['open_id'] : '',
                    'name'      => isset($u['name']) ? $u['name'] : '',
                    'job_title' => isset($u['job_title']) ? $u['job_title'] : '',
                    'mobile'    => isset($u['mobile']) ? $u['mobile'] : '',
                    'email'     => isset($u['email']) ? $u['email'] : '',
                    'dept_ids'  => isset($u['department_ids']) ? $u['department_ids'] : [],
                    'leader'    => isset($u['leader_user_id']) ? $u['leader_user_id'] : '',
                ];
            }
            $pageToken = isset($r['data']['page_token']) ? (string) $r['data']['page_token'] : '';
            if (empty($r['data']['has_more']) || $pageToken === '') { break; }
        }
        return $out;
    }

    /** 本地已匹配的飞书部门 id => 本地部门 */
    public static function localMap()
    {
        $map = [];
        foreach (Db::all('SELECT id, name, feishu_dept_id FROM sys_departments') as $d) {
            if (!empty($d['feishu_dept_id'])) { $map[$d['feishu_dept_id']] = $d; }
        }
        return $map;
    }

    /** 同步部门：在 $parentLocalId 下创建/更新选中的飞书部门 */
    public static function syncDepts(array $depts, $parentLocalId, $dryRun = false)
    {
        $created = 0; $updated = 0; $ids = [];
        $localMap = self::localMap();
        $byName = [];
        foreach (Db::all('SELECT id, name, parent_id FROM sys_departments') as $d) { $byName[preg_replace('/\s+/u', '', $d['name'])] = $d; }
        foreach ($depts as $d) {
            $openId = isset($d['open_department_id']) ? (string) $d['open_department_id'] : '';
            $name = isset($d['name']) ? trim((string) $d['name']) : '';
            if ($name === '') { continue; }
            $parent = isset($d['parent_local']) ? (int) $d['parent_local'] : (int) $parentLocalId;
            $exist = ($openId !== '' && isset($localMap[$openId])) ? $localMap[$openId] : (isset($byName[preg_replace('/\s+/u', '', $name)]) ? $byName[preg_replace('/\s+/u', '', $name)] : null);
            if ($exist) {
                if (!$dryRun) {
                    Db::update('sys_departments', ['name' => $name, 'parent_id' => $parent, 'feishu_dept_id' => $openId !== '' ? $openId : null, 'status' => 1], 'id = ?', [(int) $exist['id']]);
                }
                $ids[$openId] = (int) $exist['id'];
                $updated++;
            } else {
                if ($dryRun) { $created++; $ids[$openId] = 0; continue; }
                $newId = Db::insert('sys_departments', [
                    'parent_id' => $parent, 'name' => $name, 'node_type' => 'dept', 'is_company' => 0,
                    'feishu_dept_id' => $openId !== '' ? $openId : null, 'status' => 1, 'sort_no' => 0,
                ]);
                $ids[$openId] = $newId;
                $created++;
            }
        }
        return ['created' => $created, 'updated' => $updated, 'map' => $ids];
    }

    /** 同步人员：写入 open_id / 姓名 / 岗位 / 所属部门 */
    public static function syncUsers(array $users, array $deptIdMap, $dryRun = false)
    {
        $created = 0; $updated = 0;
        foreach ($users as $u) {
            $openId = isset($u['open_id']) ? (string) $u['open_id'] : '';
            $name = isset($u['name']) ? trim((string) $u['name']) : '';
            if ($name === '') { continue; }
            // 目标部门：优先用勾选时带的本地部门 id
            $localDept = isset($u['local_dept_id']) ? (int) $u['local_dept_id'] : 0;
            if (!$localDept && !empty($u['dept_ids']) && is_array($u['dept_ids'])) {
                foreach ($u['dept_ids'] as $od) {
                    if (isset($deptIdMap[$od])) { $localDept = (int) $deptIdMap[$od]; break; }
                }
            }
            $exist = null;
            if ($openId !== '') { $exist = Db::one('SELECT * FROM sys_users WHERE feishu_open_id = ? LIMIT 1', [$openId]); }
            if (!$exist) { $exist = Db::one('SELECT * FROM sys_users WHERE name = ? ORDER BY id LIMIT 1', [$name]); }
            $data = ['name' => $name, 'status' => 1];
            if ($openId !== '') { $data['feishu_open_id'] = $openId; }
            if (!empty($u['job_title'])) { $data['position'] = $u['job_title']; }
            if ($localDept > 0) { $data['dept_id'] = $localDept; }
            if (!empty($u['mobile'])) { $data['phone'] = $u['mobile']; }
            if (!empty($u['email'])) { $data['email'] = $u['email']; }
            if ($exist) {
                if ($dryRun) { $updated++; continue; }
                Db::update('sys_users', $data, 'id = ?', [(int) $exist['id']]);
                $updated++;
            } else {
                if ($dryRun) { $created++; continue; }
                $data['username'] = $name;
                $data['password_hash'] = password_hash(setting('default_password', 'ChangeMe@2026'), PASSWORD_DEFAULT);
                $data['is_admin'] = 0;
                $data['need_report'] = 1;
                if (empty($data['dept_id'])) { $data['dept_id'] = 0; }
                Db::insert('sys_users', $data);
                $created++;
            }
        }
        return ['users_created' => $created, 'users_updated' => $updated];
    }

    /** 自动补 feishu_dept_id 字段（老库升级） */
    public static function ensureSchema()
    {
        static $checked = false;
        if ($checked) { return; }
        $checked = true;
        try {
            $has = (int) Db::value("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'sys_departments' AND column_name = 'feishu_dept_id'");
            if (!$has) {
                Db::execute("ALTER TABLE sys_departments ADD COLUMN feishu_dept_id varchar(64) DEFAULT NULL COMMENT '飞书部门 open_department_id'");
                Logger::audit('schema_upgrade', 'sys_departments', 0, ['added' => 'feishu_dept_id']);
            }
        } catch (\Throwable $e) {
            Logger::error('补齐 feishu_dept_id 失败：' . $e->getMessage());
        }
    }
}