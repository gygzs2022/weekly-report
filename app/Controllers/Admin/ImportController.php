<?php
namespace App\Controllers\Admin;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Db;
use App\Core\Logger;
use App\Services\ImportService;
use App\Services\PeriodService;

class ImportController extends Controller
{
    public function index()
    {
        $this->needAdmin();
        $token = $this->str('token');
        $data = null;
        if ($token !== '' && preg_match('/^[a-f0-9]{16}$/', $token)) {
            $file = ImportService::tmpDir() . '/' . $token . '.json';
            if (is_file($file)) {
                $data = json_decode(file_get_contents($file), true);
            }
        }
        $this->view('admin/import/index', [
            'title'      => '数据导入',
            'active'     => 'import',
            'token'      => $token,
            'importData' => $data,
            'targets'    => ImportService::targetFields(),
            'types'      => PeriodService::types(),
            'batches'    => ImportService::batches(),
            'guess'      => $data ? ImportService::guessMapping($data['header']) : [],
        ], 'layouts/admin');
    }

    /** 上传并解析文件 */
    public function upload()
    {
        $this->needAdmin();
        if (!$this->isPost()) {
            $this->redirect(admin_url('import', 'index'));
        }
        $this->checkCsrf();
        if (empty($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
            flash('error', '请选择要导入的 Excel(.xlsx) 或 CSV 文件');
            $this->redirect(admin_url('import', 'index'));
        }
        try {
            $rows = ImportService::readFile($_FILES['file']['tmp_name'], $_FILES['file']['name']);
        } catch (\Throwable $e) {
            flash('error', '解析失败：' . $e->getMessage());
            $this->redirect(admin_url('import', 'index'));
        }
        if (count($rows) < 2) {
            flash('error', '文件里没有数据行（第一行是表头）');
            $this->redirect(admin_url('import', 'index'));
        }
        $header = array_shift($rows);
        $token = bin2hex(random_bytes(8));
        file_put_contents(ImportService::tmpDir() . '/' . $token . '.json', json_encode([
            'header' => $header,
            'rows'   => $rows,
            'name'   => $_FILES['file']['name'],
        ], JSON_UNESCAPED_UNICODE));
        flash('success', '已解析 ' . count($rows) . ' 行数据，请确认字段对应关系');
        $this->redirect(admin_url('import', 'index', ['token' => $token]));
    }

    /** 执行导入 */
    public function run()
    {
        $this->needAdmin();
        if (!$this->isPost()) {
            $this->redirect(admin_url('import', 'index'));
        }
        $this->checkCsrf();
        $token = $this->str('token');
        $file = ImportService::tmpDir() . '/' . $token . '.json';
        if (!preg_match('/^[a-f0-9]{16}$/', $token) || !is_file($file)) {
            flash('error', '导入会话已过期，请重新上传');
            $this->redirect(admin_url('import', 'index'));
        }
        $data = json_decode(file_get_contents($file), true);
        $mapping = [];
        foreach (ImportService::targetFields() as $key => $label) {
            $v = $this->input('map_' . $key, '');
            if ($v !== '') {
                $mapping[$key] = (int) $v;
            }
        }
        if (!isset($mapping['user']) || !isset($mapping['date'])) {
            flash('error', '至少要映射「汇报人」和「日期」两列');
            $this->redirect(admin_url('import', 'index', ['token' => $token]));
        }
        $typeId = $this->int('type_id');
        $stat = ImportService::run($data['rows'], $mapping, $typeId, Auth::id());
        @unlink($file);
        $msg = '导入完成：生成 ' . $stat['reports'] . ' 份报告、' . $stat['entries'] . ' 条工作内容';
        if ($stat['unmatched']) {
            $msg .= '；以下汇报人在系统里找不到（这部分行没导进去）：' . implode('、', array_slice($stat['unmatched'], 0, 8));
        }
        if (!empty($stat['existing'])) {
            $msg .= '；已有报告的已跳过：' . implode('、', array_slice($stat['existing'], 0, 5));
        }
        flash($stat['unmatched'] ? 'error' : 'success', $msg);
        $this->redirect(admin_url('import', 'index'));
    }

    /** 预览（不写库） */
    public function preview()
    {
        $this->needAdmin();
        if (!$this->isPost()) {
            $this->redirect(admin_url('import', 'index'));
        }
        $this->checkCsrf();
        $token = $this->str('token');
        $file = ImportService::tmpDir() . '/' . $token . '.json';
        if (!is_file($file)) {
            flash('error', '导入会话已过期');
            $this->redirect(admin_url('import', 'index'));
        }
        $data = json_decode(file_get_contents($file), true);
        $mapping = [];
        foreach (ImportService::targetFields() as $key => $label) {
            $v = $this->input('map_' . $key, '');
            if ($v !== '') {
                $mapping[$key] = (int) $v;
            }
        }
        $stat = ImportService::run($data['rows'], $mapping, $this->int('type_id'), Auth::id(), true);
        flash('success', '试算结果：将生成 ' . $stat['groups'] . ' 份报告（按部门+日期+汇报人聚合），跳过 ' . $stat['skipped'] . ' 行；匹配不上的汇报人：' . ($stat['unmatched'] ? implode('、', array_slice($stat['unmatched'], 0, 8)) : '无'));
        $this->redirect(admin_url('import', 'index', ['token' => $token]));
    }

    public function rollback()
    {
        $this->needAdmin();
        if (!$this->isPost()) {
            $this->redirect(admin_url('import', 'index'));
        }
        $this->checkCsrf();
        $n = ImportService::rollback($this->int('batch_id'));
        flash('success', '已回滚该批次，删除了 ' . $n . ' 份导入的报告');
        $this->redirect(admin_url('import', 'index'));
    }
}
