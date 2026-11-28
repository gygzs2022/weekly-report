<?php
namespace App\Controllers\Admin;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Logger;
use App\Services\DbService;

/**
 * 数据库管理：备份 / 恢复 / 导出 / 优化
 */
class DbController extends Controller
{
    private function guard()
    {
        $this->needAdmin();
    }

    public function index()
    {
        $this->guard();
        $info = DbService::info();
        $this->view('admin/db/index', [
            'title'    => '数据库管理',
            'active'   => 'db',
            'info'     => $info,
            'backups'  => DbService::backups(),
            'sizeText' => DbService::humanSize($info['size']),
            'dir'      => DbService::backupDir(),
            'last'     => flash('db_last'),
        ], 'layouts/admin');
    }

    public function backup()
    {
        $this->guard();
        $this->checkCsrf();
        $res = DbService::backup($this->str('note'));
        if ($res['ok']) {
            flash('db_last', '✅ 备份完成：' . $res['file'] . '（' . DbService::humanSize($res['size']) . '，共 ' . $res['rows'] . ' 行数据）');
        } else {
            flash('db_last', '❌ ' . $res['msg']);
        }
        $this->redirect(admin_url('db', 'index'));
    }

    public function download()
    {
        $this->guard();
        $name = $this->str('file');
        $path = DbService::backupPath($name);
        if (!$path) {
            flash('db_last', '❌ 备份文件不存在');
            $this->redirect(admin_url('db', 'index'));
        }
        header('Content-Type: application/sql; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . basename($path) . '"');
        header('Content-Length: ' . filesize($path));
        readfile($path);
        exit;
    }

    public function delete()
    {
        $this->guard();
        $this->checkCsrf();
        $name = $this->str('file');
        DbService::deleteBackup($name);
        flash('db_last', '已删除备份 ' . $name);
        $this->redirect(admin_url('db', 'index'));
    }

    public function optimize()
    {
        $this->guard();
        $this->checkCsrf();
        $res = DbService::optimize();
        $ok = 0;
        foreach ($res as $r) { if ($r['ok']) { $ok++; } }
        flash('db_last', '✅ 已优化 ' . $ok . ' / ' . count($res) . ' 张表');
        $this->redirect(admin_url('db', 'index'));
    }

    /** 恢复：本地备份文件 或 上传的 .sql */
    public function restore()
    {
        $this->guard();
        if (!$this->isPost()) {
            $this->redirect(admin_url('db', 'index'));
        }
        $this->checkCsrf();
        $path = null;
        $requireMarker = false;
        if (!empty($_FILES['sqlfile']['tmp_name']) && is_uploaded_file($_FILES['sqlfile']['tmp_name'])) {
            $requireMarker = true;   // 上传的 .sql 只接受本系统备份
            $orig = isset($_FILES['sqlfile']['name']) ? $_FILES['sqlfile']['name'] : 'upload.sql';
            if (strtolower(substr($orig, -4)) !== '.sql') {
                flash('db_last', '❌ 只支持 .sql 文件');
                $this->redirect(admin_url('db', 'index'));
            }
            $dir = DbService::backupDir();
            $name = 'upload_' . date('Ymd_His') . '_' . substr(bin2hex(random_bytes(3)), 0, 6) . '.sql';
            $path = $dir . '/' . $name;
            if (!move_uploaded_file($_FILES['sqlfile']['tmp_name'], $path)) {
                flash('db_last', '❌ 上传失败，请检查 data/backups 目录权限');
                $this->redirect(admin_url('db', 'index'));
            }
        } else {
            $path = DbService::backupPath($this->str('file'));
        }
        if (!$path) {
            flash('db_last', '❌ 请选择要恢复的备份文件，或上传一个 .sql 文件');
            $this->redirect(admin_url('db', 'index'));
        }
        if ($this->str('mode') === 'dry') {
            $res = DbService::restoreFile($path, true, $requireMarker);
            flash('db_last', '📋 试算：' . ($res['ok'] ? ('共 ' . $res['statements'] . ' 条 SQL 语句（未执行）。前几条：' . implode(' ｜ ', array_map(function ($s) { return mb_substr($s, 0, 40); }, isset($res['preview']) ? $res['preview'] : []))) : $res['msg']));
            $this->redirect(admin_url('db', 'index'));
        }
        $res = DbService::restoreFile($path, false, $requireMarker);
        flash('db_last', ($res['ok'] ? '✅ ' : '❌ ') . $res['msg']);
        $this->redirect(admin_url('db', 'index'));
    }

    /** 导出某张表 CSV */
    public function export()
    {
        $this->guard();
        $raw = $this->str('table');
        $table = preg_replace('/[^A-Za-z0-9_]/', '', $raw);   // 只取合法表名，杜绝 header 注入
        $csv = DbService::exportCsv($table);
        if ($csv === null) {
            flash('db_last', '❌ 表不存在');
            $this->redirect(admin_url('db', 'index'));
        }
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $table . '_' . date('Ymd_His') . '.csv"');
        echo "\xEF\xBB\xBF" . $csv;
        exit;
    }
}