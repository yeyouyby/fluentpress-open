<?php
/**
 * 资源加载 —— 对应原主题 component/header.php 里的资源编排与 CDN 逻辑。
 * 性能策略：条件加载（按页面类型只加载需要的 CSS/JS）、filemtime 版本号、
 * JS 全部 defer 到 footer、移除核心 emoji、首屏主题防闪烁内联。
 */

if (!defined('ABSPATH')) exit;

class HF_Enqueue
{
    /** filemtime 版本号，带每请求静态缓存避免重复 stat */
    public static function ver(string $rel): string
    {
        static $cache = array();
        if (!isset($cache[$rel])) {
            $t = @filemtime(HF_THEME_DIR . $rel);
            $cache[$rel] = HF_Theme::version . ($t ? '-' . $t : '');
        }
        return $cache[$rel];
    }

    public static function register(): void
    {
        add_action('wp_enqueue_scripts', array(__CLASS__, 'frontend'));
        add_action('wp_head', array(__CLASS__, 'earlyTheme'), 1);
        add_action('wp_head', array(__CLASS__, 'themeColor'), 2);
        add_action('wp_head', array(__CLASS__, 'resourceHints'), 3);
        add_action('wp_head', array(__CLASS__, 'favicon'), 4);
        add_action('init', array(__CLASS__, 'removeEmoji'));
        add_filter('the_posts', array(__CLASS__, 'prefetchThumbs'), 10, 1);
        add_filter('wp_lazy_loading_enabled', array(__CLASS__, 'lazyLoadingEnabled'), 10, 3);
    }

    /** 渲染前批量预取首图附件（N 次查询 → 1 次） */
    public static function prefetchThumbs($posts)
    {
        if (is_admin() || !is_array($posts) || !$posts) {
            return $posts;
        }
        $ids = array();
        foreach ($posts as $p) {
            if (is_object($p) && isset($p->ID)) {
                $ids[] = (int) $p->ID;
            }
        }
        if ($ids) {
            HF_CommonContent::prefetchImageAttachments($ids);
        }
        return $posts;
    }

    public static function lazyLoadingEnabled($enabled, string $tag, string $context): bool
    {
        if (!is_admin() && $tag === 'img' && $context === 'the_content' && !mget('featuresetup__lazyload')) {
            return false;
        }
        return (bool) $enabled;
    }

    public static function removeEmoji(): void
    {
        // 主题与插件均为原生 JS，不依赖 jQuery。用 dequeue 而非 deregister：
        // 第三方插件若声明 jquery 依赖，WP 仍会按依赖重新入队。
        if (!is_admin()) {
            wp_dequeue_script('jquery');
            wp_dequeue_script('jquery-migrate');
        }
        remove_action('wp_head', 'print_emoji_detection_script', 7);
        remove_action('wp_print_styles', 'print_emoji_styles');
        remove_action('admin_print_scripts', 'print_emoji_detection_script');
        remove_action('admin_print_styles', 'print_emoji_styles');
        remove_filter('the_content_feed', 'wp_staticize_emoji');
        remove_filter('comment_text_rss', 'wp_staticize_emoji');
        remove_filter('wp_mail', 'wp_staticize_emoji_for_email');
    }

    /** 首屏防闪烁：在样式表之前确定主题，避免深色页面闪白 */
    public static function earlyTheme(): void
    {
        $file = HF_THEME_DIR . 'assets/js/appearance.js';
        $script = is_readable($file) ? file_get_contents($file) : '';
        if ($script !== '') {
            wp_print_inline_script_tag('window.HF_APPEARANCE=' . wp_json_encode(HF_Appearance::configuration(), JSON_HEX_TAG)
                . ';' . $script, array('id' => 'hf-appearance-js'));
        }
    }

    /** 头像镜像预连接：首屏头像来自第三方域，提前握手 */
    public static function resourceHints(): void
    {
        $host = wp_parse_url(HF_Avatar::mirror(), PHP_URL_HOST);
        if ($host) {
            echo '<link rel="preconnect" href="' . esc_url('https://' . $host) . '" crossorigin>' . "
";
        }
    }

    public static function favicon(): void
    {
        $url = trim((string) mget('favicon', ''));
        if ($url !== '' && HF_Utils::validAssetUrl($url)) {
            remove_action('wp_head', 'wp_site_icon', 99);
            printf('<link rel="icon" href="%s">' . "\n", esc_url($url));
        }
    }

    public static function developerCode(string $key): string
    {
        return defined('DISALLOW_UNFILTERED_HTML') && DISALLOW_UNFILTERED_HTML
            ? '' : (string) mget($key, '');
    }

    public static function themeColor(): void
    {
        $custom = sanitize_hex_color((string) mget('ChromeThemeColor', ''));
        $colors = array('light' => $custom ?: '#edf2f9', 'dark' => $custom ?: '#141b27');
        foreach ($colors as $mode => $value) {
            printf('<meta name="theme-color" media="(prefers-color-scheme: %s)" content="%s" data-hf-theme-color="%s" data-hf-color-light="%s" data-hf-color-dark="%s">' . "\n",
                esc_attr($mode), esc_attr($value), esc_attr($mode), esc_attr($colors['light']), esc_attr($colors['dark']));
        }
    }

    public static function frontend(): void
    {
        $url = HF_Utils::staticAssetBase();

        // 生产为 HTTP/1.1，合并样式表减少往返；bundle.css 由 tools/build-assets.py 生成
        wp_enqueue_style('hf-bundle', $url . 'css/bundle.css', array(), self::ver('assets/css/bundle.css'));
        wp_enqueue_style('fluentpress', get_stylesheet_uri(), array('hf-bundle'), self::ver('style.css'));

        wp_enqueue_script('hf-pjax', $url . 'js/pjax.js', array(), self::ver('assets/js/pjax.js'), array('strategy' => 'defer'));
        wp_enqueue_script('hf-design-system', $url . 'js/design-system.js', array(), self::ver('assets/js/design-system.js'), array('in_footer' => true, 'strategy' => 'defer'));
        wp_enqueue_script('hf-ui', $url . 'js/ui.js', array('hf-design-system'), self::ver('assets/js/ui.js'), array('in_footer' => true, 'strategy' => 'defer'));

        if (is_home() || is_front_page()) {
            wp_enqueue_script('hf-content-options', $url . 'js/content-options.js', array(),
                self::ver('assets/js/content-options.js'), array('in_footer' => true, 'strategy' => 'defer'));
        }

        $post = is_singular() ? get_queried_object() : null;
        if ($post instanceof WP_Post && HF_Content_Access::canRead($post)
            && HF_Utils::getMathjaxOption(hf_post_meta($post->ID, 'mathjax', 'auto'))) {
            $vendor = $url . 'vendor/katex/';
            $defer = array('in_footer' => true, 'strategy' => 'defer');
            wp_enqueue_style('hf-katex', $vendor . 'katex.min.css', array(), '0.19.1');
            wp_enqueue_script('hf-katex', $vendor . 'katex.min.js', array(), '0.19.1', $defer);
            wp_enqueue_script('hf-katex-auto', $vendor . 'contrib/auto-render.min.js', array('hf-katex'), '0.19.1', $defer);
            wp_enqueue_script('hf-math', $url . 'js/math.js', array('hf-katex-auto'), self::ver('assets/js/math.js'), $defer);
        }

        if (mget('featuresetup__starfield')) {
            wp_enqueue_script('hf-starfield', $url . 'js/starfield.js', array(), self::ver('assets/js/starfield.js'), array('in_footer' => true, 'strategy' => 'defer'));
        }

        if (is_singular() && HF_CommentContent::usesNativeComments() && (comments_open() || get_comments_number())) {
            wp_enqueue_style('hf-comments', $url . 'css/comments.css', array('hf-bundle'), self::ver('assets/css/comments.css'));
            wp_enqueue_script('hf-comments', $url . 'js/comments.js', array('hf-design-system'), self::ver('assets/js/comments.js'), array('in_footer' => true, 'strategy' => 'defer'));
            if (class_exists('HFC_Comment_Handler')) {
                wp_localize_script('hf-comments', 'HF_COMMENTS', array(
                    'ajax' => admin_url('admin-ajax.php'),
                    'ajaxEnabled' => HF_CommentContent::usesAjaxComments() ? '1' : '',
                    'nonces' => array(
                        'hfc_comment' => HF_CommentContent::usesAjaxComments() ? wp_create_nonce('hfc_comment') : '',
                        'hfc_comment_like' => wp_create_nonce('hfc_comment_like'),
                    ),
                ));
            }
            if (get_option('thread_comments')) {
                wp_enqueue_script('comment-reply');
            }
        }

        // 播放器开关在 featuresetup 复选组里，不是独立选项；
        // 用访问器的成员判定语法，与 headnav 的 in_array 判定保持同一口径。
        if (mget('featuresetup__musicplayer')) {
            wp_enqueue_style('hf-player', $url . 'css/player.css', array('hf-bundle'), self::ver('assets/css/player.css'));
            wp_enqueue_script('hf-player', $url . 'js/player.js', array('hf-design-system'), self::ver('assets/js/player.js'), array('in_footer' => true, 'strategy' => 'defer'));
            wp_localize_script('hf-player', 'HF_PLAYER', array(
                'api' => admin_url('admin-ajax.php'),
                'action' => 'hfc_meting_api',
                // A removed or renamed track must not return from browser storage.
                'cacheVersion' => get_option('hfc_music_cache_epoch', '') . '-' .
                    substr(hash('sha256', (string) wp_json_encode(HF_Content::globalMusicSources())), 0, 16),
            ));
        }

        wp_localize_script('hf-design-system', 'HF', array(
            'ajax' => admin_url('admin-ajax.php'),
            'themeUrl' => HF_THEME_URL,
            'nonce' => wp_create_nonce('hf_frontend'),
            'isSingular' => is_singular(),
        ));

        $custom = self::developerCode('customCss');
        if ($custom !== '') {
            wp_add_inline_style('fluentpress', $custom);
        }
        $script = self::developerCode('customJs');
        if ($script !== '') {
            wp_add_inline_script('hf-ui', $script);
        }
    }
}

HF_Enqueue::register();
