<?php
namespace App\Controllers\Admin;

use App\Core\Controller;
use App\Core\Db;
use App\Core\Logger;
use App\Services\HolidayService;
use App\Services\PeriodService;

class PeriodController extends Controller
{
    public function index()
    {
        $this->needAdmin();
        $types = PeriodService::types();
        $typeId = $this->int('type_id');
        if (!$typeId && $types) {
            $typeId = (int) $types[1]['id']; // 默认周报
        }
        $year = $this->int('year', (int) date('Y'));
        $periods = PeriodService::listPeriods($typeId, $year);

        $lookupDate = $this->str('lookup_date', date('Y-m-d'));
        $lookup = null;
        if ($lookupDate) {
            $lookup = PeriodService::findPeriodByDate($typeId, $lookupDate);
        }

        $stat = ['进行中' => 0, '未开始' => 0, '已截止' => 0];
        foreach ($periods as $p) {
            $stat[PeriodService::displayStatus($p)]++;
        }

        $this->view('admin/period/index', [
            'title'      => '报表类型与周期',
            'active'     => 'period',
            'types'      => $types,
            'typeId'     => $typeId,
            'year'       => $year,
            'periods'    => $periods,
            'lookupDate' => $lookupDate,
            'lookup'     => $lookup,
            'stat'       => $stat,
            'holidayCnt' => Db::count('holidays', 'year = ?', [$year]),
        ], 'layouts/admin');
    }

    public function saveType()
    {
        $this->needAdmin();
        if (!$this->isPost()) {
            $this->redirect(admin_url('period', 'index'));
        }
        $this->checkCsrf();
        $id = $this->int('id');
        $type = PeriodService::typeById($id);
        if (!$type) {
            flash('error', '报表类型不存在');
            $this->redirect(admin_url('period', 'index'));
        }
        $policy = $this->str('holiday_policy', 'last_workday');
        if (!in_array($policy, ['last_workday', 'keep', 'next_workday', 'post_holiday'], true)) {
            $policy = 'last_workday';
        }
        $time = $this->str('deadline_time', '23:59');
        if (!preg_match('/^([01][0-9]|2[0-3]):[0-5][0-9]$/', $time)) {
            $time = '23:59';
        }
        PeriodService::saveType($id, [
            'enabled'          => $this->int('enabled') ? 1 : 0,
            'deadline_weekday' => max(1, min(7, $this->int('deadline_weekday', 5))),
            'deadline_time'    => $time,
            'holiday_policy'   => $policy,
            'allow_late'       => $this->int('allow_late') ? 1 : 0,
            'allow_withdraw'   => $this->int('allow_withdraw') ? 1 : 0,
            'need_review'      => $this->int('need_review') ? 1 : 0,
        ]);
        Logger::audit('period_type_update', 'report_type', $id, ['policy' => $policy, 'time' => $time]);
        flash('success', $type['name'] . ' 的规则已保存');

        // 保存后按新规则重算该年未手工调整的周期截止时间
        if (!$this->int('no_regenerate')) {
            PeriodService::generate($id, $this->int('year', (int) date('Y')));
        }
        $this->redirect(admin_url('period', 'index', ['type_id' => $id, 'year' => $this->int('year', (int) date('Y'))]));
    }

    public function generate()
    {
        $this->needAdmin();
        if (!$this->isPost()) {
            $this->redirect(admin_url('period', 'index'));
        }
        $this->checkCsrf();
        $typeId = $this->int('type_id');
        $year = $this->int('year', (int) date('Y'));
        if ($year < 2000 || $year > 2100) {
            flash('error', '年份不合法');
            $this->redirect(admin_url('period', 'index'));
        }
        list($created, $updated) = PeriodService::generate($typeId, $year);
        Logger::audit('period_generate', 'period', $typeId, ['year' => $year, 'created' => $created, 'updated' => $updated]);
        flash('success', $year . ' 年周期生成完成：新增 ' . $created . ' 条，更新 ' . $updated . ' 条');
        $this->redirect(admin_url('period', 'index', ['type_id' => $typeId, 'year' => $year]));
    }

    public function updateDeadline()
    {
        $this->needAdmin();
        if (!$this->isPost()) {
            $this->redirect(admin_url('period', 'index'));
        }
        $this->checkCsrf();
        $id = $this->int('period_id');
        $period = Db::one('SELECT * FROM periods WHERE id = ?', [$id]);
        if (!$period) {
            flash('error', '周期不存在');
            $this->redirect(admin_url('period', 'index'));
        }
        $value = str_replace('T', ' ', $this->str('deadline'));
        if (strlen($value) === 16) {
            $value .= ':00';
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $value)) {
            flash('error', '截止时间格式不正确');
            $this->redirect(admin_url('period', 'index', ['type_id' => $period['type_id'], 'year' => $period['year']]));
        }
        Db::update('periods', ['deadline' => $value, 'is_manual_deadline' => 1], 'id = ?', [$id]);
        Logger::audit('period_deadline_update', 'period', $id, ['deadline' => $value]);
        flash('success', $period['name'] . ' 的截止时间已改为 ' . $value);
        $this->redirect(admin_url('period', 'index', ['type_id' => $period['type_id'], 'year' => $period['year']]));
    }

    public function resetDeadline()
    {
        $this->needAdmin();
        if (!$this->isPost()) {
            $this->redirect(admin_url('period', 'index'));
        }
        $this->checkCsrf();
        $id = $this->int('period_id');
        $period = Db::one('SELECT * FROM periods WHERE id = ?', [$id]);
        if (!$period) {
            flash('error', '周期不存在');
            $this->redirect(admin_url('period', 'index'));
        }
        $type = PeriodService::typeById($period['type_id']);
        $deadline = PeriodService::calcDeadline($type, $period['start_date'], $period['end_date']);
        Db::update('periods', ['deadline' => $deadline, 'is_manual_deadline' => 0], 'id = ?', [$id]);
        flash('success', $period['name'] . ' 已恢复为规则自动计算的截止时间：' . $deadline);
        $this->redirect(admin_url('period', 'index', ['type_id' => $period['type_id'], 'year' => $period['year']]));
    }
}
