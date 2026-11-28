<?php
namespace App\Controllers\Admin;

use App\Core\Controller;
use App\Core\Db;
use App\Core\Logger;
use App\Services\OrgService;

class LevelController extends Controller
{
    public function index()
    {
        $this->needAdmin();
        $levels = OrgService::levels();
        $counts = [];
        foreach ($levels as $lv) {
            $counts[(int) $lv['id']] = Db::count('sys_users', 'level_id = ?', [$lv['id']]);
        }
        $this->view('admin/level/index', [
            'title'  => '岗位级别',
            'active' => 'level',
            'levels' => $levels,
            'counts' => $counts,
        ], 'layouts/admin');
    }

    public function save()
    {
        $this->needAdmin();
        if (!$this->isPost()) {
            $this->redirect(admin_url('level', 'index'));
        }
        $this->checkCsrf();
        $id = $this->int('id');
        $name = $this->str('name');
        if ($name === '') {
            flash('error', '级别名称不能为空');
            $this->redirect(admin_url('level', 'index'));
        }
        $data = [
            'name'       => $name,
            'weight'     => $this->int('weight'),
            'is_manager' => $this->int('is_manager') ? 1 : 0,
            'sort_no'    => $this->int('sort_no'),
        ];
        if ($id) {
            Db::update('sys_levels', $data, 'id = ?', [$id]);
            Logger::audit('level_update', 'level', $id, $data);
            flash('success', '级别已更新');
        } else {
            $id = Db::insert('sys_levels', $data);
            Logger::audit('level_create', 'level', $id, $data);
            flash('success', '级别已新增');
        }
        $this->redirect(admin_url('level', 'index'));
    }

    public function delete()
    {
        $this->needAdmin();
        if (!$this->isPost()) {
            $this->redirect(admin_url('level', 'index'));
        }
        $this->checkCsrf();
        $id = $this->int('id');
        if (Db::count('sys_users', 'level_id = ?', [$id]) > 0) {
            flash('error', '该级别下还有人员，不能删除');
        } else {
            Db::delete('sys_levels', 'id = ?', [$id]);
            flash('success', '级别已删除');
        }
        $this->redirect(admin_url('level', 'index'));
    }
}
