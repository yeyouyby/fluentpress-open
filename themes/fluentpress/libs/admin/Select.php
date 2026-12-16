<?php
/** 下拉选择 —— 移植自 原主题 libs/admin/Select.php */

if (!defined('ABSPATH')) exit;

class HF_Select extends HF_Form_Element
{
    public function render(array $current = array())
    {
        $value = (string) ($current[$this->name] ?? $this->default);
        $this->open();
        printf(
            '<div class="hf-select-wrap"><select class="hf-select" id="%1$s" name="%2$s">',
            esc_attr($this->name . '-0'),
            esc_attr($this->fieldName())
        );
        foreach ($this->options as $key => $label) {
            printf(
                '<option value="%1$s"%2$s>%3$s</option>',
                esc_attr((string) $key),
                selected((string) $key, $value, false),
                esc_html(wp_strip_all_tags((string) $label))
            );
        }
        echo '</select><span class="hf-select__chevron" aria-hidden="true"></span></div>';
        $this->close();
    }
}