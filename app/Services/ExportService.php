<?php
namespace App\Services;

use App\Core\Db;

/**
 * 导出：CSV（带 BOM，Excel 直接打开不乱码）
 */
class ExportService
{
    public static function csv($filename, array $headers, array $rows)
    {
        $filename = preg_replace('/[^A-Za-z0-9_\x{4e00}-\x{9fa5}.-]/u', '_', $filename);
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '.csv"');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, $headers);
        foreach ($rows as $row) {
            foreach ($row as $k => $v) {
                // CSV 公式注入防护
                if (is_string($v) && $v !== '' && strpbrk($v[0], "=+-@\t\r") !== false) {
                    $row[$k] = "'" . $v;
                }
            }
            fputcsv($out, $row);
        }
        fclose($out);
        exit;
    }

    /** 报告明细：每行一条明细，含部门/汇报人/数字字段 */
    public static function detailRows($periodId, $deptIds = null)
    {
        $rows = [];
        foreach (ReportService::periodReports($periodId, $deptIds) as $rep) {
            $blocks = [];
            $template = Db::one('SELECT * FROM form_templates WHERE id = ?', [(int) $rep['template_id']]);
            if ($template) {
                $blocks = Db::all('SELECT * FROM form_fields WHERE template_id = ? AND field_type = ? AND parent_field_id = 0 ORDER BY sort_no', [(int) $template['id'], 'table']);
            }
            $values = ReportService::values($rep);
            $entries = ReportService::entries((int) $rep['id']);
            foreach ($blocks as $b) {
                $children = Db::all('SELECT * FROM form_fields WHERE parent_field_id = ? ORDER BY sort_no', [(int) $b['id']]);
                $list = isset($entries[$b['field_key']]) ? $entries[$b['field_key']] : [];
                $i = 0;
                foreach ($list as $e) {
                    $i++;
                    $cat = '';
                    $main = [];
                    $result = '';
                    foreach ($children as $c) {
                        $v = isset($e['values'][$c['field_key']]) ? trim((string) $e['values'][$c['field_key']]) : '';
                        if ($v === '') {
                            continue;
                        }
                        if ($c['field_type'] === 'work_category') {
                            $cat = $v;
                        } elseif (preg_match('/content|plan|工作内容|计划/u', $c['field_key'] . $c['label'])) {
                            $main[] = $v;
                        } elseif (preg_match('/result|expect|完成|预计/u', $c['field_key'] . $c['label'])) {
                            $result = $result === '' ? $v : $result . '；' . $v;
                        } else {
                            $main[] = $v;
                        }
                    }
                    $rows[] = [
                        $rep['period_name'],
                        $rep['dept_name'],
                        $rep['user_name'],
                        $rep['position'],
                        $b['label'],
                        $cat,
                        $i,
                        implode(' | ', $main),
                        $result,
                        isset($values['play_count']) ? $values['play_count'] : '',
                        isset($values['publish_count']) ? $values['publish_count'] : '',
                        isset($values['sales_amount']) ? $values['sales_amount'] : '',
                    ];
                }
            }
        }
        return $rows;
    }

    public static function detailHeaders()
    {
        return ['周期', '部门', '汇报人', '岗位', '分类', '工作大项', '序号', '内容', '完成情况', '本周播放量', '发布条数', '本周销量金额'];
    }

    /** 未交名单 */
    public static function missingRows($periodId, $deptIds = null)
    {
        $rows = [];
        foreach (ReportService::missingUsers($periodId, $deptIds) as $u) {
            if (in_array($u['report_status'], ['submitted', 'approved', 'archived'], true)) {
                continue;
            }
            $rows[] = [
                $u['dept_name'],
                $u['name'],
                $u['position'],
                $u['level_name'],
                $u['report_status'] === 'draft' ? '草稿未提交' : '未开始',
            ];
        }
        return $rows;
    }
}
