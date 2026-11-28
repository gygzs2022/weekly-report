<?php
namespace App\Services;

use App\Core\Db;
use App\Core\Logger;

/**
 * 逐级汇总：下级提交的内容自动进入上级的汇总台，上级可改写/删除/补充，然后提交给自己的上级。
 * 每条被纳入的条目记录 source_report_id / source_entry_id，保留血统。
 */
class RollupService
{
    /** 直属下级 */
    public static function subordinates($userId)
    {
        return Db::all('SELECT * FROM sys_users WHERE manager_id = ? AND status = 1 ORDER BY dept_id, id', [(int) $userId]);
    }

    /** 是否有人汇报给我（决定要不要显示汇总台） */
    public static function hasSubordinates($userId)
    {
        return Db::count('sys_users', 'manager_id = ? AND status = 1', [(int) $userId]) > 0;
    }

    /** 下级在某个周期的报告 */
    public static function subordinateReports($userId, $periodId)
    {
        $subs = self::subordinates($userId);
        $ids = [];
        foreach ($subs as $s) {
            $ids[] = (int) $s['id'];
        }
        if (!$ids) {
            return [];
        }
        $rows = Db::all(
            'SELECT r.*, u.name AS user_name, d.name AS dept_name, p.name AS period_name
             FROM reports r
             JOIN sys_users u ON u.id = r.user_id
             LEFT JOIN sys_departments d ON d.id = u.dept_id
             LEFT JOIN periods p ON p.id = r.period_id
             WHERE r.period_id = ? AND r.user_id IN (' . implode(',', $ids) . ')
             ORDER BY r.user_id',
            [(int) $periodId]
        );
        return $rows;
    }

    /** 下级在某个周期的全部明细行（含未纳入的） */
    public static function subordinateEntries($userId, $periodId)
    {
        $reports = self::subordinateReports($userId, $periodId);
        $out = [];
        foreach ($reports as $rep) {
            $entries = Db::all(
                'SELECT e.*, r.user_id AS owner_id
                 FROM report_entries e JOIN reports r ON r.id = e.report_id
                 WHERE e.report_id = ? ORDER BY e.block_type, e.sort_no, e.id',
                [(int) $rep['id']]
            );
            foreach ($entries as $e) {
                $e['owner_name'] = $rep['user_name'];
                $e['report_id'] = (int) $rep['id'];
                $e['values'] = json_decode((string) $e['field_values_json'], true);
                if (!is_array($e['values'])) {
                    $e['values'] = [];
                }
                $out[] = $e;
            }
        }
        return $out;
    }

    /** 我的汇总报告里已经纳入的来源条目 id */
    public static function pulledSourceIds($reportId)
    {
        $rows = Db::all('SELECT source_entry_id FROM report_entries WHERE report_id = ? AND source_entry_id > 0', [(int) $reportId]);
        $ids = [];
        foreach ($rows as $row) {
            $ids[(int) $row['source_entry_id']] = true;
        }
        return $ids;
    }

    /** 纳入一条下级条目 */
    public static function pullEntry(array $report, array $sourceEntry, $operatorId)
    {
        $exists = Db::value(
            'SELECT id FROM report_entries WHERE report_id = ? AND source_entry_id = ?',
            [(int) $report['id'], (int) $sourceEntry['id']]
        );
        if ($exists) {
            return (int) $exists;
        }
        $sort = (int) Db::value('SELECT MAX(sort_no) FROM report_entries WHERE report_id = ? AND block_type = ?', [(int) $report['id'], $sourceEntry['block_type']]) + 1;
        $id = Db::insert('report_entries', [
            'report_id'         => (int) $report['id'],
            'block_type'        => $sourceEntry['block_type'],
            'field_values_json' => $sourceEntry['field_values_json'],
            'source_report_id'  => (int) $sourceEntry['report_id'],
            'source_entry_id'   => (int) $sourceEntry['id'],
            'is_edited_by_manager' => 0,
            'sort_no'           => $sort,
        ]);
        self::log($id, (int) $report['id'], $operatorId, 'pull', null, json_decode((string) $sourceEntry['field_values_json'], true));
        return $id;
    }

    /** 一键纳入全部下级条目 */
    public static function pullAll(array $report, $userId, $periodId, $operatorId)
    {
        $pulled = self::pulledSourceIds($report['id']);
        $count = 0;
        foreach (self::subordinateEntries($userId, $periodId) as $e) {
            if (isset($pulled[(int) $e['id']])) {
                continue;
            }
            self::pullEntry($report, $e, $operatorId);
            $count++;
        }
        return $count;
    }

    /** 上级新增自己的条目 */
    public static function addEntry(array $report, $blockType, array $values, $operatorId)
    {
        $sort = (int) Db::value('SELECT MAX(sort_no) FROM report_entries WHERE report_id = ? AND block_type = ?', [(int) $report['id'], $blockType]) + 1;
        $id = Db::insert('report_entries', [
            'report_id'         => (int) $report['id'],
            'block_type'        => $blockType,
            'field_values_json' => json_encode($values, JSON_UNESCAPED_UNICODE),
            'source_report_id'  => 0,
            'source_entry_id'   => 0,
            'sort_no'           => $sort,
        ]);
        self::log($id, (int) $report['id'], $operatorId, 'create', null, $values);
        return $id;
    }

    /** 上级改写条目（含下级汇上来的） */
    public static function updateEntry($entryId, array $values, $operatorId)
    {
        $entry = Db::one('SELECT * FROM report_entries WHERE id = ?', [(int) $entryId]);
        if (!$entry) {
            return false;
        }
        $before = json_decode((string) $entry['field_values_json'], true);
        $edited = (int) $entry['source_entry_id'] > 0 ? 1 : (int) $entry['is_edited_by_manager'];
        Db::update('report_entries', [
            'field_values_json'     => json_encode($values, JSON_UNESCAPED_UNICODE),
            'is_edited_by_manager'  => $edited,
        ], 'id = ?', [(int) $entryId]);
        self::log((int) $entryId, (int) $entry['report_id'], $operatorId, 'update', $before, $values);
        return true;
    }

    /** 删除条目 */
    public static function deleteEntry($entryId, $operatorId)
    {
        $entry = Db::one('SELECT * FROM report_entries WHERE id = ?', [(int) $entryId]);
        if (!$entry) {
            return false;
        }
        self::log((int) $entryId, (int) $entry['report_id'], $operatorId, 'delete', json_decode((string) $entry['field_values_json'], true), null);
        Db::delete('report_entries', 'id = ?', [(int) $entryId]);
        return true;
    }

    private static function log($entryId, $reportId, $operatorId, $action, $before, $after)
    {
        $user = Db::one('SELECT name FROM sys_users WHERE id = ?', [(int) $operatorId]);
        Db::insert('entry_logs', [
            'entry_id'    => (int) $entryId,
            'report_id'   => (int) $reportId,
            'operator_id' => (int) $operatorId,
            'action'      => $action,
            'before_json' => $before === null ? null : json_encode($before, JSON_UNESCAPED_UNICODE),
            'after_json'  => $after === null ? null : json_encode($after, JSON_UNESCAPED_UNICODE),
        ]);
        Logger::audit('entry_' . $action, 'entry', $entryId, ['report_id' => $reportId, 'operator' => $user ? $user['name'] : '']);
    }

    /** 某个条目被上级纳入/修改的情况（给提交人看） */
    public static function managerCopyStatus($entryId)
    {
        $row = Db::one(
            'SELECT e.id, e.is_edited_by_manager, r.user_id AS manager_id
             FROM report_entries e JOIN reports r ON r.id = e.report_id
             WHERE e.source_entry_id = ? LIMIT 1',
            [(int) $entryId]
        );
        if (!$row) {
            return null;
        }
        return [
            'edited'      => (int) $row['is_edited_by_manager'] === 1,
            'manager_id'  => (int) $row['manager_id'],
            'manager'     => self::nameOf($row['manager_id']),
        ];
    }

    private static function nameOf($userId)
    {
        $u = Db::one('SELECT name FROM sys_users WHERE id = ?', [(int) $userId]);
        return $u ? $u['name'] : '';
    }

    /** 我的条目是否被上级改过 / 汇走过（给本人看） */
    public static function myEntryStatus($reportId)
    {
        $rows = Db::all('SELECT entry_id, action, operator_id FROM entry_logs WHERE report_id = ?', [(int) $reportId]);
        $out = [];
        foreach ($rows as $row) {
            $out[(int) $row['entry_id']][] = $row;
        }
        return $out;
    }

    /** 提交自己的汇总报告（保留已纳入的条目，只更新状态与字段值） */
    public static function submit(array $report, array $values, $userId)
    {
        $period = Db::one('SELECT * FROM periods WHERE id = ?', [(int) $report['period_id']]);
        $user = Db::one('SELECT * FROM sys_users WHERE id = ?', [(int) $report['user_id']]);
        $late = ($period && $period['deadline'] && date('Y-m-d H:i:s') > $period['deadline']) ? 1 : 0;
        list($st, $approverId) = ReportService::submitState($report);
        Db::update('reports', [
            'values_json'   => json_encode($values, JSON_UNESCAPED_UNICODE),
            'status'        => $st,
            'approver_id'   => $approverId,
            'reviewed_at'   => null,
            'review_comment'=> null,
            'submitted_at'  => date('Y-m-d H:i:s'),
            'is_late'       => $late,
            'deadline'      => $period ? $period['deadline'] : null,
            'snapshot_json' => json_encode([
                'dept_id'      => (int) $user['dept_id'],
                'dept_name'    => OrgService::deptName($user['dept_id']),
                'position'     => $user['position'],
                'level_id'     => (int) $user['level_id'],
                'level_name'   => OrgService::levelName($user['level_id']),
                'manager_id'   => (int) $user['manager_id'],
                'manager_name' => OrgService::userName($user['manager_id']),
                'snapshot_at'  => date('Y-m-d H:i:s'),
            ], JSON_UNESCAPED_UNICODE),
        ], 'id = ?', [(int) $report['id']]);
        ReportService::snapshotVersion((int) $report['id'], 'submit', $userId);
        Logger::audit('rollup_submit', 'report', $report['id'], ['period_id' => $report['period_id']]);
        return $late;
    }
}
