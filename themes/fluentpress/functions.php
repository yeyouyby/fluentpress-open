<?php
/**
 * 主题引导 —— 移植自 原主题 functions.php 的 require 编排。
 * 分层顺序与原主题一致：utils → Options → 基础 libs → functions_mine → 表单元素。
 * Typecho 的 Widget/Helper 引导替换为 WordPress 原生主题注册。
 */

if (!defined('ABSPATH')) exit;

define('HF_THEME_DIR', get_template_directory() . '/');
define('HF_THEME_URL', get_template_directory_uri() . '/');

require_once HF_THEME_DIR . 'libs/Options.php';
require_once HF_THEME_DIR . 'libs/Appearance.php';
require_once HF_THEME_DIR . 'libs/Theme.php';
require_once HF_THEME_DIR . 'libs/MediaFolders.php';
require_once HF_THEME_DIR . 'libs/Avatar.php';
require_once HF_THEME_DIR . 'libs/Icons.php';

require_once HF_THEME_DIR . 'libs/utils/Database.php';
require_once HF_THEME_DIR . 'libs/CDN.php';
require_once HF_THEME_DIR . 'libs/Lang.php';
require_once HF_THEME_DIR . 'libs/I18n.php';
require_once HF_THEME_DIR . 'libs/Request.php';
require_once HF_THEME_DIR . 'libs/component/UA.php';
require_once HF_THEME_DIR . 'libs/component/Device.php';
require_once HF_THEME_DIR . 'libs/Utils.php';
require_once HF_THEME_DIR . 'libs/Lock.php';
require_once HF_THEME_DIR . 'libs/ContentAccess.php';

require_once HF_THEME_DIR . 'libs/admin/FormElements.php';
require_once HF_THEME_DIR . 'libs/admin/Text.php';
require_once HF_THEME_DIR . 'libs/admin/Textarea.php';
require_once HF_THEME_DIR . 'libs/admin/Radio.php';
require_once HF_THEME_DIR . 'libs/admin/PaletteRadio.php';
require_once HF_THEME_DIR . 'libs/admin/Checkbox.php';
require_once HF_THEME_DIR . 'libs/admin/Select.php';

require_once HF_THEME_DIR . 'functions_mine.php';
require_once HF_THEME_DIR . 'libs/Settings.php';

require_once HF_THEME_DIR . 'libs/content/CommonContent.php';
require_once HF_THEME_DIR . 'libs/content/TagContent.php';
require_once HF_THEME_DIR . 'libs/content/TypePost.php';
require_once HF_THEME_DIR . 'libs/content/ScodeParse.php';
require_once HF_THEME_DIR . 'libs/content/ScodeContent.php';
require_once HF_THEME_DIR . 'libs/content/IndexContent.php';
require_once HF_THEME_DIR . 'libs/content/PostContent.php';
require_once HF_THEME_DIR . 'libs/content/CommentContent.php';
require_once HF_THEME_DIR . 'libs/content/WidgetContent.php';
require_once HF_THEME_DIR . 'libs/Content.php';

require_once HF_THEME_DIR . 'libs/Enqueue.php';
require_once HF_THEME_DIR . 'libs/Account.php';
require_once HF_THEME_DIR . 'libs/Reader.php';
require_once HF_THEME_DIR . 'libs/Stats.php';
require_once HF_THEME_DIR . 'libs/Seo.php';
require_once HF_THEME_DIR . 'libs/interface/Star.php';
require_once HF_THEME_DIR . 'libs/interface/GetCode.php';

add_action('after_setup_theme', array('HF_Settings_Page', 'bootstrapDefaults'), 1);

/** WordPress 原生主题能力注册（取代 Typecho 的主题信息声明） */
function hf_setup()
{
    load_theme_textdomain('fluentpress', HF_THEME_DIR . 'languages');

    add_theme_support('title-tag');
    add_theme_support('automatic-feed-links');
    add_theme_support('post-thumbnails');
    add_theme_support('custom-logo', array('height' => 64, 'width' => 64, 'flex-height' => true, 'flex-width' => true));
    add_theme_support('html5', array('search-form', 'comment-form', 'comment-list', 'gallery', 'caption', 'style', 'script'));
    add_theme_support('responsive-embeds');
    add_theme_support('align-wide');
    add_theme_support('customize-selective-refresh-widgets');

    // 原主题头图尺寸体系：大头图 / 小头图 / 图片样式
    set_post_thumbnail_size(640, 360, true);
    add_image_size('hf-thumb-large', 640, 360, true);
    add_image_size('hf-thumb-small', 200, 200, true);

    register_nav_menus(array(
        'hf_primary' => __('左侧主导航', 'fluentpress'),
        'hf_bottom'  => __('左侧底部菜单', 'fluentpress'),
        'hf_footer'  => __('页脚导航', 'fluentpress'),
    ));
}
add_action('after_setup_theme', 'hf_setup');

function hf_content_width()
{
    $GLOBALS['content_width'] = 704;
}
add_action('after_setup_theme', 'hf_content_width', 0);

/** 小工具区：对应原右侧边栏与左侧边栏可插拔区域 */
function hf_widgets_init()
{
    register_sidebar(array(
        'name'          => __('右侧边栏', 'fluentpress'),
        'id'            => 'hf-sidebar-right',
        'description'   => __('原主题右侧边栏：热门/最新/随机、博客信息、标签云等', 'fluentpress'),
        'before_widget' => '<div id="%1$s" class="hf-widget hf-card %2$s">',
        'after_widget'  => '</div>',
        'before_title'  => '<h3 class="hf-widget__title">',
        'after_title'   => '</h3>',
    ));
    register_sidebar(array(
        'name'          => __('左侧边栏', 'fluentpress'),
        'id'            => 'hf-sidebar-left',
        'description'   => __('原主题左侧边栏：站长卡与导航之下的可插拔区域', 'fluentpress'),
        'before_widget' => '<div id="%1$s" class="hf-widget hf-card %2$s">',
        'after_widget'  => '</div>',
        'before_title'  => '<h3 class="hf-widget__title">',
        'after_title'   => '</h3>',
    ));
}
add_action('widgets_init', 'hf_widgets_init');

HF_Settings_Page::register();

/**
 * 停用 wptexturize。
 * 它在 the_content 优先级 10 运行，早于本主题在渲染期的短代码解析，
 * 会把短代码属性里的直引号转成弯引号（如 time="2026-11-26 10:21:41"），
 * 导致带空格属性的短代码全部解析失败。弯引号只是排版美化，代价不对等。
 */
add_action('init', function () {
    remove_filter('the_content', 'wptexturize');
    remove_filter('the_title', 'wptexturize');
    remove_filter('comment_text', 'wptexturize');
});

/**
 * 核心搜索区块与小工具统一改用主题的胶囊搜索组件，
 * 避免站内出现两种外观不一致的搜索框。
 */
function hf_unify_search($block_content, $block)
{
    if (!is_admin()) {
        ob_start();
        get_search_form();
        return (string) ob_get_clean();
    }
    return $block_content;
}
add_filter('render_block_core/search', 'hf_unify_search', 10, 2);