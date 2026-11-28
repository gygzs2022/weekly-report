<?php
namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Db;
use App\Services\ReportService;

class HomeController extends Controller
{
    public function index()
    {
        $this->needLogin();
        $user = $this->user;
        $this->view('home/index', [
            'title'       => '我的工作台',
            'active'      => 'home',
            'userCount'   => Db::count('sys_users', 'status = 1'),
            'deptCount'   => Db::count('sys_departments', 'status = 1'),
            'pending'     => ReportService::pendingForUser($user),
            'myReports'   => ReportService::listForUser($user['id'], 5),
            'needReport'  => (int) $user['need_report'] === 1,
        ]);
    }
}
