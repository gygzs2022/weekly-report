<?php
namespace App\Core;

class Validator
{
    private $errors = [];
    private $data;

    public function __construct(array $data)
    {
        $this->data = $data;
    }

    public function required($field, $label)
    {
        $v = isset($this->data[$field]) ? trim((string) $this->data[$field]) : '';
        if ($v === '') {
            $this->errors[$field] = $label . '不能为空';
        }
        return $this;
    }

    public function minLength($field, $len, $label)
    {
        $v = isset($this->data[$field]) ? (string) $this->data[$field] : '';
        if ($v !== '' && mb_strlen($v) < $len) {
            $this->errors[$field] = $label . '至少 ' . $len . ' 位';
        }
        return $this;
    }

    public function numeric($field, $label)
    {
        $v = isset($this->data[$field]) ? $this->data[$field] : '';
        if ($v !== '' && !is_numeric($v)) {
            $this->errors[$field] = $label . '必须是数字';
        }
        return $this;
    }

    public function fails()
    {
        return !empty($this->errors);
    }

    public function errors()
    {
        return $this->errors;
    }

    public function firstError()
    {
        foreach ($this->errors as $msg) {
            return $msg;
        }
        return '';
    }
}
