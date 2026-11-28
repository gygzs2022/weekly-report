<?php
namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Db;

/**
 * 站内通知
 */
class NoticeController extends Controller
{
    public function index()
    {
        $this->needLogin();
        $rows = Db::all('SELECT * FROM notifications WHERE user_id = ? ORDER BY id DESC LIMIT 100', [(int) Auth::id()]);
        $this->view('notice/index', [
            'title'   => '站内通知',
            'active'  => 'notice',
            'rows'    => $rows,
            'unread'  => unread_notice_count(),
        ], 'layouts/main');
    }

    /** 查看一条（顺带标记已读），然后跳到链接 */
    public function open()
    {
        $this->needLogin();
        $id = $this->int('id');
        $row = Db::one('SELECT * FROM notifications WHERE id = ? AND user_id = ?', [$id, (int) Auth::id()]);
        if (!$row) {
            flash('error', '通知不存在');
            $this->redirect(url('notice', 'index'));
        }
        Db::update('notifications', ['is_read' => 1], 'id = ?', [$id]);
        if (!empty($row['link'])) {
            $this->redirect(safe_url($row['link'], url('notice', 'index')));
        }
        $this->redirect(url('notice', 'index'));
    }

    public function readAll()
    {
        $this->needLogin();
        $this->checkCsrf();
        Db::execute('UPDATE notifications SET is_read = 1 WHERE user_id = ?', [(int) Auth::id()]);
        flash('success', '已全部标记为已读');
        $this->redirect(url('notice', 'index'));
    }
}