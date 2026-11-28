<?php
namespace App\Services;

use App\Core\Db;
use App\Core\Logger;
use App\Core\Paginator;

/**
 * 组织架构相关：部门树、人员查询、组织履历
 */
class OrgService
{
    public static function allDepts()
    {
        return Db::all('SELECT * FROM sys_departments ORDER BY sort_no ASC, id ASC');
    }

    /** 所有启用部门的 id */
    public static function allDeptIds()
    {
        $out = [];
        foreach (Db::all('SELECT id FROM sys_departments WHERE status = 1 ORDER BY sort_no, id') as $r) {
            $out[] = (int) $r['id'];
        }
        return $out;
    }

    /** 嵌套部门树：[['id','name','is_company','children'=>[...]], ...] */
    public static function deptNested($parentId = 0, array $rows = null)
    {
        $rows = $rows === null ? Db::all('SELECT * FROM sys_departments WHERE status = 1 ORDER BY sort_no ASC, id ASC') : $rows;
        $out = [];
        foreach ($rows as $r) {
            if ((int) $r['parent_id'] !== (int) $parentId) {
                continue;
            }
            $node = $r;
            $node['children'] = self::deptNested((int) $r['id'], $rows);
            $out[] = $node;
        }
        return $out;
    }

    /** 只列出指定 id 的部门（按层级顺序，带 depth） */
    public static function deptListForIds(array $ids)
    {
        if (!$ids) {
            return [];
        }
        $want = array_map('intval', $ids);
        $out = [];
        foreach (self::deptTree() as $d) {
            if (in_array((int) $d['id'], $want, true)) {
                $out[] = $d;
            }
        }
        return $out;
    }

    public static function deptTree($parentId = 0, $depth = 0, array $rows = null)
    {
        if ($rows === null) {
            $rows = self::allDepts();
        }
        $out = [];
        foreach ($rows as $row) {
            if ((int) $row['parent_id'] === (int) $parentId) {
                $row['depth'] = $depth;
                $out[] = $row;
                foreach (self::deptTree($row['id'], $depth + 1, $rows) as $child) {
                    $out[] = $child;
                }
            }
        }
        return $out;
    }

    public static function deptName($id)
    {
        static $cache = null;
        if ($cache === null) {
            $cache = [];
            foreach (self::allDepts() as $d) {
                $cache[(int) $d['id']] = $d['name'];
            }
        }
        return isset($cache[(int) $id]) ? $cache[(int) $id] : '';
    }

    public static function deptUserCount($deptId)
    {
        return (int) Db::value('SELECT COUNT(*) FROM sys_users WHERE dept_id = ? AND status = 1', [$deptId]);
    }

    public static function levels()
    {
        return Db::all('SELECT * FROM sys_levels ORDER BY sort_no ASC, weight ASC, id ASC');
    }

    public static function levelName($id)
    {
        static $cache = null;
        if ($cache === null) {
            $cache = [];
            foreach (self::levels() as $lv) {
                $cache[(int) $lv['id']] = $lv['name'];
            }
        }
        return isset($cache[(int) $id]) ? $cache[(int) $id] : '';
    }

    /** 人员下拉选项（用于选择直属上级） */
    public static function userOptions()
    {
        return Db::all('SELECT id, name, dept_id FROM sys_users WHERE status = 1 ORDER BY dept_id, id');
    }

    /**
     * 人员列表（带部门/级别/上级名称）
     */
    public static function userList(array $filters, Paginator $pager)
    {
        $where = [];
        $params = [];
        if (!empty($filters['keyword'])) {
            $where[] = '(u.name LIKE ? OR u.username LIKE ? OR u.position LIKE ?)';
            $kw = '%' . $filters['keyword'] . '%';
            $params[] = $kw;
            $params[] = $kw;
            $params[] = $kw;
        }
        if (!empty($filters['dept_id'])) {
            $ids = self::deptAndChildren($filters['dept_id']);
            $where[] = 'u.dept_id IN (' . implode(',', array_map('intval', $ids)) . ')';
        }
        if (isset($filters['level_id']) && $filters['level_id'] !== '') {
            $where[] = 'u.level_id = ?';
            $params[] = (int) $filters['level_id'];
        }
        if (isset($filters['need_report']) && $filters['need_report'] !== '') {
            $where[] = 'u.need_report = ?';
            $params[] = (int) $filters['need_report'];
        }
        if (isset($filters['status']) && $filters['status'] !== '') {
            $where[] = 'u.status = ?';
            $params[] = (int) $filters['status'];
        }
        // 按公司筛选：公司本身 + 其下所有部门
        if (!empty($filters['company_id'])) {
            $cids = self::deptAndChildren((int) $filters['company_id']);
            if (!$cids) { $cids = [0]; }
            $where[] = 'u.dept_id IN (' . implode(',', array_map('intval', $cids)) . ')';
        }
        $whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

        $total = (int) Db::value('SELECT COUNT(*) FROM sys_users u ' . $whereSql, $params);
        $pager = new Paginator($total, $pager->perPage, $pager->page);

        $sql = 'SELECT u.*, d.name AS dept_name, l.name AS level_name, m.name AS manager_name
                FROM sys_users u
                LEFT JOIN sys_departments d ON d.id = u.dept_id
                LEFT JOIN sys_levels l ON l.id = u.level_id
                LEFT JOIN sys_users m ON m.id = u.manager_id
                ' . $whereSql . '
                ORDER BY u.dept_id ASC, u.id ASC
                LIMIT ' . (int) $pager->perPage . ' OFFSET ' . (int) $pager->offset();

        return ['rows' => Db::all($sql, $params), 'pager' => $pager, 'total' => $total];
    }

    public static function deptAndChildren($deptId)
    {
        // deptId = 0 表示「未分配部门」，绝不能退化成「全部部门」
        if ((int) $deptId <= 0) {
            return [];
        }
        $all = self::allDepts();
        $ids = [(int) $deptId];
        $changed = true;
        while ($changed) {
            $changed = false;
            foreach ($all as $d) {
                if (in_array((int) $d['parent_id'], $ids, true) && !in_array((int) $d['id'], $ids, true)) {
                    $ids[] = (int) $d['id'];
                    $changed = true;
                }
            }
        }
        return $ids;
    }

    /** 组织节点类型：group=集团 / company=公司 / dept=部门 */
    public static function nodeType($dept)
    {
        if (!is_array($dept)) {
            return 'dept';
        }
        if (isset($dept['node_type']) && $dept['node_type'] !== '' && $dept['node_type'] !== null) {
            return (string) $dept['node_type'];
        }
        return (isset($dept['is_company']) && (int) $dept['is_company'] === 1) ? 'company' : 'dept';
    }

    public static function nodeTypeName($type)
    {
        $map = ['group' => '集团', 'company' => '公司', 'dept' => '部门'];
        return isset($map[$type]) ? $map[$type] : '部门';
    }

    /** 所有集团（node_type = group） */
    public static function groups()
    {
        $out = [];
        foreach (self::allDepts() as $d) {
            if (self::nodeType($d) === 'group') { $out[] = $d; }
        }
        return $out;
    }

    /** 所有公司（node_type = company；老数据用 is_company 兜底） */
    public static function companyNodes()
    {
        $out = [];
        foreach (self::allDepts() as $d) {
            if (self::nodeType($d) === 'company') { $out[] = $d; }
        }
        return $out;
    }

    /** 部门属于哪家公司：向上找最近的「公司」节点；本身是公司就用自己 */
    public static function companyOfDept($deptId)
    {
        $deptId = (int) $deptId;
        if ($deptId <= 0) {
            return null;
        }
        $byId = [];
        foreach (self::allDepts() as $d) { $byId[(int) $d['id']] = $d; }
        if (!isset($byId[$deptId])) {
            return null;
        }
        $cur = $byId[$deptId];
        $guard = 0;
        while ($guard++ < 20) {
            if (self::nodeType($cur) === 'company') {
                return $cur;
            }
            $parentId = (int) $cur['parent_id'];
            if ($parentId <= 0 || !isset($byId[$parentId])) {
                break;
            }
            $cur = $byId[$parentId];
        }
        // 没有公司节点：退回最顶层（兼容单公司老数据）
        $cur = $byId[$deptId];
        $guard = 0;
        while ((int) $cur['parent_id'] > 0 && isset($byId[(int) $cur['parent_id']]) && $guard++ < 20) {
            $cur = $byId[(int) $cur['parent_id']];
        }
        return $cur;
    }

    /**
     * 按名字找部门：优先精确匹配 → 别名 → 包含关系
     * 用于把外部系统（飞书多维表格等）里的部门叫法对应到本地部门
     */
    public static function findDeptByName($name)
    {
        $name = preg_replace('/\s+/u', '', (string) $name);
        if ($name === '') {
            return null;
        }
        $all = self::allDepts();
        // 1) 精确
        foreach ($all as $d) {
            if (preg_replace('/\s+/u', '', $d['name']) === $name) {
                return $d;
            }
        }
        // 2) 别名（逗号/顿号/分号分隔，支持中英文逗号）
        foreach ($all as $d) {
            $alias = isset($d['alias']) ? (string) $d['alias'] : '';
            if ($alias === '') { continue; }
            foreach (preg_split('/[,，、;；|]+/u', $alias) as $a) {
                $a = preg_replace('/\s+/u', '', $a);
                if ($a !== '' && $a === $name) {
                    return $d;
                }
            }
        }
        // 3) 双向包含：取「匹配到的名字最长」的那个（避免 示例门店营销部 → 营销部 这种误判）
        $best = null;
        $bestLen = 0;
        foreach ($all as $d) {
            $dn = preg_replace('/\s+/u', '', $d['name']);
            if (mb_strlen($dn) < 3) { continue; }
            if (mb_strlen($name) >= 2 && mb_strpos($name, $dn) !== false && mb_strlen($dn) > $bestLen) {
                $best = $d;
                $bestLen = mb_strlen($dn);
            }
        }
        if ($best) {
            return $best;
        }
        // 4) 兜底：外部名字包含在本地名字里（本地名更长也算）
        foreach ($all as $d) {
            $dn = preg_replace('/\s+/u', '', $d['name']);
            if (mb_strlen($name) >= 3 && mb_strpos($dn, $name) !== false) {
                return $d;
            }
        }
        return null;
    }

    /** 部门别名自动补字段（老库升级用） */
    public static function ensureAliasColumn()
    {
        static $checked = false;
        if ($checked) { return; }
        $checked = true;
        try {
            $has = (int) Db::value("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'sys_departments' AND column_name = 'alias'");
            if (!$has) {
                Db::execute("ALTER TABLE sys_departments ADD COLUMN alias varchar(255) DEFAULT NULL COMMENT '别名（外部系统里的叫法，逗号分隔）'");
                Logger::audit('schema_upgrade', 'sys_departments', 0, ['added' => 'alias']);
            }
        } catch (\Throwable $e) {
            Logger::error('补齐 alias 失败：' . $e->getMessage());
        }
    }

    /** 三级结构字段自动补齐（老库升级用） */
    public static function ensureTypeColumn()
    {
        static $checked = false;
        if ($checked) { return; }
        $checked = true;
        self::ensureAliasColumn();
        try {
            $has = (int) Db::value("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'sys_departments' AND column_name = 'node_type'");
            if (!$has) {
                Db::execute("ALTER TABLE sys_departments ADD COLUMN node_type varchar(16) NOT NULL DEFAULT 'dept' COMMENT 'group=集团/company=公司/dept=部门' AFTER parent_id");
                Db::execute("UPDATE sys_departments SET node_type = 'company' WHERE is_company = 1");
                Logger::audit('schema_upgrade', 'sys_departments', 0, ['added' => 'node_type']);
            }
        } catch (\Throwable $e) {
            Logger::error('补齐 node_type 失败：' . $e->getMessage());
        }
    }

    /** 所有用户的公司映射：dept_id => ['id','name'] */
    public static function deptCompanyMap()
    {
        $map = [];
        foreach (self::allDepts() as $d) {
            $company = self::companyOfDept((int) $d['id']);
            $map[(int) $d['id']] = $company ? ['id' => (int) $company['id'], 'name' => $company['name']] : ['id' => 0, 'name' => '未分配'];
        }
        return $map;
    }

    /** 记录组织履历（人员变动时调用） */
    public static function recordOrgHistory($userId, array $before, array $after, $effectiveDate, $changeType, $remark = '')
    {
        $changed = [];
        foreach (['dept_id', 'position', 'level_id', 'manager_id'] as $f) {
            if ((string) $before[$f] !== (string) $after[$f]) {
                $changed[] = $f;
            }
        }
        if (!$changed) {
            return false;
        }
        // 关闭上一条履历
        Db::update('org_history', ['end_date' => $effectiveDate], 'user_id = ? AND end_date IS NULL', [(int) $userId]);

        $id = Db::insert('org_history', [
            'user_id'        => (int) $userId,
            'dept_id'        => (int) $after['dept_id'],
            'dept_name'      => self::deptName($after['dept_id']),
            'position'       => $after['position'],
            'level_id'       => (int) $after['level_id'],
            'level_name'     => self::levelName($after['level_id']),
            'manager_id'     => (int) $after['manager_id'],
            'manager_name'   => self::userName($after['manager_id']),
            'effective_date' => $effectiveDate,
            'change_type'    => $changeType,
            'remark'         => $remark,
            'operator_id'    => \App\Core\Auth::id(),
        ]);
        Logger::audit('org_change', 'user', $userId, ['fields' => $changed, 'effective_date' => $effectiveDate, 'type' => $changeType]);
        return $id;
    }

    public static function userName($id)
    {
        if (!$id) {
            return '';
        }
        $name = Db::value('SELECT name FROM sys_users WHERE id = ?', [(int) $id]);
        return $name === null ? '' : $name;
    }
}
