<?php
namespace App\Controllers;

use App\Services\FeishuService;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\Db;
use App\Core\Logger;
use App\Core\Response;
use App\Core\Settings;

class AuthController extends Controller
{
    public function login()
    {
        if (Auth::check()) {
            Response::redirect(url('home', 'index'));
        }
        $this->view('auth/login', ['username' => old('username')], 'layouts/blank');
    }

    public function doLogin()
    {
        if (!$this->isPost()) {
            Response::redirect(url('auth', 'login'));
        }
        $this->checkCsrf();
        $username = $this->str('username');
        $password = (string) $this->input('password', '');

        $_SESSION['_old'] = ['username' => $username];

        if ($username === '' || $password === '') {
            flash('error', '请输入账号和密码');
            Response::redirect(url('auth', 'login'));
        }

        if (!Auth::attempt($username, $password)) {
            Logger::write('login', '登录失败: ' . $username . ' ip=' . ($_SERVER['REMOTE_ADDR'] ?? ''));
            flash('error', '账号或密码错误，或账号已停用');
            Response::redirect(url('auth', 'login'));
        }

        unset($_SESSION['_old']);
        Logger::audit('login', 'user', Auth::id());
        Response::redirect(url('home', 'index'));
    }

    /** 修改密码（本人） */
    public function password()
    {
        $this->needLogin();
        $this->view('auth/password', [
            'title' => '修改密码',
            'active' => 'password',
        ], 'layouts/main');
    }

    /** 保存新密码 */
    public function savePassword()
    {
        $this->needLogin();
        if (!$this->isPost()) {
            Response::redirect(url('auth', 'password'));
        }
        $this->checkCsrf();
        $old = (string) $this->input('old_password', '');
        $new = (string) $this->input('new_password', '');
        $new2 = (string) $this->input('new_password2', '');
        $uid = Auth::id();
        $row = Db::one('SELECT * FROM sys_users WHERE id = ?', [$uid]);
        if (!$row) {
            flash('error', '账号不存在');
            Response::redirect(url('auth', 'password'));
        }
        if (!password_verify($old, (string) $row['password_hash'])) {
            flash('error', '当前密码不正确');
            Response::redirect(url('auth', 'password'));
        }
        if (strlen($new) < 6) {
            flash('error', '新密码至少 6 位');
            Response::redirect(url('auth', 'password'));
        }
        if ($new !== $new2) {
            flash('error', '两次输入的新密码不一致');
            Response::redirect(url('auth', 'password'));
        }
        if ($new === $old) {
            flash('error', '新密码不能和当前密码相同');
            Response::redirect(url('auth', 'password'));
        }
        Db::update('sys_users', ['password_hash' => password_hash($new, PASSWORD_DEFAULT)], 'id = ?', [$uid]);
        Logger::audit('password_change', 'user', $uid);
        flash('success', '密码已修改，请记住新密码');
        Response::redirect(url('home', 'index'));
    }

    /** 飞书扫码/授权登录 */
    public function feishu()
    {
        if (!FeishuService::enabled()) {
            flash('error', '系统还没有启用飞书登录，请用账号密码登录');
            Response::redirect(url('auth', 'login'));
        }
        $state = bin2hex(random_bytes(8));
        $_SESSION['feishu_state'] = $state;
        Response::redirect(FeishuService::authorizeUrl($state));
    }

    /** 飞书授权回调 */
    public function feishuCallback()
    {
        $state = $this->str('state');
        $code = $this->str('code');
        if (empty($_SESSION['feishu_state']) || !hash_equals($_SESSION['feishu_state'], $state)) {
            flash('error', '登录会话已过期，请重新点击飞书登录');
            Response::redirect(url('auth', 'login'));
        }
        unset($_SESSION['feishu_state']);
        if ($code === '' || !FeishuService::enabled()) {
            flash('error', '飞书授权失败，请重试');
            Response::redirect(url('auth', 'login'));
        }
        $res = FeishuService::userInfoByCode($code);
        if (isset($res['error'])) {
            flash('error', '飞书登录失败：' . $res['error']);
            Response::redirect(url('auth', 'login'));
        }
        $info = $res['user'];
        $user = FeishuService::findUserByFeishu($info);
        if (!$user) {
            flash('error', '飞书账号（' . (isset($info['name']) ? $info['name'] : '') . '）还没同步到系统，请让管理员到「系统设置 → 飞书集成」同步通讯录');
            Response::redirect(url('auth', 'login'));
        }
        if ((int) $user['status'] !== 1) {
            flash('error', '该账号已停用');
            Response::redirect(url('auth', 'login'));
        }
        Auth::login($user);
        Logger::audit('login_feishu', 'user', (int) $user['id']);
        Response::redirect(url('home', 'index'));
    }

    public function logout()
    {
        Auth::logout();
        Response::redirect(url('auth', 'login'));
    }
}
