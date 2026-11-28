<?php
namespace App\Controllers\Admin;

use App\Core\Controller;
use App\Core\Db;
use App\Core\Logger;
use App\Core\Settings;
use App\Services\FeishuService;

class SettingController extends Controller
{
    public function index()
    {
        $this->needAdmin();
        $cfg = FeishuService::cfg();
        $this->view('admin/setting/index', [
            'title'      => '系统设置',
            'active'     => 'setting',
            'siteName'   => Settings::get('site_name', '周报系统'),
            'companyName'=> Settings::get('company_name', ''),
            'siteUrl'    => Settings::get('site_url', ''),
            'defaultPassword' => Settings::get('default_password', 'ChangeMe@2026'),
            'icpNumber'  => Settings::get('icp_number', ''),
            'policeNumber' => Settings::get('police_number', ''),
            'copyright'  => Settings::get('copyright', ''),
            'detected'   => detected_base_url(),
            'effective'  => site_base_url(),
            'fs'         => $cfg,
            'fsEnabled'  => FeishuService::enabled(),
            'redirect'   => FeishuService::redirectUri(),
            'feishuUsers'=> Db::count('sys_users', "feishu_open_id IS NOT NULL AND feishu_open_id <> ''"),
            'totalUsers' => Db::count('sys_users', 'status = 1'),
            'testResult' => flash('feishu_test'),
            'syncResult' => flash('feishu_sync'),
        ], 'layouts/admin');
    }

    public function saveSite()
    {
        $this->needAdmin();
        $this->checkCsrf();
        Settings::set('site_name', $this->str('site_name', '周报系统'));
        Settings::set('company_name', $this->str('company_name'));
        $siteUrl = trim($this->str('site_url'));
        if ($siteUrl !== '' && !preg_match('#^https?://#i', $siteUrl)) {
            $siteUrl = (strpos(detected_base_url(), 'https://') === 0 ? 'https://' : 'http://') . $siteUrl;
        }
        Settings::set('site_url', rtrim($siteUrl, '/'));
        $dp = trim($this->str('default_password'));
        if ($dp !== '') {
            Settings::set('default_password', $dp);
        }
        // 备案 / 版权 / 开发者信息（页脚展示）
        Settings::set('icp_number', trim($this->str('icp_number')));
        Settings::set('police_number', trim($this->str('police_number')));
        Settings::set('copyright', trim($this->str('copyright')));
        // 页脚署名固定为 Vfeel studio；不再保存个人开发者姓名/联系方式（历史值一并清空）
        Settings::set('developer_name', '');
        Settings::set('developer_contact', '');
        Settings::set('multi_company', $this->int('multi_company') ? '1' : '0');
        Settings::set('theme_color', $this->str('theme_color', '#2563eb'));
        Logger::audit('setting_site', 'settings');
        flash('success', '站点设置已保存');
        $this->redirect(admin_url('setting', 'index'));
    }

    public function saveFeishu()
    {
        $this->needAdmin();
        $this->checkCsrf();
        FeishuService::save($this->str('app_id'), (string) $this->input('app_secret', ''), $this->int('enabled'));
        Logger::audit('setting_feishu', 'feishu', 0, ['app_id' => $this->str('app_id')]);
        flash('success', '飞书配置已保存' . ($this->int('enabled') ? '（已启用）' : ''));
        $this->redirect(admin_url('setting', 'index'));
    }

    public function testFeishu()
    {
        $this->needAdmin();
        $this->checkCsrf();
        $res = FeishuService::testConnection();
        flash('feishu_test', ($res['ok'] ? '✅ ' : '❌ ') . $res['msg']);
        $this->redirect(admin_url('setting', 'index'));
    }

    /** 给自己发一条测试消息 */
    public function testMessage()
    {
        $this->needAdmin();
        $this->checkCsrf();
        $res = FeishuService::sendTestTo(\App\Core\Auth::id());
        flash('feishu_test', ($res['ok'] ? '✅ ' : '❌ ') . $res['msg']);
        $this->redirect(admin_url('setting', 'index'));
    }

    public function syncFeishu()
    {
        $this->needAdmin();
        $this->checkCsrf();
        $res = FeishuService::syncContacts();
        flash('feishu_sync', ($res['ok'] ? '✅ ' : '❌ ') . $res['msg']);
        $this->redirect(admin_url('setting', 'index'));
    }
}
