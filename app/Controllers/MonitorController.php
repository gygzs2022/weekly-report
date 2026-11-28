<?php
namespace App\Controllers;

use App\Services\FeishuService;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\Db;
use App\Core\Perms;
use App\Services\OrgService;
use App\Services\PeriodService;
use App\Services\ReportService;

/**
 * 提交监控：谁交了、谁没交、一键催办
 */
class MonitorController extends Controller
{
    private function guard()
    {
        $this->needLogin();
        if (!Perms::has('monitor.view') && !Auth::isAdmin()) {
            http_response_code(403);
            echo '<!doctype html><html><head><meta charset="utf-8"><title>无权限</title></head><body style="font-family:system-ui;padding:60px;color:#334155">'
               . '<h2>403 无权访问</h2><p>提交监控需要管理员授权（权限点 monitor.view），请联系系统管理员开通。</p>'
               . '<p><a href="index.php?m=home&a=index">返回工作台</a></p></body></html>';
            exit;
        }
    }

    private function scopeDeptIds()
    {
        if (Auth::isAdmin() || Perms::has('report.view_all')) {
            return null;
        }
        return OrgService::deptAndChildren((int) $this->user['dept_id']);
    }

    public function index()
    {
        $this->guard();
        $type = PeriodService::typeByCode('weekly');
        $periodId = $this->int('period_id');
        $period = $periodId ? Db::one('SELECT * FROM periods WHERE id = ?', [$periodId]) : PeriodService::findPeriodByDate($type['id'], date('Y-m-d'));
        if (!$period) {
            $this->view('report/empty', ['title' => '提交监控', 'active' => 'monitor'], 'layouts/main');
            return;
        }
        $deptIds = $this->scopeDeptIds();
        $rows = ReportService::missingUsers((int) $period['id'], $deptIds);

        $stat = ['total' => 0, 'submitted' => 0, 'draft' => 0, 'none' => 0, 'late' => 0, 'pending' => 0];
        $byDept = [];
        foreach ($rows as $r) {
            $stat['total']++;
            $isSubmitted = in_array($r['report_status'], ['submitted', 'approved', 'archived'], true);
            $status = $isSubmitted ? 'submitted' : ($r['report_status'] === 'draft' ? 'draft' : 'none');
            if ($r['report_status'] === 'submitted') {
                $stat['pending'] = (isset($stat['pending']) ? $stat['pending'] : 0) + 1;
            }
            $stat[$status]++;
            if ($status === 'submitted' && (int) $r['is_late'] === 1) {
                $stat['late']++;
            }
            $deptId = (int) $r['dept_id'];
            if (!isset($byDept[$deptId])) {
                $byDept[$deptId] = ['name' => $r['dept_name'] ?: '未分配部门', 'total' => 0, 'submitted' => 0, 'missing' => []];
            }
            $byDept[$deptId]['total']++;
            if ($status === 'submitted') {
                $byDept[$deptId]['submitted']++;
            } else {
                $byDept[$deptId]['missing'][] = $r + ['_status' => $status];
            }
        }

        $this->view('monitor/index', [
            'title'      => '提交监控',
            'active'     => 'monitor',
            'type'       => $type,
            'period'     => $period,
            'periodList' => Db::all('SELECT * FROM periods WHERE type_id = ? ORDER BY start_date DESC LIMIT 24', [(int) $type['id']]),
            'stat'       => $stat,
            'byDept'     => $byDept,
            'rows'       => $rows,
        ]);
    }

    /** 催办一个人 */
    public function remind()
    {
        $this->guard();
        $this->checkCsrf();
        $userId = $this->int('user_id');
        $periodId = $this->int('period_id');
        $period = Db::one('SELECT * FROM periods WHERE id = ?', [$periodId]);
        $user = Db::one('SELECT * FROM sys_users WHERE id = ? AND need_report = 1 AND status = 1', [$userId]);
        if (!$period || !$user) {
            flash('error', '参数不正确');
            $this->redirect(url('monitor', 'index'));
        }
        $this->notify($user, $period);
        flash('success', '已提醒 ' . $user['name']);
        $this->redirect(url('monitor', 'index', ['period_id' => $periodId]));
    }

    /** 批量催办所有未交的人 */
    public function remindAll()
    {
        $this->guard();
        $this->checkCsrf();
        $periodId = $this->int('period_id');
        $period = Db::one('SELECT * FROM periods WHERE id = ?', [$periodId]);
        if (!$period) {
            $this->redirect(url('monitor', 'index'));
        }
        $rows = ReportService::missingUsers((int) $period['id'], $this->scopeDeptIds());
        $count = 0;
        foreach ($rows as $r) {
            if ($r['report_status'] === 'submitted') {
                continue;
            }
            $this->notify($r, $period);
            $count++;
        }
        flash('success', '已向 ' . $count . ' 人发送催办提醒');
        $this->redirect(url('monitor', 'index', ['period_id' => $periodId]));
    }

    private function notify(array $user, array $period)
    {
        Db::insert('notifications', [
            'user_id' => (int) $user['id'],
            'ntype'   => 'remind',
            'title'   => '请提交' . $period['name'] . '周报',
            'content' => '系统提醒：' . $period['name'] . '周报还未提交，截止时间 ' . $period['deadline'] . '。',
            'link'    => url('report', 'fill', ['period_id' => $period['id']]),
        ]);
        // 同时发飞书消息（如果启用了飞书并且这个人绑定了 open_id）
        if (FeishuService::enabled() && !empty($user['feishu_open_id'])) {
            FeishuService::sendText($user['feishu_open_id'], '【' . setting('company_name', setting('site_name', '周报系统')) . '】' . $period['name'] . '周报还没提交，截止 ' . $period['deadline'] . '。\n请点击填写：' . abs_url('report', 'fill', ['period_id' => $period['id']]));
        }
    }
}
