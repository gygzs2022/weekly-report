<?php
namespace App\Controllers\Admin;

use App\Core\Controller;
use App\Core\Db;
use App\Core\Logger;
use App\Services\MetricService;
use App\Services\OrgService;
use App\Services\PeriodService;

class MetricController extends Controller
{
    public function index()
    {
        $this->needAdmin();
        $editing = $this->int('id') ? MetricService::metric($this->int('id')) : null;
        // 列表里顺带显示当前值（用最近一个有数据的周）
        $period = Db::one("SELECT * FROM periods p WHERE p.type_id = 2 AND EXISTS(SELECT 1 FROM reports r WHERE r.period_id = p.id AND r.status IN ('submitted','approved','archived')) ORDER BY p.start_date DESC LIMIT 1");
        if (!$period) {
            $period = Db::one('SELECT * FROM periods WHERE type_id = 2 ORDER BY start_date DESC LIMIT 1');
        }
        $rows = MetricService::metrics(false);
        $current = [];
        if ($period) {
            foreach ($rows as $m) {
                $r = MetricService::compute($m, (int) $period['id']);
                $current[(int) $m['id']] = ['value' => $r['value'], 'rows' => $r['rows']];
            }
        }
        $this->view('admin/metric/index', [
            'period'    => $period,
            'current'   => $current,
            'title'     => '指标卡',
            'active'    => 'metric',
            'rows'      => $rows,
            'candidates'=> MetricService::candidateFields(),
            'types'     => PeriodService::types(),
            'deptTree'  => OrgService::deptTree(),
            'deptNested' => OrgService::deptNested(),
            'users'     => \App\Core\Db::all('SELECT u.id, u.name, d.name AS dept_name FROM sys_users u LEFT JOIN sys_departments d ON d.id = u.dept_id WHERE u.status = 1 ORDER BY u.dept_id, u.id'),
            'editing'   => $editing,
        ], 'layouts/admin');
    }

    public function save()
    {
        $this->needAdmin();
        if (!$this->isPost()) {
            $this->redirect(admin_url('metric', 'index'));
        }
        $this->checkCsrf();
        $id = $this->int('id');
        $name = $this->str('name');
        $fieldKey = $this->str('field_key');
        if ($name === '' || $fieldKey === '') {
            flash('error', '指标名称和字段都不能为空');
            $this->redirect(admin_url('metric', 'index'));
        }
        $deptIds = isset($_POST['dept_ids']) && is_array($_POST['dept_ids']) ? array_map('intval', $_POST['dept_ids']) : [];
        $userIds = isset($_POST['user_ids']) && is_array($_POST['user_ids']) ? array_map('intval', $_POST['user_ids']) : [];
        $data = [
            'name'        => $name,
            'field_key'   => $fieldKey,
            'agg'         => in_array($this->str('agg'), ['sum', 'count', 'avg', 'max'], true) ? $this->str('agg') : 'sum',
            'scope'       => $this->str('scope') === 'entry' ? 'entry' : 'report',
            'dept_ids'    => $deptIds ? implode(',', $deptIds) : null,
            'user_ids'    => $userIds ? implode(',', $userIds) : null,
            'type_id'     => $this->int('type_id'),
            'unit'        => $this->str('unit'),
            'format'      => $this->str('format', 'number'),
            'compare_last'=> $this->int('compare_last') ? 1 : 0,
            'sort_no'     => $this->int('sort_no'),
            'status'      => $this->int('status', 1) ? 1 : 0,
        ];
        $newId = MetricService::save($data, $id ?: null);
        Logger::audit($id ? 'metric_update' : 'metric_create', 'metric', $newId, $data);
        flash('success', '指标「' . $name . '」已保存，去仪表盘看效果');
        $this->redirect(admin_url('metric', 'index'));
    }

    public function delete()
    {
        $this->needAdmin();
        if (!$this->isPost()) {
            $this->redirect(admin_url('metric', 'index'));
        }
        $this->checkCsrf();
        MetricService::delete($this->int('id'));
        flash('success', '指标已删除');
        $this->redirect(admin_url('metric', 'index'));
    }

    /** 把模板里所有「参与统计」的字段一键生成指标卡 */
    public function generate()
    {
        $this->needAdmin();
        if (!$this->isPost()) {
            $this->redirect(admin_url('metric', 'index'));
        }
        $this->checkCsrf();
        $created = 0;
        foreach (MetricService::candidateFields() as $f) {
            $exists = Db::value('SELECT id FROM metrics WHERE field_key = ?', [$f['field_key']]);
            if ($exists) {
                continue;
            }
            $isMoney = $f['field_type'] === 'money';
            MetricService::save([
                'name'      => $f['label'],
                'field_key' => $f['field_key'],
                'agg'       => 'sum',
                'scope'     => $f['parent_field_id'] > 0 ? 'entry' : 'report',
                'type_id'   => (int) $f['type_id'],
                'unit'      => $isMoney ? '元' : '',
                'format'    => $isMoney ? 'money' : 'number',
                'compare_last' => 1,
                'sort_no'   => 10,
                'status'    => 1,
            ]);
            $created++;
        }
        flash('success', $created ? ('已按「参与统计」字段生成 ' . $created . ' 个指标卡') : '所有统计字段都已经有指标卡了');
        $this->redirect(admin_url('metric', 'index'));
    }
}
