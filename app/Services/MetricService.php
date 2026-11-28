<?php
namespace App\Services;

use App\Core\Db;

/**
 * 指标卡：把表单里「参与统计」的数字字段按 部门 / 周期 汇总成看板上的数字。
 * scope = report  → 取报告级字段（如：本周播放量，存在 reports.values_json）
 * scope = entry   → 取明细行里的数字（存在 report_entries.field_values_json）
 */
class MetricService
{
    public static function metrics($onlyEnabled = true)
    {
        $sql = 'SELECT * FROM metrics';
        if ($onlyEnabled) {
            $sql .= ' WHERE status = 1';
        }
        $sql .= ' ORDER BY sort_no ASC, id ASC';
        return Db::all($sql);
    }

    public static function metric($id)
    {
        return Db::one('SELECT * FROM metrics WHERE id = ?', [(int) $id]);
    }

    public static function save(array $data, $id = null)
    {
        if ($id) {
            Db::update('metrics', $data, 'id = ?', [(int) $id]);
            return (int) $id;
        }
        return Db::insert('metrics', $data);
    }

    public static function delete($id)
    {
        Db::delete('metrics', 'id = ?', [(int) $id]);
    }

    /** 可选字段：模板里标了「参与统计」的数字/金额字段 */
    public static function candidateFields($typeId = 0)
    {
        $sql = 'SELECT DISTINCT f.field_key, f.label, f.field_type, f.parent_field_id, f.sort_no, t.name AS template_name, t.type_id
                FROM form_fields f JOIN form_templates t ON t.id = f.template_id
                WHERE f.stat_enabled = 1';
        if ($typeId) {
            $sql .= ' AND t.type_id = ' . (int) $typeId;
        }
        $sql .= ' ORDER BY f.parent_field_id ASC, f.sort_no ASC';
        return Db::all($sql);
    }

    /**
     * 字段级填写权限：指标锁定了人，就表示这一项只有这些人能填。
     * 返回 [field_key => [user_id...]]，只包含被锁定的字段。
     */
    public static function fillableMap()
    {
        $map = [];
        foreach (self::metrics() as $m) {
            if (empty($m['user_ids'])) {
                continue;
            }
            $ids = array_values(array_filter(array_map('intval', explode(',', (string) $m['user_ids']))));
            if (!$ids) {
                continue;
            }
            if (!isset($map[$m['field_key']])) {
                $map[$m['field_key']] = [];
            }
            $map[$m['field_key']] = array_values(array_unique(array_merge($map[$m['field_key']], $ids)));
        }
        return $map;
    }

    /** 某人能不能填这个字段（没锁定 = 都能填） */
    public static function canFill($fieldKey, $userId, array $lockedMap = null)
    {
        $map = $lockedMap === null ? self::fillableMap() : $lockedMap;
        if (!isset($map[$fieldKey])) {
            return true;
        }
        return in_array((int) $userId, $map[$fieldKey], true);
    }

    /**
     * 取本周期实际填报的值（每人一条，不做求和/平均）
     * @return array [['user_id','user_name','dept_name','value','submitted_at'], ...]
     */
    public static function values(array $metric, $periodId, $deptIds = null, $userId = null)
    {
        $params = [(int) $periodId];
        $userSqlLock = '';
        if (!empty($metric['user_ids'])) {
            $ids = array_filter(array_map('intval', explode(',', (string) $metric['user_ids'])));
            if ($ids) {
                $userSqlLock = ' AND u.id IN (' . implode(',', $ids) . ')';
            }
        }
        $deptSql = '';
        if ($deptIds !== null) {
            if (!count($deptIds)) {
                return [];
            }
            $deptSql = ' AND u.dept_id IN (' . implode(',', array_map('intval', $deptIds)) . ')';
        }
        $userSql = $userId ? ' AND u.id = ' . (int) $userId : '';
        $userSql .= $userSqlLock;
        $out = [];
        if ($metric['scope'] === 'entry') {
            $rows = Db::all(
                'SELECT u.id AS user_id, u.name AS user_name, d.name AS dept_name, r.submitted_at, e.field_values_json
                 FROM report_entries e JOIN reports r ON r.id = e.report_id JOIN sys_users u ON u.id = r.user_id
                 LEFT JOIN sys_departments d ON d.id = u.dept_id
                 WHERE r.period_id = ? AND r.status IN (\'submitted\', \'approved\', \'archived\')' . $deptSql . $userSql,
                $params
            );
            foreach ($rows as $row) {
                $v = json_decode((string) $row['field_values_json'], true);
                if (is_array($v) && isset($v[$metric['field_key']]) && is_numeric($v[$metric['field_key']])) {
                    $out[] = ['user_id' => (int) $row['user_id'], 'user_name' => $row['user_name'], 'dept_name' => $row['dept_name'], 'value' => (float) $v[$metric['field_key']], 'submitted_at' => $row['submitted_at']];
                }
            }
        } else {
            $rows = Db::all(
                'SELECT u.id AS user_id, u.name AS user_name, d.name AS dept_name, r.submitted_at, r.values_json
                 FROM reports r JOIN sys_users u ON u.id = r.user_id LEFT JOIN sys_departments d ON d.id = u.dept_id
                 WHERE r.period_id = ? AND r.status IN (\'submitted\', \'approved\', \'archived\')' . $deptSql . $userSql,
                $params
            );
            foreach ($rows as $row) {
                $v = json_decode((string) $row['values_json'], true);
                if (is_array($v) && isset($v[$metric['field_key']]) && is_numeric($v[$metric['field_key']])) {
                    $out[] = ['user_id' => (int) $row['user_id'], 'user_name' => $row['user_name'], 'dept_name' => $row['dept_name'], 'value' => (float) $v[$metric['field_key']], 'submitted_at' => $row['submitted_at']];
                }
            }
        }
        usort($out, function ($a, $b) {
            if ($a['dept_name'] === $b['dept_name']) { return $a['value'] < $b['value'] ? 1 : -1; }
            return strcmp((string) $a['dept_name'], (string) $b['dept_name']);
        });
        return $out;
    }

    /**
     * 兼容旧调用：不再聚合，value = 只有一条填报时的那条值（多条返回 null，由界面列出明细）
     */
    public static function compute(array $metric, $periodId, $deptIds = null, $userId = null)
    {
        $items = self::values($metric, $periodId, $deptIds, $userId);
        $count = count($items);
        $value = $count === 1 ? $items[0]['value'] : ($count > 1 ? null : 0);
        return ['value' => $value, 'rows' => $count, 'items' => $items];
    }

    /** 旧版聚合计算（保留给导出等兼容调用，界面不再使用） */
    public static function computeAgg(array $metric, $periodId, $deptIds = null, $userId = null)
    {
        $params = [(int) $periodId];
        $userSqlLock = '';
        if (!empty($metric['user_ids'])) {
            $ids = array_filter(array_map('intval', explode(',', (string) $metric['user_ids'])));
            if ($ids) {
                $userSqlLock = ' AND u.id IN (' . implode(',', $ids) . ')';
            }
        }
        $deptSql = '';
        if ($deptIds !== null) {
            if (!count($deptIds)) {
                return ['value' => 0, 'rows' => 0];
            }
            $deptSql = ' AND u.dept_id IN (' . implode(',', array_map('intval', $deptIds)) . ')';
        }
        $userSql = $userId ? ' AND u.id = ' . (int) $userId : '';
        $userSql .= $userSqlLock;

        if ($metric['scope'] === 'entry') {
            $rows = Db::all(
                'SELECT e.field_values_json FROM report_entries e
                 JOIN reports r ON r.id = e.report_id
                 JOIN sys_users u ON u.id = r.user_id
                 WHERE r.period_id = ? AND r.status IN (\'submitted\', \'approved\', \'archived\')' . $deptSql . $userSql,
                $params
            );
            $values = [];
            foreach ($rows as $row) {
                $v = json_decode((string) $row['field_values_json'], true);
                if (is_array($v) && isset($v[$metric['field_key']]) && is_numeric($v[$metric['field_key']])) {
                    $values[] = (float) $v[$metric['field_key']];
                }
            }
        } else {
            $rows = Db::all(
                'SELECT r.values_json FROM reports r
                 JOIN sys_users u ON u.id = r.user_id
                 WHERE r.period_id = ? AND r.status IN (\'submitted\', \'approved\', \'archived\')' . $deptSql . $userSql,
                $params
            );
            $values = [];
            foreach ($rows as $row) {
                $v = json_decode((string) $row['values_json'], true);
                if (is_array($v) && isset($v[$metric['field_key']]) && is_numeric($v[$metric['field_key']])) {
                    $values[] = (float) $v[$metric['field_key']];
                }
            }
        }

        $count = count($values);
        $agg = $metric['agg'];
        if ($agg === 'count') {
            $value = $count;
        } elseif ($agg === 'avg') {
            $value = $count ? array_sum($values) / $count : 0;
        } elseif ($agg === 'max') {
            $value = $count ? max($values) : 0;
        } else {
            $value = array_sum($values);
        }
        return ['value' => $value, 'rows' => $count];
    }

    /** 按部门列出填报明细（不聚合） */
    public static function byDept(array $metric, $periodId, $onlyWithData = false)
    {
        $out = [];
        foreach (Db::all('SELECT id, name FROM sys_departments WHERE status = 1 ORDER BY sort_no, id') as $d) {
            $items = self::values($metric, $periodId, [(int) $d['id']]);
            if ($onlyWithData && !$items) {
                continue;
            }
            $out[] = ['dept_id' => (int) $d['id'], 'dept_name' => $d['name'], 'items' => $items, 'rows' => count($items)];
        }
        return $out;
    }

    /** 上期对比 */
    public static function previousPeriodId($typeId, $periodId)
    {
        $period = Db::one('SELECT * FROM periods WHERE id = ?', [(int) $periodId]);
        if (!$period) {
            return 0;
        }
        $prev = Db::one('SELECT id FROM periods WHERE type_id = ? AND start_date < ? ORDER BY start_date DESC LIMIT 1', [(int) $typeId, $period['start_date']]);
        return $prev ? (int) $prev['id'] : 0;
    }

    public static function format($value, array $metric)
    {
        if ($value === null) {
            return '—';
        }
        if ($metric['format'] === 'percent') {
            return number_format($value, 1) . '%';
        }
        if ($metric['format'] === 'money' || $metric['unit'] === '元') {
            return number_format($value, 2);
        }
        if (abs($value - round($value)) < 0.005) {
            return number_format($value);
        }
        return number_format($value, 2);
    }
}
