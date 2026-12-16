<?php
/**
 * Plugin Name: FluentPress Writer
 * Description: 独立的可视化 Markdown 写作台和支持 LaTeX 的 WordPress 区块。
 * Version: 1.0.0
 * Requires at least: 6.3
 * Requires PHP: 8.0
 * Author: FluentPress Contributors
 * License: AGPL-3.0-only
 * License URI: https://www.gnu.org/licenses/agpl-3.0.html
 * Text Domain: fluentpress-writer
 */
defined('ABSPATH') || exit;

add_action('plugins_loaded', static function () {
    // Retain the existing block and REST names for document compatibility.
    if (defined('HFC_CORE_VERSION') || class_exists('HFC_Writer') || class_exists('HFC_Math_Markdown')) {
        add_action('admin_notices', static function () {
            echo '<div class="notice notice-warning"><p>';
            esc_html_e('已有插件提供 FluentPress 编辑器。FluentPress Writer 已暂停加载，请仅保留一个编辑器。', 'fluentpress-writer');
            echo '</p></div>';
        });
        return;
    }
    define('FPW_VERSION', '1.0.0');
    define('FPW_DIR', plugin_dir_path(__FILE__));
    define('FPW_URL', plugin_dir_url(__FILE__));
    require_once FPW_DIR . 'includes/MathMarkdown.php';
    require_once FPW_DIR . 'includes/Writer.php';
    HFC_Math_Markdown::register();
    HFC_Writer::register();
}, 20);
