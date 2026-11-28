<?php
namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Db;
use App\Services\FormService;
use App\Services\PeriodService;
use App\Services\ReportService;
use App\Services\RollupService;

class RollupController extends Controller
{
    private function periodAndReport()
    {
        $type = PeriodService::typeByCode('weekly');
        $periodId = $this->int('period_id');
        $period = $periodId ? Db::one('SELECT * FROM periods WHERE id = ?', [$periodId]) : null;
        if (!$period) {
            $today = date('Y-m-d');
            $period = PeriodService::findPeriodByDate($type['id'], $today);
            if (!$period) {
                $period = Db::one('SELECT * FROM periods WHERE type_id = ? AND end_date >= ? ORDER BY start_date ASC LIMIT 1', [$type['id'], $today]);
            }
        }
        if (!$period) {
            return [null, null, null];
        }
        $report = ReportService::getOrCreate(Auth::id(), (int) $type['id'], (int) $period['id']);
        return [$type, $period, $report];
    }

    public function index()
    {
        $this->needLogin();
        list($type, $period, $report) = $this->periodAndReport();
        if (!$period) {
            $this->view('report/empty', ['title' => '上级汇总台', 'active' => 'rollup'], 'layouts/main');
            return;
        }
        $tpl = FormService::template($report['template_id']);
        $fields = $tpl ? FormService::fieldTree($tpl['id']) : [];
        $blocks = [];
        foreach ($fields as $f) {
            if ($f['field_type'] === 'table') {
                $blocks[] = $f;
            }
        }
        $myEntries = ReportService::entries($report['id']);
        $pulled = RollupService::pulledSourceIds($report['id']);
        $subEntries = RollupService::subordinateEntries(Auth::id(), (int) $period['id']);

        // 待纳入（还没被我纳入的）
        $pending = [];
        foreach ($subEntries as $e) {
            if (!isset($pulled[(int) $e['id']])) {
                $pending[] = $e;
            }
        }

        $periodList = Db::all('SELECT * FROM periods WHERE type_id = ? AND start_date >= DATE_SUB(?, INTERVAL 60 DAY) AND start_date <= DATE_ADD(?, INTERVAL 30 DAY) ORDER BY start_date DESC', [(int) $type['id'], $period['start_date'], $period['start_date']]);

        $this->view('rollup/index', [
            'title'      => '上级汇总台',
            'active'     => 'rollup',
            'type'       => $type,
            'period'     => $period,
            'periodList' => $periodList,
            'report'     => $report,
            'fields'     => $fields,
            'blocks'     => $blocks,
            'values'     => ReportService::values($report),
            'myEntries'  => $myEntries,
            'subReports' => RollupService::subordinateReports(Auth::id(), (int) $period['id']),
            'subs'       => RollupService::subordinates(Auth::id()),
            'pending'    => $pending,
            'pulled'     => $pulled,
            'tpl'        => $tpl,
            'workTree'   => ReportService::workTree((int) $this->user['dept_id'], (int) $this->user['level_id'], (int) $type['id'], Auth::id()),
            'lockedFields' => \App\Services\MetricService::fillableMap(),
        ]);
    }

    public function pullAll()
    {
        $this->needLogin();
        $this->checkCsrf();
        list($type, $period, $report) = $this->periodAndReport();
        if (!$period) {
            $this->redirect(url('rollup', 'index'));
        }
        $n = RollupService::pullAll($report, Auth::id(), (int) $period['id'], Auth::id());
        flash('success', $n > 0 ? '已纳入 ' . $n . ' 条下级工作内容（已按工作大项自动排序，可手动↑↓调整）' : '没有新的下级内容需要纳入');
        $this->redirect(url('rollup', 'index', ['period_id' => $period['id'], 'autosort' => 1]));
    }

    public function pullOne()
    {
        $this->needLogin();
        $this->checkCsrf();
        list($type, $period, $report) = $this->periodAndReport();
        $entry = Db::one('SELECT e.*, r.user_id AS owner_id, r.id AS rid FROM report_entries e JOIN reports r ON r.id = e.report_id WHERE e.id = ?', [$this->int('entry_id')]);
        if (!$period || !$entry) {
            flash('error', '条目不存在');
            $this->redirect(url('rollup', 'index'));
        }
        // 只能纳入直属下级的条目
        $subIds = [];
        foreach (RollupService::subordinates(Auth::id()) as $s) {
            $subIds[] = (int) $s['id'];
        }
        if (!in_array((int) $entry['owner_id'], $subIds, true)) {
            flash('error', '只能纳入直属下级的内容');
            $this->redirect(url('rollup', 'index', ['period_id' => $period['id']]));
        }
        RollupService::pullEntry($report, ['id' => $entry['id'], 'block_type' => $entry['block_type'], 'report_id' => $entry['rid'], 'field_values_json' => $entry['field_values_json']], Auth::id());
        flash('success', '已纳入该条内容（已按工作大项自动排序，可手动↑↓调整）');
        $this->redirect(url('rollup', 'index', ['period_id' => $period['id'], 'autosort' => 1]));
    }

    public function addEntry()
    {
        $this->needLogin();
        $this->checkCsrf();
        list($type, $period, $report) = $this->periodAndReport();
        $values = isset($_POST['values']) && is_array($_POST['values']) ? $_POST['values'] : [];
        $values = array_filter($values, function ($v) {
            return is_string($v) ? trim($v) !== '' : ($v !== null && $v !== '');
        });
        if (!$period || !$values) {
            flash('error', '请先填写内容');
            $this->redirect(url('rollup', 'index', ['period_id' => $period ? $period['id'] : 0]));
        }
        RollupService::addEntry($report, $this->str('block_type', 'block_done'), $values, Auth::id());
        flash('success', '已添加一条');
        $this->redirect(url('rollup', 'index', ['period_id' => $period['id']]));
    }

    /** 整页保存汇总（和填写页一样的交互） */
    public function saveAll()
    {
        $this->needLogin();
        $this->checkCsrf();
        list($type, $period, $report) = $this->periodAndReport();
        if (!$period) {
            $this->redirect(url('rollup', 'index'));
        }
        $blocks = isset($_POST['blocks']) && is_array($_POST['blocks']) ? $_POST['blocks'] : [];
        $values = isset($_POST['values']) && is_array($_POST['values']) ? $_POST['values'] : [];
        $isSubmit = $this->str('action') === 'submit';

        $existing = [];
        foreach (Db::all('SELECT id, block_type FROM report_entries WHERE report_id = ?', [(int) $report['id']]) as $r) {
            $existing[(int) $r['id']] = $r['block_type'];
        }
        $kept = [];
        foreach ($blocks as $blockKey => $rows) {
            if (!is_array($rows)) {
                continue;
            }
            $sort = 0;
            foreach ($rows as $key => $row) {
                $clean = [];
                foreach ((array) $row as $k => $v) {
                    if (is_string($v)) { $v = trim($v); }
                    if ($v === '' || $v === null) { continue; }
                    $clean[$k] = $v;
                }
                if (!$clean) {
                    continue;
                }
                $sort++;
                if (is_numeric($key) && isset($existing[(int) $key])) {
                    RollupService::updateEntry((int) $key, $clean, Auth::id());
                    Db::update('report_entries', ['sort_no' => $sort], 'id = ?', [(int) $key]);
                    $kept[] = (int) $key;
                } else {
                    $kept[] = (int) RollupService::addEntry($report, $blockKey, $clean, Auth::id());
                }
            }
        }
        foreach ($existing as $id => $bt) {
            if (!in_array((int) $id, $kept, true)) {
                RollupService::deleteEntry((int) $id, Auth::id());
            }
        }
        if ($values) {
            Db::update('reports', ['values_json' => json_encode($values, JSON_UNESCAPED_UNICODE)], 'id = ?', [(int) $report['id']]);
        }
        if ($isSubmit) {
            $entryCount = Db::count('report_entries', 'report_id = ?', [(int) $report['id']]);
            if ($entryCount === 0) {
                flash('error', '这份汇总还是空的：先「纳入下级内容」或自己添加几条');
                $this->redirect(url('rollup', 'index', ['period_id' => $period['id']]));
            }
            $late = RollupService::submit($report, $values, Auth::id());
            flash('success', '汇总报告已提交' . ($late ? '（逾期提交，已标记）' : '') . '，并推送给你的上级');
            $this->redirect(url('report', 'detail', ['id' => $report['id']]));
        }
        flash('success', '汇总已保存（你的修改会留痕）');
        $this->redirect(url('rollup', 'index', ['period_id' => $period['id']]));
    }

    public function updateEntry()
    {
        $this->needLogin();
        $this->checkCsrf();
        $entryId = $this->int('entry_id');
        $entry = Db::one('SELECT * FROM report_entries WHERE id = ?', [$entryId]);
        list($type, $period, $report) = $this->periodAndReport();
        if (!$entry || (int) $entry['report_id'] !== (int) $report['id']) {
            flash('error', '条目不存在');
            $this->redirect(url('rollup', 'index'));
        }
        $values = isset($_POST['values']) && is_array($_POST['values']) ? $_POST['values'] : [];
        RollupService::updateEntry($entryId, $values, Auth::id());
        flash('success', '已保存修改（留痕）');
        $this->redirect(url('rollup', 'index', ['period_id' => $period['id']]));
    }

    public function deleteEntry()
    {
        $this->needLogin();
        $this->checkCsrf();
        $entryId = $this->int('entry_id');
        $entry = Db::one('SELECT * FROM report_entries WHERE id = ?', [$entryId]);
        list($type, $period, $report) = $this->periodAndApply();
        if ($entry && (int) $entry['report_id'] === (int) $report['id']) {
            RollupService::deleteEntry($entryId, Auth::id());
            flash('success', '已从我的汇总里删除（原提交人的报告不受影响）');
        }
        $this->redirect(url('rollup', 'index', ['period_id' => $period ? $period['id'] : 0]));
    }

    private function periodAndApply()
    {
        return $this->periodAndReport();
    }

    public function submit()
    {
        $this->needLogin();
        $this->checkCsrf();
        list($type, $period, $report) = $this->periodAndReport();
        if (!$period) {
            $this->redirect(url('rollup', 'index'));
        }
        $entryCount = Db::count('report_entries', 'report_id = ?', [(int) $report['id']]);
        if ($entryCount === 0) {
            flash('error', '这份汇总还是空的：先「纳入下级内容」或自己添加几条');
            $this->redirect(url('rollup', 'index', ['period_id' => $period['id']]));
        }
        $values = isset($_POST['values']) && is_array($_POST['values']) ? $_POST['values'] : [];
        $late = RollupService::submit($report, $values, Auth::id());
        flash('success', '汇总报告已提交' . ($late ? '（逾期提交，已标记）' : '') . '，并推送给你的上级');
        $this->redirect(url('report', 'detail', ['id' => $report['id']]));
    }

    /** 催办 */
    public function remind()
    {
        $this->needLogin();
        $this->checkCsrf();
        list($type, $period, $report) = $this->periodAndReport();
        $userId = $this->int('user_id');
        $user = Db::one('SELECT * FROM sys_users WHERE id = ? AND manager_id = ?', [$userId, Auth::id()]);
        if (!$period || !$user) {
            flash('error', '只能催办自己的直属下级');
            $this->redirect(url('rollup', 'index'));
        }
        Db::insert('notifications', [
            'user_id' => (int) $userId,
            'ntype'   => 'remind',
            'title'   => '请提交' . $period['name'] . '周报',
            'content' => '你的上级 ' . $this->user['name'] . ' 提醒你尽快提交，截止时间 ' . $period['deadline'] . '。',
            'link'    => url('report', 'fill', ['period_id' => $period['id']]),
        ]);
        if (\App\Services\FeishuService::enabled() && !empty($user['feishu_open_id'])) {
            \App\Services\FeishuService::sendText($user['feishu_open_id'], '【' . setting('company_name', setting('site_name', '周报系统')) . '】' . $period['name'] . '周报还没提交，截止 ' . $period['deadline'] . '。请及时填写：' . abs_url('report', 'fill', ['period_id' => $period['id']]));
        }
        flash('success', '已提醒 ' . $user['name']);
        $this->redirect(url('rollup', 'index', ['period_id' => $period['id']]));
    }
}
