<?php
namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Db;
use App\Core\Logger;
use App\Services\FormService;
use App\Services\PeriodService;
use App\Services\ReportService;

class ReportController extends Controller
{
    /** 我的报告 */
    public function index()
    {
        $this->needLogin();
        $this->view('report/index', [
            'title'  => '我的报告',
            'rows'   => ReportService::listForUser(Auth::id(), 30),
            'active' => 'report',
        ]);
    }

    /** 填报 */
    public function fill()
    {
        $this->needLogin();
        $user = $this->user;
        $typeCode = $this->str('type', 'weekly');
        $type = PeriodService::typeByCode($typeCode);
        if (!$type || (int) $type['enabled'] !== 1) {
            $type = PeriodService::typeByCode('weekly');
        }
        if (!$type) {
            flash('error', '周报类型未配置');
            $this->redirect(url('home', 'index'));
        }
        $periodId = $this->int('period_id');
        $period = null;
        if ($periodId) {
            $period = Db::one('SELECT * FROM periods WHERE id = ? AND type_id = ?', [$periodId, (int) $type['id']]);
        }
        if (!$period) {
            $today = date('Y-m-d');
            $period = PeriodService::findPeriodByDate($type['id'], $today);
            if (!$period) {
                $period = Db::one('SELECT * FROM periods WHERE type_id = ? AND end_date >= ? ORDER BY start_date ASC LIMIT 1', [$type['id'], $today]);
            }
        }
        if (!$period) {
            $this->view('report/empty', ['title' => '填写汇报', 'active' => 'fill'], 'layouts/main');
            return;
        }

        $report = ReportService::getOrCreate($user['id'], (int) $type['id'], (int) $period['id']);
        $this->renderFill($type, $period, $report, $user, url('report', 'save'), false);
    }

    /** 把填报页渲染出来（本人填报 / 上级代改共用） */
    private function renderFill(array $type, array $period, array $report, array $owner, $formAction, $asManager)
    {
        $tpl = FormService::template($report['template_id']);
        $fields = $tpl ? FormService::fieldTree($tpl['id']) : [];
        $values = ReportService::values($report);
        $entries = ReportService::entries($report['id']);
        $works = ReportService::worksFor($owner['dept_id'], $owner['level_id'], (int) $type['id']);
        $periodList = Db::all(
            'SELECT * FROM periods WHERE type_id = ? AND start_date >= DATE_SUB(?, INTERVAL 60 DAY) AND start_date <= DATE_ADD(?, INTERVAL 30 DAY) ORDER BY start_date DESC',
            [(int) $type['id'], $period['start_date'], $period['start_date']]
        );
        $this->view('report/fill', [
            'title'      => $asManager ? '修改下级报告' : '填写' . $type['name'],
            'active'     => $asManager ? 'approval' : 'fill',
            'type'       => $type,
            'period'     => $period,
            'periodList' => $periodList,
            'report'     => $report,
            'fields'     => $fields,
            'values'     => $values,
            'entries'    => $entries,
            'works'      => $works,
            'workTree'   => ReportService::workTree($owner['dept_id'], $owner['level_id'], (int) $type['id'], (int) $owner['id']),
            'lockedFields' => \App\Services\MetricService::fillableMap(),
            'readonly'   => false,
            'types'      => Db::all('SELECT * FROM report_types WHERE enabled = 1 ORDER BY sort_no'),
            'formAction' => $formAction,
            'asManager'  => $asManager,
            'owner'      => $owner,
            'operator'   => $this->user,
            'user'       => $asManager ? $owner : $this->user,
        ]);
    }

    /** 上级/管理员：修改下级报告 */
    public function edit()
    {
        $this->needLogin();
        $report = ReportService::report($this->int('id'));
        if (!$report) {
            flash('error', '报告不存在');
            $this->redirect(url('approval', 'index'));
        }
        if (!ReportService::canManage($report, Auth::id())) {
            http_response_code(403);
            echo '<p style="padding:40px;font-family:system-ui">你没有权限修改这份报告。</p>';
            exit;
        }
        if ((int) $report['user_id'] === Auth::id()) {
            $this->redirect(url('report', 'fill', ['period_id' => $report['period_id']]));
        }
        $type = Db::one('SELECT * FROM report_types WHERE id = ?', [(int) $report['type_id']]);
        $period = Db::one('SELECT * FROM periods WHERE id = ?', [(int) $report['period_id']]);
        $owner = Db::one('SELECT * FROM sys_users WHERE id = ?', [(int) $report['user_id']]);
        $this->renderFill($type, $period, $report, $owner, url('report', 'saveManaged'), true);
    }

    /** 上级代改：保存 / 保存并通过 / 保存并退回 */
    public function saveManaged()
    {
        $this->needLogin();
        if (!$this->isPost()) {
            $this->redirect(url('approval', 'index'));
        }
        $this->checkCsrf();
        $report = ReportService::report($this->int('report_id'));
        if (!$report || !ReportService::canManage($report, Auth::id())) {
            flash('error', '找不到这份报告或没有权限');
            $this->redirect(url('approval', 'index'));
        }
        $values = isset($_POST['values']) && is_array($_POST['values']) ? $_POST['values'] : [];
        $blocks = isset($_POST['blocks']) && is_array($_POST['blocks']) ? $_POST['blocks'] : [];
        ReportService::save($report, $values, $blocks, false, Auth::id(), true);
        $action = $this->str('action');
        if ($action === 'approve') {
            ReportService::approve((int) $report['id'], Auth::id(), $this->str('comment'));
            flash('success', '已修改并通过，内容已进入部门汇报');
            $this->redirect(url('approval', 'index'));
        }
        if ($action === 'reject') {
            $comment = $this->str('comment');
            if ($comment === '') {
                flash('error', '退回请写一句说明');
                $this->redirect(url('report', 'edit', ['id' => $report['id']]));
            }
            ReportService::reject((int) $report['id'], Auth::id(), $comment);
            flash('success', '已退回并通知了提交人');
            $this->redirect(url('approval', 'index'));
        }
        flash('success', '已保存修改（记录在案：谁改的、改了哪一行）');
        $this->redirect(url('report', 'edit', ['id' => $report['id']]));
    }

    /** 部门报告（把本部门所有人的内容汇成一份部门周报） */
    public function dept()
    {
        $this->needLogin();
        $type = PeriodService::typeByCode('weekly');
        $periodId = $this->int('period_id');
        $period = $periodId ? Db::one('SELECT * FROM periods WHERE id = ?', [$periodId]) : (PeriodService::latestFinished($type['id']) ?: PeriodService::findPeriodByDate($type['id'], date('Y-m-d')));
        if (!$period) {
            $this->view('report/empty', ['title' => '部门报告', 'active' => 'dept'], 'layouts/main');
            return;
        }
        $deptId = $this->int('dept_id');
        if (!$deptId) {
            $deptId = (int) $this->user['dept_id'];
        }
        // 可见范围：管理员/全公司权限 = 全部；其他人 = 数据范围 + 我负责的部门/公司（兼职自动合并）
        $canAll = \App\Core\Perms::has('report.view_all') || Auth::isAdmin();
        $visible = $canAll ? null : \App\Core\Perms::visibleDeptIds(Auth::id());
        if ($visible === null) {
            $visible = \App\Services\OrgService::allDeptIds();
        }
        if (!\App\Core\Perms::canViewDeptReport(Auth::id()) && !$canAll) {
            http_response_code(403);
            echo '<p style="padding:40px;font-family:system-ui">该页面需要管理员授权，或者你是部门/公司负责人、带下属的负责人。</p>';
            exit;
        }
        // 选中的部门必须在可见范围内
        if (!$deptId || !in_array($deptId, $visible, true)) {
            $own = (int) $this->user['dept_id'];
            $deptId = in_array($own, $visible, true) ? $own : (isset($visible[0]) ? (int) $visible[0] : 0);
        }
        $onlyApproved = (int) $this->int('only_approved') === 1;
        $scopeDepts = [];
        foreach (\App\Services\OrgService::deptAndChildren($deptId) as $sid) {
            if (in_array((int) $sid, $visible, true)) {
                $scopeDepts[] = (int) $sid;
            }
        }
        if (!$scopeDepts) {
            $scopeDepts = [$deptId];
        }
        $merged = ReportService::mergedForPeriod((int) $period['id'], $scopeDepts, $onlyApproved);
        $missing = ReportService::missingUsers((int) $period['id'], $scopeDepts);
        $this->view('report/dept', [
            'title'      => '部门报告',
            'active'     => 'dept',
            'type'       => $type,
            'period'     => $period,
            'deptId'     => $deptId,
            'deptName'   => dept_name($deptId),
            'merged'     => $merged,
            'onlyApproved' => $onlyApproved,
            'scalarFields' => [],
            'missing'    => $missing,
            'deptTree'   => array_values(array_filter(\App\Services\OrgService::deptTree(), function ($d) use ($visible) {
                return in_array((int) $d['id'], $visible, true);
            })),
            'periodList' => Db::all('SELECT * FROM periods WHERE type_id = ? ORDER BY start_date DESC LIMIT 24', [(int) $type['id']]),
            'companyName' => setting('company_name', setting('site_name', '周报系统')),
            'canManage'  => \App\Core\Perms::canManageReports(Auth::id()),
        ]);
    }

    /** 公司整体报告（各部门汇总成公司一份） */
    public function company()
    {
        $this->needLogin();
        $canAllCompany = \App\Core\Perms::has('report.view_all') || Auth::isAdmin();
        $myCompanyIds = $canAllCompany ? [] : \App\Core\Perms::managedCompanyIds(Auth::id());
        if (!$canAllCompany && !$myCompanyIds) {
            http_response_code(403);
            echo '<p style="padding:40px;font-family:system-ui">公司整体报告需要管理员授权，或者你是某家公司的负责人。</p>';
            exit;
        }
        $type = PeriodService::typeByCode('weekly');
        $periodId = $this->int('period_id');
        $period = $periodId ? Db::one('SELECT * FROM periods WHERE id = ?', [$periodId]) : (PeriodService::latestFinished($type['id']) ?: PeriodService::findPeriodByDate($type['id'], date('Y-m-d')));
        if (!$period) {
            $this->view('report/empty', ['title' => '公司整体报告', 'active' => 'company'], 'layouts/main');
            return;
        }
        $multi = setting('multi_company', '0') === '1';
        $companies = ReportService::companies();
        if (!$canAllCompany) {
            // 公司负责人：下拉里只列自己负责的公司
            $companies = array_values(array_filter($companies, function ($c) use ($myCompanyIds) {
                return in_array((int) $c['id'], $myCompanyIds, true);
            }));
        } else {
            // 管理员：多一个「全部」口径（把所有公司/部门都汇总进来，包括与集团并列的公司）
            array_unshift($companies, ['id' => 0, 'name' => '★ 全部（所有公司 + 所有部门）', 'node_type' => 'all', 'is_company' => 0]);
        }
        $companyId = $this->int('company_id');
        if (!$companyId || !in_array($companyId, array_map(function ($c) { return (int) $c['id']; }, $companies), true)) {
            // 默认进「我所属的公司」（管理员也优先自己公司；想看全部再手动选）
            $myCo = (int) $this->user['dept_id'] ? \App\Services\OrgService::companyOfDept((int) $this->user['dept_id']) : null;
            $myCoId = $myCo ? (int) $myCo['id'] : 0;
            $companyId = $companies ? (int) $companies[0]['id'] : 0;
            if ((int) $companyId === 0 && $myCoId && in_array($myCoId, array_map(function ($c) { return (int) $c['id']; }, $companies), true)) {
                $companyId = $myCoId;
            }
        }
        $onlyApproved = (int) $this->int('only_approved') === 1;
        // 多公司：按公司维度汇总；单公司：整家公司所有部门一起汇总
        if (!$canAllCompany) {
            // 公司负责人：只能看自己负责公司的部门
            $scopeDepts = ReportService::companyDeptIds($companyId);
        } elseif ((int) $companyId === 0) {
            // 全部口径
            $scopeDepts = \App\Services\OrgService::allDeptIds();
        } elseif ($multi && count($companies) > 1) {
            $scopeDepts = ReportService::companyDeptIds($companyId);
        } else {
            $scopeDepts = \App\Services\OrgService::allDeptIds();
        }
        $merged = ReportService::mergedForPeriod((int) $period['id'], $scopeDepts, $onlyApproved);
        $missing = ReportService::missingUsers((int) $period['id'], $scopeDepts);
        $unsubmitted = [];
        foreach ($missing as $m) {
            if (!in_array($m['report_status'], ['submitted', 'approved', 'archived'], true)) {
                $unsubmitted[] = $m;
            }
        }
        $this->view('report/company', [
            'title'        => '公司整体报告',
            'active'       => 'company',
            'type'         => $type,
            'period'       => $period,
            'merged'       => $merged,
            'missing'      => $unsubmitted,
            'companies'    => $companies,
            'companyId'    => $companyId,
            'multiCompany' => $multi && count($companies) > 1,
            'onlyApproved' => $onlyApproved,
            'scopeIsGroup' => (int) $companyId === 0 || (function () use ($companyId) {
                $n = Db::one('SELECT * FROM sys_departments WHERE id = ?', [(int) $companyId]);
                return $n && \App\Services\OrgService::nodeType($n) === 'group';
            })(),
            'scopeName'    => (int) $companyId === 0
                ? '全部（所有公司 + 所有部门）'
                : ((int) $companyId > 0 ? dept_name($companyId) : (setting('company_name', '') !== '' ? setting('company_name') : setting('site_name', '公司'))),
            'periodList'   => Db::all('SELECT * FROM periods WHERE type_id = ? ORDER BY start_date DESC LIMIT 24', [(int) $type['id']]),
            'companyName'  => setting('company_name', setting('site_name', '周报系统')),
        ]);
    }

    /** 部门报告（把本部门所有人的内容汇成一份部门周报） */
    public function save()
    {
        $this->needLogin();
        if (!$this->isPost()) {
            $this->redirect(url('report', 'index'));
        }
        $this->checkCsrf();
        $report = ReportService::report($this->int('report_id'));
        if (!$report || (int) $report['user_id'] !== Auth::id()) {
            flash('error', '找不到这份报告');
            $this->redirect(url('report', 'index'));
        }
        $submit = $this->str('action') === 'submit';
        $values = isset($_POST['values']) && is_array($_POST['values']) ? $_POST['values'] : [];
        $blocks = isset($_POST['blocks']) && is_array($_POST['blocks']) ? $_POST['blocks'] : [];

        if ($submit) {
            $errors = ReportService::validate((int) $report['template_id'], $values, $blocks, Auth::id());
            if ($errors) {
                flash('error', implode('；', array_slice($errors, 0, 5)));
                $this->redirect(url('report', 'fill', ['period_id' => $report['period_id']]));
            }
        }
        ReportService::save($report, $values, $blocks, $submit, Auth::id());
        if ($submit) {
            $fresh = ReportService::report($report['id']);
            flash('success', '已提交' . ((int) $fresh['is_late'] === 1 ? '（逾期提交，已标记）' : '') . '。提交后你仍然可以修改，修改会留痕。');
            $this->redirect(url('report', 'detail', ['id' => $report['id']]));
        }
        flash('success', '草稿已保存');
        $this->redirect(url('report', 'fill', ['period_id' => $report['period_id']]));
    }

    /** 管理员：删除任意一份报告（内容/版本/审批/留痕一起清掉） */
    public function remove()
    {
        $this->needLogin();
        if (!$this->isPost()) {
            $this->redirect(url('report', 'index'));
        }
        $this->checkCsrf();
        $id = $this->int('id');
        $report = ReportService::report($id);
        if (!$report) {
            flash('error', '报告不存在');
            $this->redirect(url('report', 'index'));
        }
        // 权限：管理员 / 有全公司权限 / 本人 / 上级 / 部门负责人（与「修改」一致）
        if (!ReportService::canManage($report, Auth::id())) {
            http_response_code(403);
            echo '<p style="padding:40px;font-family:system-ui">你没有权限删除这份报告。</p>';
            exit;
        }
        Db::delete('report_entries', 'report_id = ?', [$id]);
        Db::delete('report_versions', 'report_id = ?', [$id]);
        Db::delete('report_approvals', 'report_id = ?', [$id]);
        Db::delete('entry_logs', 'report_id = ?', [$id]);
        Db::delete('reports', 'id = ?', [$id]);
        \App\Core\Logger::audit('report_delete', 'report', $id, ['user' => (int) $report['user_id'], 'period' => (int) $report['period_id']]);
        flash('success', '已删除 ' . $report['user_name'] . ' 的「' . $report['period_name'] . '」报告');
        // 从哪来回哪去（部门报告/例会看板/我的报告）
        $back = safe_url($this->str('back'), url('report', 'index'));
        $this->redirect($back);
    }

    /** 查看 */
    public function detail()
    {
        $this->needLogin();
        $report = ReportService::report($this->int('id'));
        if (!$report) {
            flash('error', '报告不存在');
            $this->redirect(url('report', 'index'));
        }
        $mine = (int) $report['user_id'] === Auth::id();
        // 越权防护：只有本人 / 可管理此报告的人 / 有全公司权限 / 管理员能看
        $canView = $mine
            || ReportService::canManage($report, Auth::id())
            || \App\Core\Perms::has('report.view_all')
            || Auth::isAdmin()
            || (int) Db::value('SELECT manager_id FROM sys_users WHERE id = ?', [(int) $report['user_id']]) === Auth::id();
        if (!$canView) {
            http_response_code(403);
            echo '<p style="padding:40px;font-family:system-ui">你没有权限查看这份报告。</p>';
            exit;
        }
        $tpl = FormService::template($report['template_id']);
        $this->view('report/view', [
            'title'   => '报告详情',
            'active'  => 'report',
            'report'  => $report,
            'fields'  => $tpl ? FormService::fieldTree($tpl['id']) : [],
            'values'  => ReportService::values($report),
            'entries' => ReportService::entries($report['id']),
            'mine'    => $mine,
            'versions' => Db::all('SELECT * FROM report_versions WHERE report_id = ? ORDER BY version_no DESC', [$report['id']]),
        ]);
    }
}