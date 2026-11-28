<?php
namespace App\Core;

class Controller
{
    protected $user;
    protected $errors = [];

    public function __construct()
    {
        $this->user = Auth::user();
    }

    protected function view($template, array $data = [], $layout = 'layouts/main')
    {
        $data['user'] = $this->user;
        $data['errors'] = $this->errors;
        $data['siteName'] = IS_INSTALLED ? Settings::siteName() : '周报系统';
        $data['flashSuccess'] = flash('success');
        $data['flashError'] = flash('error');
        View::render($template, $data, $layout);
        return true;
    }

    protected function json($data, $code = 200)
    {
        Response::json($data, $code);
    }

    protected function redirect($to)
    {
        Response::redirect($to);
    }

    protected function isPost()
    {
        return Request::isPost();
    }

    protected function input($key, $default = null)
    {
        return Request::input($key, $default);
    }

    protected function str($key, $default = '')
    {
        return Request::str($key, $default);
    }

    protected function int($key, $default = 0)
    {
        return Request::int($key, $default);
    }

    protected function needLogin()
    {
        if (!Auth::check()) {
            if (Request::isPost()) {
                Response::json(['code' => 401, 'msg' => '请先登录'], 401);
            }
            Response::redirect(url('auth', 'login'));
        }
    }

    protected function needAdmin()
    {
        $this->needLogin();
        if (!Auth::isAdmin()) {
            http_response_code(403);
            echo '无权访问';
            exit;
        }
    }

    protected function checkCsrf()
    {
        if (!Csrf::check()) {
            flash('error', '表单已过期，请重新提交');
            $back = safe_url(isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '', url('home', 'index'));
            Response::redirect($back);
        }
    }
}
