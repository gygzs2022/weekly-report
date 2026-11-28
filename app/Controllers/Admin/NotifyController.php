<?php
namespace App\Controllers\Admin;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Db;
use App\Services\NotifyService;
use App\Services\PeriodService;

/**
 * 消息通知：自动化规则（未提交提醒 / 提交通知上级 / 审批结果通知）
 */
class NotifyController extends Controller
{
    public function index()
    {
        $this->needAdmin();
        NotifyService::ensureSchema();
        // 第一次进入自动装两条常用规则
        NotifyService::seedDefaults();
        $editing = $this->int('id') ? NotifyService::rule($this->int('id')) : null;
        $this->view('admin/notify/index', [
            'title'    => '消息通知',
            'active'   => 'notify',
            'rules'    => NotifyService::rules(),
            'logs'     => NotifyService::logs(30),
            'editing'  => $editing,
            'types'    => NotifyService::types(),
            'targets'  => NotifyService::targets(),
            'channels' => NotifyService::channelsList(),
            'reportTypes' => Db::all('SELECT * FROM report_types ORDER BY sort_no, id'),
            'cronUrl'  => NotifyService::cronUrl(),
            'cronKey'  => NotifyService::cronKey(),
            'cronUrlAll'  => NotifyService::cronUrl() . '&sync=base',
            'cronUrlSync' => NotifyService::cronUrl() . '&sync=base',
            'lastRun'  => flash('notify_last'),
            'runResult'=> null,
            'feishuOk' => \App\Services\FeishuService::enabled(),
            'feishuBound' => Db::count('sys_users', "feishu_open_id IS NOT NULL AND feishu_open_id <> '' AND status = 1"),
            'defaultTpl' => NotifyService::defaultTemplate($editing ? $editing['rule_type'] : 'pending_reminder'),
            'deptNested' => \App\Services\OrgService::deptNested(),
            'scopeDepts' => $editing && !empty($editing['scope_dept_ids']) ? array_map('intval', explode(',', $editing['scope_dept_ids'])) : [],
            'scopeUsers' => $editing && !empty($editing['scope_user_ids']) ? array_map('intval', explode(',', $editing['scope_user_ids'])) : [],
            'roles'      => \App\Core\Perms::roles(),
            'rcvRoleIds' => $editing && !empty($editing['receiver_role_ids']) ? array_map('intval', explode(',', $editing['receiver_role_ids'])) : [],
            'roleUserMap' => (function () { $m = []; foreach (Db::all('SELECT role_id, user_id FROM sys_user_roles') as $x) { $m[(int) $x['role_id']][] = (int) $x['user_id']; } return $m; })(),
            'allUsers'   => Db::all('SELECT u.id, u.name, d.name AS dept_name FROM sys_users u LEFT JOIN sys_departments d ON d.id = u.dept_id WHERE u.status = 1 AND u.need_report = 1 ORDER BY u.dept_id, u.id'),
        ], 'layouts/admin');
    }

    public function save()
    {
        $this->needAdmin();
        $this->checkCsrf();
        $id = $this->int('id');
        $channels = isset($_POST['channels']) && is_array($_POST['channels']) ? implode(',', $_POST['channels']) : 'site';
        $ruleType = $this->str('rule_type');
        $typeNames = NotifyService::types();
        $data = [
            'name'         => $this->str('name') !== '' ? $this->str('name') : (isset($typeNames[$ruleType]) ? $typeNames[$ruleType] : '通知规则'),
            'rule_type'    => $ruleType,
            'type_id'      => $this->int('type_id'),
            'trigger_day'  => $this->int('trigger_day'),
            'trigger_time' => $this->str('trigger_time') !== '' ? $this->str('trigger_time') : '15:00',
            'offset_hours' => $this->int('offset_hours'),
            'target'       => $this->str('target'),
            'scope_type'   => in_array($this->str('scope_type'), ['all', 'dept', 'user'], true) ? $this->str('scope_type') : 'all',
            'scope_dept_ids' => implode(',', array_filter(array_map('intval', isset($_POST['scope_dept_ids']) && is_array($_POST['scope_dept_ids']) ? $_POST['scope_dept_ids'] : []))),
            'scope_user_ids' => implode(',', array_filter(array_map('intval', isset($_POST['scope_user_ids']) && is_array($_POST['scope_user_ids']) ? $_POST['scope_user_ids'] : []))),
            'channels'     => $channels,
            'receiver_user_ids' => implode(',', array_filter(array_map('intval', isset($_POST['receiver_user_ids']) && is_array($_POST['receiver_user_ids']) ? $_POST['receiver_user_ids'] : []))),
            'receiver_role_ids' => implode(',', array_filter(array_map('intval', isset($_POST['receiver_role_ids']) && is_array($_POST['receiver_role_ids']) ? $_POST['receiver_role_ids'] : []))),
            'template'     => (string) $this->input('template', NotifyService::defaultTemplate($ruleType)),
            'enabled'      => $this->int('enabled') ? 1 : 0,
        ];
        NotifyService::save($data, $id);
        \App\Core\Logger::audit('notify_rule_save', 'notify_rules', $id);
        flash('notify_last', ($id ? '规则已更新' : '规则已创建'));
        $this->redirect(admin_url('notify', 'index'));
    }

    public function delete()
    {
        $this->needAdmin();
        $this->checkCsrf();
        NotifyService::delete($this->int('id'));
        flash('notify_last', '规则已删除');
        $this->redirect(admin_url('notify', 'index'));
    }

    public function toggle()
    {
        $this->needAdmin();
        $this->checkCsrf();
        $on = NotifyService::toggle($this->int('id'));
        flash('notify_last', $on ? '规则已启用' : '规则已停用');
        $this->redirect(admin_url('notify', 'index'));
    }

    /** 立即运行一次（dry=1 只试算，不发送） */
    public function run()
    {
        $this->needAdmin();
        $this->checkCsrf();
        $dry = $this->int('dry') === 1;
        $res = NotifyService::runScheduled(null, $dry);
        $lines = [];
        foreach ($res['details'] as $d) {
            $lines[] = $d['period'] . ' · ' . $d['rule'] . '：' . $d['count'] . ' 人未提交 → ' . (count($d['people']) ? implode('、', $d['people']) : '无需提醒');
        }
        if (!$lines) {
            $lines[] = '当前没有需要提醒的规则（可能未到触发时间、或该周期已全部提交、或已经提醒过）。';
        }
        flash('notify_last', ($dry ? '【试算】' : '【已执行】') . '共发送 ' . $res['sent'] . ' 条；' . implode(' ｜ ', $lines));
        $this->redirect(admin_url('notify', 'index'));
    }

    /** 给自己发一条测试（用第一条规则或默认模板） */
    public function test()
    {
        $this->needAdmin();
        $this->checkCsrf();
        $user = Auth::user();
        $period = PeriodService::currentPeriod('weekly');
        $link = abs_url('report', 'fill', ['period_id' => $period ? (int) $period['id'] : 0]);
        $rules = NotifyService::rules();
        $tpl = $rules ? $rules[0]['template'] : NotifyService::defaultTemplate('pending_reminder');
        $body = NotifyService::render($tpl, [
            '姓名'     => $user['name'],
            '周期'     => $period ? $period['name'] : '当前周期',
            '截止时间' => $period && !empty($period['deadline']) ? date('m月d日 H:i', strtotime($period['deadline'])) : '',
            '链接'     => $link,
        ]);
        $res = NotifyService::send((int) $user['id'], mb_substr($body, 0, 40), $body, $link, 'feishu,site');
        flash('notify_last', ($res['ok'] ? '✅ 测试通知已发送（' . ($res['feishu'] ? '飞书 ' : '') . ($res['site'] ? '站内' : '') . '）' : '❌ 发送失败：' . $res['msg']));
        $this->redirect(admin_url('notify', 'index'));
    }

    /** 一键创建「每周日 18:00 公司汇总给领导」规则 */
    public function createSummary()
    {
        $this->needAdmin();
        $this->checkCsrf();
        NotifyService::ensureSchema();
        $weeklyId = (int) Db::value("SELECT id FROM report_types WHERE code = 'weekly' LIMIT 1");
        $receivers = isset($_POST['receiver_user_ids']) && is_array($_POST['receiver_user_ids']) ? implode(',', array_filter(array_map('intval', $_POST['receiver_user_ids']))) : '';
        NotifyService::save([
            'name' => '每周日 18:00 公司汇总',
            'rule_type' => 'weekly_summary',
            'type_id' => $weeklyId,
            'trigger_day' => 7,
            'trigger_time' => '18:00',
            'offset_hours' => 0,
            'target' => 'missing',
            'channels' => 'feishu,site',
            'scope_type' => 'all',
            'scope_dept_ids' => '',
            'scope_user_ids' => '',
            'receiver_user_ids' => $receivers,
            'template' => NotifyService::defaultTemplate('weekly_summary'),
            'enabled' => 1,
        ]);
        flash('notify_last', $receivers !== '' ? '已创建「每周日 18:00 公司汇总」规则（收件人 ' . count(explode(',', $receivers)) . ' 人）' : '已创建规则，但还没选收件人 —— 请在下面的「收件人」里勾选领导后再保存');
        $this->redirect(admin_url('notify', 'index'));
    }

    /** 重新生成任务密钥 */
    public function resetKey()
    {
        $this->needAdmin();
        $this->checkCsrf();
        \App\Core\Settings::set('cron_key', bin2hex(random_bytes(12)));
        flash('notify_last', '任务密钥已重新生成，请到宝塔计划任务里更新地址');
        $this->redirect(admin_url('notify', 'index'));
    }
}