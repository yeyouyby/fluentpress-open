<?php
/** 多行文本 —— 移植自 原主题 libs/admin/Textarea.php */

if (!defined('ABSPATH')) exit;

class HF_Textarea extends HF_Form_Element
{
    protected $mode = 'textarea';

    public $rows = 6;

    public function rows(int $rows)
    {
        $this->rows = $rows;
        return $this;
    }

    public function render(array $current = array())
    {
        $value = $current[$this->name] ?? $this->default;
        $this->open('hf-field--wide');
        printf(
            '<textarea class="hf-textarea" id="%1$s" name="%2$s" rows="%3$d" spellcheck="false">%4$s</textarea>',
            esc_attr($this->name . '-0'),
            esc_attr($this->fieldName()),
            $this->rows,
            esc_textarea(is_scalar($value) ? (string) $value : '')
        );
        $this->close();
    }
}