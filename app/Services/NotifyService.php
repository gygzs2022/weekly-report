<?php
namespace App\Services;

use App\Core\Db;
use App\Core\Logger;

/**
 * 通知自动化：规则配置 + 定时提醒（未提交）+ 实时提醒（提交/审批）
 * 渠道：飞书消息（im）+ 站内通知（notifications 表）
 */
class NotifyService
{
    /** 老库补字段 */
    public static function ensureSchema()
    {
        static $checked = false;
        if ($checked) { return; }
        $checked = true;
        try {
            $has = (int) Db::value("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'notify_rules' AND column_name = 'receiver_user_ids'");
            if (!$has) {
                Db::execute("ALTER TABLE notify_rules ADD COLUMN receiver_user_ids varchar(1000) DEFAULT NULL COMMENT '汇总消息收件人（每周汇总用）'");
        }
        $has2 = (int) Db::value("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'notify_rules' AND column_name = 'receiver_role_ids'");
        if (!$has2) {
            Db::execute("ALTER TABLE notify_rules ADD COLUMN receiver_role_ids varchar(500) DEFAULT NULL COMMENT '汇总消息收件角色（每周汇总用）'");
            }
        } catch (\Throwable $e) {
            Logger::error('补齐 receiver_user_ids 失败：' . $e->getMessage());
        }
    }

    /** 规则类型 */
    public static function types()
    {
        return [
            'pending_reminder' => '未提交提醒（定时，到点提醒还没填的人）',
            'submit_notice'    => '提交后通知上级（实时）',
            'approve_notice'   => '审批通过后通知本人（实时）',
            'reject_notice'    => '审批退回后通知本人（实时）',
            'weekly_summary'   => '每周汇总（定时，给领导发一条公司整体汇总）',
        ];
    }

    /** 通知对象 */
    public static function targets()
    {
        return [
            'missing' => '还没提交的人（本人）',
            'manager' => '他的直属上级',
            'owner'   => '报告提交人本人',
        ];
    }

    public static function channelsList()
    {
        return ['feishu' => '飞书消息', 'site' => '站内通知'];
    }

    public static function defaultTemplate($ruleType)
    {
        $tpl = [
            'pending_reminder' => '【{公司}】{姓名}，你 {周期} 的周报还没提交，请在 {截止时间} 前完成填写：{链接}',
            'submit_notice'    => '【{公司}】你的下属 {姓名} 已提交 {周期} 的周报，请及时审阅：{链接}',
            'approve_notice'   => '【{公司}】你 {周期} 的周报已通过审批，感谢及时提交。',
            'reject_notice'    => '【{公司}】你 {周期} 的周报被退回，原因：{意见}。请修改后重新提交：{链接}',
            'weekly_summary'   => "【{公司}】{周期} 汇报汇总\n应交 {应交} 人，已交 {已交} 人（{完成率}）\n未交（{未交人数} 人）：{未交名单}\n{指标}\n详情：{链接}",
        ];
        return isset($tpl[$ruleType]) ? $tpl[$ruleType] : '【{公司}】{周期} 有新的汇报提醒：{链接}';
    }

    /** 规则列表 */
    public static function rules($onlyEnabled = false)
    {
        $sql = 'SELECT * FROM notify_rules';
        if ($onlyEnabled) {
            $sql .= ' WHERE enabled = 1';
        }
        $sql .= ' ORDER BY rule_type ASC, id ASC';
        return Db::all($sql);
    }

    public static function rule($id)
    {
        return Db::one('SELECT * FROM notify_rules WHERE id = ?', [(int) $id]);
    }

    public static function save(array $data, $id = 0)
    {
        $row = [
            'name'         => (string) (isset($data['name']) ? $data['name'] : ''),
            'rule_type'    => (string) (isset($data['rule_type']) ? $data['rule_type'] : 'pending_reminder'),
            'type_id'      => (int) (isset($data['type_id']) ? $data['type_id'] : 0),
            'trigger_day'  => (int) (isset($data['trigger_day']) ? $data['trigger_day'] : 0),
            'trigger_time' => (string) (isset($data['trigger_time']) ? $data['trigger_time'] : '15:00'),
            'offset_hours' => (int) (isset($data['offset_hours']) ? $data['offset_hours'] : 0),
            'target'       => (string) (isset($data['target']) ? $data['target'] : 'missing'),
            'receiver_user_ids' => (string) (isset($data['receiver_user_ids']) ? $data['receiver_user_ids'] : ''),
            'scope_type'   => (string) (isset($data['scope_type']) ? $data['scope_type'] : 'all'),
            'scope_dept_ids' => (string) (isset($data['scope_dept_ids']) ? $data['scope_dept_ids'] : ''),
            'scope_user_ids' => (string) (isset($data['scope_user_ids']) ? $data['scope_user_ids'] : ''),
            'channels'     => (string) (isset($data['channels']) ? $data['channels'] : 'feishu,site'),
            'template'     => (string) (isset($data['template']) ? $data['template'] : ''),
            'enabled'      => (int) (isset($data['enabled']) ? $data['enabled'] : 1),
            'updated_at'   => date('Y-m-d H:i:s'),
        ];
        if ($id > 0) {
            Db::update('notify_rules', $row, 'id = ?', [$id]);
            Logger::audit('notify_rule_save', 'notify_rules', $id);
            return $id;
        }
        $row['created_at'] = date('Y-m-d H:i:s');
        $newId = Db::insert('notify_rules', $row);
        Logger::audit('notify_rule_create', 'notify_rules', $newId);
        return $newId;
    }

    public static function delete($id)
    {
        Logger::audit('notify_rule_delete', 'notify_rules', (int) $id);
        return Db::execute('DELETE FROM notify_rules WHERE id = ?', [(int) $id]);
    }

    public static function toggle($id)
    {
        Db::execute('UPDATE notify_rules SET enabled = 1 - enabled WHERE id = ?', [(int) $id]);
        return (int) Db::value('SELECT enabled FROM notify_rules WHERE id = ?', [(int) $id]);
    }

    /** 模板变量替换 */
    public static function render($template, array $vars)
    {
        $defaults = [
            '姓名' => '', '周期' => '', '截止时间' => '', '链接' => site_base_url(),
            '公司' => setting('company_name', setting('site_name', '')),
            '意见' => '', '未提交人数' => '', '部门' => '', '报表' => '',
        ];
        $vars = array_merge($defaults, $vars);
        $out = (string) $template;
        foreach ($vars as $k => $v) {
            $out = str_replace('{' . $k . '}', (string) $v, $out);
        }
        return $out;
    }

    /** 发一条通知：站内 + 飞书 */
    public static function send($userId, $title, $content, $link, $channels = 'feishu,site')
    {
        $userId = (int) $userId;
        if ($userId <= 0) {
            return ['ok' => false, 'msg' => '收件人不存在'];
        }
        // 安全闸门：只发给系统里存在且启用的人（防止给已删除/外部人员发通知）
        $rcpt = Db::one('SELECT id, name, status, feishu_open_id FROM sys_users WHERE id = ?', [$userId]);
        if (!$rcpt) {
            return ['ok' => false, 'msg' => '收件人不在系统里（已跳过）'];
        }
        if ((int) $rcpt['status'] !== 1) {
            return ['ok' => false, 'msg' => '收件人已停用（已跳过）'];
        }
        // 安全闸门：外发链接必须是完整公网地址；localhost / 相对路径 / 空 一律拦住
        $badLink = ($link === '' || (isset($link[0]) && $link[0] === '/')
            || preg_match('#^https?://(localhost|127\.0\.0\.1|0\.0\.0\.0)(:|/|$)#i', $link));
        if ($badLink) {
            \App\Core\Logger::error('通知链接不是有效外网地址，已阻止外发：' . $link);
            return ['ok' => false, 'msg' => '通知链接无效（' . ($link === '' ? '空' : $link) . '），已阻止发送；请到「系统设置」填写网站地址，如 https://your-domain.com'];
        }
        $chs = array_filter(array_map('trim', explode(',', (string) $channels)));
        $result = ['ok' => false, 'site' => false, 'feishu' => false, 'msg' => ''];
        if (in_array('site', $chs, true)) {
            Db::insert('notifications', [
                'user_id'    => $userId,
                'ntype'      => 'report',
                'title'      => mb_substr($title, 0, 120),
                'content'    => $content,
                'link'       => $link,
                'is_read'    => 0,
                'created_at' => date('Y-m-d H:i:s'),
            ]);
            $result['site'] = true;
        }
        if (in_array('feishu', $chs, true) && FeishuService::enabled()) {
            $user = Db::one('SELECT * FROM sys_users WHERE id = ?', [$userId]);
            if ($user && !empty($user['feishu_open_id'])) {
                $text = $content;
                if ($link !== '' && strpos($content, $link) === false) {
                    $text .= PHP_EOL . $link;
                }
                $r = FeishuService::sendText($user['feishu_open_id'], $text);
                $result['feishu'] = !empty($r['ok']);
                $result['msg'] = isset($r['msg']) ? $r['msg'] : '';
            } else {
                $result['msg'] = '该用户没有绑定飞书 open_id';
            }
        }
        $result['ok'] = $result['site'] || $result['feishu'];
        return $result;
    }

    /** 记一条发送日志（也用于去重） */
    public static function log($rule, $periodId, $userId, $channel, $status, $message = '')
    {
        Db::insert('notify_logs', [
            'rule_id'    => (int) (isset($rule['id']) ? $rule['id'] : 0),
            'period_id'  => (int) $periodId,
            'user_id'    => (int) $userId,
            'rule_type'  => isset($rule['rule_type']) ? $rule['rule_type'] : '',
            'channel'    => $channel,
            'status'     => $status,
            'message'    => mb_substr($message, 0, 480),
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    public static function alreadySent($ruleId, $periodId, $userId)
    {
        return (int) Db::value(
            'SELECT COUNT(*) FROM notify_logs WHERE rule_id = ? AND period_id = ? AND user_id = ? AND status = ?',
            [(int) $ruleId, (int) $periodId, (int) $userId, 'ok']
        ) > 0;
    }

    public static function logs($limit = 50)
    {
        return Db::all(
            'SELECT l.*, u.name AS user_name, r.name AS rule_name FROM notify_logs l '
            . 'LEFT JOIN sys_users u ON u.id = l.user_id LEFT JOIN notify_rules r ON r.id = l.rule_id '
            . 'ORDER BY l.id DESC LIMIT ' . (int) $limit
        );
    }

    /** 实时事件触发：提交 / 通过 / 退回 */
    public static function trigger($event, array $ctx)
    {
        $sent = 0;
        foreach (self::rules(true) as $rule) {
            if ($rule['rule_type'] !== $event) {
                continue;
            }
            // 报表类型过滤
            if ((int) $rule['type_id'] > 0 && (int) $rule['type_id'] !== (int) (isset($ctx['type_id']) ? $ctx['type_id'] : 0)) {
                continue;
            }
            // 范围过滤：先看报告人是否在范围内
            $scopeOwner = isset($ctx['owner_id']) ? (int) $ctx['owner_id'] : 0;
            if ($scopeOwner > 0 && !self::inScope($rule, $scopeOwner, null)) {
                continue;
            }
            $targets = self::resolveTargets($rule, $ctx);
            foreach ($targets as $tid) {
                $vars = [
                    '姓名'     => isset($ctx['owner_name']) ? $ctx['owner_name'] : '',
                    '周期'     => isset($ctx['period_name']) ? $ctx['period_name'] : '',
                    '截止时间' => isset($ctx['deadline']) ? $ctx['deadline'] : '',
                    '链接'     => isset($ctx['link']) ? $ctx['link'] : site_base_url(),
                    '意见'     => isset($ctx['comment']) ? $ctx['comment'] : '',
                    '部门'     => isset($ctx['dept_name']) ? $ctx['dept_name'] : '',
                    '报表'     => isset($ctx['type_name']) ? $ctx['type_name'] : '',
                ];
                $body = self::render($rule['template'] !== '' && $rule['template'] !== null ? $rule['template'] : self::defaultTemplate($rule['rule_type']), $vars);
                $title = mb_substr($body, 0, 40);
                $res = self::send($tid, $title, $body, isset($ctx['link']) ? $ctx['link'] : '', $rule['channels']);
                self::log($rule, isset($ctx['period_id']) ? $ctx['period_id'] : 0, $tid, $rule['channels'], $res['ok'] ? 'ok' : 'fail', $res['msg']);
                if ($res['ok']) { $sent++; }
            }
        }
        return $sent;
    }

    /** 通知范围判定：全公司 / 指定部门（含下级）/ 指定人员 */
    public static function inScope(array $rule, $userId, $deptId = null)
    {
        $type = isset($rule['scope_type']) ? (string) $rule['scope_type'] : 'all';
        $userId = (int) $userId;
        if ($type === '' || $type === 'all') {
            return true;
        }
        if ($type === 'user') {
            $ids = array_filter(array_map('intval', explode(',', (string) $rule['scope_user_ids'])));
            if (!$ids) {
                return true;
            }
            return in_array($userId, $ids, true);
        }
        if ($type === 'dept') {
            $ids = array_filter(array_map('intval', explode(',', (string) $rule['scope_dept_ids'])));
            if (!$ids) {
                return true;
            }
            if ($deptId === null) {
                $deptId = (int) Db::value('SELECT dept_id FROM sys_users WHERE id = ?', [$userId]);
            }
            foreach ($ids as $id) {
                if (in_array((int) $deptId, OrgService::deptAndChildren((int) $id), true)) {
                    return true;
                }
            }
            return false;
        }
        return true;
    }

    /** 范围的可读描述 */
    public static function scopeLabel(array $rule)
    {
        $type = isset($rule['scope_type']) ? (string) $rule['scope_type'] : 'all';
        if ($type === 'dept') {
            $ids = array_filter(array_map('intval', explode(',', (string) $rule['scope_dept_ids'])));
            if (!$ids) {
                return '全公司';
            }
            $names = [];
            foreach ($ids as $id) {
                $names[] = OrgService::deptName($id);
            }
            return '部门：' . implode('、', array_slice($names, 0, 3)) . (count($names) > 3 ? ' 等 ' . count($names) . ' 个' : '');
        }
        if ($type === 'user') {
            $ids = array_filter(array_map('intval', explode(',', (string) $rule['scope_user_ids'])));
            if (!$ids) {
                return '全公司';
            }
            $names = [];
            foreach (array_slice($ids, 0, 3) as $id) {
                $names[] = OrgService::userName($id);
            }
            return '人员：' . implode('、', $names) . (count($ids) > 3 ? ' 等 ' . count($ids) . ' 人' : '');
        }
        return '全公司';
    }

    /** 规则对应的收件人 */
    public static function resolveTargets($rule, array $ctx)
    {
        $target = isset($rule['target']) ? $rule['target'] : 'missing';
        if ($target === 'owner') {
            return isset($ctx['owner_id']) ? [(int) $ctx['owner_id']] : [];
        }
        if ($target === 'manager') {
            $mgr = isset($ctx['manager_id']) ? (int) $ctx['manager_id'] : 0;
            if (!$mgr && !empty($ctx['owner_id'])) {
                $mgr = (int) Db::value('SELECT manager_id FROM sys_users WHERE id = ?', [(int) $ctx['owner_id']]);
            }
            return $mgr > 0 ? [$mgr] : [];
        }
        // missing：未提交的人
        return isset($ctx['user_ids']) ? array_map('intval', $ctx['user_ids']) : [];
    }

    /** 计算规则在本周期的触发时刻（Y-m-d H:i:s），返回 null 表示本周期不触发 */
    public static function fireAt($rule, array $period)
    {
        $start = strtotime($period['start_date'] . ' 00:00:00');
        $end   = strtotime($period['end_date'] . ' 23:59:59');
        $day = (int) $rule['trigger_day'];
        if ($day >= 1 && $day <= 7) {
            $t = $start + ($day - 1) * 86400;
            $time = $rule['trigger_time'] !== '' ? $rule['trigger_time'] : '15:00';
            $ts = strtotime(date('Y-m-d', $t) . ' ' . $time . ':00');
            if ($ts < $start || $ts > $end) {
                return null;
            }
            return $ts;
        }
        // 截止前 N 小时
        $offset = (int) $rule['offset_hours'];
        if ($offset <= 0) {
            return null;
        }
        $deadline = !empty($period['deadline_at']) ? strtotime($period['deadline_at']) : $end;
        return $deadline - $offset * 3600;
    }

    /** 构建公司汇总（供每周汇总消息使用） */
    public static function buildSummary($periodId, $typeId, array $scopeDepts = null)
    {
        if ($scopeDepts === null) {
            $scopeDepts = OrgService::allDeptIds();
        }
        $missing = [];
        $submitted = 0;
        $total = 0;
        foreach (ReportService::missingUsers((int) $periodId, $scopeDepts) as $m) {
            $total++;
            if (in_array($m['report_status'], ['submitted', 'approved', 'archived'], true)) {
                $submitted++;
            } else {
                $missing[] = $m;
            }
        }
        $rate = $total > 0 ? round($submitted * 100 / $total) . '%' : '-'
        ;
        // 指标卡（只列有数据的）
        $metricLines = [];
        foreach (MetricService::metrics() as $mt) {
            $r = MetricService::compute($mt, (int) $periodId, $scopeDepts);
            if ((int) $r['rows'] <= 0) { continue; }
            if ($r['rows'] === 1 && $r['value'] !== null) {
                $metricLines[] = $mt['name'] . ' ' . metric_format($r['value'], $mt) . $mt['unit'];
            } else {
                $metricLines[] = $mt['name'] . '（' . $r['rows'] . ' 人填报）';
            }
        }
        return [
            'total' => $total,
            'submitted' => $submitted,
            'missing' => $missing,
            'rate' => $rate,
            'metrics' => implode('；', $metricLines),
        ];
    }

    /** 定时任务：检查所有「未提交提醒」「每周汇总」规则，到点就发（自动去重） */
    public static function runScheduled($now = null, $dryRun = false)
    {
        $now = $now === null ? time() : (int) $now;
        $report = [];
        $sent = 0;
        foreach (self::rules(true) as $rule) {
            // ========== 每周汇总：给领导发一条公司整体汇总 ==========
            if ($rule['rule_type'] === 'weekly_summary') {
                $types = (int) $rule['type_id'] > 0
                    ? [Db::one('SELECT * FROM report_types WHERE id = ?', [(int) $rule['type_id']])]
                    : Db::all('SELECT * FROM report_types WHERE enabled = 1');
                foreach ($types as $type) {
                    if (!$type) { continue; }
                    $period = PeriodService::findPeriodByDate((int) $type['id'], date('Y-m-d', $now));
                    if (!$period) { continue; }
                    $fireAt = self::fireAt($rule, $period);
                    if ($fireAt === null || $now < $fireAt) { continue; }
                    if ($now > strtotime($period['end_date'] . ' 23:59:59') + 86400) { continue; }
                    // 汇总范围
                    $scopeDepts = null;
                    if (isset($rule['scope_type']) && $rule['scope_type'] === 'dept' && !empty($rule['scope_dept_ids'])) {
                        $scopeDepts = [];
                        foreach (array_filter(array_map('intval', explode(',', (string) $rule['scope_dept_ids']))) as $did) {
                            foreach (OrgService::deptAndChildren((int) $did) as $x) { $scopeDepts[] = (int) $x; }
                        }
                    }
                    $sum = self::buildSummary((int) $period['id'], (int) $type['id'], $scopeDepts);
                    $link = abs_url('report', 'company', ['period_id' => (int) $period['id']]);
                    $names = [];
                    foreach (array_slice($sum['missing'], 0, 10) as $m) { $names[] = $m['name']; }
                    if (count($sum['missing']) > 10) { $names[] = '…共 ' . count($sum['missing']) . ' 人未交'; }
                    $vars = [
                        '周期'     => $period['name'],
                        '应交'     => (string) $sum['total'],
                        '已交'     => (string) $sum['submitted'],
                        '完成率'   => $sum['rate'],
                        '未交人数' => (string) count($sum['missing']),
                        '未交名单' => $names ? implode('、', $names) : '全部已交 👍',
                        '指标'     => $sum['metrics'] !== '' ? '指标：' . $sum['metrics'] : '',
                        '链接'     => $link,
                    ];
                    $body = self::render($rule['template'] !== '' && $rule['template'] !== null ? $rule['template'] : self::defaultTemplate('weekly_summary'), $vars);
                    $receivers = array_filter(array_map('intval', explode(',', (string) $rule['receiver_user_ids'])));
        // 按「收件角色」自动带上该角色下的在职人员
        $roleIds = array_filter(array_map('intval', explode(',', (string) (isset($rule['receiver_role_ids']) ? $rule['receiver_role_ids'] : ''))));
        if ($roleIds) {
            $in = implode(',', $roleIds);
            foreach (Db::all("SELECT DISTINCT u.id FROM sys_users u JOIN sys_user_roles ur ON ur.user_id = u.id WHERE ur.role_id IN ($in) AND u.status = 1") as $rx) {
                $receivers[] = (int) $rx['id'];
            }
            $receivers = array_values(array_unique(array_filter($receivers)));
        }
                    $line = ['rule' => $rule['name'], 'period' => $period['name'], 'count' => count($receivers), 'link' => $link, 'people' => []];
                    foreach ($receivers as $rid) {
                        if (self::alreadySent((int) $rule['id'], (int) $period['id'], (int) $rid)) {
                            $line['people'][] = OrgService::userName($rid) . '（已发过）';
                            continue;
                        }
                        if ($dryRun) { $line['people'][] = OrgService::userName($rid) . '（试算）'; continue; }
                        $res = self::send((int) $rid, mb_substr('【' . setting('company_name', '') . '】' . $period['name'] . ' 汇报汇总', 0, 40), $body, $link, $rule['channels']);
                        self::log($rule, (int) $period['id'], (int) $rid, $rule['channels'], $res['ok'] ? 'ok' : 'fail', $res['msg']);
                        $line['people'][] = OrgService::userName($rid) . ($res['ok'] ? '（已发送）' : '（失败）');
                        if ($res['ok']) { $sent++; }
                    }
                    $report[] = $line;
                }
                continue;
            }

            if ($rule['rule_type'] !== 'pending_reminder') {
                continue;
            }
            $types = (int) $rule['type_id'] > 0
                ? [Db::one('SELECT * FROM report_types WHERE id = ?', [(int) $rule['type_id']])]
                : Db::all('SELECT * FROM report_types WHERE enabled = 1');
            foreach ($types as $type) {
                if (!$type) {
                    continue;
                }
                $period = PeriodService::findPeriodByDate((int) $type['id'], date('Y-m-d', $now));
                if (!$period) {
                    continue;
                }
                $fireAt = self::fireAt($rule, $period);
                if ($fireAt === null || $now < $fireAt) {
                    continue;
                }
                if ($now > strtotime($period['end_date'] . ' 23:59:59') + 86400) {
                    continue; // 周期已过，不再补发
                }
                $missing = [];
                foreach (ReportService::missingUsers((int) $period['id']) as $m) {
                    if (!in_array($m['report_status'], ['submitted', 'approved', 'archived'], true)) {
                        // 只提醒规则范围内的人
                        if (!self::inScope($rule, (int) $m['id'], (int) $m['dept_id'])) {
                            continue;
                        }
                        $missing[] = $m;
                    }
                }
                $line = [
                    'rule'   => $rule['name'],
                    'period' => $period['name'],
                    'count'  => count($missing),
                    'link'   => abs_url('report', 'fill', ['period_id' => (int) $period['id']]),
                    'people' => [],
                ];
                foreach ($missing as $m) {
                    $uid = (int) $m['id'];
                    if (self::alreadySent((int) $rule['id'], (int) $period['id'], $uid)) {
                        $line['people'][] = $m['name'] . '（已提醒过）';
                        continue;
                    }
                    $vars = [
                        '姓名'     => $m['name'],
                        '周期'     => $period['name'],
                        '截止时间' => !empty($period['deadline_at']) ? date('m月d日 H:i', strtotime($period['deadline_at'])) : $period['end_date'],
                        '链接'     => $line['link'],
                        '部门'     => isset($m['dept_name']) ? $m['dept_name'] : '',
                        '未提交人数' => (string) count($missing),
                    ];
                    $body = self::render($rule['template'] !== '' && $rule['template'] !== null ? $rule['template'] : self::defaultTemplate('pending_reminder'), $vars);
                    if ($dryRun) {
                        $line['people'][] = $m['name'] . '（试算，未发送）';
                        continue;
                    }
                    $res = self::send($uid, mb_substr($body, 0, 40), $body, $line['link'], $rule['channels']);
                    self::log($rule, (int) $period['id'], $uid, $rule['channels'], $res['ok'] ? 'ok' : 'fail', $res['msg']);
                    $line['people'][] = $m['name'] . ($res['ok'] ? '（已发送）' : '（失败：' . $res['msg'] . '）');
                    if ($res['ok']) { $sent++; }
                }
                $report[] = $line;
            }
        }
        return ['sent' => $sent, 'details' => $report, 'time' => date('Y-m-d H:i:s', $now), 'dry' => (bool) $dryRun];
    }

    /** 首次使用时写入两条默认规则 */
    public static function seedDefaults()
    {
        if ((int) Db::value('SELECT COUNT(*) FROM notify_rules') > 0) {
            return 0;
        }
        $weeklyId = (int) Db::value("SELECT id FROM report_types WHERE code = 'weekly' LIMIT 1");
        $n = 0;
        self::save([
            'name' => '周五 15:00 未提交提醒',
            'rule_type' => 'pending_reminder',
            'type_id' => $weeklyId,
            'trigger_day' => 5,
            'trigger_time' => '15:00',
            'target' => 'missing',
            'channels' => 'feishu,site',
            'template' => self::defaultTemplate('pending_reminder'),
            'enabled' => 1,
        ]);
        $n++;
        self::save([
            'name' => '下属提交后通知上级',
            'rule_type' => 'submit_notice',
            'type_id' => 0,
            'trigger_day' => 0,
            'trigger_time' => '09:00',
            'target' => 'manager',
            'channels' => 'feishu,site',
            'template' => self::defaultTemplate('submit_notice'),
            'enabled' => 1,
        ]);
        $n++;
        return $n;
    }

    public static function cronKey()
    {
        $key = setting('cron_key', '');
        if ($key === '') {
            $key = bin2hex(random_bytes(12));
            \App\Core\Settings::set('cron_key', $key);
        }
        return $key;
    }

    public static function cronUrl()
    {
        return site_base_url() . '/cron.php?key=' . self::cronKey();
    }
}