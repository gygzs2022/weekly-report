<?php
namespace App\Controllers\Admin;

use App\Core\Controller;
use App\Core\Db;
use App\Core\Logger;
use App\Services\FormService;
use App\Services\PeriodService;

class FormController extends Controller
{
    public function index()
    {
        $this->needAdmin();
        $this->view('admin/form/index', [
            'title'     => '表单模板',
            'active'    => 'form',
            'templates' => FormService::templates(),
            'types'     => PeriodService::types(),
        ], 'layouts/admin');
    }

    /** 为已启用但还没有模板的报表类型生成模板 */
    public function seedTypes()
    {
        $this->needAdmin();
        if (!$this->isPost()) {
            $this->redirect(admin_url('form', 'index'));
        }
        $this->checkCsrf();
        $n = FormService::seedMissingTypes();
        flash('success', $n > 0 ? ('已为 ' . $n . ' 种报表类型生成模板（复制自默认周报模板）') : '所有启用的报表类型都已经有模板了');
        $this->redirect(admin_url('form', 'index'));
    }

    public function saveTemplate()
    {
        $this->needAdmin();
        if (!$this->isPost()) {
            $this->redirect(admin_url('form', 'index'));
        }
        $this->checkCsrf();
        $id = $this->int('id');
        $name = $this->str('name');
        if ($name === '') {
            flash('error', '模板名称不能为空');
            $this->redirect(admin_url('form', 'index'));
        }
        $isDefault = $this->int('is_default') ? 1 : 0;
        $typeId = $this->int('type_id');
        if ($isDefault) {
            Db::execute('UPDATE form_templates SET is_default = 0 WHERE type_id = ?', [$typeId]);
        }
        $data = [
            'name'       => $name,
            'type_id'    => $typeId,
            'dept_id'    => $this->int('dept_id'),
            'level_id'   => $this->int('level_id'),
            'is_default' => $isDefault,
            'status'     => $this->int('status', 1) ? 1 : 0,
            'sort_no'    => $this->int('sort_no'),
        ];
        $newId = FormService::saveTemplate($data, $id ?: null);
        Logger::audit($id ? 'form_template_update' : 'form_template_create', 'form_template', $newId, $data);
        flash('success', '模板「' . $name . '」已保存');
        $this->redirect(admin_url('form', 'edit', ['id' => $newId]));
    }

    public function deleteTemplate()
    {
        $this->needAdmin();
        if (!$this->isPost()) {
            $this->redirect(admin_url('form', 'index'));
        }
        $this->checkCsrf();
        $id = $this->int('id');
        if (Db::count('reports', 'template_id = ?', [$id]) > 0) {
            flash('error', '已经有报告在用这个模板，不能删除');
            $this->redirect(admin_url('form', 'index'));
        }
        FormService::deleteTemplate($id);
        Logger::audit('form_template_delete', 'form_template', $id);
        flash('success', '模板已删除');
        $this->redirect(admin_url('form', 'index'));
    }

    public function duplicate()
    {
        $this->needAdmin();
        if (!$this->isPost()) {
            $this->redirect(admin_url('form', 'index'));
        }
        $this->checkCsrf();
        $id = FormService::duplicateTemplate($this->int('id'));
        flash('success', '已复制模板，可以在此基础上改');
        $this->redirect(admin_url('form', 'edit', ['id' => $id]));
    }

    public function edit()
    {
        $this->needAdmin();
        $id = $this->int('id');
        $tpl = FormService::template($id);
        if (!$tpl) {
            flash('error', '模板不存在');
            $this->redirect(admin_url('form', 'index'));
        }
        $editing = null;
        if ($this->int('field_id')) {
            $editing = FormService::field($this->int('field_id'));
        }
        $this->view('admin/form/edit', [
            'title'      => '编辑模板 · ' . $tpl['name'],
            'active'     => 'form',
            'tpl'        => $tpl,
            'tree'       => FormService::fieldTree($id),
            'types'      => PeriodService::types(),
            'fieldTypes' => FormService::fieldTypes(),
            'editing'    => $editing,
            'deptTree'   => \App\Services\OrgService::deptTree(),
            'levels'     => \App\Services\OrgService::levels(),
        ], 'layouts/admin');
    }

    public function saveField()
    {
        $this->needAdmin();
        if (!$this->isPost()) {
            $this->redirect(admin_url('form', 'index'));
        }
        $this->checkCsrf();
        $templateId = $this->int('template_id');
        $id = $this->int('id');
        $label = $this->str('label');
        if ($label === '') {
            flash('error', '字段名称不能为空');
            $this->redirect(admin_url('form', 'edit', ['id' => $templateId]));
        }
        $options = $this->input('options_text', '');
        $optionsJson = null;
        if (is_string($options) && trim($options) !== '') {
            $list = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/u', $options))));
            $optionsJson = json_encode($list, JSON_UNESCAPED_UNICODE);
        }
        $data = [
            'template_id'     => $templateId,
            'parent_field_id' => $this->int('parent_field_id'),
            'group_name'      => $this->str('group_name'),
            'label'           => $label,
            'field_key'       => $this->str('field_key') !== '' ? $this->str('field_key') : ('f_' . substr(md5($label . microtime()), 0, 8)),
            'field_type'      => $this->str('field_type', 'text'),
            'options_json'    => $optionsJson,
            'required'        => $this->int('required') ? 1 : 0,
            'default_value'   => $this->str('default_value'),
            'formula'         => $this->str('formula'),
            'stat_enabled'    => $this->int('stat_enabled') ? 1 : 0,
            'col_width'       => max(60, $this->int('col_width', 160)),
            'sort_no'         => $this->int('sort_no'),
        ];
        // 字段标识在同一模板内不能重复
        $dup = Db::value('SELECT id FROM form_fields WHERE template_id = ? AND field_key = ? AND id <> ?', [$templateId, $data['field_key'], $id]);
        if ($dup) {
            flash('error', '字段标识 ' . $data['field_key'] . ' 已存在，换一个');
            $this->redirect(admin_url('form', 'edit', ['id' => $templateId, 'field_id' => $id]));
        }
        $newId = FormService::saveField($data, $id ?: null);
        Logger::audit($id ? 'form_field_update' : 'form_field_create', 'form_field', $newId, ['label' => $label]);
        flash('success', '字段「' . $label . '」已保存');
        $this->redirect(admin_url('form', 'edit', ['id' => $templateId]));
    }

    public function deleteField()
    {
        $this->needAdmin();
        if (!$this->isPost()) {
            $this->redirect(admin_url('form', 'index'));
        }
        $this->checkCsrf();
        $field = FormService::field($this->int('id'));
        if ($field) {
            FormService::deleteField($field['id']);
            Logger::audit('form_field_delete', 'form_field', $field['id'], ['label' => $field['label']]);
            flash('success', '字段已删除' . ((int) $field['parent_field_id'] === 0 && $field['field_type'] === 'table' ? '（含其下子字段）' : ''));
        }
        $this->redirect(admin_url('form', 'edit', ['id' => $field ? $field['template_id'] : 0]));
    }

    public function moveField()
    {
        $this->needAdmin();
        if (!$this->isPost()) {
            $this->redirect(admin_url('form', 'index'));
        }
        $this->checkCsrf();
        $field = FormService::field($this->int('id'));
        if ($field) {
            FormService::moveField($field['id'], $this->str('dir', 'up'));
        }
        $this->redirect(admin_url('form', 'edit', ['id' => $field ? $field['template_id'] : 0]));
    }
}
