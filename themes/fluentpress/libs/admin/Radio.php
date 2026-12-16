<?php
/** 单选 —— 移植自 原主题 libs/admin/Radio.php */

if (!defined('ABSPATH')) exit;

class HF_Radio extends HF_Form_Element
{
    public function render(array $current = array())
    {
        $value = (string) ($current[$this->name] ?? $this->default);
        $this->open('hf-field--wide');
        echo '<div class="hf-choice-group" role="radiogroup" aria-label="' . esc_attr($this->label) . '">';
        $i = 0;
        foreach ($this->options as $key => $label) {
            $id = $this->name . '-' . $i++;
            printf(
                '<label class="hf-radio" for="%1$s"><input type="radio" id="%1$s" name="%2$s" value="%3$s"%4$s /><span class="hf-radio__dot" aria-hidden="true"></span><span class="hf-radio__label">%5$s</span></label>',
                esc_attr($id),
                esc_attr($this->fieldName()),
                esc_attr((string) $key),
                checked((string) $key, $value, false),
                wp_kses_post($label)
            );
        }
        echo '</div>';
        $this->close();
    }
}