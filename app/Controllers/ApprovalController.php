<?php
namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Db;
use App\Services\ReportService;

/**
 * 审批：上级审批下级的报告（通过 / 退回）
 */
class ApprovalController extends Controller
{
    public function index()
    {
        $this->needLogin();
        $this->view('approval/index', [
            'title'    => '待我审批',
            'active'   => 'approval',
            'pending'  => ReportService::pendingFor(Auth::id()),
            'rejected' => ReportService::rejectedFor(Auth::id()),
            'history'  => Db::all(
                'SELECT a.*, r.title, p.name AS period_name, u.name AS user_name
                 FROM report_approvals a
                 JOIN reports r ON r.id = a.report_id
                 JOIN sys_users u ON u.id = r.user_id
                 LEFT JOIN periods p ON p.id = r.period_id
                 WHERE a.approver_id = ? ORDER BY a.id DESC LIMIT 20',
                [Auth::id()]
            ),
            'subs' => \App\Services\RollupService::subordinates(Auth::id()),
        ]);
    }

    public function approve()
    {
        $this->needLogin();
        $this->checkCsrf();
        $id = $this->int('report_id');
        $comment = $this->str('comment');
        if (ReportService::approve($id, Auth::id(), $comment)) {
            flash('success', '已通过该报告。如内容需要补充，可在下方「我的审批记录」点「代改」直接修改并重新通过。');
        } else {
            flash('error', '操作失败：报告不存在或已经处理过了');
        }
        $this->redirect(url('approval', 'index'));
    }

    public function reject()
    {
        $this->needLogin();
        $this->checkCsrf();
        $id = $this->int('report_id');
        $comment = $this->str('comment');
        if ($comment === '') {
            flash('error', '退回时请写一句说明，方便下级修改');
            $this->redirect(url('approval', 'index'));
        }
        if (ReportService::reject($id, Auth::id(), $comment)) {
            flash('success', '已退回，并通知了提交人');
        } else {
            flash('error', '操作失败：报告不存在或已经处理过了');
        }
        $this->redirect(url('approval', 'index'));
    }
}
