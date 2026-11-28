<?php
namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Db;
use App\Core\Perms;
use App\Services\MetricService;
use App\Services\PeriodService;
use App\Services\ReportService;

class DashboardController extends Controller
{
    public function index()
    {
        $this->needLogin();
        Perms::require_('dashboard.view');

        $type = PeriodService::typeByCode('weekly');
        $periodId = $this->int('period_id');
        $period = $periodId ? Db::one('SELECT * FROM periods WHERE id = ?', [$periodId]) : PeriodService::findPeriodByDate($type['id'], date('Y-m-d'));
        if (!$period) {
            $this->view('report/empty', ['title' => '仪表盘', 'active' => 'dashboard'], 'layouts/main');
            return;
        }
        $scopeDeptIds = Perms::visibleDeptIds(Auth::id());
        $prevPeriodId = MetricService::previousPeriodId((int) $type['id'], (int) $period['id']);

        $cards = [];
        foreach (MetricService::metrics() as $m) {
            $items = MetricService::values($m, (int) $period['id'], $scopeDeptIds);
            $cards[] = [
                'metric' => $m,
                'value'  => count($items) === 1 ? $items[0]['value'] : (count($items) > 1 ? null : 0),
                'rows'   => count($items),
                'items'  => $items,
            ];
        }

        $rows = ReportService::missingUsers((int) $period['id'], $scopeDeptIds);
        $stat = ['total' => 0, 'submitted' => 0, 'missing' => 0];
        $deptProgress = [];
        foreach ($rows as $r) {
            $stat['total']++;
            $ok = $r['report_status'] === 'submitted';
            $stat[$ok ? 'submitted' : 'missing']++;
            $d = (int) $r['dept_id'];
            if (!isset($deptProgress[$d])) {
                $deptProgress[$d] = ['name' => $r['dept_name'] ?: '未分配部门', 'total' => 0, 'submitted' => 0];
            }
            $deptProgress[$d]['total']++;
            if ($ok) {
                $deptProgress[$d]['submitted']++;
            }
        }

        $this->view('dashboard/index', [
            'title'        => '仪表盘',
            'active'       => 'dashboard',
            'type'         => $type,
            'period'       => $period,
            'periodList'   => Db::all('SELECT * FROM periods WHERE type_id = ? ORDER BY start_date DESC LIMIT 24', [(int) $type['id']]),
            'cards'        => $cards,
            'stat'         => $stat,
            'deptProgress' => $deptProgress,
        ]);
    }
}
