<?php
/**
 * Request.php —— 移植自 原主题 libs/Request.php。
 *
 * 原文件是原 CMS 的 themeInit($self) 主题启动钩子：设置运行时选项 →
 * 初始化扩展字段 → 初始化全局常量 → 分发 Ajax 请求。
 * WordPress 下同名函数挂到 after_setup_theme（早于模板渲染），
 * 参数与调用形态保持不变。
 *
 * 原 bootstrap 中的错误输出压制语句未移植。
 */

if (!defined('ABSPATH')) exit;

require_once HF_THEME_DIR . 'libs/CDN.php';
require_once HF_THEME_DIR . 'libs/I18n.php';
require_once HF_THEME_DIR . 'libs/utils/Database.php';
require_once HF_THEME_DIR . 'libs/Utils.php';

// Content 渲染层与 Ajax 接口由各自模块提供，存在即引入（避免加载顺序耦合）
if (is_file(HF_THEME_DIR . 'libs/Content.php')) {
    require_once HF_THEME_DIR . 'libs/Content.php';
}
if (is_file(HF_THEME_DIR . 'libs/interface/Ajax.php')) {
    require_once HF_THEME_DIR . 'libs/interface/Ajax.php';
}

if (!function_exists('themeInit')) {
    /**
     * @param mixed $self 原为主题对象；WordPress 下不使用，保留以兼容调用形态
     */
    function themeInit($self = null)
    {
        mset('show_footer', 1);
        mset('post_content', 2);
        mset('typecho_content', true);

        HF_Database::initField();
        HF_Utils::initGlobalDefine();

        HF_I18n::setLang(determine_locale());

        if (class_exists('HF_Ajax')) {
            HF_Ajax::request();
            if (!empty($_POST)) {
                HF_Ajax::post();
            }
        }
    }
}

add_action('after_setup_theme', 'themeInit', 5);