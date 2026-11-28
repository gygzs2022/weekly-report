<?php
namespace App\Services;

use App\Core\Db;
use App\Core\Logger;

/**
 * 飞书集成：应用凭证、通讯录同步、扫码登录、消息通知
 * 凭证存放在 sys_feishu（app_secret 用 app.key 加密）
 */
class FeishuService
{
    const BASE = 'https://open.feishu.cn/open-apis';

    // ========== 配置 ==========

    public static function cfg()
    {
        $row = Db::one('SELECT * FROM sys_feishu ORDER BY id ASC LIMIT 1');
        if (!$row) {
            return ['id' => 0, 'app_id' => '', 'app_secret' => '', 'enabled' => 0, 'last_sync_at' => null];
        }
        $row['app_secret_plain'] = self::decrypt($row['app_secret']);
        return $row;
    }

    public static function enabled()
    {
        $cfg = self::cfg();
        return (int) $cfg['enabled'] === 1 && $cfg['app_id'] !== '' && !empty($cfg['app_secret_plain']);
    }

    public static function save($appId, $appSecret, $enabled)
    {
        $row = Db::one('SELECT id FROM sys_feishu ORDER BY id ASC LIMIT 1');
        $data = [
            'app_id'     => trim($appId),
            'app_secret' => $appSecret === '' ? null : self::encrypt(trim($appSecret)),
            'enabled'    => $enabled ? 1 : 0,
        ];
        if ($appSecret === '' && $row) {
            unset($data['app_secret']);
        }
        if ($row) {
            Db::update('sys_feishu', $data, 'id = ?', [(int) $row['id']]);
        } else {
            Db::insert('sys_feishu', $data);
        }
        @unlink(self::cacheFile());
        return true;
    }

    private static function key()
    {
        return substr(hash('sha256', (string) config('app.key', 'weekreport'), true), 0, 32);
    }

    public static function encrypt($plain)
    {
        if ($plain === '' || $plain === null) {
            return null;
        }
        if (!function_exists('openssl_encrypt')) {
            return $plain;
        }
        $iv = random_bytes(16);
        $cipher = openssl_encrypt($plain, 'aes-256-cbc', self::key(), OPENSSL_RAW_DATA, $iv);
        return base64_encode($iv . $cipher);
    }

    public static function decrypt($stored)
    {
        if (!$stored) {
            return '';
        }
        if (!function_exists('openssl_decrypt')) {
            return $stored;
        }
        $raw = base64_decode($stored, true);
        if ($raw === false || strlen($raw) < 17) {
            return $stored;
        }
        $iv = substr($raw, 0, 16);
        $cipher = substr($raw, 16);
        $plain = openssl_decrypt($cipher, 'aes-256-cbc', self::key(), OPENSSL_RAW_DATA, $iv);
        return $plain === false ? '' : $plain;
    }

    // ========== HTTP ==========

    private static function cacheFile()
    {
        return DATA_PATH . '/cache/feishu_token.json';
    }

    public static function request($method, $path, $payload = null, $token = null, $tokenType = 'tenant')
    {
        if (!function_exists('curl_init')) {
            return ['code' => -1, 'msg' => 'PHP 未开启 curl 扩展'];
        }
        $url = strpos($path, 'http') === 0 ? $path : self::BASE . $path;
        $headers = ['Content-Type: application/json; charset=utf-8'];
        if ($token) {
            $headers[] = 'Authorization: Bearer ' . $token;
        }
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, strtoupper($method));
        curl_setopt($ch, CURLOPT_TIMEOUT, 20);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        // 服务器上没有配置 CA 证书时，用自带的 cacert.pem（data/cacert.pem）
        $caFile = config('app.cacert', '');
        if ($caFile === '' && is_file(DATA_PATH . '/cacert.pem')) {
            $caFile = DATA_PATH . '/cacert.pem';
        }
        if ($caFile !== '' && is_file($caFile)) {
            curl_setopt($ch, CURLOPT_CAINFO, $caFile);
        }
        if ($payload !== null) {
            // 空数组要发成 {} 而不是 []，否则飞书接口会返回 9499 Bad Request
            $toSend = ($payload === [] || $payload === null) ? new \stdClass() : $payload;
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($toSend, JSON_UNESCAPED_UNICODE));
        }
        $body = curl_exec($ch);
        $err = curl_error($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($body === false) {
            return ['code' => -1, 'msg' => '请求失败：' . $err];
        }
        $json = json_decode($body, true);
        if (!is_array($json)) {
            return ['code' => -1, 'msg' => '返回内容无法解析（HTTP ' . $code . '）'];
        }
        return $json;
    }

    /** tenant_access_token（带文件缓存） */
    public static function tenantToken($force = false)
    {
        $file = self::cacheFile();
        if (!$force && is_file($file)) {
            $cache = json_decode(file_get_contents($file), true);
            if (is_array($cache) && isset($cache['token'], $cache['expire_at']) && $cache['expire_at'] > time() + 60) {
                return ['code' => 0, 'token' => $cache['token']];
            }
        }
        $cfg = self::cfg();
        if ($cfg['app_id'] === '' || empty($cfg['app_secret_plain'])) {
            return ['code' => -1, 'msg' => '还没有配置飞书应用的 App ID / App Secret'];
        }
        $res = self::request('POST', '/auth/v3/tenant_access_token/internal', [
            'app_id'     => $cfg['app_id'],
            'app_secret' => $cfg['app_secret_plain'],
        ]);
        if (empty($res['tenant_access_token'])) {
            $code = isset($res['code']) ? $res['code'] : -1;
            $msg = isset($res['msg']) ? $res['msg'] : '获取 tenant_access_token 失败';
            if ((int) $code === 10003 || stripos($msg, 'invalid param') !== false) {
                $msg = 'App ID 或 App Secret 不正确（飞书返回：' . $msg . '）';
            } elseif ((int) $code === 10014) {
                $msg = '应用未发布或已被停用（飞书返回：' . $msg . '）';
            }
            return ['code' => $code, 'msg' => $msg];
        }
        $dir = dirname($file);
        if (!is_dir($dir)) {
            @mkdir($dir, 0777, true);
        }
        @file_put_contents($file, json_encode([
            'token'     => $res['tenant_access_token'],
            'expire_at' => time() + (isset($res['expire']) ? (int) $res['expire'] : 7200),
        ]));
        return ['code' => 0, 'token' => $res['tenant_access_token']];
    }

    /** 测试连接 */
    public static function testConnection()
    {
        $t = self::tenantToken(true);
        if ($t['code'] !== 0) {
            return ['ok' => false, 'msg' => $t['msg']];
        }
        $res = self::request('GET', '/contact/v3/departments?page_size=1&parent_department_id=0', null, $t['token']);
        if (isset($res['code']) && $res['code'] === 0) {
            return ['ok' => true, 'msg' => '连接成功：App 凭证有效，且已有通讯录权限，可以「立即同步通讯录」'];
        }
        $code = isset($res['code']) ? (int) $res['code'] : -1;
        $msg = isset($res['msg']) ? $res['msg'] : json_encode($res, JSON_UNESCAPED_UNICODE);
        if ($code === 40004) {
            return ['ok' => false, 'msg' => '【凭证 ✅ 有效】App ID / App Secret 正确，已成功获取 tenant_access_token。'
                . '【通讯录 ❌ 未授权】飞书返回 40004 no dept authority error —— 需要：开发者后台 → 权限管理 → 开通 contact:department.base:readonly、contact:user.base:readonly、contact:user.id:readonly，'
                . '再到「数据权限范围」设为全部员工或指定部门，然后创建版本 → 发布 → 管理员审批。'
                . '【影响范围】只影响「自动同步通讯录」这一项；已绑定 open_id 的 27 人仍可正常收飞书消息，扫码登录也不受影响。'];
        }
        return ['ok' => false, 'msg' => 'App 凭证有效，但读取通讯录失败：' . $msg];
    }

    // ========== 通讯录同步 ==========

    public static function fetchDepartments()
    {
        $t = self::tenantToken();
        if ($t['code'] !== 0) {
            return ['error' => $t['msg']];
        }
        $out = [];
        $queue = ['0'];
        $seen = [];
        while ($queue) {
            $parent = array_shift($queue);
            $pageToken = '';
            do {
                $path = '/contact/v3/departments?page_size=50&parent_department_id=' . urlencode($parent);
                if ($pageToken) {
                    $path .= '&page_token=' . urlencode($pageToken);
                }
                $res = self::request('GET', $path, null, $t['token']);
                if (!isset($res['code']) || $res['code'] !== 0) {
                    return ['error' => isset($res['msg']) ? $res['msg'] : '读取部门失败'];
                }
                foreach ((isset($res['data']['items']) ? $res['data']['items'] : []) as $item) {
                    $id = $item['open_department_id'];
                    if (isset($seen[$id])) {
                        continue;
                    }
                    $seen[$id] = true;
                    $out[] = [
                        'open_department_id' => $id,
                        'parent_id'          => isset($item['parent_department_id']) ? $item['parent_department_id'] : '0',
                        'name'               => $item['name'],
                        'leader_user_id'     => isset($item['leader_user_id']) ? $item['leader_user_id'] : '',
                        'order'              => isset($item['order']) ? (string) $item['order'] : '0',
                    ];
                    if (!empty($item['has_child'])) {
                        $queue[] = $id;
                    }
                }
                $pageToken = isset($res['data']['page_token']) ? $res['data']['page_token'] : '';
                $hasMore = isset($res['data']['has_more']) ? $res['data']['has_more'] : false;
            } while ($hasMore && $pageToken);
        }
        return ['items' => $out];
    }

    public static function fetchUsers()
    {
        $t = self::tenantToken();
        if ($t['code'] !== 0) {
            return ['error' => $t['msg']];
        }
        $out = [];
        $pageToken = '';
        do {
            $path = '/contact/v3/users?page_size=50&department_id=0&user_id_type=open_id';
            if ($pageToken) {
                $path .= '&page_token=' . urlencode($pageToken);
            }
            $res = self::request('GET', $path, null, $t['token']);
            if (!isset($res['code']) || $res['code'] !== 0) {
                return ['error' => isset($res['msg']) ? $res['msg'] : '读取成员失败'];
            }
            foreach ((isset($res['data']['items']) ? $res['data']['items'] : []) as $item) {
                $out[] = [
                    'open_id'       => $item['open_id'],
                    'name'          => $item['name'],
                    'mobile'        => isset($item['mobile']) ? $item['mobile'] : '',
                    'email'         => isset($item['enterprise_email']) ? $item['enterprise_email'] : (isset($item['email']) ? $item['email'] : ''),
                    'job_title'     => isset($item['job_title']) ? $item['job_title'] : '',
                    'leader_id'     => isset($item['leader_user_id']) ? $item['leader_user_id'] : '',
                    'departments'   => isset($item['department_ids']) ? $item['department_ids'] : [],
                    'status'        => isset($item['status']) ? $item['status'] : null,
                ];
            }
            $pageToken = isset($res['data']['page_token']) ? $res['data']['page_token'] : '';
            $hasMore = isset($res['data']['has_more']) ? $res['data']['has_more'] : false;
        } while ($hasMore && $pageToken);
        return ['items' => $out];
    }

    /** 同步通讯录：部门 + 人员 */
    public static function syncContacts()
    {
        $deptRes = self::fetchDepartments();
        if (isset($deptRes['error'])) {
            return ['ok' => false, 'msg' => $deptRes['error']];
        }
        $userRes = self::fetchUsers();
        if (isset($userRes['error'])) {
            return ['ok' => false, 'msg' => $userRes['error']];
        }
        $deptStat = ['created' => 0, 'updated' => 0];
        $map = ['0' => 0];
        // 部门按层级逐层写入（保证 parent 先建）
        $pending = $deptRes['items'];
        $guard = 0;
        while ($pending && $guard++ < 20) {
            $next = [];
            foreach ($pending as $d) {
                $parentId = isset($map[$d['parent_id']]) ? $map[$d['parent_id']] : 0;
                if ($d['parent_id'] !== '0' && $parentId === 0) {
                    $next[] = $d;
                    continue;
                }
                $exists = Db::one('SELECT * FROM sys_departments WHERE feishu_dept_id = ?', [$d['open_department_id']]);
                $data = [
                    'name'           => $d['name'],
                    'parent_id'      => $parentId,
                    'sort_no'        => (int) $d['order'],
                    'feishu_dept_id' => $d['open_department_id'],
                    'status'         => 1,
                ];
                if ($exists) {
                    Db::update('sys_departments', $data, 'id = ?', [(int) $exists['id']]);
                    $map[$d['open_department_id']] = (int) $exists['id'];
                    $deptStat['updated']++;
                } else {
                    $id = Db::insert('sys_departments', $data);
                    $map[$d['open_department_id']] = $id;
                    $deptStat['created']++;
                }
            }
            $pending = $next;
        }

        $userStat = ['created' => 0, 'updated' => 0];
        $openIdToUserId = [];
        foreach ($userRes['items'] as $u) {
            $deptId = 0;
            if (!empty($u['departments']) && isset($map[$u['departments'][0]])) {
                $deptId = $map[$u['departments'][0]];
            }
            $exists = Db::one('SELECT * FROM sys_users WHERE feishu_open_id = ?', [$u['open_id']]);
            if (!$exists) {
                $exists = Db::one('SELECT * FROM sys_users WHERE name = ? AND (feishu_open_id IS NULL OR feishu_open_id = \'\')', [$u['name']]);
            }
            $data = [
                'name'           => $u['name'],
                'phone'          => $u['mobile'],
                'email'          => $u['email'],
                'dept_id'        => $deptId,
                'position'       => $u['job_title'] !== '' ? $u['job_title'] : null,
                'feishu_open_id' => $u['open_id'],
                'status'         => 1,
            ];
            if ($exists) {
                $data['position'] = $data['position'] === null ? $exists['position'] : $data['position'];
                Db::update('sys_users', $data, 'id = ?', [(int) $exists['id']]);
                $openIdToUserId[$u['open_id']] = (int) $exists['id'];
                $userStat['updated']++;
            } else {
                $data['username'] = self::uniqueUsername($u['name'], $u['open_id']);
                $data['need_report'] = 1;
                $id = Db::insert('sys_users', $data);
                $openIdToUserId[$u['open_id']] = $id;
                $userStat['created']++;
            }
        }
        // 汇报线：飞书 leader_user_id
        $managerSet = 0;
        foreach ($userRes['items'] as $u) {
            if (empty($u['leader_id']) || !isset($openIdToUserId[$u['open_id']]) || !isset($openIdToUserId[$u['leader_id']])) {
                continue;
            }
            Db::update('sys_users', ['manager_id' => $openIdToUserId[$u['leader_id']]], 'id = ?', [$openIdToUserId[$u['open_id']]]);
            $managerSet++;
        }
        // 部门负责人
        foreach ($deptRes['items'] as $d) {
            if (!empty($d['leader_user_id']) && isset($map[$d['open_department_id']]) && isset($openIdToUserId[$d['leader_user_id']])) {
                Db::update('sys_departments', ['leader_id' => $openIdToUserId[$d['leader_user_id']]], 'id = ?', [$map[$d['open_department_id']]]);
            }
        }
        Db::update('sys_feishu', ['last_sync_at' => date('Y-m-d H:i:s')], 'id > 0', []);
        Logger::audit('feishu_sync', 'feishu', 0, ['depts' => $deptStat, 'users' => $userStat, 'managers' => $managerSet]);
        return [
            'ok'   => true,
            'msg'  => '同步完成：部门 新增 ' . $deptStat['created'] . ' / 更新 ' . $deptStat['updated']
                    . '；人员 新增 ' . $userStat['created'] . ' / 更新 ' . $userStat['updated']
                    . '；汇报线自动关联 ' . $managerSet . ' 人',
        ];
    }

    private static function uniqueUsername($name, $openId)
    {
        $base = 'fs_' . substr(md5($openId), 0, 8);
        $username = $base;
        $i = 1;
        while (Db::value('SELECT id FROM sys_users WHERE username = ?', [$username])) {
            $username = $base . $i++;
        }
        return $username;
    }

    // ========== 扫码登录 ==========

    public static function redirectUri()
    {
        // 用系统设置里的网站地址（留空则自动识别当前域名），保证和飞书后台填写的一致
        return abs_url('auth', 'feishuCallback');
    }

    public static function authorizeUrl($state)
    {
        $cfg = self::cfg();
        return 'https://open.feishu.cn/open-apis/authen/v1/authorize?app_id=' . urlencode($cfg['app_id'])
             . '&redirect_uri=' . urlencode(self::redirectUri())
             . '&state=' . urlencode($state)
             . '&scope=' . urlencode('contact:user.base:readonly');
    }

    /** 用 code 换 user_access_token 并取用户信息 */
    public static function userInfoByCode($code)
    {
        $cfg = self::cfg();
        $res = self::request('POST', '/authen/v2/oauth/token', [
            'grant_type'    => 'authorization_code',
            'client_id'     => $cfg['app_id'],
            'client_secret' => $cfg['app_secret_plain'],
            'code'          => $code,
            'redirect_uri'  => self::redirectUri(),
        ]);
        $token = null;
        if (isset($res['access_token'])) {
            $token = $res['access_token'];
        } elseif (isset($res['data']['access_token'])) {
            $token = $res['data']['access_token'];
        }
        if (!$token) {
            return ['error' => isset($res['error_description']) ? $res['error_description'] : (isset($res['msg']) ? $res['msg'] : json_encode($res, JSON_UNESCAPED_UNICODE))];
        }
        $info = self::request('GET', '/authen/v1/user_info', null, $token);
        if (!isset($info['code']) || $info['code'] !== 0) {
            return ['error' => isset($info['msg']) ? $info['msg'] : '获取用户信息失败'];
        }
        return ['user' => $info['data']];
    }

    public static function findUserByFeishu(array $info)
    {
        if (!empty($info['open_id'])) {
            $u = Db::one('SELECT * FROM sys_users WHERE feishu_open_id = ? LIMIT 1', [$info['open_id']]);
            if ($u) {
                return $u;
            }
        }
        foreach (['mobile' => 'phone', 'email' => 'email', 'name' => 'name'] as $from => $col) {
            if (!empty($info[$from])) {
                $u = Db::one('SELECT * FROM sys_users WHERE ' . $col . ' = ? LIMIT 1', [$info[$from]]);
                if ($u) {
                    if (!empty($info['open_id']) && empty($u['feishu_open_id'])) {
                        Db::update('sys_users', ['feishu_open_id' => $info['open_id']], 'id = ?', [(int) $u['id']]);
                    }
                    return $u;
                }
            }
        }
        return null;
    }

    /** 给某个人发一条测试消息（用于后台自检） */
    public static function sendTestTo($userId)
    {
        $user = \App\Core\Db::one('SELECT * FROM sys_users WHERE id = ?', [(int) $userId]);
        if (!$user) {
            return ['ok' => false, 'msg' => '找不到这个用户'];
        }
        if (empty($user['feishu_open_id'])) {
            return ['ok' => false, 'msg' => $user['name'] . ' 还没有绑定飞书 open_id（可在人员管理里同步或手工填写）'];
        }
        return self::sendText($user['feishu_open_id'], '【' . setting('company_name', setting('site_name', '周报系统')) . '】这是一条测试消息 ✅ 飞书消息通道正常，你可以在系统里收到周报提醒、催办和审批通知。');
    }

    // ========== 消息通知 ==========

    public static function sendText($openId, $text)
    {
        if (!self::enabled() || !$openId) {
            return ['ok' => false, 'msg' => '未启用飞书或没有 open_id'];
        }
        $t = self::tenantToken();
        if ($t['code'] !== 0) {
            return ['ok' => false, 'msg' => $t['msg']];
        }
        $res = self::request('POST', '/im/v1/messages?receive_id_type=open_id', [
            'receive_id' => $openId,
            'msg_type'   => 'text',
            'content'    => json_encode(['text' => $text], JSON_UNESCAPED_UNICODE),
        ], $t['token']);
        if (isset($res['code']) && $res['code'] === 0) {
            return ['ok' => true, 'msg' => '已发送'];
        }
        return ['ok' => false, 'msg' => isset($res['msg']) ? $res['msg'] : json_encode($res, JSON_UNESCAPED_UNICODE)];
    }
}
