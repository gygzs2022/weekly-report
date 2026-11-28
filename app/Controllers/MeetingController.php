<?php
namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Db;
use App\Core\Perms;
use App\Services\MetricService;
use App\Services\OrgService;
use App\Services\PeriodService;
use App\Services\ReportService;

/**
 * 例会模式：一屏一个部门，大字展示，方向键切换，可全屏/打印
 */
class MeetingController extends Controller
{
    public function index()
    {
        $this->needLogin();
        if (!Perms::canViewMeeting(Auth::id())) {
            http_response_code(403);
            echo '<p style="padding:40px;font-family:system-ui">例会看板需要管理员授权，或者你是部门/公司负责人。</p>';
            exit;
        }

        $type = PeriodService::typeByCode('weekly');
        $periodId = $this->int('period_id');
        $period = $periodId ? Db::one('SELECT * FROM periods WHERE id = ?', [$periodId]) : (PeriodService::latestFinished($type['id']) ?: PeriodService::findPeriodByDate($type['id'], date('Y-m-d')));
        if (!$period) {
            $this->view('report/empty', ['title' => '例会模式', 'active' => 'meeting'], 'layouts/main');
            return;
        }
        // 例会选项卡只列具体部门，不显示公司/集团这一层
        OrgService::ensureTypeColumn();
        $depts = [];   // 稍后按「当前口径」的下一级生成 Tab

        // 多公司：顶部提供公司选择，部门只列这家公司的（口径按权限过滤：负责人只看自己负责的）
        $companiesAll = ReportService::companies();
        $companies = ReportService::visibleCompanies(Auth::id());
        $hasAll = \App\Core\Perms::hasFor(Auth::id(), 'report.view_all') || Auth::isAdmin();
        // 没有公司归属又不是管理员 → 不给公司选择器（避免看到别家公司）
        if (!$companies && $hasAll) {
            $companies = $companiesAll;
        }
        if ($hasAll && $companies) {
            // 管理员：多一个「全部」口径
            array_unshift($companies, ['id' => 0, 'name' => '★ 全部（所有公司 + 所有部门）', 'node_type' => 'all', 'is_company' => 0]);
        }
        $multiCompany = setting('multi_company', '0') === '1' && count($companiesAll) > 1;
        $companyId = $this->int('company_id');
        $companyIds = [];
        foreach ($companies as $c) { $companyIds[] = (int) $c['id']; }
        if (!$companyId || !in_array($companyId, $companyIds, true)) {
            // 默认进入「我所属的公司」（管理员也优先自己公司，而不是「全部」）
            $myCompanyId = 0;
            $myDept = (int) $this->user['dept_id'];
            if ($myDept) {
                $co = \App\Services\OrgService::companyOfDept($myDept);
                if ($co) { $myCompanyId = (int) $co['id']; }
            }
            if ($myCompanyId && in_array($myCompanyId, $companyIds, true)) {
                $companyId = $myCompanyId;
            } else {
                $companyId = $companies ? (int) $companies[0]['id'] : 0;
                // 避免默认停在「全部」(id=0) 那一项
                if ((int) $companyId === 0 && count($companies) > 1) { $companyId = (int) $companies[1]['id']; }
            }
        }
        $companyScope = [];
        if ($multiCompany && (int) $companyId === 0) {
            $companyScope = \App\Services\OrgService::allDeptIds();
        } elseif ($multiCompany && $companyId) {
            $companyScope = ReportService::companyDeptIds($companyId);
            $depts = array_values(array_filter($depts, function ($d) use ($companyScope) {
                return in_array((int) $d['id'], $companyScope, true);
            }));
            // 公司下面没有子部门时，直接以这家公司本身作为一个选项（否则会退化成看全公司）
            if (!$depts && in_array((int) $companyId, $companyScope, true)) {
                $companyRow = Db::one('SELECT * FROM sys_departments WHERE id = ?', [(int) $companyId]);
                if ($companyRow) {
                    $depts = [$companyRow];
                }
            }
        }
        $deptStats = [];
        $statSql = "SELECT u.dept_id, COUNT(*) AS n FROM reports r JOIN sys_users u ON u.id = r.user_id
                    WHERE r.period_id = ? AND r.status IN ('submitted', 'approved', 'archived')";
        $statParams = [(int) $period['id']];
        if (!empty($companyScope)) {
            $statSql .= ' AND u.dept_id IN (' . implode(',', array_map('intval', $companyScope)) . ')';
        }
        $statSql .= ' GROUP BY u.dept_id';
        foreach (Db::all($statSql, $statParams) as $row) {
            $deptStats[(int) $row['dept_id']] = (int) $row['n'];
        }
        // 生成 Tab：当前口径的「下一级」节点（选全部→顶级集团/公司；选集团→子公司+直属部门；选公司→部门）
        if ((int) $companyId <= 0) {
            $depts = Db::all('SELECT * FROM sys_departments WHERE status = 1 AND parent_id = 0 ORDER BY sort_no, id');
        } else {
            $depts = Db::all('SELECT * FROM sys_departments WHERE status = 1 AND parent_id = ? ORDER BY sort_no, id', [(int) $companyId]);
            if (!$depts) {
                $self = Db::one('SELECT * FROM sys_departments WHERE id = ?', [(int) $companyId]);
                $depts = $self ? [$self] : [];
            }
        }

        // 非管理员/无全公司权限的人，部门 Tab 只列他能看到的
        $canAll = \App\Core\Perms::hasFor(Auth::id(), 'report.view_all') || Auth::isAdmin();
        if (!$canAll) {
            $visible = \App\Core\Perms::visibleDeptIds(Auth::id());
            if ($visible !== null) {
                $depts = array_values(array_filter($depts, function ($d) use ($visible) {
                    return in_array((int) $d['id'], $visible, true);
                }));
            }
        }
        // 隐藏「本周没有任何数据」的 Tab，并把角标改成「整棵子树」的条数（集团/公司节点才准确）
        $nonEmpty = [];
        foreach ($depts as $d) {
            $sub = OrgService::deptAndChildren((int) $d['id']);
            $n = 0;
            if ($sub) {
                $n = (int) Db::value("SELECT COUNT(*) FROM reports r JOIN sys_users u ON u.id = r.user_id
                                      WHERE r.period_id = ? AND r.status IN ('submitted','approved','archived')
                                        AND u.dept_id IN (" . implode(',', array_map('intval', $sub)) . ')', [(int) $period['id']]);
            }
            $deptStats[(int) $d['id']] = $n;
            if ($n > 0) { $nonEmpty[] = $d; }
        }
        if ($nonEmpty) { $depts = $nonEmpty; }   // 全为空时保留原列表，避免页面空掉

        $deptId = $this->int('dept_id');
        $deptIds = [];
        foreach ($depts as $d) { $deptIds[] = (int) $d['id']; }
        if (!$deptId || !in_array($deptId, $deptIds, true)) {
            $deptId = $depts ? (int) $depts[0]['id'] : 0;
        }

        // 数据范围：本部门及下级；多公司时再和各公司范围取交集，绝不放宽到全公司
        $scopeDepts = $deptId > 0 ? OrgService::deptAndChildren($deptId) : [];
        if (!$scopeDepts && $companyScope) {
            $scopeDepts = $companyScope;
        }
        if (!$scopeDepts) {
            $scopeDepts = OrgService::allDeptIds();
        }
        if ($companyScope) {
            $scopeDepts = array_values(array_intersect($scopeDepts, $companyScope));
        }
        if (!$scopeDepts) {
            $scopeDepts = [0];
        }
        $merged = ReportService::mergedForPeriod((int) $period['id'], $scopeDepts);
        // 固定顺序：本周完成 → 计划外 → 下周计划；空的分块直接不显示
        $order = ['block_done' => 1, 'block_extra' => 2, 'block_next' => 3];
        uksort($merged, function ($a, $b) use ($order) {
            $oa = isset($order[$a]) ? $order[$a] : 9;
            $ob = isset($order[$b]) ? $order[$b] : 9;
            return $oa === $ob ? strcmp($a, $b) : ($oa < $ob ? -1 : 1);
        });
        foreach (array_keys($merged) as $k) {
            if (empty($merged[$k]['rows'])) {
                unset($merged[$k]);
            }
        }

        $metrics = [];
        foreach (MetricService::metrics() as $m) {
            $r = MetricService::compute($m, (int) $period['id'], $scopeDepts);
            // 没有数据、也没有人填的指标卡不显示
            if ((int) $r['rows'] <= 0 && (float) $r['value'] == 0.0) {
                continue;
            }
            $metrics[] = ['metric' => $m, 'value' => $r['value'], 'rows' => $r['rows'], 'items' => $r['items']];
        }

        $reportRows = ReportService::periodReports((int) $period['id'], $scopeDepts);
        $submittedCount = count($reportRows);
        $peopleCount = (int) Db::value('SELECT COUNT(*) FROM sys_users WHERE status = 1 AND dept_id IN (' . implode(',', array_map('intval', $scopeDepts)) . ')');
        $rowTotal = 0;
        foreach ($merged as $b) {
            $rowTotal += count($b['rows']);
        }

        $missingRows = ReportService::missingUsers((int) $period['id'], $scopeDepts);
        $missing = [];
        foreach ($missingRows as $m) {
            if (!in_array($m['report_status'], ['submitted', 'approved', 'archived'], true)) {
                $missing[] = $m;
            }
        }

        $this->view('meeting/index', [
            'title'      => '例会模式',
            'active'     => 'meeting',
            'type'       => $type,
            'period'     => $period,
            'periodList' => Db::all('SELECT * FROM periods WHERE type_id = ? ORDER BY start_date DESC LIMIT 24', [(int) $type['id']]),
            'depts'      => $depts,
            'deptId'     => $deptId,
            'deptName'   => OrgService::deptName($deptId),
            'merged'     => $merged,
            'metrics'    => $metrics,
            'missing'    => $missing,
            'submittedCount' => $submittedCount,
            'peopleCount'    => $peopleCount,
            'rowTotal'       => $rowTotal,
            'scopeCount'     => count($scopeDepts),
            'deptStats'      => $deptStats,
            'scopeIsGroupNode' => (function () use ($deptId, $companyId) {
                if ((int) $companyId === 0) { return true; }
                if ($deptId <= 0) { return false; }
                $n = Db::one('SELECT * FROM sys_departments WHERE id = ?', [(int) $deptId]);
                return $n && \App\Services\OrgService::nodeType($n) === 'group';
            })(),
            'scopeIsCompanyNode' => (function () use ($deptId) {
                if ($deptId <= 0) { return false; }
                $n = Db::one('SELECT * FROM sys_departments WHERE id = ?', [(int) $deptId]);
                return $n && \App\Services\OrgService::nodeType($n) !== 'dept';
            })(),
            'companies'      => $companies,
            'companyId'      => $companyId,
            'multiCompany'   => $multiCompany,
        ], 'layouts/meeting');
    }
}
