<?php
/** 单行文本 —— 移植自 原主题 libs/admin/Text.php */

if (!defined('ABSPATH')) exit;

class HF_Text extends HF_Form_Element
{
    public function render(array $current = array())
    {
        $value = $current[$this->name] ?? $this->default;
        $this->open();
        printf(
            '<input class="hf-input" type="text" id="%1$s" name="%2$s" value="%3$s" autocomplete="off" />',
            esc_attr($this->name . '-0'),
            esc_attr($this->fieldName()),
            esc_attr(is_scalar($value) ? (string) $value : '')
        );
        $this->close();
    }
}