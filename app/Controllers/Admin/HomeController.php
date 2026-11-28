<?php
namespace App\Controllers\Admin;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Db;
use App\Core\Settings;

class HomeController extends Controller
{
    public function index()
    {
        $this->needAdmin();

        // ---- 当前周报周期 ----
        $type = \App\Services\PeriodService::typeByCode('weekly');
        $period = $type ? \App\Services\PeriodService::findPeriodByDate((int) $type['id'], date('Y-m-d')) : null;
        $periodId = $period ? (int) $period['id'] : 0;

        $due = (int) Db::value('SELECT COUNT(*) FROM sys_users WHERE status = 1 AND need_report = 1');
        $submitted = $periodId ? (int) Db::value("SELECT COUNT(DISTINCT r.user_id) FROM reports r JOIN sys_users u ON u.id = r.user_id WHERE r.period_id = ? AND u.need_report = 1 AND r.status IN ('submitted','approved','archived')", [$periodId]) : 0;
        $missing = max(0, $due - $submitted);
        $rate = $due > 0 ? round($submitted * 100 / $due) : 0;

        // ---- 待办 ----
        $pendingApproval = (int) Db::value("SELECT COUNT(*) FROM reports WHERE status = 'submitted'");
        $todayReports = (int) Db::value('SELECT COUNT(*) FROM reports WHERE DATE(created_at) = CURDATE()');
        $weekReports = (int) Db::value('SELECT COUNT(*) FROM reports WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)');
        $sourceReports = (int) Db::value("SELECT COUNT(*) FROM reports WHERE source_ref LIKE 'base:%'");
        $unassigned = (int) Db::value('SELECT COUNT(*) FROM sys_users WHERE status = 1 AND (dept_id IS NULL OR dept_id = 0)');
        $noLeader = (int) Db::value('SELECT COUNT(*) FROM sys_departments WHERE status = 1 AND parent_id > 0 AND (leader_id IS NULL OR leader_id = 0)');

        // ---- 系统信息 ----
        $mysqlVersion = (string) Db::value('SELECT VERSION()');
        $dbBytes = (float) Db::value('SELECT SUM(data_length + index_length) FROM information_schema.tables WHERE table_schema = DATABASE()');
        $dbSize = \App\Services\DbService::humanSize($dbBytes);
        $lastSyncAt = \App\Services\BaseSyncService::lastSync();
        $lastNotify = Db::one('SELECT * FROM notify_logs ORDER BY id DESC LIMIT 1');
        $cronKey = Settings::get('cron_key', '');
        $lastCron = Settings::get('last_cron_at', '');

        // ---- 最近同步记录（前 3 条）----
        $syncs = \App\Services\BaseSyncService::logs(3);

        $this->view('admin/home', [
            'title'    => '后台管理',
            'active'   => 'admin-home',
            'stats'    => [
                'dept' => Db::count('sys_departments', 'status = 1'),
                'user' => Db::count('sys_users', 'status = 1'),
                'level' => Db::count('sys_levels'),
                'type' => Db::count('report_types', 'enabled = 1'),
                'period' => Db::count('periods'),
                'field' => Db::count('form_fields'),
                'work' => Db::count('works'),
                'report' => Db::count('reports'),
            ],
            'period'   => $period,
            'due'      => $due,
            'submitted' => $submitted,
            'missing'  => $missing,
            'rate'     => $rate,
            'pendingApproval' => $pendingApproval,
            'todayReports' => $todayReports,
            'weekReports' => $weekReports,
            'sourceReports' => $sourceReports,
            'unassigned' => $unassigned,
            'noLeader' => $noLeader,
            'mysqlVersion' => $mysqlVersion,
            'dbSize'   => $dbSize,
            'lastSyncAt' => $lastSyncAt,
            'lastNotify' => $lastNotify,
            'cronKey'  => $cronKey,
            'lastCron' => $lastCron,
            'syncs'    => $syncs,
            'devName'  => Settings::get('developer_name', ''),
            'devContact' => Settings::get('developer_contact', ''),
            'version'  => defined('WR_VERSION') ? WR_VERSION : '-',
            'installedAt' => Settings::get('install_time', ''),
        ], 'layouts/admin');
    }
}
