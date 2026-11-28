<?php
namespace App\Services;

use App\Core\Db;

/**
 * 表单模板与字段（周报的"长相"由这里决定）
 * field_type: text / textarea / number / money / percent / date / select / multiselect / user / dept / table / formula / notice / work_category
 */
class FormService
{
    public static function fieldTypes()
    {
        return [
            'text'        => '单行文本',
            'textarea'    => '多行文本',
            'number'      => '数字',
            'money'       => '金额',
            'percent'     => '百分比',
            'date'        => '日期',
            'select'      => '单选',
            'multiselect' => '多选',
            'user'        => '人员',
            'dept'        => '部门',
            'table'       => '明细表（子表格）',
            'formula'     => '公式（自动计算）',
            'notice'      => '文字提示（仅说明）',
            'work_category' => '部门工作大项（下拉选择）',
        ];
    }

    /** 为缺少模板的报表类型复制一份默认周报模板 */
    public static function seedMissingTypes()
    {
        $base = Db::one('SELECT * FROM form_templates WHERE is_default = 1 ORDER BY id ASC LIMIT 1');
        if (!$base) {
            return 0;
        }
        $created = 0;
        foreach (Db::all('SELECT * FROM report_types WHERE enabled = 1') as $type) {
            $exists = Db::value('SELECT id FROM form_templates WHERE type_id = ?', [(int) $type['id']]);
            if ($exists) {
                continue;
            }
            $newId = Db::insert('form_templates', [
                'name'       => $type['name'] . '模板',
                'type_id'    => (int) $type['id'],
                'dept_id'    => 0,
                'level_id'   => 0,
                'is_default' => 1,
                'status'     => 1,
                'sort_no'    => (int) $type['sort_no'] * 10,
            ]);
            foreach (Db::all('SELECT * FROM form_fields WHERE template_id = ? ORDER BY parent_field_id, sort_no', [(int) $base['id']]) as $f) {
                $data = $f;
                unset($data['id']);
                $data['template_id'] = $newId;
                Db::insert('form_fields', $data);
            }
            $created++;
        }
        return $created;
    }

    public static function templates($typeId = null)
    {
        $params = [];
        $sql = 'SELECT t.*, rt.name AS type_name, d.name AS dept_name, l.name AS level_name,
                       (SELECT COUNT(*) FROM form_fields f WHERE f.template_id = t.id AND f.parent_field_id = 0) AS field_count
                FROM form_templates t
                LEFT JOIN report_types rt ON rt.id = t.type_id
                LEFT JOIN sys_departments d ON d.id = t.dept_id
                LEFT JOIN sys_levels l ON l.id = t.level_id';
        if ($typeId) {
            $sql .= ' WHERE t.type_id = ?';
            $params[] = (int) $typeId;
        }
        $sql .= ' ORDER BY t.sort_no ASC, t.id ASC';
        return Db::all($sql, $params);
    }

    public static function template($id)
    {
        return Db::one('SELECT * FROM form_templates WHERE id = ?', [(int) $id]);
    }

    public static function saveTemplate(array $data, $id = null)
    {
        if ($id) {
            Db::update('form_templates', $data, 'id = ?', [(int) $id]);
            return (int) $id;
        }
        return Db::insert('form_templates', $data);
    }

    public static function deleteTemplate($id)
    {
        Db::delete('form_fields', 'template_id = ?', [(int) $id]);
        Db::delete('form_templates', 'id = ?', [(int) $id]);
    }

    public static function duplicateTemplate($id)
    {
        $tpl = self::template($id);
        if (!$tpl) {
            return 0;
        }
        $newId = Db::insert('form_templates', [
            'name'       => $tpl['name'] . '（副本）',
            'type_id'    => $tpl['type_id'],
            'dept_id'    => $tpl['dept_id'],
            'level_id'   => $tpl['level_id'],
            'is_default' => 0,
            'status'     => 1,
            'sort_no'    => (int) $tpl['sort_no'] + 1,
        ]);
        $map = [];
        foreach (Db::all('SELECT * FROM form_fields WHERE template_id = ? AND parent_field_id = 0 ORDER BY sort_no', [$id]) as $f) {
            $map[(int) $f['id']] = self::copyField($f, $newId, 0);
        }
        foreach (Db::all('SELECT * FROM form_fields WHERE template_id = ? AND parent_field_id > 0 ORDER BY sort_no', [$id]) as $f) {
            $parent = isset($map[(int) $f['parent_field_id']]) ? $map[(int) $f['parent_field_id']] : 0;
            self::copyField($f, $newId, $parent);
        }
        return $newId;
    }

    private static function copyField(array $f, $templateId, $parentId)
    {
        $data = $f;
        unset($data['id']);
        $data['template_id'] = $templateId;
        $data['parent_field_id'] = $parentId;
        return Db::insert('form_fields', $data);
    }

    /** 字段树：明细表带子字段 */
    public static function fieldTree($templateId)
    {
        $rows = Db::all('SELECT * FROM form_fields WHERE template_id = ? ORDER BY sort_no ASC, id ASC', [(int) $templateId]);
        $tops = [];
        $children = [];
        foreach ($rows as $row) {
            if ((int) $row['parent_field_id'] === 0) {
                $row['children'] = [];
                $tops[(int) $row['id']] = $row;
            } else {
                $children[(int) $row['parent_field_id']][] = $row;
            }
        }
        foreach ($tops as $id => $row) {
            $tops[$id]['children'] = isset($children[$id]) ? $children[$id] : [];
        }
        return array_values($tops);
    }

    public static function field($id)
    {
        return Db::one('SELECT * FROM form_fields WHERE id = ?', [(int) $id]);
    }

    public static function saveField(array $data, $id = null)
    {
        if ($id) {
            Db::update('form_fields', $data, 'id = ?', [(int) $id]);
            return (int) $id;
        }
        if (!isset($data['sort_no']) || !$data['sort_no']) {
            $max = (int) Db::value('SELECT MAX(sort_no) FROM form_fields WHERE template_id = ? AND parent_field_id = ?', [$data['template_id'], $data['parent_field_id']]);
            $data['sort_no'] = $max + 1;
        }
        return Db::insert('form_fields', $data);
    }

    public static function deleteField($id)
    {
        Db::delete('form_fields', 'parent_field_id = ?', [(int) $id]);
        Db::delete('form_fields', 'id = ?', [(int) $id]);
    }

    /** 上移/下移 */
    public static function moveField($id, $dir)
    {
        $field = self::field($id);
        if (!$field) {
            return false;
        }
        $siblings = Db::all(
            'SELECT * FROM form_fields WHERE template_id = ? AND parent_field_id = ? ORDER BY sort_no ASC, id ASC',
            [$field['template_id'], $field['parent_field_id']]
        );
        $index = -1;
        foreach ($siblings as $i => $s) {
            if ((int) $s['id'] === (int) $id) {
                $index = $i;
            }
        }
        $target = $dir === 'up' ? $index - 1 : $index + 1;
        if ($index < 0 || !isset($siblings[$target])) {
            return false;
        }
        Db::update('form_fields', ['sort_no' => (int) $siblings[$target]['sort_no']], 'id = ?', [$siblings[$index]['id']]);
        Db::update('form_fields', ['sort_no' => (int) $siblings[$index]['sort_no']], 'id = ?', [$siblings[$target]['id']]);
        return true;
    }

    /** 初始化默认周报模板（对齐你现在多维表格的结构） */
    public static function seedDefaultWeekly()
    {
        $type = PeriodService::typeByCode('weekly');
        if (!$type) {
            return 0;
        }
        $exists = Db::value('SELECT id FROM form_templates WHERE type_id = ? AND is_default = 1', [$type['id']]);
        if ($exists) {
            return (int) $exists;
        }
        $tplId = Db::insert('form_templates', [
            'name'       => '默认周报模板',
            'type_id'    => $type['id'],
            'dept_id'    => 0,
            'level_id'   => 0,
            'is_default' => 1,
            'status'     => 1,
            'sort_no'    => 1,
        ]);

        $sort = 0;
        $add = function ($data) use ($tplId, &$sort) {
            $sort++;
            $data['template_id'] = $tplId;
            $data['sort_no'] = $sort;
            return Db::insert('form_fields', $data);
        };

        $add(['group_name' => '', 'label' => '汇报日期', 'field_key' => 'report_date', 'field_type' => 'date', 'required' => 1,
              'default_value' => 'period_deadline_date', 'col_width' => 160,
              'visible_condition_json' => null, 'options_json' => null, 'editable_roles_json' => null,
              'formula' => null, 'stat_enabled' => 0]);
        $add(['group_name' => '', 'label' => '文字提示', 'field_key' => 'tip', 'field_type' => 'notice',
              'default_value' => '请于本周最后一个工作日 23:59 前提交；日期由系统按周期自动生成。', 'col_width' => 12]);
        $add(['group_name' => '', 'label' => '汇报人', 'field_key' => 'user_id', 'field_type' => 'user', 'required' => 1,
              'default_value' => 'current_user', 'col_width' => 160]);
        $add(['group_name' => '', 'label' => '部门', 'field_key' => 'dept_id', 'field_type' => 'dept', 'required' => 1,
              'default_value' => 'current_dept', 'col_width' => 160]);
        $add(['group_name' => '本周数据', 'label' => '本周播放量', 'field_key' => 'play_count', 'field_type' => 'number',
              'required' => 1, 'stat_enabled' => 1, 'col_width' => 140]);
        $add(['group_name' => '本周数据', 'label' => '发布条数', 'field_key' => 'publish_count', 'field_type' => 'number',
              'required' => 1, 'stat_enabled' => 1, 'col_width' => 140]);
        $add(['group_name' => '本周数据', 'label' => '本周销量金额', 'field_key' => 'sales_amount', 'field_type' => 'money',
              'required' => 1, 'stat_enabled' => 1, 'col_width' => 160]);

        $blocks = [
            ['本周工作完成情况', 'block_done', 1, [['工作大项', 'work_category', 'work_category', 0], ['工作内容', 'work_content', 'text', 1], ['具体完成情况', 'work_result', 'textarea', 1]]],
            ['计划外工作', 'block_extra', 0, [['计划外工作', 'extra_content', 'text', 1], ['完成情况', 'extra_result', 'textarea', 1]]],
            ['下周工作计划', 'block_next', 1, [['工作大项', 'next_category', 'work_category', 0], ['工作计划', 'next_plan', 'text', 1], ['预计完成情况', 'next_expect', 'textarea', 1]]],
        ];
        foreach ($blocks as $block) {
            $parentId = $add(['group_name' => '', 'label' => $block[0], 'field_key' => $block[1], 'field_type' => 'table',
                              'required' => $block[2], 'col_width' => 12]);
            foreach ($block[3] as $sub) {
                $add(['parent_field_id' => $parentId, 'group_name' => '', 'label' => $sub[0], 'field_key' => $sub[1],
                      'field_type' => $sub[2], 'required' => $sub[3], 'col_width' => 200]);
            }
        }
        return $tplId;
    }
}
