<?php
/** 多选 —— 移植自 原主题 libs/admin/Checkbox.php（原 multiMode 语义内建） */

if (!defined('ABSPATH')) exit;

class HF_Checkbox extends HF_Form_Element
{
    protected $multi = true;

    public function render(array $current = array())
    {
        $value = $current[$this->name] ?? $this->default;
        $selected = is_array($value) ? array_map('strval', array_filter($value, 'is_scalar')) : array((string) $value);
        $this->open('hf-field--wide');
        echo '<input type="hidden" name="' . esc_attr($this->fieldName()) . '" value="">';
        echo '<div class="hf-choice-group hf-choice-group--grid">';
        $i = 0;
        foreach ($this->options as $key => $label) {
            $id = $this->name . '-' . $i++;
            printf(
                '<label class="hf-checkbox" for="%1$s"><input type="checkbox" id="%1$s" name="%2$s" value="%3$s"%4$s /><span class="hf-checkbox__box" aria-hidden="true"></span><span class="hf-checkbox__label">%5$s</span></label>',
                esc_attr($id),
                esc_attr($this->fieldName()),
                esc_attr((string) $key),
                checked(in_array((string) $key, $selected, true), true, false),
                wp_kses_post($label)
            );
        }
        echo '</div>';
        $this->close();
    }
}