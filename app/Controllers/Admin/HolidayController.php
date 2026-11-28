<?php
namespace App\Controllers\Admin;

use App\Core\Controller;
use App\Core\Logger;
use App\Services\HolidayService;

class HolidayController extends Controller
{
    public function index()
    {
        $this->needAdmin();
        $year = $this->int('year', (int) date('Y'));
        $this->view('admin/holiday/index', [
            'title'    => '节假日日历',
            'active'   => 'holiday',
            'year'     => $year,
            'rows'     => HolidayService::all($year),
            'years'    => HolidayService::years(),
            'workdays' => HolidayService::workdayCount($year),
            'holidayCnt' => count(array_filter(HolidayService::all($year), function ($r) {
                return $r['day_type'] === 'holiday';
            })),
        ], 'layouts/admin');
    }

    public function save()
    {
        $this->needAdmin();
        if (!$this->isPost()) {
            $this->redirect(admin_url('holiday', 'index'));
        }
        $this->checkCsrf();
        $date = $this->str('holiday_date');
        $dayType = $this->str('day_type', 'holiday');
        $name = $this->str('name');
        if (!HolidayService::save($date, $dayType, $name)) {
            flash('error', '日期格式不正确，应为 2026-10-01');
        } else {
            Logger::audit('holiday_save', 'holiday', 0, ['date' => $date, 'type' => $dayType]);
            flash('success', '已保存：' . $date . '（' . ($dayType === 'workday' ? '调休上班' : '假期') . '）');
        }
        $this->redirect(admin_url('holiday', 'index', ['year' => (int) substr($date, 0, 4)]));
    }

    public function delete()
    {
        $this->needAdmin();
        if (!$this->isPost()) {
            $this->redirect(admin_url('holiday', 'index'));
        }
        $this->checkCsrf();
        $date = $this->str('holiday_date');
        HolidayService::delete($date);
        Logger::audit('holiday_delete', 'holiday', 0, ['date' => $date]);
        flash('success', '已删除：' . $date);
        $this->redirect(admin_url('holiday', 'index', ['year' => (int) substr($date, 0, 4)]));
    }

    /** 按时间范围批量添加（如 10-01 ~ 10-07 放假） */
    public function saveRange()
    {
        $this->needAdmin();
        if (!$this->isPost()) {
            $this->redirect(admin_url('holiday', 'index'));
        }
        $this->checkCsrf();
        $start = $this->str('start_date');
        $end = $this->str('end_date');
        $dayType = $this->str('day_type', 'holiday') === 'workday' ? 'workday' : 'holiday';
        $name = $this->str('name');
        $count = HolidayService::saveRange($start, $end, $dayType, $name);
        if ($count === 0) {
            flash('error', '日期格式不正确，应为 2026-10-01');
            $this->redirect(admin_url('holiday', 'index'));
        }
        Logger::audit('holiday_save_range', 'holiday', 0, ['start' => $start, 'end' => $end, 'type' => $dayType, 'days' => $count]);
        flash('success', '已保存 ' . $count . ' 天：' . $start . ($end !== '' && $end !== $start ? ' ~ ' . $end : '') . '（' . ($dayType === 'workday' ? '调休上班' : '法定节假日') . '）');
        $this->redirect(admin_url('holiday', 'index', ['year' => (int) substr($start, 0, 4)]));
    }

    /** 按时间范围删除 */
    public function deleteRange()
    {
        $this->needAdmin();
        if (!$this->isPost()) {
            $this->redirect(admin_url('holiday', 'index'));
        }
        $this->checkCsrf();
        $start = $this->str('start_date');
        $end = $this->str('end_date');
        $count = HolidayService::deleteRange($start, $end);
        Logger::audit('holiday_delete_range', 'holiday', 0, ['start' => $start, 'end' => $end, 'rows' => $count]);
        flash('success', '已删除 ' . $count . ' 条记录');
        $this->redirect(admin_url('holiday', 'index', ['year' => (int) substr($start, 0, 4)]));
    }

    /** 批量导入：每行「日期 类型 名称」 */
    public function import()
    {
        $this->needAdmin();
        if (!$this->isPost()) {
            $this->redirect(admin_url('holiday', 'index'));
        }
        $this->checkCsrf();
        $text = (string) $this->input('text', '');
        $result = HolidayService::bulkImport($text);
        $year = $this->int('year', (int) date('Y'));
        Logger::audit('holiday_import', 'holiday', 0, ['ok' => $result['ok'], 'errors' => count($result['errors'])]);
        if ($result['errors']) {
            flash('error', '已导入 ' . $result['ok'] . ' 条，有 ' . count($result['errors']) . ' 行有问题：' . implode('；', array_slice($result['errors'], 0, 3)));
        } else {
            flash('success', '已导入 ' . $result['ok'] . ' 条节假日/调休记录');
        }
        $this->redirect(admin_url('holiday', 'index', ['year' => $year]));
    }
}
