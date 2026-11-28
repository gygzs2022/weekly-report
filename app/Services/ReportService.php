<?php
namespace App\Services;

use App\Core\Auth;
use App\Core\Db;
use App\Core\Logger;

/**
 * 报告（填报 / 提交 / 查看）
 * reports.values_json 存标量字段；report_entries 存明细表里的每一行
 */
class ReportService
{
    /** 算「已提交」的状态：待审批 + 已通过 */
    public static function submittedStatuses()
    {
        return ['submitted', 'approved', 'archived'];
    }

    /**
     * 提交时的状态：需要审阅且有审批人 → 待审批(submitted)，否则直接通过(approved)
     * @return array [status, approver_id]
     */
    public static function submitState(array $report)
    {
        $type = Db::one('SELECT * FROM report_types WHERE id = ?', [(int) $report['type_id']]);
        $user = Db::one('SELECT * FROM sys_users WHERE id = ?', [(int) $report['user_id']]);
        $approverId = 0;
        if ($user) {
            $approverId = (int) $user['manager_id'];
            if (!$approverId) {
                $approverId = (int) Db::value('SELECT leader_id FROM sys_departments WHERE id = ?', [(int) $user['dept_id']]);
            }
        }
        $needReview = $type && (int) $type['need_review'] === 1;
        if ($needReview && $approverId && $approverId !== (int) $report['user_id']) {
            return ['submitted', $approverId];
        }
        return ['approved', 0];
    }

    /** 通过审批 */
    public static function approve($reportId, $approverId, $comment = '')
    {
        $report = self::report($reportId);
        if (!$report || (int) $report['approver_id'] !== (int) $approverId || $report['status'] !== 'submitted') {
            return false;
        }
        Db::update('reports', [
            'status'         => 'approved',
            'reviewed_at'    => date('Y-m-d H:i:s'),
            'review_comment' => $comment,
        ], 'id = ?', [(int) $reportId]);
        Db::insert('report_approvals', ['report_id' => (int) $reportId, 'approver_id' => (int) $approverId, 'action' => 'approve', 'comment' => $comment]);
        Db::insert('notifications', [
            'user_id' => (int) $report['user_id'],
            'ntype'   => 'approval',
            'title'   => $report['period_name'] . '周报已通过审批',
            'content' => user_name($approverId) . ' 已通过你的' . $report['period_name'] . '周报' . ($comment !== '' ? '：' . $comment : ''),
            'link'    => url('report', 'detail', ['id' => $reportId]),
        ]);
        self::notifyReview('approve_notice', $report, $approverId, $comment);
        Logger::audit('report_approve', 'report', $reportId, ['approver' => $approverId]);
        return true;
    }

    /** 退回 */
    public static function reject($reportId, $approverId, $comment = '')
    {
        $report = self::report($reportId);
        if (!$report || (int) $report['approver_id'] !== (int) $approverId || $report['status'] !== 'submitted') {
            return false;
        }
        Db::update('reports', [
            'status'         => 'rejected',
            'reviewed_at'    => date('Y-m-d H:i:s'),
            'review_comment' => $comment,
        ], 'id = ?', [(int) $reportId]);
        Db::insert('report_approvals', ['report_id' => (int) $reportId, 'approver_id' => (int) $approverId, 'action' => 'reject', 'comment' => $comment]);
        Db::insert('notifications', [
            'user_id' => (int) $report['user_id'],
            'ntype'   => 'approval',
            'title'   => $report['period_name'] . '周报被退回',
            'content' => user_name($approverId) . ' 退回了你的' . $report['period_name'] . '周报' . ($comment !== '' ? '：' . $comment : '') . '，请修改后重新提交。',
            'link'    => url('report', 'fill', ['period_id' => $report['period_id']]),
        ]);
        self::notifyReview('reject_notice', $report, $approverId, $comment);
        Logger::audit('report_reject', 'report', $reportId, ['approver' => $approverId, 'comment' => $comment]);
        return true;
    }

    /** 审批结果通知本人（走通知规则，可配置渠道与文案） */
    private static function notifyReview($event, array $report, $approverId, $comment)
    {
        try {
            $period = Db::one('SELECT * FROM periods WHERE id = ?', [(int) $report['period_id']]);
            \App\Services\NotifyService::trigger($event, [
                'owner_id'    => (int) $report['user_id'],
                'owner_name'  => isset($report['user_name']) ? $report['user_name'] : self::userName($report['user_id']),
                'manager_id'  => (int) $approverId,
                'period_id'   => (int) $report['period_id'],
                'period_name' => isset($report['period_name']) ? $report['period_name'] : '',
                'type_id'     => (int) $report['type_id'],
                'type_name'   => isset($report['type_name']) ? $report['type_name'] : '',
                'dept_name'   => isset($report['dept_name']) ? $report['dept_name'] : '',
                'comment'     => $comment,
                'deadline'    => $period && !empty($period['deadline']) ? date('m月d日 H:i', strtotime($period['deadline'])) : '',
                'link'        => abs_url('report', 'detail', ['id' => (int) $report['id']]),
            ]);
        } catch (\Throwable $e) {
            Logger::error('审批通知发送失败：' . $e->getMessage());
        }
    }

    /** 待我审批 */
    public static function pendingFor($approverId)
    {
        return Db::all(
            "SELECT r.*, u.name AS user_name, u.position, d.name AS dept_name, p.name AS period_name, p.start_date, p.end_date, rt.name AS type_name
             FROM reports r
             JOIN sys_users u ON u.id = r.user_id
             LEFT JOIN sys_departments d ON d.id = u.dept_id
             LEFT JOIN periods p ON p.id = r.period_id
             LEFT JOIN report_types rt ON rt.id = r.type_id
             WHERE r.approver_id = ? AND r.status = 'submitted'
             ORDER BY p.start_date DESC, r.submitted_at ASC",
            [(int) $approverId]
        );
    }

    /** 我被退回的报告 */
    public static function rejectedFor($userId)
    {
        return Db::all(
            "SELECT r.*, p.name AS period_name FROM reports r LEFT JOIN periods p ON p.id = r.period_id
             WHERE r.user_id = ? AND r.status = 'rejected' ORDER BY r.reviewed_at DESC",
            [(int) $userId]
        );
    }

    /** 某份报告的审批记录 */
    public static function approvals($reportId)
    {
        return Db::all('SELECT * FROM report_approvals WHERE report_id = ? ORDER BY id ASC', [(int) $reportId]);
    }
    /** 当前周期（默认周报） */
    public static function currentPeriod($typeCode = 'weekly')
    {
        return PeriodService::currentPeriod($typeCode);
    }

    /** 按 部门 + 级别 匹配模板：越具体越优先 */
    public static function templateFor($typeId, $deptId = 0, $levelId = 0)
    {
        $rows = Db::all(
            'SELECT * FROM form_templates t WHERE t.type_id = ? AND t.status = 1
               AND (SELECT COUNT(*) FROM form_fields f WHERE f.template_id = t.id) > 0
             ORDER BY (t.dept_id > 0) DESC, (t.level_id > 0) DESC, t.sort_no ASC, t.id ASC',
            [(int) $typeId]
        );
        foreach ($rows as $row) {
            if ((int) $row['dept_id'] !== 0 && (int) $row['dept_id'] !== (int) $deptId) {
                continue;
            }
            if ((int) $row['level_id'] !== 0 && (int) $row['level_id'] !== (int) $levelId) {
                continue;
            }
            return $row;
        }
        return null;
    }

    /** 某人可用的工作框架项 */
    public static function worksFor($deptId, $levelId, $typeId, $userId = 0)
    {
        $levelWeight = (int) Db::value('SELECT weight FROM sys_levels WHERE id = ?', [(int) $levelId]);
        $rows = Db::all(
            'SELECT w.* FROM works w WHERE w.status = 1 AND (w.dept_id = 0 OR w.dept_id = ?) AND (w.type_id = 0 OR w.type_id = ?) ORDER BY (w.dept_id > 0) DESC, w.sort_no ASC',
            [(int) $deptId, (int) $typeId]
        );
        $out = [];
        foreach ($rows as $row) {
            // 大项指定了「只有某些人能选」时，其他人看不到它和它的子项
            if ($userId > 0 && self::workAllowed($row, $userId) === false) {
                continue;
            }
            if ((int) $row['level_min'] === 0) {
                $out[] = $row;
                continue;
            }
            $minWeight = (int) Db::value('SELECT weight FROM sys_levels WHERE id = ?', [(int) $row['level_min']]);
            if ($levelWeight >= $minWeight) {
                $out[] = $row;
            }
        }
        return $out;
    }

    /** 工作框架树（部门大项 + 细分项） */
    public static function workTree($deptId, $levelId, $typeId, $userId = 0)
    {
        $rows = self::worksFor($deptId, $levelId, $typeId, $userId);
        $tree = [];
        foreach ($rows as $r) {
            if ((int) $r['parent_id'] === 0) {
                $r['children'] = [];
                $tree[(int) $r['id']] = $r;
            }
        }
        foreach ($rows as $r) {
            if ((int) $r['parent_id'] > 0 && isset($tree[(int) $r['parent_id']])) {
                if ($userId > 0 && self::workAllowed($r, $userId) === false) {
                    continue;
                }
                $tree[(int) $r['parent_id']]['children'][] = $r;
            }
        }
        return array_values($tree);
    }

    /** 这一条工作项某人能不能选（没设置 = 都能选） */
    public static function workAllowed(array $work, $userId)
    {
        $ids = isset($work['allowed_user_ids']) ? trim((string) $work['allowed_user_ids']) : '';
        if ($ids === '') {
            return true;
        }
        $list = array_filter(array_map('intval', explode(',', $ids)));
        if (!$list) {
            return true;
        }
        return in_array((int) $userId, $list, true);
    }

    /** 只有部门大项（填报时的下拉选项） */
    public static function workCategories($deptId, $levelId, $typeId, $userId = 0)
    {
        $out = [];
        foreach (self::worksFor($deptId, $levelId, $typeId, $userId) as $r) {
            if ((int) $r['parent_id'] === 0) {
                $out[] = $r;
            }
        }
        return $out;
    }

    /** 取（或创建）某人在某周期的报告 */
    public static function getOrCreate($userId, $typeId, $periodId)
    {
        $report = Db::one('SELECT * FROM reports WHERE user_id = ? AND type_id = ? AND period_id = ?', [(int) $userId, (int) $typeId, (int) $periodId]);
        if ($report) {
            // 模板可能后来才配好（或模板被删了），这里自动重新匹配一次
            $valid = (int) $report['template_id'] > 0
                ? Db::value('SELECT id FROM form_templates WHERE id = ?', [(int) $report['template_id']])
                : null;
            if (!$valid) {
                $u = Db::one('SELECT * FROM sys_users WHERE id = ?', [(int) $userId]);
                $tpl = $u ? self::templateFor($typeId, (int) $u['dept_id'], (int) $u['level_id']) : null;
                if ($tpl) {
                    Db::update('reports', ['template_id' => (int) $tpl['id']], 'id = ?', [(int) $report['id']]);
                    $report['template_id'] = (int) $tpl['id'];
                }
            }
            return $report;
        }
        $user = Db::one('SELECT * FROM sys_users WHERE id = ?', [(int) $userId]);
        $tpl = self::templateFor($typeId, (int) $user['dept_id'], (int) $user['level_id']);
        $period = Db::one('SELECT * FROM periods WHERE id = ?', [(int) $periodId]);
        $id = Db::insert('reports', [
            'type_id'     => (int) $typeId,
            'period_id'   => (int) $periodId,
            'user_id'     => (int) $userId,
            'template_id' => $tpl ? (int) $tpl['id'] : 0,
            'title'       => $user['name'] . '的' . ($period ? $period['name'] : '') . '工作报告',
            'status'      => 'draft',
            'deadline'    => $period ? $period['deadline'] : null,
            'values_json' => null,
        ]);
        return Db::one('SELECT * FROM reports WHERE id = ?', [$id]);
    }

    public static function report($id)
    {
        return Db::one(
            'SELECT r.*, p.name AS period_name, p.start_date, p.end_date, p.deadline AS period_deadline,
                    u.name AS user_name, u.dept_id, u.level_id, d.name AS dept_name, l.name AS level_name, rt.name AS type_name, rt.code AS type_code
             FROM reports r
             LEFT JOIN periods p ON p.id = r.period_id
             LEFT JOIN sys_users u ON u.id = r.user_id
             LEFT JOIN sys_departments d ON d.id = u.dept_id
             LEFT JOIN sys_levels l ON l.id = u.level_id
             LEFT JOIN report_types rt ON rt.id = r.type_id
             WHERE r.id = ?',
            [(int) $id]
        );
    }

    public static function values(array $report)
    {
        $v = json_decode((string) $report['values_json'], true);
        return is_array($v) ? $v : [];
    }

    /** 明细行：按 block_type 分组 */
    public static function entries($reportId)
    {
        $rows = Db::all('SELECT * FROM report_entries WHERE report_id = ? ORDER BY block_type ASC, sort_no ASC, id ASC', [(int) $reportId]);
        $out = [];
        foreach ($rows as $row) {
            $row['values'] = json_decode((string) $row['field_values_json'], true);
            if (!is_array($row['values'])) {
                $row['values'] = [];
            }
            $out[$row['block_type']][] = $row;
        }
        return $out;
    }

    /** 校验必填 */
    public static function validate($templateId, array $values, array $blocks, $userId = 0)
    {
        $lockedMap = $userId ? MetricService::fillableMap() : [];
        $fields = Db::all('SELECT * FROM form_fields WHERE template_id = ? AND parent_field_id = 0 ORDER BY sort_no', [(int) $templateId]);
        $children = [];
        foreach (Db::all('SELECT * FROM form_fields WHERE template_id = ? AND parent_field_id > 0 ORDER BY sort_no', [(int) $templateId]) as $c) {
            $children[(int) $c['parent_field_id']][] = $c;
        }
        $errors = [];
        foreach ($fields as $f) {
            $key = $f['field_key'];
            if ($f['field_type'] === 'table') {
                if ((int) $f['required'] === 1) {
                    $rows = isset($blocks[$key]) ? $blocks[$key] : [];
                    $valid = 0;
                    foreach ($rows as $row) {
                        $filled = false;
                        foreach (isset($children[(int) $f['id']]) ? $children[(int) $f['id']] : [] as $c) {
                            if ((int) $c['required'] === 1 && isset($row[$c['field_key']]) && trim((string) $row[$c['field_key']]) !== '') {
                                $filled = true;
                            }
                        }
                        if ($filled) {
                            $valid++;
                        }
                    }
                    if ($valid === 0) {
                        $errors[] = '「' . $f['label'] . '」至少要填写一行';
                    }
                }
                continue;
            }
            if (in_array($f['field_type'], ['notice', 'formula'], true)) {
                continue;
            }
            // 这一项被指标卡锁给指定的人了：别人看不到也不用填
            if ($userId && isset($lockedMap[$key]) && !in_array((int) $userId, $lockedMap[$key], true)) {
                continue;
            }
            if ((int) $f['required'] === 1) {
                $val = isset($values[$key]) ? trim((string) $values[$key]) : '';
                if ($val === '') {
                    $errors[] = '「' . $f['label'] . '」不能为空';
                }
            }
        }
        return $errors;
    }

    /** 保存（提交或存草稿） */
    public static function save(array $report, array $values, array $blocks, $submit, $userId, $asManager = false)
    {
        $period = Db::one('SELECT * FROM periods WHERE id = ?', [(int) $report['period_id']]);
        $data = ['values_json' => json_encode($values, JSON_UNESCAPED_UNICODE)];
        $isMgrEdit = $asManager && (int) $report['user_id'] !== (int) $userId;

        if ($submit && !$isMgrEdit) {
            $late = ($period && $period['deadline'] && date('Y-m-d H:i:s') > $period['deadline']) ? 1 : 0;
            list($st, $approverId) = self::submitState($report);
            $data['status'] = $st;
            $data['approver_id'] = $approverId;
            $data['reviewed_at'] = null;
            $data['review_comment'] = null;
            $data['submitted_at'] = date('Y-m-d H:i:s');
            $data['is_late'] = $late;
            $data['deadline'] = $period ? $period['deadline'] : null;
            $user = Db::one('SELECT * FROM sys_users WHERE id = ?', [(int) $report['user_id']]);
            $data['snapshot_json'] = json_encode([
                'dept_id'      => (int) $user['dept_id'],
                'dept_name'    => OrgService::deptName($user['dept_id']),
                'position'     => $user['position'],
                'level_id'     => (int) $user['level_id'],
                'level_name'   => OrgService::levelName($user['level_id']),
                'manager_id'   => (int) $user['manager_id'],
                'manager_name' => OrgService::userName($user['manager_id']),
                'snapshot_at'  => date('Y-m-d H:i:s'),
            ], JSON_UNESCAPED_UNICODE);
        }
        $prevStatus = $report['status'];
        Db::update('reports', $data, 'id = ?', [(int) $report['id']]);

        // 提交后自动通知上级（实时规则，去重：从草稿/退回变成待审批时才通知）
        if ($submit && !$isMgrEdit && isset($data['status']) && $data['status'] === 'submitted'
            && $prevStatus !== 'submitted' && (int) $data['approver_id'] > 0) {
            try {
                \App\Services\NotifyService::trigger('submit_notice', [
                    'owner_id'    => (int) $report['user_id'],
                    'owner_name'  => isset($user['name']) ? $user['name'] : self::userName($report['user_id']),
                    'manager_id'  => (int) $data['approver_id'],
                    'period_id'   => (int) $report['period_id'],
                    'period_name' => isset($report['period_name']) ? $report['period_name'] : '',
                    'type_id'     => (int) $report['type_id'],
                    'type_name'   => isset($report['type_name']) ? $report['type_name'] : '',
                    'dept_name'   => isset($report['dept_name']) ? $report['dept_name'] : '',
                    'deadline'    => $period && !empty($period['deadline']) ? date('m月d日 H:i', strtotime($period['deadline'])) : '',
                    'link'        => abs_url('approval', 'index'),
                ]);
            } catch (\Throwable $e) {
                Logger::error('提交通知发送失败：' . $e->getMessage());
            }
        }

        // 明细行：整体替换 + 留痕
        $old = self::entries($report['id']);
        $oldSignature = [];
        foreach ($old as $bk => $rows) {
            foreach ($rows as $i => $row) {
                $oldSignature[$bk . '|' . ($i + 1)] = json_encode(isset($row['values']) ? $row['values'] : [], JSON_UNESCAPED_UNICODE);
            }
        }
        Db::delete('report_entries', 'report_id = ?', [(int) $report['id']]);
        foreach ($blocks as $blockKey => $rows) {
            $sort = 0;
            foreach ($rows as $row) {
                $clean = [];
                foreach ($row as $k => $v) {
                    if (is_string($v)) {
                        $v = trim($v);
                    }
                    if ($v === '' || $v === null) {
                        continue;
                    }
                    $clean[$k] = $v;
                }
                if (!$clean) {
                    continue;
                }
                $sort++;
                $rowData = [
                    'report_id'         => (int) $report['id'],
                    'block_type'        => $blockKey,
                    'field_values_json' => json_encode($clean, JSON_UNESCAPED_UNICODE),
                    'sort_no'           => $sort,
                ];
                if ($isMgrEdit) {
                    $rowData['is_edited_by_manager'] = 1;
                }
                $newEntryId = Db::insert('report_entries', $rowData);
                if ($isMgrEdit) {
                    $sig = json_encode($clean, JSON_UNESCAPED_UNICODE);
                    $oldSig = isset($oldSignature[$blockKey . '|' . $sort]) ? $oldSignature[$blockKey . '|' . $sort] : null;
                    if ($oldSig !== $sig) {
                        Db::insert('entry_logs', [
                            'entry_id'    => $newEntryId,
                            'report_id'   => (int) $report['id'],
                            'operator_id' => (int) $userId,
                            'action'      => $oldSig === null ? 'manager_add' : 'manager_edit',
                            'before_json' => $oldSig,
                            'after_json'  => $sig,
                        ]);
                    }
                }
            }
        }
        $new = self::entries($report['id']);
        Logger::audit($submit ? 'report_submit' : 'report_save', 'report', $report['id'], [
            'period' => isset($report['period_id']) ? $report['period_id'] : 0,
        ]);

        if ($isMgrEdit) {
            self::snapshotVersion($report['id'], 'manager_edit', $userId);
            Logger::audit('report_manager_edit', 'report', $report['id'], ['by' => $userId]);
        } elseif ($submit) {
            self::snapshotVersion($report['id'], 'submit', $userId);
        } elseif (!empty($old) || !empty($values)) {
            self::snapshotVersion($report['id'], 'save', $userId);
        }
        return true;
    }

    /**
     * 供「公司整体报告 / 例会看板」选择的口径列表：公司（node_type=company）+ 集团（node_type=group）。
     * 选集团 = 汇总该集团下所有公司；老数据（没有标记）则把所有顶层节点当公司。
     */
    public static function companies()
    {
        OrgService::ensureTypeColumn();
        // 所有「集团 / 公司」节点（不限层级：集团 → 子公司 → 部门 都能选）
        $all = Db::all('SELECT id, name, node_type, is_company, parent_id FROM sys_departments WHERE status = 1 ORDER BY sort_no ASC, id ASC');
        $group = [];
        $company = [];
        $legacy = [];
        foreach ($all as $r) {
            $t = OrgService::nodeType($r);
            if ($t === 'group') { $group[] = $r; }
            elseif ($t === 'company') { $company[] = $r; }
            elseif ((int) $r['parent_id'] === 0) { $legacy[] = $r; }
        }
        if ($group || $company) {
            return array_merge($group, $company);
        }
        return $legacy;
    }

    /** 我能看到的汇总口径（管理员/全公司权限 = 全部；其他人 = 我负责的集团/公司） */
    public static function visibleCompanies($userId)
    {
        $all = self::companies();
        if (\App\Core\Perms::hasFor($userId, '*') || \App\Core\Perms::hasFor($userId, 'report.view_all') || (int) Db::value('SELECT is_admin FROM sys_users WHERE id = ?', [(int) $userId]) === 1) {
            return $all;
        }
        $mine = array_merge(\App\Core\Perms::managedCompanyIds($userId), \App\Core\Perms::managedDeptIds($userId));
        if (!$mine) {
            return [];
        }
        $out = [];
        foreach ($all as $c) {
            if (in_array((int) $c['id'], $mine, true)) { $out[] = $c; }
        }
        return $out;
    }

    /** 一家公司/集团覆盖的所有部门（含自己及下级） */

    /** 一家公司覆盖的所有部门（含自己及下级） */
    public static function companyDeptIds($companyId)
    {
        $ids = OrgService::deptAndChildren((int) $companyId);
        return $ids ? $ids : [(int) $companyId];
    }

    /** 我能不能改这份报告：本人 / 审批人 / 直属上级 / 部门或公司负责人 / 管理员 / 授权 */
    public static function canManage(array $report, $userId)
    {
        return \App\Core\Perms::canManageReport($report, $userId);
    }

    /** 旧判定（保留备用） */
    public static function canManageLegacy(array $report, $userId)
    {
        $userId = (int) $userId;
        if ((int) $report['user_id'] === $userId) {
            return true;
        }
        if ((int) $report['approver_id'] === $userId) {
            return true;
        }
        $owner = Db::one('SELECT * FROM sys_users WHERE id = ?', [(int) $report['user_id']]);
        if ($owner && (int) $owner['manager_id'] === $userId) {
            return true;
        }
        if (\App\Core\Perms::has('report.view_all') || Auth::isAdmin()) {
            return true;
        }
        return false;
    }

    /**
     * 部门合并明细：把整个部门所有人的工作汇到一起（不带人名）
     * @return array [ 'block_done' => ['columns' => [...], 'rows' => [...]], ... ]
     */
    public static function mergedForPeriod($periodId, array $deptIds, $onlyApproved = false)
    {
        if (!$deptIds) {
            return [];
        }
        $statuses = $onlyApproved ? ['approved'] : ['submitted', 'approved', 'archived'];
        $in = implode(',', array_map('intval', $deptIds));
        $ph = implode(',', array_fill(0, count($statuses), '?'));
        $reports = Db::all(
            "SELECT r.id, r.user_id, r.template_id, r.submitted_at, u.dept_id, u.name AS user_name, d.name AS dept_name
             FROM reports r JOIN sys_users u ON u.id = r.user_id LEFT JOIN sys_departments d ON d.id = u.dept_id
             WHERE r.period_id = ? AND u.dept_id IN (" . $in . ") AND r.status IN (" . $ph . ")
             ORDER BY u.dept_id ASC, r.id ASC",
            array_merge([(int) $periodId], $statuses)
        );
        if (!$reports) {
            return [];
        }
        // ★ 「以上级汇总台为准」规则：
        //   1) 找出本范围内所有「含从下级纳入副本」的报告 = 用了汇总台的报告
        //   2) 把这些副本的**来源原报告**从汇总里排除（它们已经被纳入到汇总报告里了）
        //   3) 汇总台报告本身保留，并保留它的副本（这样显示的是上级改写后的版本）
        $rollupReportIds = [];
        $sourceReportIds = [];
        $pulledRows = Db::all(
            "SELECT r.id AS report_id, e.source_report_id
               FROM report_entries e
               JOIN reports r ON r.id = e.report_id
               JOIN sys_users u ON u.id = r.user_id
              WHERE r.period_id = ? AND u.dept_id IN (" . $in . ") AND e.source_entry_id > 0 AND r.status IN (" . $ph . ")",
            array_merge([(int) $periodId], $statuses)
        );
        foreach ($pulledRows as $pr) {
            $rollupReportIds[(int) $pr['report_id']] = true;      // 这是汇总台报告
            if ((int) $pr['source_report_id'] > 0) {
                $sourceReportIds[(int) $pr['source_report_id']] = true;   // 被纳入的原报告
            }
        }
        // 被纳入的原报告 → 对应的用户（这些人的报告不再单独计入）
        $pulledUserIds = [];
        if ($sourceReportIds) {
            $ids = implode(',', array_map('intval', array_keys($sourceReportIds)));
            foreach (Db::all('SELECT user_id FROM reports WHERE id IN (' . $ids . ')') as $sr) {
                $pulledUserIds[(int) $sr['user_id']] = true;
            }
        }
        if ($rollupReportIds || $pulledUserIds) {
            $filtered = [];
            foreach ($reports as $rp) {
                // 汇总台报告本身：保留
                if (isset($rollupReportIds[(int) $rp['id']])) { $filtered[] = $rp; continue; }
                // 已经被别人纳入的报告：排除（避免重复）
                if (isset($pulledUserIds[(int) $rp['user_id']])) { continue; }
                $filtered[] = $rp;
            }
            $reports = $filtered;
            if (!$reports) { return []; }
        }
        $tplIds = [];
        foreach ($reports as $r) {
            $tplIds[(int) $r['template_id']] = (int) $r['template_id'];
        }
        $tplCache = [];
        foreach ($tplIds as $tid) {
            $tplCache[$tid] = $tid ? FormService::fieldTree($tid) : [];
        }
        $out = [];
        foreach ($reports as $r) {
            // 该部门用过汇总台 → 保留副本（汇总台的内容就是副本+本人新增）；没用过 → 跳过副本避免重复
            // 汇总台报告：保留副本（显示上级改写后的版本）；其他报告：跳过副本
            $skipCopies = !isset($rollupReportIds[(int) $r['id']]);
            $tree = isset($tplCache[(int) $r['template_id']]) ? $tplCache[(int) $r['template_id']] : [];
            $blocks = [];
            foreach ($tree as $f) {
                if ($f['field_type'] === 'table') {
                    $blocks[$f['field_key']] = $f;
                }
            }
            foreach (self::entries($r['id']) as $blockKey => $rows) {
                if (!isset($blocks[$blockKey])) {
                    continue;
                }
                $f = $blocks[$blockKey];
                if (!isset($out[$blockKey])) {
                    $out[$blockKey] = ['label' => $f['label'], 'columns' => $f['children'], 'rows' => []];
                }
                foreach ($rows as $row) {
                    // 没用汇总台的部门：跳过「从下级纳入的副本」，避免和下级原件重复
                    if ($skipCopies && (int) (isset($row['source_entry_id']) ? $row['source_entry_id'] : 0) > 0) {
                        continue;
                    }
                    $vals = isset($row['values']) ? $row['values'] : [];
                    $has = false;
                    foreach ($vals as $v) {
                        if (is_string($v) ? trim($v) !== '' : ($v !== null && $v !== '')) { $has = true; break; }
                    }
                    if (!$has) {
                        continue;
                    }
                    $out[$blockKey]['rows'][] = ['values' => $vals, 'dept_id' => (int) $r['dept_id'], 'dept_name' => (string) $r['dept_name'], 'report_id' => (int) $r['id'], 'user_name' => (string) $r['user_name']];
                }
            }
        }
        // 同一大项的内容排到一起，方便合并单元格
        foreach ($out as $k => $block) {
            $catKey = null;
            foreach ($block['columns'] as $c) {
                if ($c['field_type'] === 'work_category') { $catKey = $c['field_key']; }
            }
            usort($out[$k]['rows'], function ($a, $b) use ($catKey) {
                // 先按部门，再按工作大项，便于合并单元格
                $da = (string) $a['dept_name'];
                $db = (string) $b['dept_name'];
                if ($da !== $db) { return strcmp($da, $db); }
                if ($catKey === null) { return 0; }
                $ca = isset($a['values'][$catKey]) ? (string) $a['values'][$catKey] : '';
                $cb = isset($b['values'][$catKey]) ? (string) $b['values'][$catKey] : '';
                if ($ca === $cb) { return 0; }
                if ($ca === '') { return 1; }
                if ($cb === '') { return -1; }
                return strcmp($ca, $cb);
            });
        }
        return $out;
    }

    /** 版本快照 */
    public static function snapshotVersion($reportId, $action, $operatorId)
    {
        $report = self::report($reportId);
        if (!$report) {
            return 0;
        }
        $versionNo = (int) Db::value('SELECT MAX(version_no) FROM report_versions WHERE report_id = ?', [(int) $reportId]) + 1;
        $user = Db::one('SELECT name FROM sys_users WHERE id = ?', [(int) $operatorId]);
        return Db::insert('report_versions', [
            'report_id'     => (int) $reportId,
            'version_no'    => $versionNo,
            'action'        => $action,
            'snapshot_json' => json_encode([
                'title'   => $report['title'],
                'values'  => self::values($report),
                'entries' => self::entries($reportId),
                'status'  => $report['status'],
            ], JSON_UNESCAPED_UNICODE),
            'operator_id'   => (int) $operatorId,
            'operator_name' => $user ? $user['name'] : '',
        ]);
    }

    /** 某个周期里的报告（可按部门过滤） */
    public static function periodReports($periodId, $deptIds = null, $onlySubmitted = true)
    {
        $sql = 'SELECT r.*, u.name AS user_name, u.dept_id, u.position, d.name AS dept_name, l.name AS level_name, p.name AS period_name, p.start_date, p.end_date
                FROM reports r
                JOIN sys_users u ON u.id = r.user_id
                LEFT JOIN sys_departments d ON d.id = u.dept_id
                LEFT JOIN sys_levels l ON l.id = u.level_id
                LEFT JOIN periods p ON p.id = r.period_id
                WHERE r.period_id = ?';
        $params = [(int) $periodId];
        if ($onlySubmitted) {
            $sql .= " AND r.status IN ('submitted', 'approved', 'archived')";
        }
        if ($deptIds !== null) {
            if (!count($deptIds)) {
                return [];
            }
            $sql .= ' AND u.dept_id IN (' . implode(',', array_map('intval', $deptIds)) . ')';
        }
        $sql .= ' ORDER BY u.dept_id ASC, u.id ASC';
        return Db::all($sql, $params);
    }

    /** 报告列表带上各自的明细，按「部门 → 汇报人」组织好 */
    public static function groupedForPeriod($periodId, $deptIds = null)
    {
        $out = [];
        foreach (self::periodReports($periodId, $deptIds) as $rep) {
            $rep['entries'] = self::entries((int) $rep['id']);
            $rep['values'] = self::values($rep);
            $out[(int) $rep['dept_id']]['dept_name'] = $rep['dept_name'];
            $out[(int) $rep['dept_id']]['reports'][] = $rep;
        }
        return $out;
    }

    /** 未提交名单（提交监控 / 公司汇总用） */
    public static function missingUsers($periodId, $deptIds = null)
    {
        $sql = "SELECT u.*, d.name AS dept_name, l.name AS level_name,
                       r.id AS report_id, r.status AS report_status, r.submitted_at, r.is_late
                FROM sys_users u
                LEFT JOIN sys_departments d ON d.id = u.dept_id
                LEFT JOIN sys_levels l ON l.id = u.level_id
                LEFT JOIN reports r ON r.user_id = u.id AND r.period_id = ?
                WHERE u.status = 1 AND u.need_report = 1";
        $params = [(int) $periodId];
        if ($deptIds !== null) {
            if (!count($deptIds)) {
                return [];
            }
            $sql .= ' AND u.dept_id IN (' . implode(',', array_map('intval', $deptIds)) . ')';
        }
        $sql .= ' ORDER BY u.dept_id ASC, u.id ASC';
        return Db::all($sql, $params);
    }

    /** 某个周期里的报告（可按部门过滤） */
    public static function listForUser($userId, $limit = 20)
    {
        return Db::all(
            'SELECT r.*, p.name AS period_name, p.start_date, p.end_date, rt.name AS type_name
             FROM reports r
             LEFT JOIN periods p ON p.id = r.period_id
             LEFT JOIN report_types rt ON rt.id = r.type_id
             WHERE r.user_id = ?
             ORDER BY p.start_date DESC, r.id DESC
             LIMIT ' . (int) $limit,
            [(int) $userId]
        );
    }

    /** 未提交 + 截止提醒（工作台用） */
    public static function pendingForUser(array $user)
    {
        $type = PeriodService::typeByCode('weekly');
        if (!$type || (int) $user['need_report'] !== 1) {
            return null;
        }
        $today = date('Y-m-d');
        $period = PeriodService::findPeriodByDate($type['id'], $today);
        if (!$period) {
            $period = Db::one('SELECT * FROM periods WHERE type_id = ? AND start_date > ? ORDER BY start_date ASC LIMIT 1', [$type['id'], $today]);
        }
        if (!$period) {
            return null;
        }
        $report = Db::one('SELECT * FROM reports WHERE user_id = ? AND type_id = ? AND period_id = ?', [(int) $user['id'], (int) $type['id'], (int) $period['id']]);
        return ['type' => $type, 'period' => $period, 'report' => $report];
    }
}
