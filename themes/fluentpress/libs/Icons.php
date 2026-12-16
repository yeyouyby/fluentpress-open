<?php
/**
 * 图标助手 —— 视觉层替换：原主题 fontello/iconfont/Material/Feather 混用，
 * 现统一为微软官方 fluentui-system-icons（MIT，见 assets/icons/LICENSE）。
 *
 * 性能设计：页面内联一份 SVG sprite（每个图标一个 <symbol>），
 * 各处引用 <use>，避免同一图标 path 在 HTML 里重复数十次。
 */

if (!defined('ABSPATH')) exit;

class HF_Icons
{
    /** @var array 本请求实际用到的图标名 */
    private static $used = array();

    /** @var array|null 图标名 => svg 内容缓存 */
    private static $manifest = null;

    private static function dir(): string
    {
        return HF_THEME_DIR . 'assets/icons/';
    }

    public static function has(string $name): bool
    {
        return is_file(self::dir() . $name . '.svg');
    }

    /**
     * 返回图标标记。默认走 sprite 引用；$inline=true 时直接内联（后台等无 sprite 场景）。
     */
    public static function get(string $name, array $args = array()): string
    {
        $name = sanitize_key($name);
        if (!self::has($name)) {
            return '';
        }
        $class = 'hf-icon' . (isset($args['class']) ? ' ' . sanitize_html_class($args['class']) : '');
        $label = isset($args['label']) ? (string) $args['label'] : '';
        $aria = $label !== ''
            ? ' role="img" aria-label="' . esc_attr($label) . '"'
            : ' aria-hidden="true" focusable="false"';

        if (!empty($args['inline'])) {
            $svg = (string) file_get_contents(self::dir() . $name . '.svg');
            $svg = preg_replace('/^<svg\b/', '<svg class="' . esc_attr($class) . '"' . $aria, $svg, 1);
            return (string) $svg;
        }

        self::$used[$name] = true;
        return '<svg class="' . esc_attr($class) . '"' . $aria . ' viewBox="0 0 24 24"><use href="#hf-i-' . $name . '"></use></svg>';
    }

    /** 在 wp_footer 输出本请求用到图标的 sprite */
    public static function sprite(): void
    {
        if (!self::$used) {
            return;
        }
        echo '<svg class="hf-icon-sprite" aria-hidden="true" focusable="false" width="0" height="0" style="position:absolute">';
        foreach (array_keys(self::$used) as $name) {
            $svg = (string) file_get_contents(self::dir() . $name . '.svg');
            // 取 <svg> 内部内容作为 symbol 主体
            $inner = preg_replace('/^<svg[^>]*>|<\/svg>\s*$/', '', $svg);
            echo '<symbol id="hf-i-' . esc_attr($name) . '" viewBox="0 0 24 24">' . $inner . '</symbol>';
        }
        echo '</svg>';
    }
}

if (!function_exists('hf_icon')) {
    function hf_icon(string $name, array $args = array()): string
    {
        return HF_Icons::get($name, $args);
    }
}

add_action('wp_footer', array('HF_Icons', 'sprite'), 99);