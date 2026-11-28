<?php
namespace App\Controllers\Admin;

use App\Core\Controller;
use App\Core\Db;
use App\Core\Settings;
use App\Services\BaseSyncService;
use App\Services\NotifyService;

/**
 * 数据同步：飞书多维表格 → 系统（周报内容 + 团队成员）
 */
class BaseController extends Controller
{
    public function index()
    {
        $this->needAdmin();
        // 老库可能缺 source_ref 字段：先自动补齐，避免页面报错
        BaseSyncService::ensureSchema();
        $srcCount = 0;
        try {
            $srcCount = Db::count('reports', "source_ref LIKE 'base:%'");
        } catch (Throwable $e) {
            $srcCount = 0;
        }
        $this->view('admin/base/index', [
            'title'     => '数据同步',
            'active'    => 'base',
            'cfg'       => BaseSyncService::cfg(),
            'egressIp'  => BaseSyncService::egressIp(),
            'lastSync'  => BaseSyncService::lastSync(),
            'logs'      => BaseSyncService::logs(20),
            'result'    => flash('base_result'),
            'cronUrl'   => site_base_url() . '/cron.php?key=' . NotifyService::cronKey() . '&sync=base',
            'feishuOn'  => \App\Services\FeishuService::enabled(),
            'srcCount'  => $srcCount,
            'reportTotal' => Db::count('reports'),
            'userTotal'   => Db::count('sys_users', 'status = 1'),
        ], 'layouts/admin');
    }

    public function saveConfig()
    {
        $this->needAdmin();
        $this->checkCsrf();
        Settings::set('base_app_token', trim($this->str('base_app_token')));
        Settings::set('base_table_weekly', trim($this->str('base_table_weekly')));
        Settings::set('base_table_members', trim($this->str('base_table_members')));
        Settings::set('base_lookback_weeks', (string) max(1, min(60, $this->int('base_lookback_weeks'))));
        flash('base_result', '配置已保存');
        $this->redirect(admin_url('base', 'index'));
    }

    public function ping()
    {
        $this->needAdmin();
        $this->checkCsrf();
        $r = BaseSyncService::ping();
        flash('base_result', ($r['ok'] ? '' : '') . $r['msg']);
        $this->redirect(admin_url('base', 'index'));
    }

    /** 同步：type=weekly|members|all，dry=1 只试算 */
    public function sync()
    {
        $this->needAdmin();
        $this->checkCsrf();
        @set_time_limit(600);
        $type = $this->str('type');
        $dry = $this->int('dry') === 1;
        $out = [];
        try {
            if ($type === 'weekly' || $type === 'all') {
                $r = BaseSyncService::syncWeekly($dry);
                $out[] = ($r['ok'] ? '✅ ' : '❌ ') . $r['msg'];
            }
            if ($type === 'members' || $type === 'all') {
                $r = BaseSyncService::syncMembers($dry);
                $out[] = ($r['ok'] ? '✅ ' : '❌ ') . $r['msg'];
            }
        } catch (\Throwable $e) {
            $out[] = '❌ 同步异常：' . $e->getMessage() . '（位置：' . basename($e->getFile()) . ' 第 ' . $e->getLine() . ' 行）';
            \App\Core\Logger::error('多维表格同步异常：' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
        }
        flash('base_result', implode(' ｜ ', $out));
        $this->redirect(admin_url('base', 'index'));
    }
}