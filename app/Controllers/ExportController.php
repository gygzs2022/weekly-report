<?php
namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Db;
use App\Core\Perms;
use App\Services\ExportService;
use App\Services\MetricService;
use App\Services\PeriodService;
use App\Services\ReportService;

class ExportController extends Controller
{
    private function period()
    {
        $type = PeriodService::typeByCode('weekly');
        $periodId = $this->int('period_id');
        $period = $periodId ? Db::one('SELECT * FROM periods WHERE id = ?', [$periodId]) : PeriodService::findPeriodByDate($type['id'], date('Y-m-d'));
        return [$type, $period];
    }

    /**
     * 导出范围：不信任 dept_id 参数，必须落在当前用户可见范围内，否则退回可见范围。
     * 返回 null = 全部（管理员/有全公司权限）。
     */
    private function deptScope()
    {
        $visible = Perms::visibleDeptIds(Auth::id());   // null = 全部
        $deptId = $this->int('dept_id');
        if ($deptId) {
            if ($visible === null || in_array($deptId, $visible, true)) {
                return [$deptId];
            }
            // 不在可见范围内：退回可见范围，避免跨部门越权
            return $visible;
        }
        return $visible;
    }

    /** 报告明细导出 */
    public function detail()
    {
        $this->needLogin();
        // 导出报告明细需要「看本部门报告 / 全公司 / 管理员」权限
        if (!Perms::has('report.view_dept') && !Perms::has('report.view_all') && !Perms::has('report.manage_dept') && !Auth::isAdmin()) {
            http_response_code(403);
            echo '无权导出';
            exit;
        }
        list($type, $period) = $this->period();
        if (!$period) {
            $this->redirect(url('home', 'index'));
        }
        ExportService::csv(
            $period['name'] . '报告明细',
            ExportService::detailHeaders(),
            ExportService::detailRows((int) $period['id'], $this->deptScope())
        );
    }

    /** 未交名单导出 */
    public function missing()
    {
        $this->needLogin();
        if (!Perms::has('monitor.view') && !Auth::isAdmin()) {
            http_response_code(403);
            echo '无权导出';
            exit;
        }
        list($type, $period) = $this->period();
        if (!$period) {
            $this->redirect(url('home', 'index'));
        }
        ExportService::csv(
            $period['name'] . '未交名单',
            ['部门', '姓名', '岗位', '级别', '状态'],
            ExportService::missingRows((int) $period['id'], $this->deptScope())
        );
    }

    /** 指标导出（按部门） */
    public function metrics()
    {
        $this->needLogin();
        Perms::require_('dashboard.view');
        list($type, $period) = $this->period();
        if (!$period) {
            $this->redirect(url('home', 'index'));
        }
        $metrics = MetricService::metrics();
        $scope = $this->deptScope();
        // 每行一个「部门 + 填报人 + 指标 + 填报值」，不做求和/平均
        $rows = [];
        foreach ($metrics as $m) {
            foreach (MetricService::values($m, (int) $period['id'], $scope) as $it) {
                $rows[] = [
                    $it['dept_name'],
                    $it['user_name'],
                    $m['name'],
                    $it['value'],
                    $m['unit'],
                    $it['submitted_at'],
                ];
            }
        }
        ExportService::csv($period['name'] . '指标填报明细', ['部门', '填报人', '指标', '填报值', '单位', '提交时间'], $rows);
    }
}
