<?php
/**
 * Plugin Name: FluentPress Core
 * Description: FluentPress 的内容与站点维护插件，提供独立的 Markdown 与 LaTeX 写作页、编辑区块、相关文章、内容目录、发布检查、评论、友链、搜索索引和播放器服务。
 * Version:     1.10.0
 * Author:      FluentPress Contributors
 * License:     AGPL-3.0-only
 * License URI: https://www.gnu.org/licenses/agpl-3.0.html
 * Text Domain: fluentpress-core
 * Requires PHP: 7.4
 */

if (!defined('ABSPATH')) exit;

define('HFC_CORE_VERSION', '1.10.0');
define('HFC_CORE_DIR', plugin_dir_path(__FILE__));
define('HFC_CORE_URL', plugin_dir_url(__FILE__));

require_once HFC_CORE_DIR . 'includes/Options.php';
require_once HFC_CORE_DIR . 'includes/CacheUtil.php';
require_once HFC_CORE_DIR . 'includes/Http.php';
require_once HFC_CORE_DIR . 'includes/Turnstile.php';
require_once HFC_CORE_DIR . 'includes/CloudMail.php';
require_once HFC_CORE_DIR . 'includes/AccountProviders.php';
require_once HFC_CORE_DIR . 'includes/RegisterVerify.php';
require_once HFC_CORE_DIR . 'libs/Tool.php';
require_once HFC_CORE_DIR . 'libs/Meting.php';
require_once HFC_CORE_DIR . 'handle/CommentHandler.php';
require_once HFC_CORE_DIR . 'Action.php';
require_once HFC_CORE_DIR . 'action/ConfigAction.php';
require_once HFC_CORE_DIR . 'manage-links.php';
require_once HFC_CORE_DIR . 'includes/PublicContent.php';
require_once HFC_CORE_DIR . 'includes/RelatedContent.php';
require_once HFC_CORE_DIR . 'includes/ContentDirectory.php';
require_once HFC_CORE_DIR . 'includes/PublishingReview.php';
require_once HFC_CORE_DIR . 'includes/MathMarkdown.php';
require_once HFC_CORE_DIR . 'includes/Writer.php';

register_activation_hook(__FILE__, array('HFC_Plugin', 'activate'));
register_deactivation_hook(__FILE__, array('HFC_Plugin', 'deactivate'));

/**
 * 主类 —— 移植自原 Plugin.php 的 HFC_Plugin。
 * 原 factory() 钩子 → WP add_action/add_filter；
 * 原 Db 查询 → $wpdb（全部 prepare）；Helper::options() → mget()（function_exists 守卫）/ HFC_Options。
 * 公开方法名与原插件保持一致；授权/时光机/豆瓣/编辑器相关方法已移除。
 */
class HFC_Plugin
{
    /* ------------------------------------------------------------------
     * 激活 / 停用（原 activate / deactivate）
     * ------------------------------------------------------------------ */

    public static function activate()
    {
        self::linksInstall();
        self::cacheInstall();

        self::buildSearchIndex();
    }

    public static function deactivate()
    {
        // WP 停用自动卸载钩子与后台页（对应原 Helper::removeAction/removePanel）；
        // 数据表与缓存保留，卸载不丢数据。
    }

    /* ------------------------------------------------------------------
     * 钩子编排（原 activate 中的 factory 钩子注册）
     * ------------------------------------------------------------------ */

    public static function register()
    {
        add_action('init', array(__CLASS__, 'init'));

        // 后台页：友情链接（原 Helper::addPanel）+ 插件设置（原 config 面板）
        add_action('admin_menu', array(__CLASS__, 'adminMenu'));
        add_action('admin_enqueue_scripts', array(__CLASS__, 'adminEnqueue'));
        add_filter('hf_links_output_str', array(__CLASS__, 'filterLinksOutput'), 20, 4);

        // AJAX / admin-post 端点
        HFC_Action::register();
        HFC_Config_Action::register();
        HFC_Comment_Handler::register();
        HFC_Register_Verify::register();
        add_action('admin_post_' . HFC_Account_Providers::ACTION, array('HFC_Account_Providers', 'save'));
        HFC_Public_Content::register();
        HFC_Related_Content::register();
        HFC_Content_Directory::register();
        HFC_Publishing_Review::register();
        HFC_Math_Markdown::register();
        HFC_Writer::register();

        // 内容钩子：列表/Feed 剥离 + 单页权限判定（原 contentEx/excerptEx）
        add_filter('the_content', array(__CLASS__, 'exceptFeed'), 5);
        add_filter('get_the_excerpt', array(__CLASS__, 'exceptFeedForDesc'), 5);
        add_filter('wp_trim_excerpt', array(__CLASS__, 'exceptFeedForDesc'), 20);

        // 评论文本（原 Widget_Abstract_Comments contentEx）
        add_filter('comment_text', array(__CLASS__, 'parse'), 10, 2);
        add_filter('get_comment_text', array(__CLASS__, 'protectCommentText'), 20, 2);
        add_filter('get_comment_excerpt', array(__CLASS__, 'protectCommentExcerpt'), 20, 2);
        add_filter('rest_prepare_comment', array(__CLASS__, 'protectRestComment'), PHP_INT_MAX, 2);
        add_filter('rest_request_before_callbacks', array(__CLASS__, 'restrictRestCommentSearch'), 10, 3);
        add_filter('rest_post_dispatch', array(__CLASS__, 'protectRestCommentCache'), PHP_INT_MAX, 3);
        add_filter('rest_pre_serve_request', array(__CLASS__, 'sendRestCommentCacheHeaders'), PHP_INT_MAX, 3);
        add_filter('rest_pre_insert_comment', array(__CLASS__, 'prepareRestComment'));
        add_filter('xmlrpc_prepare_comment', array(__CLASS__, 'protectXmlRpcComment'), PHP_INT_MAX, 2);
        add_action('send_headers', array('HFC_Comment_Handler', 'exemptPersonalizedResponseFromCache'));

        // 评论发布前限流（原 Widget_Feedback comment；时光机拦截已移除）
        add_filter('preprocess_comment', array(__CLASS__, 'filter'));

        // 评论成功后写活跃日历缓存（原 finishComment）
        add_action('comment_post', array(__CLASS__, 'finishComment'), 10, 2);

        // 搜索索引（原 finishPublish / finishDelete）
        add_action('save_post', array(__CLASS__, 'onSave'), 10, 3);
        add_action('untrash_post', array(__CLASS__, 'onSave'), 10, 1);
        add_action('delete_post', array(__CLASS__, 'onDelete'));
        add_action('trash_post', array(__CLASS__, 'onDelete'));

        // 置顶 / 分类过滤（原 indexHandle / categoryHandle）
        add_action('pre_get_posts', array(__CLASS__, 'sticky'));
        add_action('pre_get_posts', array(__CLASS__, 'CateFilter'));
        add_action('pre_get_posts', array(__CLASS__, 'CategoryCateFilter'));
        add_filter('the_posts', array(__CLASS__, 'stickyPush'), 10, 2);

        // 页脚（原 Widget_Archive footer）
        add_action('wp_footer', array(__CLASS__, 'footer'));
    }

    public static function init()
    {
        load_plugin_textdomain('fluentpress-core', false, dirname(plugin_basename(__FILE__)) . '/languages');

        // 短代码入口：权限短代码兜底拒绝（正常路径由 the_content 钩子先行判定）
        add_shortcode('hide', '__return_empty_string');
        add_shortcode('login', '__return_empty_string');
        add_shortcode('secret', '__return_empty_string');
        // 友链输出短代码（原 parseCallback 正则入口）
        add_shortcode('links', array(__CLASS__, 'linksShortcode'));
        add_shortcode('hfc_links', array(__CLASS__, 'linksShortcode'));
    }

    public static function adminMenu()
    {
        add_menu_page(
            __('友情链接', 'fluentpress-core'),
            __('友情链接', 'fluentpress-core'),
            'manage_options',
            'hfc-manage-links',
            'hfc_manage_links_page',
            'dashicons-admin-links',
            26
        );
        add_options_page(
            __('FluentPress 插件', 'fluentpress-core'),
            __('FluentPress 插件', 'fluentpress-core'),
            'manage_options',
            'hfc-settings',
            array(__CLASS__, 'config')
        );
    }

    public static function adminEnqueue($hook): void
    {
        if (!in_array($hook, array('settings_page_hfc-settings', 'toplevel_page_hfc-manage-links'), true)) {
            return;
        }
        wp_enqueue_style('hfc-admin', HFC_CORE_URL . 'assets/admin.css', array(), HFC_CORE_VERSION);
        if ($hook === 'settings_page_hfc-settings') {
            wp_enqueue_script('hfc-settings-admin', HFC_CORE_URL . 'assets/settings-admin.js', array(), HFC_CORE_VERSION, true);
            wp_localize_script('hfc-settings-admin', 'HFC_SETTINGS_ADMIN', array(
                'matches' => __('找到 %d 个设置分组', 'fluentpress-core'),
            ));
        }
        if ($hook === 'toplevel_page_hfc-manage-links') {
            wp_enqueue_script('hfc-links-admin', HFC_CORE_URL . 'assets/links-admin.js', array(), HFC_CORE_VERSION, true);
            wp_localize_script('hfc-links-admin', 'HFC_LINKS_ADMIN', array(
                'url' => admin_url('admin-ajax.php'),
                'nonce' => wp_create_nonce('hfc_links_edit'),
                'confirm' => __('删除选中的链接？', 'fluentpress-core'),
                'saving' => __('正在保存链接顺序。', 'fluentpress-core'),
                'saved' => __('链接顺序已保存。', 'fluentpress-core'),
                'failed' => __('未能保存顺序。请刷新链接列表后重试。', 'fluentpress-core'),
                'selected' => __('已选择 %d 条链接', 'fluentpress-core'),
            ));
        }
    }

    public static function adminPalette(): string
    {
        if (!class_exists('HF_Palette') || !is_callable(array('HF_Palette', 'colors')) || !is_callable(array('HF_Palette', 'current'))) {
            return '';
        }
        $colors = HF_Palette::colors()[HF_Palette::current()] ?? array();
        $light = sanitize_hex_color($colors['light'] ?? $colors[0] ?? '');
        $dark = sanitize_hex_color($colors['dark'] ?? $colors[1] ?? '');
        return $light && $dark ? '--hfc-palette-light:' . $light . ';--hfc-palette-dark:' . $dark : '';
    }

    public static function adminIcon(string $name, string $fallback): string
    {
        if (function_exists('hf_icon')) {
            $icon = hf_icon($name, array('class' => 'hfc-icon', 'inline' => true));
            if ($icon !== '') {
                return $icon;
            }
        }
        return '<span class="hfc-icon dashicons dashicons-' . esc_attr($fallback) . '" aria-hidden="true"></span>';
    }

    /* ------------------------------------------------------------------
     * 设置面板（原 config()）
     * ------------------------------------------------------------------ */

    public static function config()
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('权限不足。', 'fluentpress-core'), 403);
        }
        $o = HFC_Options::all();
        $notice = isset($_GET['hfc-notice']) ? sanitize_key($_GET['hfc-notice']) : '';
        $messages = array(
            'saved'         => __('设置已保存。', 'fluentpress-core'),
            'music-cleared' => __('清空音乐缓存成功。', 'fluentpress-core'),
            'index-built'   => __('写入搜索数据成功。', 'fluentpress-core'),
            'invalid-settings' => __('设置未保存。请检查选项和数值范围。', 'fluentpress-core'),
            'captcha-missing' => __('设置未保存。请先在服务器配置所选人机验证服务的站点密钥和私钥。', 'fluentpress-core'),
            'registration-mail-missing' => __('设置未保存。请先配置注册邮件所需的站点 SMTP 或 CloudMail。', 'fluentpress-core'),
            'recovery-mail-missing' => __('设置未保存。密码重置所选的 CloudMail 尚未配置完整。', 'fluentpress-core'),
            'invalid-playlist' => __('设置未保存。本地歌单须为有效的 JSON，包含不重复的 ID 和有效音频地址。', 'fluentpress-core'),
            'save-failed' => __('设置写入失败，请稍后重试。', 'fluentpress-core'),
            'saved-cache-failed' => __('设置已保存，音乐缓存未能清除。请重试清除操作。', 'fluentpress-core'),
            'maintenance-failed' => __('维护操作未完成，请稍后重试。', 'fluentpress-core'),
        );
        $success = in_array($notice, array('saved', 'music-cleared', 'index-built'), true);
        $groups = array(
            'posts' => array(__('文章', 'fluentpress-core'), 'file', 'admin-post'),
            'taxonomy' => array(__('分类', 'fluentpress-core'), 'tag', 'category'),
            'search' => array(__('搜索索引', 'fluentpress-core'), 'search', 'search'),
            'player' => array(__('播放器', 'fluentpress-core'), 'music', 'format-audio'),
            'comments' => array(__('评论', 'fluentpress-core'), 'comment', 'admin-comments'),
            'reading' => array(__('阅读工具', 'fluentpress-core'), 'read', 'book-alt'),
            'account' => array(__('注册与邮件', 'fluentpress-core'), 'mail', 'email-alt'),
            'maintenance' => array(__('维护操作', 'fluentpress-core'), 'settings', 'admin-tools'),
        );
        ?>
        <div class="wrap hfc-admin hfc-settings" style="<?php echo esc_attr(self::adminPalette()); ?>">
            <header class="hfc-header hfc-header--overview">
                <div class="hfc-header__content">
                    <span class="hfc-header__icon"><?php echo self::adminIcon('settings', 'admin-tools'); ?></span>
                    <h1><?php esc_html_e('FluentPress Core 设置', 'fluentpress-core'); ?></h1>
                    <p><?php esc_html_e('管理阅读工具、搜索索引、播放器与评论。', 'fluentpress-core'); ?></p>
                    <div class="hfc-header__actions">
                        <a href="#hfc-group-maintenance" class="hfc-btn hfc-btn--glass"><?php echo self::adminIcon('refresh', 'update'); ?><?php esc_html_e('打开维护操作', 'fluentpress-core'); ?></a>
                        <a href="<?php echo esc_url(admin_url('tools.php?page=hfc-publishing')); ?>" class="hfc-btn hfc-btn--glass"><?php echo self::adminIcon('check', 'yes'); ?><?php esc_html_e('发布检查', 'fluentpress-core'); ?></a>
                        <a href="<?php echo esc_url(admin_url(HFC_Action::LINKS_PAGE)); ?>" class="hfc-btn hfc-btn--glass"><?php echo self::adminIcon('link', 'admin-links'); ?><?php esc_html_e('管理友链', 'fluentpress-core'); ?></a>
                    </div>
                </div>
                <dl class="hfc-overview" aria-label="<?php esc_attr_e('已保存的设置', 'fluentpress-core'); ?>">
                    <div class="hfc-overview__item">
                        <dt><?php echo self::adminIcon('search', 'search'); ?><?php esc_html_e('索引更新', 'fluentpress-core'); ?></dt>
                        <dd><?php echo $o['cacheWhen'] === 'true' ? esc_html__('保存文章时更新', 'fluentpress-core') : esc_html__('手动构建', 'fluentpress-core'); ?></dd>
                    </div>
                    <div class="hfc-overview__item">
                        <dt><?php echo self::adminIcon('music', 'format-audio'); ?><?php esc_html_e('音乐码率', 'fluentpress-core'); ?></dt>
                        <dd><?php echo esc_html(sprintf(__('%d kbps', 'fluentpress-core'), (int) $o['bitrate'])); ?></dd>
                    </div>
                </dl>
            </header>
            <?php if ($notice && isset($messages[$notice])): ?>
                <div class="hfc-alert <?php echo $success ? 'hfc-alert--ok' : 'hfc-alert--err'; ?>" role="<?php echo $success ? 'status' : 'alert'; ?>"><?php echo esc_html($messages[$notice]); ?></div>
            <?php endif; ?>

            <div class="hfc-layout">
                <aside class="hfc-sidebar">
                    <div class="hfc-finder" data-hfc-finder hidden>
                        <label for="hfc-settings-query"><?php esc_html_e('查找设置', 'fluentpress-core'); ?></label>
                        <div class="hfc-finder__input">
                            <?php echo self::adminIcon('search', 'search'); ?>
                            <input id="hfc-settings-query" type="search" autocomplete="off" aria-controls="hfc-settings-panel">
                        </div>
                        <span class="hfc-sr-only" data-hfc-result-count aria-live="polite"></span>
                    </div>
                    <nav class="hfc-nav" aria-label="<?php esc_attr_e('设置分类', 'fluentpress-core'); ?>">
                        <?php foreach ($groups as $key => $group): ?>
                            <a href="#hfc-group-<?php echo esc_attr($key); ?>">
                                <?php echo self::adminIcon($group[1], $group[2]); ?>
                                <?php echo esc_html($group[0]); ?>
                            </a>
                        <?php endforeach; ?>
                    </nav>
                </aside>
                <div class="hfc-settings-panel" id="hfc-settings-panel">
            <div class="hfc-card hfc-empty" data-hfc-empty hidden>
                <p><?php esc_html_e('没有匹配的设置。', 'fluentpress-core'); ?></p>
                <button type="button" class="hfc-btn hfc-btn--ghost" data-hfc-clear><?php esc_html_e('清除搜索', 'fluentpress-core'); ?></button>
            </div>
            <form class="hfc-settings-form" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="hfc_save_config" />
                <?php wp_nonce_field('hfc_save_config'); ?>

                <section id="hfc-group-posts" class="hfc-card" aria-labelledby="hfc-heading-posts" tabindex="-1">
                    <h2 id="hfc-heading-posts"><?php echo self::adminIcon($groups['posts'][1], $groups['posts'][2]); ?> <?php echo esc_html($groups['posts'][0]); ?></h2>
                    <div class="hfc-field">
                        <label for="hfc-sticky"><?php esc_html_e('置顶文章的 ID', 'fluentpress-core'); ?></label>
                        <input type="text" id="hfc-sticky" name="hfc[sticky_cids]" value="<?php echo esc_attr($o['sticky_cids']); ?>" aria-describedby="hfc-sticky-help" />
                        <small id="hfc-sticky-help"><?php esc_html_e('按顺序输入文章 ID，以逗号或空格分隔。符合首页筛选条件的文章只在第一页置顶。', 'fluentpress-core'); ?></small>
                    </div>
                </section>

                <section id="hfc-group-taxonomy" class="hfc-card" aria-labelledby="hfc-heading-taxonomy" tabindex="-1">
                    <h2 id="hfc-heading-taxonomy"><?php echo self::adminIcon($groups['taxonomy'][1], $groups['taxonomy'][2]); ?> <?php echo esc_html($groups['taxonomy'][0]); ?></h2>
                    <div class="hfc-fields-split">
                        <div class="hfc-field">
                            <label for="hfc-cate"><?php esc_html_e('首页不显示的分类 ID', 'fluentpress-core'); ?></label>
                            <input type="text" id="hfc-cate" name="hfc[CateId]" value="<?php echo esc_attr($o['CateId']); ?>" aria-describedby="hfc-cate-help" />
                            <small id="hfc-cate-help"><?php esc_html_e('以逗号或空格分隔分类 ID。筛选也适用于置顶文章。', 'fluentpress-core'); ?></small>
                        </div>
                        <div class="hfc-field">
                            <label for="hfc-lock"><?php esc_html_e('从 RSS 隐藏的分类 ID', 'fluentpress-core'); ?></label>
                            <input type="text" id="hfc-lock" name="hfc[LockId]" value="<?php echo esc_attr($o['LockId']); ?>" aria-describedby="hfc-lock-help" />
                            <small id="hfc-lock-help"><?php esc_html_e('以逗号或空格分隔分类 ID。此选项仅影响订阅。访问限制由主题的分类锁管理。', 'fluentpress-core'); ?></small>
                        </div>
                    </div>
                </section>

                <section id="hfc-group-search" class="hfc-card" aria-labelledby="hfc-heading-search" tabindex="-1">
                    <h2 id="hfc-heading-search"><?php echo self::adminIcon($groups['search'][1], $groups['search'][2]); ?> <?php echo esc_html($groups['search'][0]); ?></h2>
                    <div class="hfc-field">
                        <label for="hfc-cachewhen"><?php esc_html_e('实时更新索引', 'fluentpress-core'); ?></label>
                        <select id="hfc-cachewhen" name="hfc[cacheWhen]">
                            <option value="true" <?php selected($o['cacheWhen'], 'true'); ?>><?php esc_html_e('文章保存同时更新搜索索引', 'fluentpress-core'); ?></option>
                            <option value="false" <?php selected($o['cacheWhen'], 'false'); ?>><?php esc_html_e('不实时更新索引（文章特别多时手动构建）', 'fluentpress-core'); ?></option>
                        </select>
                    </div>
                </section>

                <section id="hfc-group-player" class="hfc-card" aria-labelledby="hfc-heading-player" tabindex="-1">
                    <h2 id="hfc-heading-player"><?php echo self::adminIcon($groups['player'][1], $groups['player'][2]); ?> <?php echo esc_html($groups['player'][0]); ?></h2>
                    <p><?php esc_html_e('播放器只解析公开音源和本地歌单。', 'fluentpress-core'); ?></p>
                    <div class="hfc-field">
                        <label for="hfc-bitrate"><?php esc_html_e('解析码率', 'fluentpress-core'); ?></label>
                        <select id="hfc-bitrate" name="hfc[bitrate]">
                            <option value="128" <?php selected((int) $o['bitrate'], 128); ?>>128 kbps</option>
                            <option value="192" <?php selected((int) $o['bitrate'], 192); ?>>192 kbps</option>
                            <option value="320" <?php selected((int) $o['bitrate'], 320); ?>>320 kbps</option>
                        </select>
                    </div>
                    <div class="hfc-field">
                        <label for="hfc-local"><?php esc_html_e('本地 JSON 歌单', 'fluentpress-core'); ?></label>
                        <textarea id="hfc-local" name="hfc[local_playlists]" rows="5" spellcheck="false" aria-describedby="hfc-playlist-help"><?php echo esc_textarea($o['local_playlists']); ?></textarea>
                        <small id="hfc-playlist-help">
                            <?php esc_html_e('在此填写歌单数据，再把对应的来源加入主题的全局播放器歌单。', 'fluentpress-core'); ?>
                            <code><?php echo esc_html('[{"id":"mylist","songs":[{"name":"曲目","url":"https://example.com/music.mp3"}]}]'); ?></code>
                            <code><?php echo esc_html('{"server":"local","type":"playlist","id":"mylist"}'); ?></code>
                        </small>
                    </div>
                </section>

                <section id="hfc-group-comments" class="hfc-card" aria-labelledby="hfc-heading-comments" tabindex="-1">
                    <h2 id="hfc-heading-comments"><?php echo self::adminIcon($groups['comments'][1], $groups['comments'][2]); ?> <?php echo esc_html($groups['comments'][0]); ?></h2>
                    <div class="hfc-field">
                        <label for="hfc-interval"><?php esc_html_e('评论间隔（秒）', 'fluentpress-core'); ?></label>
                        <input type="number" id="hfc-interval" name="hfc[comment_interval]" min="1" value="<?php echo esc_attr($o['comment_interval']); ?>" />
                    </div>
                    <div class="hfc-field">
                        <label for="hfc-hourly"><?php esc_html_e('每小时评论上限（每 IP）', 'fluentpress-core'); ?></label>
                        <input type="number" id="hfc-hourly" name="hfc[comment_hourly]" min="1" value="<?php echo esc_attr($o['comment_hourly']); ?>" />
                    </div>
                </section>

                <section id="hfc-group-reading" class="hfc-card" aria-labelledby="hfc-heading-reading" tabindex="-1">
                    <h2 id="hfc-heading-reading"><?php echo self::adminIcon($groups['reading'][1], $groups['reading'][2]); ?> <?php echo esc_html($groups['reading'][0]); ?></h2>
                    <div class="hfc-fields-split">
                        <div class="hfc-field">
                            <label for="hfc-related-enabled"><?php esc_html_e('相关文章', 'fluentpress-core'); ?></label>
                            <select id="hfc-related-enabled" name="hfc[related_enabled]" aria-describedby="hfc-related-help">
                                <option value="true" <?php selected($o['related_enabled'], 'true'); ?>><?php esc_html_e('自动显示在公开文章底部', 'fluentpress-core'); ?></option>
                                <option value="false" <?php selected($o['related_enabled'], 'false'); ?>><?php esc_html_e('仅使用短代码添加', 'fluentpress-core'); ?></option>
                            </select>
                            <small id="hfc-related-help"><?php esc_html_e('优先推荐相同分类或标签的公开文章。', 'fluentpress-core'); ?></small>
                        </div>
                        <div class="hfc-field">
                            <label for="hfc-related-limit"><?php esc_html_e('推荐数量', 'fluentpress-core'); ?></label>
                            <select id="hfc-related-limit" name="hfc[related_limit]">
                                <?php for ($limit = 2; $limit <= 6; ++$limit): ?>
                                    <option value="<?php echo (int) $limit; ?>" <?php selected($o['related_limit'], $limit); ?>><?php echo esc_html(number_format_i18n($limit)); ?></option>
                                <?php endfor; ?>
                            </select>
                        </div>
                    </div>
                    <p class="hfc-reading-shortcode">
                        <?php esc_html_e('把以下短代码放进页面，可建立带筛选的内容目录。', 'fluentpress-core'); ?>
                        <code>[hfc_content_directory]</code>
                    </p>
                    <p class="hfc-reading-shortcode">
                        <?php esc_html_e('在文章中手动放置相关文章的位置。', 'fluentpress-core'); ?>
                        <code>[hfc_related]</code>
                    </p>
                    <p class="hfc-reading-shortcode">
                        <?php esc_html_e('在「文章 → FluentPress 写作」打开独立编辑器。也可以在区块编辑器插入「Markdown 与 LaTeX」区块。', 'fluentpress-core'); ?>
                    </p>
                </section>

                <div class="hfc-save"><button type="submit" class="hfc-btn"><?php esc_html_e('保存设置', 'fluentpress-core'); ?></button></div>
            </form>

            <section id="hfc-group-account" class="hfc-card" aria-labelledby="hfc-heading-account" tabindex="-1">
                <h2 id="hfc-heading-account"><?php echo self::adminIcon($groups['account'][1], $groups['account'][2]); ?> <?php echo esc_html($groups['account'][0]); ?></h2>
                <p><?php
                    if (!get_option('users_can_register')) {
                        esc_html_e('本站已在 WordPress 常规设置中关闭公开注册。', 'fluentpress-core');
                    } elseif (!HFC_Register_Verify::verificationRequested()) {
                        esc_html_e('本站沿用 WordPress 注册流程，未启用额外的人机验证。', 'fluentpress-core');
                    } elseif (HFC_Register_Verify::enabled() && get_option('default_role') === 'subscriber') {
                        esc_html_e('人机验证已配置。新用户通过同一封邮件验证邮箱并设置密码。', 'fluentpress-core');
                    } else {
                        esc_html_e('本站已要求验证，但配置不完整，公开注册暂不可用。请检查人机验证、邮件服务和默认角色。', 'fluentpress-core');
                    }
                ?></p>
                <?php HFC_Account_Providers::fields(); ?>
            </section>

            <section id="hfc-group-maintenance" class="hfc-card" aria-labelledby="hfc-heading-maintenance" tabindex="-1">
                <h2 id="hfc-heading-maintenance"><?php echo self::adminIcon($groups['maintenance'][1], $groups['maintenance'][2]); ?> <?php echo esc_html($groups['maintenance'][0]); ?></h2>
                <div class="hfc-tools">
                    <form class="hfc-tool" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                        <input type="hidden" name="action" value="hfc_build_search_index" />
                        <?php wp_nonce_field('hfc_config_action'); ?>
                        <button type="submit" class="hfc-btn hfc-btn--ghost" aria-describedby="hfc-reindex-help"><?php echo self::adminIcon('search', 'search'); ?><?php esc_html_e('构建文章索引', 'fluentpress-core'); ?></button>
                        <small id="hfc-reindex-help"><?php esc_html_e('根据站点当前内容重新生成搜索数据。', 'fluentpress-core'); ?></small>
                    </form>
                    <form class="hfc-tool" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                        <input type="hidden" name="action" value="hfc_clear_music_cache" />
                        <?php wp_nonce_field('hfc_config_action'); ?>
                        <button type="submit" class="hfc-btn hfc-btn--ghost" aria-describedby="hfc-refresh-music-help"><?php echo self::adminIcon('refresh', 'update'); ?><?php esc_html_e('清除音乐播放器缓存', 'fluentpress-core'); ?></button>
                        <small id="hfc-refresh-music-help"><?php esc_html_e('清除后，访客刷新页面时会重新加载歌单。', 'fluentpress-core'); ?></small>
                    </form>
                </div>
            </section>
                </div>
            </div>
        </div>
        <?php
    }

    /* ------------------------------------------------------------------
     * 安装 / 缓存（原 linksInstall / linksUpdate / cacheInstall / clearMusicCache）
     * ------------------------------------------------------------------ */

    public static function linksInstall()
    {
        global $wpdb;
        $table = $wpdb->prefix . 'hfc_links';
        $charset = $wpdb->get_charset_collate();
        $sql = "CREATE TABLE {$table} (
            lid int(10) unsigned NOT NULL AUTO_INCREMENT,
            name varchar(200) DEFAULT NULL,
            url varchar(200) DEFAULT NULL,
            sort varchar(200) DEFAULT NULL,
            image varchar(200) DEFAULT NULL,
            description varchar(200) DEFAULT NULL,
            user varchar(200) DEFAULT NULL,
            `order` int(10) unsigned DEFAULT 0,
            PRIMARY KEY  (lid)
        ) {$charset};";
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql);
        return '建立友情链接数据表成功';
    }

    public static function linksUpdate($installDb = null, $type = null, $prefix = null)
    {
        global $wpdb;
        $table = $wpdb->prefix . 'hfc_links';
        $columns = $wpdb->get_col("DESCRIBE {$table}", 0);
        if (!is_array($columns)) {
            return self::linksInstall();
        }
        if (!in_array('user', $columns, true)) {
            $wpdb->query("ALTER TABLE {$table} ADD COLUMN user varchar(200) DEFAULT NULL");
        }
        if (!in_array('order', $columns, true)) {
            $wpdb->query("ALTER TABLE {$table} ADD COLUMN `order` int(10) unsigned DEFAULT 0");
        }
        return '检测到旧版本友情链接数据表，升级成功';
    }

    public static function cacheInstall()
    {
        $cache = new HFC_CacheUtil('install');
        $probe = uniqid('', true);
        $cache->cacheWrite('check', $probe, 60);
        $ok = ($cache->cacheRead('check') === $probe);
        $cache->cacheClearByKey('check');
        return $ok ? 'cache表启动成功' : '缓存层自检失败';
    }

    public static function clearMusicCache(): bool
    {
        // 换用新版本键，不依赖 transient 落在数据库还是持久对象缓存中。
        return update_option('hfc_music_cache_epoch', wp_generate_uuid4(), false);
    }

    /* ------------------------------------------------------------------
     * 搜索索引（原 buildSearchIndex / getPostInfo / checkArray / build）
     * ------------------------------------------------------------------ */

    public static function checkArray($array)
    {
        return ($array == null) ? array() : $array;
    }

    /**
     * 文章可见性信息（原签名保留）。
     * $status: publish / private / waiting / draft；$article_type: post / page / draft。
     */
    public static function getPostInfo($cate_data, $status, $article_type, $article_password)
    {
        $info = array();
        if ($status === 'publish') {
            if (is_array($cate_data) && !empty($cate_data['password'])) {
                $info['type'] = 'lock_category';
                $info['start'] = isset($cate_data['start']) ? $cate_data['start'] : '';
                $info['end'] = isset($cate_data['end']) ? $cate_data['end'] : '';
            }
            if ($article_password !== '') {
                $info['type'] = 'lock_post';
            }
            if (strpos((string) $article_type, 'draft') !== false) {
                $info['type'] = 'draft';
            }
            if (empty($info['type'])) {
                $info['type'] = 'normal';
            }
        } else {
            $info['type'] = $status;
        }
        return $info;
    }

    /** save_post / untrash_post 回调 */
    public static function onSave($post_id, $post = null, $update = null)
    {
        if (wp_is_post_revision($post_id) || wp_is_post_autosave($post_id)) {
            return;
        }
        $post = get_post($post_id);
        if (!$post || $post->post_type !== 'post') {
            return;
        }
        if (in_array($post->post_status, array('trash', 'auto-draft', 'inherit'), true)) {
            return;
        }
        if (hfc_get_option('cacheWhen', 'true') === 'false') {
            return;
        }
        self::buildSearchIndex($post_id, $post);
    }

    /** delete_post / trash_post 回调 */
    public static function onDelete($post_id)
    {
        $post = get_post($post_id);
        if ($post && $post->post_type !== 'post') {
            return;
        }
        self::buildSearchIndex($post_id, null);
    }

    /**
     * 构建搜索索引（原方法名保留）。
     *  - 无参：全量重建（文章 + 评论活跃日历）；
     *  - ($post_id, WP_Post)：增量更新单篇（避免全量重建）；
     *  - ($post_id, null)：删除单篇条目。
     */
    public static function buildSearchIndex($contents = null, $edit = null)
    {
        $cache = new HFC_CacheUtil('search');

        if ($contents !== null && $edit === null) {
            // 删除一篇文章
            $code = self::checkArray(json_decode((string) $cache->cacheRead('search'), true));
            foreach ($code as $i => $item) {
                if (isset($item['cid']) && (int) $item['cid'] === (int) $contents) {
                    unset($code[$i]);
                }
            }
            return $cache->cacheWrite('search', wp_json_encode(array_values($code)), HFC_CacheUtil::$not_expired_time, 'search', false, true);
        }

        if ($contents !== null && $edit instanceof WP_Post) {
            // 增量更新
            $code = self::checkArray(json_decode((string) $cache->cacheRead('search'), true));
            $item = self::buildItem($edit);
            $flag = -1;
            foreach ($code as $i => $old) {
                if (isset($old['cid']) && (int) $old['cid'] === (int) $edit->ID) {
                    $flag = $i;
                    break;
                }
            }
            if ($flag !== -1) {
                $code[$flag] = $item;
            } else {
                $code[] = $item;
            }
            return $cache->cacheWrite('search', wp_json_encode(array_values($code)), HFC_CacheUtil::$not_expired_time, 'search', false, true);
        }

        // 全量重建：单批查询文章，分类关系批量取，避免 N+1
        $posts = get_posts(array(
            'post_type'      => 'post',
            'post_status'    => array('publish', 'private', 'draft', 'pending'),
            'numberposts'    => -1,
            'orderby'        => 'date',
            'order'          => 'DESC',
            'suppress_filters' => true,
        ));
        $catMap = self::categoryMap(wp_list_pluck($posts, 'ID'));
        $code = array();
        foreach ($posts as $post) {
            $code[] = self::buildItem($post, $catMap);
        }
        $indexSaved = $cache->cacheWrite('search', wp_json_encode($code), HFC_CacheUtil::$not_expired_time, 'search', false, true);

        // 评论活跃日历（登录用户已审核评论，近 12 个月）
        $cacheComment = new HFC_CacheUtil('comment');
        $datesSaved = $cacheComment->cacheWrite('comment', self::buildCommentDates(), HFC_CacheUtil::$not_expired_time, 'comment', false, true);
        return $indexSaved && $datesSaved;
    }

    /** 单篇索引条目 */
    private static function buildItem($post, $catMap = null)
    {
        $status = $post->post_status;
        $type = $post->post_type;
        if ($status === 'draft' || $status === 'auto-draft') {
            $type = 'draft';
            $status = 'publish';
        } elseif ($status === 'pending') {
            $status = 'waiting';
        }
        $cate_data = null;
        if ($catMap !== null) {
            $cate_data = isset($catMap[$post->ID]) ? $catMap[$post->ID] : null;
        } else {
            $cats = get_the_category($post->ID);
            if ($cats) {
                $cate_data = json_decode($cats[0]->description, true);
            }
        }
        $info = self::getPostInfo($cate_data, $status, $type, $post->post_password);
        $content = self::stripGated((string) $post->post_content);
        return array(
            'title'   => $post->post_title,
            'date'    => get_post_time('c', true, $post),
            'path'    => get_permalink($post),
            'cid'     => (int) $post->ID,
            'content' => trim(wp_strip_all_tags(strip_shortcodes($content))),
            'info'    => $info,
        );
    }

    /** 批量取文章 → 首个分类描述 JSON（3 条查询，避免 N+1） */
    private static function categoryMap($post_ids)
    {
        global $wpdb;
        $map = array();
        $post_ids = array_filter(array_map('intval', (array) $post_ids));
        if (!$post_ids) {
            return $map;
        }
        $placeholders = implode(',', array_fill(0, count($post_ids), '%d'));
        $rels = $wpdb->get_results($wpdb->prepare(
            "SELECT object_id, term_taxonomy_id FROM {$wpdb->term_relationships} WHERE object_id IN ({$placeholders})",
            $post_ids
        ), ARRAY_A);
        if (!$rels) {
            return $map;
        }
        $ttIds = array_unique(wp_list_pluck($rels, 'term_taxonomy_id'));
        $ttPlaceholders = implode(',', array_fill(0, count($ttIds), '%d'));
        $terms = $wpdb->get_results($wpdb->prepare(
            "SELECT tt.term_taxonomy_id, tt.term_id, tt.description FROM {$wpdb->term_taxonomy} tt INNER JOIN {$wpdb->terms} t ON t.term_id = tt.term_id WHERE tt.taxonomy = 'category' AND tt.term_taxonomy_id IN ({$ttPlaceholders})",
            $ttIds
        ), ARRAY_A);
        $byTT = array();
        foreach ((array) $terms as $term) {
            $byTT[$term['term_taxonomy_id']] = $term;
        }
        foreach ($rels as $rel) {
            $oid = (int) $rel['object_id'];
            if (isset($map[$oid]) || !isset($byTT[$rel['term_taxonomy_id']])) {
                continue;
            }
            $decoded = json_decode($byTT[$rel['term_taxonomy_id']]['description'], true);
            $map[$oid] = is_array($decoded) ? $decoded : null;
        }
        return $map;
    }

    /** 评论活跃日历字符串（原 build('comment')） */
    private static function buildCommentDates()
    {
        global $wpdb;
        $since = gmdate('Y-m-d H:i:s', time() - 31556926);
        $rows = $wpdb->get_col($wpdb->prepare(
            "SELECT comment_date_gmt FROM {$wpdb->comments} WHERE comment_approved = '1' AND user_id > 0 AND comment_type = 'comment' AND comment_date_gmt > %s",
            $since
        ));
        $result = '';
        foreach ((array) $rows as $date) {
            $result .= gmdate('Y-m-d', strtotime($date));
        }
        return $result;
    }

    /* ------------------------------------------------------------------
     * 友情链接表单 / 输出（原 form / LinkExists / output_str / output / parseCallback）
     * ------------------------------------------------------------------ */

    public static function form($action = null)
    {
        $lid = isset($_GET['lid']) ? absint($_GET['lid']) : 0;
        $link = null;
        if ($lid && $action !== 'insert') {
            $link = HFC_Links_Action::get($lid);
            if (!$link) {
                $lid = 0;
            }
        }
        $do = $link ? 'update' : 'insert';
        $sorts = array(
            'ten'    => __('全站链接，首页左侧边栏显示', 'fluentpress-core'),
            'one'    => __('内页链接，在独立页面中显示', 'fluentpress-core'),
            'good'   => __('推荐链接，在独立页面中显示', 'fluentpress-core'),
            'others' => __('失效链接，不会在任何位置输出', 'fluentpress-core'),
        );
        ob_start();
        ?>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <input type="hidden" name="action" value="hfc_links_edit" />
            <input type="hidden" name="do" value="<?php echo esc_attr($do); ?>" />
            <input type="hidden" name="lid" value="<?php echo esc_attr($lid); ?>" />
            <?php wp_nonce_field('hfc_links_edit'); ?>
            <h2 style="font-size:15px;font-weight:600;margin:0 0 12px"><?php echo $link ? esc_html__('编辑链接', 'fluentpress-core') : esc_html__('增加链接', 'fluentpress-core'); ?></h2>
            <div class="hfc-field">
                <label for="hfc-link-name"><?php esc_html_e('链接名称*', 'fluentpress-core'); ?></label>
                <input type="text" id="hfc-link-name" name="name" maxlength="200" required value="<?php echo esc_attr($link ? $link['name'] : ''); ?>" />
            </div>
            <div class="hfc-field">
                <label for="hfc-link-url"><?php esc_html_e('链接地址*', 'fluentpress-core'); ?></label>
                <input type="url" id="hfc-link-url" name="url" maxlength="200" placeholder="https://" required value="<?php echo esc_attr($link ? $link['url'] : ''); ?>" />
            </div>
            <div class="hfc-field">
                <label for="hfc-link-sort"><?php esc_html_e('链接输出位置*', 'fluentpress-core'); ?></label>
                <select id="hfc-link-sort" name="sort">
                    <?php foreach ($sorts as $key => $label): ?>
                        <option value="<?php echo esc_attr($key); ?>" <?php selected($link ? $link['sort'] : 'ten', $key); ?>><?php echo esc_html($label); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="hfc-field">
                <label for="hfc-link-image"><?php esc_html_e('链接图片', 'fluentpress-core'); ?></label>
                <input type="url" id="hfc-link-image" name="image" maxlength="200" value="<?php echo esc_attr($link ? $link['image'] : ''); ?>" />
                <small><?php esc_html_e('需要以 http(s):// 开头，留空表示没有链接图片', 'fluentpress-core'); ?></small>
            </div>
            <div class="hfc-field">
                <label for="hfc-link-description"><?php esc_html_e('链接描述', 'fluentpress-core'); ?></label>
                <textarea id="hfc-link-description" name="description" maxlength="200" rows="3"><?php echo esc_textarea($link ? $link['description'] : ''); ?></textarea>
            </div>
            <button type="submit" class="hfc-btn"><?php echo $link ? esc_html__('编辑链接', 'fluentpress-core') : esc_html__('增加链接', 'fluentpress-core'); ?></button>
            <?php if ($link): ?>
                <a class="hfc-btn hfc-btn--ghost" href="<?php echo esc_url(admin_url(HFC_Action::LINKS_PAGE)); ?>"><?php esc_html_e('取消编辑', 'fluentpress-core'); ?></a>
            <?php endif; ?>
        </form>
        <?php
        return (string) ob_get_clean();
    }

    public static function LinkExists($lid)
    {
        return HFC_Links_Action::exists($lid);
    }

    /** 控制输出格式（原方法名与占位符契约保留） */
    public static function output_str($pattern = null, $links_num = 0, $sort = null)
    {
        if ($pattern === null || $pattern === '' || $pattern === 'SHOW_TEXT') {
            $pattern = "<li><a href=\"{url}\" title=\"{title}\" target=\"_blank\" rel=\"noopener\">{name}</a></li>\n";
        } elseif ($pattern === 'SHOW_IMG') {
            $pattern = "<li><a href=\"{url}\" title=\"{title}\" target=\"_blank\" rel=\"noopener\"><img src=\"{image}\" alt=\"{name}\" /></a></li>\n";
        } elseif ($pattern === 'SHOW_MIX') {
            $pattern = "<li><a href=\"{url}\" title=\"{title}\" target=\"_blank\" rel=\"noopener\"><img src=\"{image}\" alt=\"{name}\" /><span>{name}</span></a></li>\n";
        }
        if ($sort === '') {
            $sort = null;
        }
        $links = HFC_Links_Action::getLinks($sort, (int) $links_num, false);
        $nopic = HFC_CORE_URL . 'assets/image/link.svg';
        $color = array('bg-danger', 'bg-info', 'bg-warning');
        $str = '';
        $echoCount = 0;
        foreach ($links as $link) {
            if (empty($link['image'])) {
                $link['image'] = $nopic;
            }
            if ($link['description'] === '') {
                $link['description'] = '一个神秘的人';
            }
            $specialColor = $color[$echoCount % 3];
            $echoCount++;
            $str .= str_replace(
                array('{lid}', '{name}', '{url}', '{sort}', '{title}', '{description}', '{image}', '{user}', '{color}'),
                array(
                    (int) $link['lid'],
                    esc_html($link['name']),
                    esc_url($link['url']),
                    esc_html($link['sort']),
                    esc_html($link['description']),
                    esc_html($link['description']),
                    esc_url($link['image']),
                    esc_html($link['user']),
                    esc_attr($specialColor),
                ),
                $pattern
            );
        }
        return wp_kses_post($str);
    }

    public static function filterLinksOutput($output, $pattern, $limit, $sort)
    {
        return $output === null ? self::output_str($pattern, $limit, $sort) : $output;
    }

    public static function output($pattern = null, $links_num = 0, $sort = null)
    {
        echo self::output_str($pattern, $links_num, $sort);
    }

    /** 原正则回调入口（保留签名）：[links 数量 分组 模板] */
    public static function parseCallback($matches)
    {
        $links_num = isset($matches[1]) ? $matches[1] : 0;
        $sort = isset($matches[2]) ? $matches[2] : null;
        $pattern = isset($matches[3]) ? $matches[3] : null;
        return self::output_str($pattern, $links_num, $sort);
    }

    /** WP 短代码入口 */
    public static function linksShortcode($atts)
    {
        $atts = shortcode_atts(array('num' => 0, 'sort' => '', 'pattern' => ''), (array) $atts, 'hfc_links');
        return self::output_str($atts['pattern'] !== '' ? $atts['pattern'] : null, (int) $atts['num'], $atts['sort'] !== '' ? $atts['sort'] : null);
    }

    /* ------------------------------------------------------------------
     * 内容 / 评论钩子（原 isFeedPath / parse / exceptFeed / exceptFeedForDesc / filter / finishComment）
     * ------------------------------------------------------------------ */

    public static function isFeedPath()
    {
        return is_feed();
    }

    /** 剥离权限短代码块（列表 / Feed / 摘要上下文） */
    public static function stripGated($text)
    {
        if (class_exists('HF_Content_Access')) {
            return HF_Content_Access::stripRestrictedBlocks($text);
        }

        $text = preg_replace('/\[(login|hide|secret)\](.*?)\[\/\1\]/is', '', (string) $text);
        return preg_replace('/\[(?:login|hide|secret)\b[^\]]*\].*$/is', '', (string) $text);
    }

    /**
     * the_content 钩子：
     *  - 列表 / Feed：剥离 [login]/[hide]/[secret]（原 exceptFeed 语义）；
     *  - 单页：严格权限判定 —— 作者本人 / 管理权限者 / 已审核评论者方可解锁，
     *    不允许“任意登录用户”解锁（[login] 保持原“仅登录可见”语义）。
     */
    public static function exceptFeed($content)
    {
        if (self::isFeedPath() || !is_singular()) {
            return self::stripGated($content);
        }
        $post = get_post();
        if (!$post) {
            return $content;
        }
        $unlock = HFC_Comment_Handler::canUnlock($post->ID);
        $lockedMsg = esc_html__('此处内容需要评论回复后（审核通过）方可阅读。', 'fluentpress-core');
        $secretMsg = esc_html__('此处为私密内容，仅作者与已评论用户可见。', 'fluentpress-core');
        $content = preg_replace_callback('/\[hide\](.*?)\[\/hide\]/sm', function ($m) use ($unlock, $lockedMsg) {
            return $unlock
                ? '<div class="hideContent hf-unlocked">' . "\n\n" . $m[1] . "\n\n" . '</div>'
                : '<div class="hideContent hf-locked">' . $lockedMsg . '</div>';
        }, (string) $content);
        $content = preg_replace_callback('/\[secret\](.*?)\[\/secret\]/sm', function ($m) use ($unlock, $secretMsg) {
            return $unlock
                ? '<div class="hideContent hf-unlocked">' . "\n\n" . $m[1] . "\n\n" . '</div>'
                : '<div class="hideContent hf-locked">' . $secretMsg . '</div>';
        }, $content);
        if (strpos($content, '[login') !== false) {
            $isLogin = is_user_logged_in();
            $loginMsg = esc_html__('该部分仅登录用户可见', 'fluentpress-core');
            $content = preg_replace_callback('/\[login\](.*?)\[\/login\]/sm', function ($m) use ($isLogin, $loginMsg) {
                return $isLogin
                    ? '<div class="hideContent hf-unlocked">' . "\n\n" . $m[1] . "\n\n" . '</div>'
                    : '<div class="hideContent hf-locked">' . $loginMsg . '</div>';
            }, $content);
        }
        return $content;
    }

    /** 摘要钩子：任何摘要上下文都剥离权限块（原 exceptFeedForDesc） */
    public static function exceptFeedForDesc($text)
    {
        return self::stripGated($text);
    }

    private static function commentRestricted($comment, bool $publicOutput = false): bool
    {
        if (!$comment instanceof WP_Comment) {
            return false;
        }
        if (!HFC_Comment_Handler::canReadCommentPost($comment, !$publicOutput)) {
            return true;
        }
        return HFC_Comment_Handler::isPrivateComment($comment)
            && ($publicOutput || !HFC_Comment_Handler::secretVisible($comment));
    }

    public static function protectCommentText($text, $comment)
    {
        if (self::commentRestricted($comment, is_feed())) {
            return __('该评论内容仅获授权的用户可见。', 'fluentpress-core');
        }
        return $text;
    }

    public static function protectCommentExcerpt($text, $commentId)
    {
        if (self::commentRestricted(get_comment($commentId), true)) {
            return __('该评论内容仅获授权的用户可见。', 'fluentpress-core');
        }
        return $text;
    }

    public static function protectRestComment($response, $comment)
    {
        if (!self::commentRestricted($comment)) {
            return $response;
        }

        // A restricted entry preserves its thread position without exposing the
        // author's profile, avatar or additional registered comment fields.
        $data = array_intersect_key($response->get_data(), array('id' => true, 'parent' => true, 'content' => true));
        if (isset($data['content'])) {
            $data['content'] = array(
                'rendered' => esc_html__('该评论内容仅获授权的用户可见。', 'fluentpress-core'),
            );
        }
        $response->set_data($data);
        $response->remove_link('author');
        $response->remove_link('up');
        return $response;
    }

    public static function restrictRestCommentSearch($response, $handler, WP_REST_Request $request)
    {
        $search = $request->get_param('search');
        if (!is_wp_error($response)
            && strtolower(rtrim($request->get_route(), '/')) === '/wp/v2/comments'
            && in_array($request->get_method(), array('GET', 'HEAD'), true)
            && $search !== null && $search !== '' && !current_user_can('moderate_comments')) {
            return new WP_Error('hfc_comment_search_forbidden', __('只有评论审核人员可以搜索评论。', 'fluentpress-core'),
                array('status' => rest_authorization_required_code()));
        }
        return $response;
    }

    private static function restCommentResponseIsPrivate(WP_REST_Request $request): bool
    {
        return preg_match('#^/wp/v2/comments(?:/|$)#i', $request->get_route()) === 1
            || HFC_Comment_Handler::hasPersonalizedView();
    }

    public static function protectRestCommentCache($response, $server, WP_REST_Request $request)
    {
        // Collection and embed assembly drops headers on individual comments.
        if (self::restCommentResponseIsPrivate($request)) {
            $response->header('Cache-Control', HFC_Comment_Handler::PRIVATE_CACHE_CONTROL);
        }
        return $response;
    }

    public static function sendRestCommentCacheHeaders($served, $response, WP_REST_Request $request)
    {
        // This runs after older WordPress builds send their default REST headers.
        if (self::restCommentResponseIsPrivate($request)) {
            HFC_Comment_Handler::sendPrivateCacheHeaders();
        }
        return $served;
    }

    public static function protectXmlRpcComment($data, $comment)
    {
        if (self::commentRestricted($comment)) {
            $data = array_replace($data, array(
                'content' => __('该评论内容仅获授权的用户可见。', 'fluentpress-core'),
                'user_id' => 0,
                'author' => '',
                'author_url' => '',
                'author_email' => '',
                'author_ip' => '',
                'link' => '',
                'post_title' => '',
            ));
        }
        return $data;
    }

    public static function prepareRestComment($data)
    {
        return is_wp_error($data) ? $data : HFC_Comment_Handler::prepareComment($data, false);
    }

    public static function parse($text, $comment = null, $lastResult = null)
    {
        $text = empty($lastResult) ? $text : $lastResult;
        if (self::commentRestricted($comment, is_feed())
            || (!$comment instanceof WP_Comment && stripos((string) $text, '[secret]') !== false)) {
            return '<div class="hideContent hf-locked">' . esc_html__('该评论内容仅获授权的用户可见。', 'fluentpress-core') . '</div>';
        }
        if (HFC_Comment_Handler::isPrivateComment($comment)) {
            return '<p class="commentReview">' . esc_html__('（私密）', 'fluentpress-core') . '</p>'
                . str_ireplace(array('[secret]', '[/secret]'), '', $text);
        }
        return $text;
    }

    /** Apply native limits and persist privacy before WordPress inserts a comment. */
    public static function filter($commentdata)
    {
        if (!wp_doing_ajax()) {
            $interval = (int) hfc_get_option('comment_interval', 60);
            $hourly = (int) hfc_get_option('comment_hourly', 20);
            if (!HFC_Comment_Handler::checkRateLimit('comment', $interval, $hourly)) {
                HFC_Comment_Handler::rejectSubmission(new WP_Error('hfc_comment_rate', '评论太频繁了，请稍后再试。', 429));
            }
        }

        $prepared = HFC_Comment_Handler::prepareComment($commentdata);
        if (is_wp_error($prepared)) {
            HFC_Comment_Handler::rejectSubmission($prepared);
        }
        return $prepared;
    }

    /** 登录用户评论写入活跃日历缓存 */
    public static function finishComment($comment_id, $approved = null)
    {
        $comment = get_comment($comment_id);
        if ($comment && (int) $comment->user_id > 0) {
            $cache = new HFC_CacheUtil('comment');
            $cache->cacheWrite('comment', gmdate('Y-m-d', strtotime($comment->comment_date_gmt)), HFC_CacheUtil::$not_expired_time, 'comment', true, true);
        }
    }

    /* ------------------------------------------------------------------
     * 置顶 / 分类过滤（原 sticky / CateFilter / CategoryCateFilter）
     * ------------------------------------------------------------------ */

    /** 置顶 ID 列表（插件设置 + WP 原生置顶，每请求静态缓存） */
    private static function stickyIds()
    {
        $ids = HFC_Options::idList((string) hfc_get_option('sticky_cids', ''));
        $native = get_option('sticky_posts', array());
        return is_array($native) ? array_values(array_unique(array_merge($ids, array_map('intval', $native)))) : $ids;
    }

    /** 首页主查询排除置顶文章（避免重复；置顶由 stickyPush 压入） */
    public static function sticky($query)
    {
        if (is_admin() || !$query->is_main_query() || !$query->is_home() || $query->is_feed()) {
            return;
        }
        $ids = self::stickyIds();
        if (!$ids) {
            return;
        }
        $query->set('ignore_sticky_posts', true);
        $not_in = array_map('intval', (array) $query->get('post__not_in'));
        $query->set('hfc_sticky_ids', array_values(array_diff($ids, $not_in)));
        $query->set('post__not_in', array_merge($not_in, $ids));
    }

    /** 首页第一页压入置顶文章（原 sticky 的 push 分支） */
    public static function stickyPush($posts, $query)
    {
        if (is_admin() || !$query->is_main_query() || !$query->is_home() || $query->is_feed()) {
            return $posts;
        }
        if ((int) $query->get('paged', 1) > 1) {
            return $posts;
        }
        $ids = $query->get('hfc_sticky_ids', array());
        if (!$ids) {
            return $posts;
        }
        $sticky = get_posts(array(
            'post__in'            => $ids,
            'orderby'             => 'post__in',
            'post_type'           => 'post',
            'post_status'         => 'publish',
            'category__not_in'    => (array) $query->get('category__not_in'),
            'tax_query'           => (array) $query->get('tax_query'),
            'ignore_sticky_posts' => true,
            'numberposts'         => count($ids),
            'suppress_filters'    => true,
        ));
        if (!$sticky) {
            return $posts;
        }
        $existing = wp_list_pluck($posts, 'ID');
        $prepend = array();
        foreach ($sticky as $sp) {
            if (!in_array($sp->ID, $existing, true)) {
                $prepend[] = $sp;
            }
        }
        return array_merge($prepend, $posts);
    }

    /** 首页隐藏分类 / Feed 排除加密分类（原 CateFilter） */
    public static function CateFilter($query)
    {
        if (is_admin()) {
            return;
        }
        $main = $query->is_main_query();
        if ($main && $query->is_feed()) {
            $ids = HFC_Options::idList((string) hfc_get_option('LockId', ''));
        } elseif (($main && $query->is_home())
            || (!$main && is_home() && !is_feed() && in_array($query->get('post_type'), array('', 'post'), true))) {
            // WordPress's Latest Posts block and sidebar lists run secondary queries.
            $ids = HFC_Options::idList((string) hfc_get_option('CateId', ''));
        } else {
            return;
        }
        if ($ids) {
            $query->set('category__not_in', array_values(array_unique(array_merge(
                (array) $query->get('category__not_in'), $ids
            ))));
        }
    }

    /** 加密分类的 Feed 直接 404（原 CategoryCateFilter） */
    public static function CategoryCateFilter($query)
    {
        if (is_admin() || !$query->is_main_query() || !$query->is_feed() || !$query->is_category()) {
            return;
        }
        $lockIds = HFC_Options::idList((string) hfc_get_option('LockId', ''));
        if (!$lockIds) {
            return;
        }
        $cat = (int) $query->get('cat');
        if (!$cat) {
            $slug = $query->get('category_name');
            if ($slug) {
                $term = get_term_by('slug', $slug, 'category');
                $cat = $term ? (int) $term->term_id : 0;
            }
        }
        if ($cat && in_array($cat, $lockIds, true)) {
            $query->set_404();
        }
    }

    /* ------------------------------------------------------------------
     * 其它（原 footer / isPluginAvailable）
     * ------------------------------------------------------------------ */

    public static function footer()
    {
        // 原实现为空占位，保留钩子供主题扩展
    }

    public static function isPluginAvailable($className, $dirName)
    {
        if (!class_exists($className)) {
            return false;
        }
        if (!function_exists('is_plugin_active')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
        return is_plugin_active($dirName . '/' . $dirName . '.php');
    }
}

HFC_Plugin::register();
