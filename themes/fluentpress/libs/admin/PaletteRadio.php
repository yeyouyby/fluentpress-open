<?php
/** One field for the registered accent swatches. */

if (!defined('ABSPATH')) exit;

final class HF_Palette_Radio extends HF_Radio
{
    public function render(array $current = array())
    {
        $chosen = (string) ($current[$this->name] ?? HF_Palette::current());
        $this->open('hf-field--wide');
        $colors = HF_Palette::colors();
        echo '<div class="hf-palette" role="radiogroup" aria-label="' . esc_attr($this->label) . '">';
        $i = 0;
        foreach ($this->options as $key => $label) {
            if (!isset($colors[$key])) {
                continue;
            }
            $id = $this->name . '-' . $i++;
            list($light, $dark) = $colors[$key];
            printf(
                '<label class="hf-palette__choice" for="%1$s" data-hf-palette="%3$s"><input id="%1$s" type="radio" name="%2$s" value="%3$s"%4$s><span class="hf-palette__swatch" aria-hidden="true" style="--hf-palette-light:%5$s;--hf-palette-dark:%6$s"></span><span class="hf-palette__label">%7$s</span></label>',
                esc_attr($id),
                esc_attr($this->fieldName()),
                esc_attr($key),
                checked($chosen, $key, false),
                esc_attr($light),
                esc_attr($dark),
                esc_html($label)
            );
        }
        echo '</div>';
        $this->close();
    }
}
