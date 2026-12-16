<?php
/**
 * SEO 模块 —— 补齐原主题缺失的现代 SEO 头部（原主题只有 microdata 与分页标题）。
 *
 * 设计原则：
 *   1. 让位优先：检测到主流 SEO 插件（Yoast / Rank Math / AIOSEO / The SEO Framework
 *      / SEOPress / Slim SEO）时整体让位，一个标签都不输出，避免重复 canonical /
 *      description / OG / JSON-LD。核心 rel_canonical 也保持原样交还给插件处理。
 *   2. 不重复造：canonical 单篇走核心 wp_get_canonical_url()；sitemap 用 WP 5.5+ 原生
 *      实现只做过滤；面包屑复用 HF_Content::BreadcrumbNavigation 的同一套判定分支。
 *   3. 性能：所有结果在 `wp` 钩子（查询已解析、模板未渲染）算好并按请求静态缓存，
 *      wp_head 只做 echo，不在头部跑任何额外查询。
 *   4. 安全：属性一律 esc_attr / esc_url，结构化数据一律 wp_json_encode（JSON_HEX_TAG
 *      防止标题/摘要里的 </script>  breakout）。
 *   5. 不输出 keywords meta：现代搜索引擎已忽略该标签，原主题全站同一串关键词属于
 *      负分项，这里明确不做。
 *
 * robots 策略（noindex,follow 而非 noindex,nofollow，保留权重流动）：
 *   - 搜索结果页：内容随 query 无限组合，属于低质重复页（核心默认亦如此）。
 *   - 404：无内容可索引。
 *   - 日期归档：与分类归档高度重复的薄内容页（与 Yoast 默认策略一致）。
 *   - 分页第 4 页起：列表页深层分页价值低，但继续 follow 让蜘蛛爬到文章。
 *   - 已取消页面模板（时光机/bilibili/项目展示/豆瓣）残留页。
 *   其余页面 index,follow，并统一给 max-image-preview:large / max-snippet:-1 /
 *   max-video-preview:-1，放开摘要与大图预览限制。
 */

if (!defined('ABSPATH')) exit;

class HF_Seo
{
    /** meta description 目标长度（中文约 150 字以内，搜索引擎截断阈值附近） */
    const DESC_MAX = 150;

    /** JSON-LD headline 上限（Google 建议 ≤110 字符） */
    const HEADLINE_MAX = 110;

    /** 分页达到该页码起 noindex,follow */
    const DEEP_PAGED = 4;

    /**
     * 已取消的四个页面模板（时光机 cross / bilibili page_bilifan /
     * 项目展示 github / 豆瓣 douban）：不生成结构化数据，并从原生 sitemap 排除。
     * 同时兼容原主题根目录写法与本主题 page-templates 写法。
     */
    const DEAD_TEMPLATES = array(
        'cross.php', 'page_bilifan.php', 'github.php', 'douban.php',
        'page-templates/cross.php', 'page-templates/page_bilifan.php',
        'page-templates/github.php', 'page-templates/douban.php',
    );

    /** @var bool|null 让位判定结果（每请求一次） */
    private static $yield = null;

    /** @var string 命中的插件标识 */
    private static $plugin = '';

    /** @var bool|null 模块总开关 */
    private static $enabled = null;

    /** @var array|null 本页 SEO 上下文（每请求一次） */
    private static $ctx = null;

    /** @var array 文章 ID => 图片信息 */
    private static $images = array();

    /** @var array 已取消模板的页面 ID（仅 sitemap 请求时查询一次） */
    private static $deadIds = null;

    /* ================================================================== *
     * 注册
     * ================================================================== */

    public static function register(): void
    {
        // 查询解析后立刻算好，wp_head 只负责输出
        add_action('wp', array(__CLASS__, 'prepare'), 1);
        add_action('wp_head', array(__CLASS__, 'render'), 5);
        add_filter('document_title_parts', array(__CLASS__, 'titleParts'), 20);
        add_filter('wp_robots', array(__CLASS__, 'robots'), 20);
        add_filter('wp_sitemaps_posts_query_args', array(__CLASS__, 'sitemapPostArgs'), 10, 2);
    }

    /** 预算本页上下文；让位或后台/Feed 场景直接跳过 */
    public static function prepare(): void
    {
        if (!self::active() || is_feed() || is_trackback()) {
            return;
        }
        self::context();
    }

    /** 模块是否接管本页（总开关开 且 未让位给插件 且 非后台） */
    public static function active(): bool
    {
        if (is_admin()) {
            return false;
        }
        if (self::$enabled === null) {
            self::$enabled = (bool) apply_filters('hf_seo_enabled', true);
        }
        return self::$enabled && !self::yielded();
    }

    /**
     * SEO 插件让位检测。
     * 插件在主题 functions.php 之前加载，常量/类此时已就绪；判定结果按请求缓存。
     * 可用 `hf_seo_yield` 过滤器强制覆盖（true=让位，false=坚持自己输出）。
     */
    public static function yielded(): bool
    {
        if (self::$yield !== null) {
            return self::$yield;
        }

        $plugin = '';
        if (defined('WPSEO_VERSION')) {
            $plugin = 'wordpress-seo';
        } elseif (class_exists('RankMath')) {
            $plugin = 'rank-math';
        } elseif (defined('AIOSEO_VERSION') || defined('AIOSEOP_VERSION')) {
            $plugin = 'all-in-one-seo-pack';
        } elseif (defined('THE_SEO_FRAMEWORK_VERSION')) {
            $plugin = 'the-seo-framework';
        } elseif (defined('SEOPRESS_VERSION')) {
            $plugin = 'seopress';
        } elseif (defined('SLIM_SEO_VER')) {
            $plugin = 'slim-seo';
        }

        self::$plugin = $plugin;
        self::$yield  = (bool) apply_filters('hf_seo_yield', $plugin !== '', $plugin);
        return self::$yield;
    }

    /** 命中的插件标识，空串表示没有插件 */
    public static function detectedPlugin(): string
    {
        self::yielded();
        return self::$plugin;
    }

    /* ================================================================== *
     * 输出
     * ================================================================== */

    /** wp_head 唯一出口：只 echo 已缓存的结果 */
    public static function render(): void
    {
        if (!self::active() || is_feed() || is_trackback()) {
            return;
        }

        // 核心 rel_canonical 在优先级 10，这里（5）摘掉它，统一由本模块输出，
        // 避免单篇出现两条 canonical；让位时不会执行到这里，核心标签原样保留。
        remove_action('wp_head', 'rel_canonical');

        $c = self::context();
        $out = "<!-- SEO by FluentPress -->\n";

        if ($c['canonical'] !== '') {
            $out .= '<link rel="canonical" href="' . esc_url($c['canonical']) . "\" />\n";
        }
        if ($c['description'] !== '') {
            $out .= '<meta name="description" content="' . esc_attr($c['description']) . "\" />\n";
        }
        if ($c['prev'] !== '') {
            $out .= '<link rel="prev" href="' . esc_url($c['prev']) . "\" />\n";
        }
        if ($c['next'] !== '') {
            $out .= '<link rel="next" href="' . esc_url($c['next']) . "\" />\n";
        }

        // 404 只保留 robots noindex,follow，不输出分享卡片与结构化数据
        if (!is_404()) {
            $out .= self::openGraph($c);
            $out .= self::twitterCard($c);
        }

        if ($c['ld']) {
            $json = wp_json_encode(
                array('@context' => 'https://schema.org', '@graph' => $c['ld']),
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP
            );
            if ($json) {
                $out .= '<script type="application/ld+json">' . $json . "</script>\n";
            }
        }

        echo $out;
    }

    /** Open Graph 标签 */
    private static function openGraph(array $c): string
    {
        $tags = array(
            'og:locale'    => self::ogLocale(),
            'og:type'      => $c['type'],
            'og:title'     => $c['title'],
            'og:url'       => $c['canonical'],
            'og:site_name' => get_bloginfo('name'),
        );
        if ($c['description'] !== '') {
            $tags['og:description'] = $c['description'];
        }

        $html = '';
        foreach ($tags as $property => $content) {
            if ($content === '') {
                continue;
            }
            $html .= '<meta property="' . esc_attr($property) . '" content="' . esc_attr($content) . "\" />\n";
        }

        if (!empty($c['image']['url'])) {
            $img = $c['image'];
            $html .= '<meta property="og:image" content="' . esc_url($img['url']) . "\" />\n";
            if (!empty($img['width']) && !empty($img['height'])) {
                $html .= '<meta property="og:image:width" content="' . esc_attr((string) $img['width']) . "\" />\n";
                $html .= '<meta property="og:image:height" content="' . esc_attr((string) $img['height']) . "\" />\n";
            }
            if (!empty($img['alt'])) {
                $html .= '<meta property="og:image:alt" content="' . esc_attr($img['alt']) . "\" />\n";
            }
        }

        if ($c['type'] === 'article') {
            if ($c['published'] !== '') {
                $html .= '<meta property="article:published_time" content="' . esc_attr($c['published']) . "\" />\n";
            }
            if ($c['modified'] !== '') {
                $html .= '<meta property="article:modified_time" content="' . esc_attr($c['modified']) . "\" />\n";
            }
            if ($c['section'] !== '') {
                $html .= '<meta property="article:section" content="' . esc_attr($c['section']) . "\" />\n";
            }
        }

        return $html;
    }

    /** Twitter Card：有图 summary_large_image，无图 summary */
    private static function twitterCard(array $c): string
    {
        $hasImage = !empty($c['image']['url']);
        $html = '<meta name="twitter:card" content="' . esc_attr($hasImage ? 'summary_large_image' : 'summary') . "\" />\n";
        $html .= '<meta name="twitter:title" content="' . esc_attr($c['title']) . "\" />\n";
        if ($c['description'] !== '') {
            $html .= '<meta name="twitter:description" content="' . esc_attr($c['description']) . "\" />\n";
        }
        if ($hasImage) {
            $html .= '<meta name="twitter:image" content="' . esc_url($c['image']['url']) . "\" />\n";
            if (!empty($c['image']['alt'])) {
                $html .= '<meta name="twitter:image:alt" content="' . esc_attr($c['image']['alt']) . "\" />\n";
            }
        }
        return $html;
    }

    /** 分页标题后缀「第N页」（不依赖核心翻译是否到位） */
    public static function titleParts($parts)
    {
        if (!self::active() || !is_array($parts)) {
            return $parts;
        }
        $n = self::pageNumber();
        if ($n >= 2 && !is_404()) {
            $parts['page'] = sprintf(__('第%s页', 'fluentpress'), number_format_i18n($n));
        }
        return $parts;
    }

    /** robots 指令 */
    public static function robots($robots)
    {
        if (!is_array($robots) || !self::active()) {
            return $robots;
        }
        // 站点被设为「不鼓励搜索引擎索引」时交给核心的 noindex,nofollow，不覆盖
        if (!get_option('blog_public')) {
            return $robots;
        }

        $robots['max-image-preview'] = 'large';
        $robots['max-snippet']       = '-1';
        $robots['max-video-preview'] = '-1';

        if (self::isNoindex()) {
            $robots['noindex'] = true;
            $robots['follow']  = true;
            unset($robots['nofollow']);
        }

        return $robots;
    }

    /** noindex,follow 判定（策略说明见文件头注释） */
    private static function isNoindex(): bool
    {
        if (is_search() || is_404() || is_date() || is_embed()) {
            return true;
        }
        if (self::pageNumber() >= self::DEEP_PAGED) {
            return true;
        }
        return self::isDeadTemplate();
    }

    /**
     * 原生 sitemap 过滤：排除已取消页面模板的残留页面。
     * 只在 sitemap 请求时跑一次 ids 查询，不新增 sitemap 实现。
     */
    public static function sitemapPostArgs($args, $postType)
    {
        if (!self::active() || $postType !== 'page' || !is_array($args)) {
            return $args;
        }
        if (self::$deadIds === null) {
            self::$deadIds = get_posts(array(
                'post_type'   => 'page',
                'post_status' => 'any',
                'fields'      => 'ids',
                'numberposts' => -1,
                'meta_query'  => array(
                    array('key' => '_wp_page_template', 'value' => self::DEAD_TEMPLATES, 'compare' => 'IN'),
                ),
            ));
        }
        if (self::$deadIds) {
            $existing = isset($args['post__not_in']) ? (array) $args['post__not_in'] : array();
            $args['post__not_in'] = array_merge($existing, self::$deadIds);
        }
        return $args;
    }

    /* ================================================================== *
     * 上下文计算（每请求一次）
     * ================================================================== */

    private static function context(): array
    {
        if (self::$ctx !== null) {
            return self::$ctx;
        }

        $postId    = is_singular() ? (int) get_queried_object_id() : 0;
        $paged     = self::pageNumber();
        $canonical = self::canonicalUrl();
        $base      = self::archiveBase();
        $desc      = self::description();
        $title     = self::plainTitle();
        $isArticle = is_singular('post') && !self::isDeadTemplate() && HF_Content_Access::isPublic($postId);

        $c = array(
            'canonical'   => $canonical,
            'description' => $desc,
            'title'       => $title,
            'type'        => $isArticle ? 'article' : 'website',
            'image'       => self::image($postId),
            'prev'        => '',
            'next'        => '',
            'published'   => '',
            'modified'    => '',
            'section'     => '',
            'ld'          => array(),
        );

        // rel prev/next：归档列表分页 + 单篇 <!--nextpage--> 分页
        if ($base !== '' && !is_singular()) {
            $max = isset($GLOBALS['wp_query']->max_num_pages) ? (int) $GLOBALS['wp_query']->max_num_pages : 1;
            if ($paged > 1) {
                $c['prev'] = self::pagedUrl($base, $paged - 1);
            }
            if ($paged < $max) {
                $c['next'] = self::pagedUrl($base, $paged + 1);
            }
        } elseif ($postId && !self::isDeadTemplate()) {
            $total = self::singlePages($postId);
            if ($total > 1) {
                $permalink = (string) get_permalink($postId);
                if ($paged > 1) {
                    $c['prev'] = self::pagedUrl($permalink, $paged - 1, true);
                }
                if ($paged < $total) {
                    $c['next'] = self::pagedUrl($permalink, $paged + 1, true);
                }
            }
        }

        if ($isArticle) {
            $c['published'] = (string) get_post_time('c', true, $postId);
            $c['modified']  = (string) get_post_modified_time('c', true, $postId);
            $cats = get_the_category($postId);
            if ($cats && !is_wp_error($cats)) {
                $c['section'] = (string) $cats[0]->name;
            }
        }

        $c['ld'] = self::jsonLd($c, $postId);

        self::$ctx = $c;
        return $c;
    }

    /** 对外只读访问器：本页 canonical */
    public static function canonicalValue(): string
    {
        $c = self::context();
        return (string) $c['canonical'];
    }

    /** 对外只读访问器：本页 meta description */
    public static function descriptionValue(): string
    {
        $c = self::context();
        return (string) $c['description'];
    }

    /** 当前页码（归档 paged / 单篇 page 取较大者） */
    private static function pageNumber(): int
    {
        $paged = (int) get_query_var('paged');
        $page  = (int) get_query_var('page');
        return max(1, $paged, $page);
    }

    /** 单篇正文分页数（<!--nextpage-->） */
    private static function singlePages(int $postId): int
    {
        $content = (string) get_post_field('post_content', $postId);
        return substr_count($content, '<!--nextpage-->') + 1;
    }

    /** 归档类页面的基础 URL（不含分页），单篇与非归档返回空串 */
    private static function archiveBase(): string
    {
        if (is_front_page()) {
            return home_url('/');
        }
        if (is_home()) {
            $pageId = (int) get_option('page_for_posts');
            return $pageId ? (string) get_permalink($pageId) : home_url('/');
        }
        if (is_category() || is_tag() || is_tax()) {
            $term = get_queried_object();
            if ($term && !is_wp_error($term)) {
                $link = get_term_link($term);
                if (!is_wp_error($link)) {
                    return (string) $link;
                }
            }
            return '';
        }
        if (is_author()) {
            return (string) get_author_posts_url((int) get_queried_object_id());
        }
        if (is_date()) {
            $year  = (int) get_query_var('year');
            $month = (int) get_query_var('monthnum');
            $day   = (int) get_query_var('day');
            if ($day) {
                return (string) get_day_link($year, $month, $day);
            }
            if ($month) {
                return (string) get_month_link($year, $month);
            }
            return $year ? (string) get_year_link($year) : '';
        }
        if (is_post_type_archive()) {
            $type = get_query_var('post_type');
            if (is_array($type)) {
                $type = reset($type);
            }
            return $type ? (string) get_post_type_archive_link($type) : '';
        }
        if (is_search()) {
            return (string) get_search_link();
        }
        return '';
    }

    /**
     * canonical：
     *   - 首页（含静态首页）→ 站点根；分页指向自身 /page/N/
     *   - 单篇/页面 → 核心 wp_get_canonical_url()（已处理正文分页与评论分页）
     *   - 分类/标签/自定义分类/作者/日期/文章类型归档/搜索 → 各自基础 URL
     *   - 分页页 canonical 指向自身，绝不回落首页
     *   - 404 与未发布内容不输出 canonical
     */
    private static function canonicalUrl(): string
    {
        if (is_404()) {
            return '';
        }
        if (is_singular() && !is_front_page()) {
            $url = wp_get_canonical_url((int) get_queried_object_id());
            return $url ? (string) $url : '';
        }
        $base = self::archiveBase();
        if ($base === '') {
            return '';
        }
        $paged = self::pageNumber();
        return $paged > 1 ? self::pagedUrl($base, $paged) : $base;
    }

    /** 在基础 URL 上拼分页（固定链接 / 朴素链接两种形态） */
    private static function pagedUrl(string $base, int $n, bool $single = false): string
    {
        if ($n <= 1 || $base === '') {
            return $base;
        }
        if (!get_option('permalink_structure')) {
            return (string) add_query_arg($single ? 'page' : 'paged', $n, $base);
        }
        if ($single) {
            return trailingslashit($base) . user_trailingslashit((string) $n, 'single_paged');
        }
        global $wp_rewrite;
        $paginationBase = ($wp_rewrite instanceof WP_Rewrite) ? $wp_rewrite->pagination_base : 'page';
        return trailingslashit($base) . user_trailingslashit($paginationBase . '/' . $n, 'paged');
    }

    /** og:title / twitter:title：页面自身标题，不带站点后缀 */
    private static function plainTitle(): string
    {
        if (is_404()) {
            $title = __('页面未找到', 'fluentpress');
        } elseif (is_singular()) {
            $title = get_the_title((int) get_queried_object_id());
        } elseif (is_front_page()) {
            $title = get_bloginfo('name');
        } elseif (is_home()) {
            $title = single_post_title('', false);
        } elseif (is_search()) {
            $title = sprintf(__('搜索：%s', 'fluentpress'), get_search_query());
        } elseif (is_category() || is_tag() || is_tax()) {
            $title = single_term_title('', false);
        } elseif (is_author()) {
            $title = self::authorName((int) get_queried_object_id());
        } elseif (is_post_type_archive()) {
            $title = post_type_archive_title('', false);
        } else {
            $title = self::archiveLabel();
        }

        $title = self::plain($title);
        $n = self::pageNumber();
        if ($n >= 2 && !is_404()) {
            $title .= ' ' . sprintf(__('第%s页', 'fluentpress'), number_format_i18n($n));
        }
        return $title;
    }

    /**
     * meta description：
     *   单篇 → customSummary 字段 → 手动摘要 → 正文前 N 字（去短代码/去标签）
     *   归档 → 分类/标签描述（主题 JSON 描述走 HF_Utils::getCateDesc）→ 作者描述 → 兜底文案
     *   首页 → 主题标语 Indexwords → 站点副标题
     */
    private static function description(): string
    {
        if (is_404()) {
            return '';
        }

        $text = '';

        if (is_singular()) {
            $postId = (int) get_queried_object_id();
            if (!HF_Content_Access::isPublic($postId) || self::isDeadTemplate()) {
                return '';
            }
            $custom = trim((string) hf_post_meta($postId, 'customSummary', ''));
            if ($custom !== '') {
                $text = $custom;
            } elseif (has_excerpt($postId)) {
                $text = (string) get_post_field('post_excerpt', $postId);
            } else {
                $text = (string) get_post_field('post_content', $postId);
                $text = HF_CommonContent::returnExceptShortCodeContent(HF_Content_Access::stripRestrictedBlocks($text));
            }
        } elseif (is_front_page() || is_home()) {
            $text = (string) mget('Indexwords', '');
            if (trim($text) === '') {
                $text = (string) get_bloginfo('description');
            }
        } elseif (is_category() || is_tag() || is_tax()) {
            $term = get_queried_object();
            if ($term && !is_wp_error($term)) {
                $text = (string) HF_Utils::getCateDesc($term->description);
                if (trim($text) === '') {
                    $text = sprintf(
                        __('「%s」相关的文章列表，共 %d 篇。', 'fluentpress'),
                        $term->name,
                        (int) $term->count
                    );
                }
            }
        } elseif (is_author()) {
            $authorId = (int) get_queried_object_id();
            $text = (string) get_the_author_meta('description', $authorId);
            if (trim($text) === '') {
                $text = sprintf(
                    __('%s 发布的文章列表，共 %d 篇。', 'fluentpress'),
                    self::authorName($authorId),
                    self::foundPosts()
                );
            }
        } elseif (is_search()) {
            $text = sprintf(
                __('搜索「%s」的结果，共 %d 篇。', 'fluentpress'),
                get_search_query(),
                self::foundPosts()
            );
        } elseif (is_archive()) {
            $text = sprintf(
                __('%s 的文章归档，共 %d 篇。', 'fluentpress'),
                self::archiveLabel(),
                self::foundPosts()
            );
        }

        $text = self::plain($text);
        return $text === '' ? '' : wp_html_excerpt($text, self::DESC_MAX, '…');
    }

    private static function foundPosts(): int
    {
        return isset($GLOBALS['wp_query']->found_posts) ? (int) $GLOBALS['wp_query']->found_posts : 0;
    }

    /** 归档标题去掉「月度归档：」这类前缀，避免描述里出现「月度归档：X 的文章归档」 */
    private static function archiveLabel(): string
    {
        $label = wp_strip_all_tags(get_the_archive_title());
        $label = preg_replace('/^[^：:]{1,20}[：:]\s*/u', '', $label);
        return trim((string) $label);
    }

    /** 作者显示名（display_name 为空时逐级回落，避免输出空 author） */
    private static function authorName(int $userId): string
    {
        foreach (array('display_name', 'nickname', 'user_login') as $field) {
            $name = (string) get_the_author_meta($field, $userId);
            if (trim($name) !== '') {
                return $name;
            }
        }
        return (string) get_bloginfo('name');
    }

    /**
     * 分享图：特色图 → 主题 thumb 字段 → 正文首图；
     * 非单篇（首页/归档）回落自定义 logo / 站点图标。
     * 不使用主题随机图池——随机图与内容无关，对 SEO 是噪声。
     */
    private static function image(int $postId): array
    {
        if (isset(self::$images[$postId])) {
            return self::$images[$postId];
        }

        $out = array();

        if ($postId > 0 && !self::isDeadTemplate() && HF_Content_Access::isPublic($postId)) {
            $thumbId = (int) get_post_thumbnail_id($postId);
            if ($thumbId > 0) {
                // 用原图尺寸：主题 $content_width=704 会把 large 缩到 704 宽，
                // 达不到 summary_large_image 建议的 1200 宽；og:image 只被爬虫抓取，不影响页面体积
                $src = wp_get_attachment_image_src($thumbId, 'full');
                if ($src) {
                    $out = array(
                        'url'    => (string) $src[0],
                        'width'  => (int) $src[1],
                        'height' => (int) $src[2],
                        'alt'    => self::plain((string) get_post_meta($thumbId, '_wp_attachment_image_alt', true)),
                    );
                }
            }
            if (!$out) {
                $thumb = trim((string) hf_post_meta($postId, 'thumb', ''));
                if ($thumb !== '' && $thumb !== 'no' && preg_match('#^https?://#i', $thumb)) {
                    $out = array('url' => $thumb, 'width' => 0, 'height' => 0, 'alt' => '');
                }
            }
            if (!$out) {
                $content = (string) get_post_field('post_content', $postId);
                if (preg_match('/<img[^>]+src=["\']([^"\']+)["\']/i', HF_Content_Access::stripRestrictedBlocks($content), $m)) {
                    $url = trim($m[1]);
                    if (preg_match('#^https?://#i', $url)) {
                        $out = array('url' => $url, 'width' => 0, 'height' => 0, 'alt' => '');
                    }
                }
            }
        }

        if (!$out) {
            $logoId = (int) get_theme_mod('custom_logo');
            if ($logoId > 0) {
                $src = wp_get_attachment_image_src($logoId, 'full');
                if ($src) {
                    $out = array(
                        'url'    => (string) $src[0],
                        'width'  => (int) $src[1],
                        'height' => (int) $src[2],
                        'alt'    => self::plain((string) get_bloginfo('name')),
                    );
                }
            }
            if (!$out && has_site_icon()) {
                $out = array(
                    'url'    => (string) get_site_icon_url(512),
                    'width'  => 512,
                    'height' => 512,
                    'alt'    => self::plain((string) get_bloginfo('name')),
                );
            }
        }

        self::$images[$postId] = $out;
        return $out;
    }

    /** 站点 logo（publisher.logo 用），无则空串 */
    private static function logoUrl(): string
    {
        $logoId = (int) get_theme_mod('custom_logo');
        if ($logoId > 0) {
            $src = wp_get_attachment_image_src($logoId, 'full');
            if ($src) {
                return (string) $src[0];
            }
        }
        return has_site_icon() ? (string) get_site_icon_url(512) : '';
    }

    /* ================================================================== *
     * 结构化数据
     * ================================================================== */

    /**
     * 面包屑数据：与 HF_Content::BreadcrumbNavigation 完全同一套判定分支与数据源
     * （首页 → 归档名 / 页面标题）。原方法直接 echo HTML 无法复用返回值，这里按同样
     * 分支取同一份数据；末节点在 HTML 里是「正文」占位，结构化数据换成真实标题，
     * 避免向搜索引擎提交无意义节点。首页与 404 不输出面包屑。
     */
    private static function breadcrumbItems(string $canonical): array
    {
        if (is_front_page() || is_404() || $canonical === '') {
            return array();
        }

        $items = array(
            array('name' => __('首页', 'fluentpress'), 'url' => home_url('/')),
        );

        if (is_archive() || is_search()) {
            if (is_search()) {
                $name = get_search_query();
            } elseif (is_category() || is_tag() || is_tax()) {
                $name = single_term_title('', false);
            } elseif (is_author()) {
                $name = self::authorName((int) get_queried_object_id());
            } else {
                $name = wp_strip_all_tags(get_the_archive_title());
            }
        } else {
            $name = get_the_title((int) get_queried_object_id());
        }

        $name = self::plain($name);
        if ($name !== '') {
            $items[] = array('name' => $name, 'url' => $canonical);
        }

        return $items;
    }

    /** JSON-LD 图（BlogPosting / BreadcrumbList / WebSite），全部数组，交给 wp_json_encode */
    private static function jsonLd(array $c, int $postId): array
    {
        // 已取消的四个页面（时光机/bilibili/项目展示/豆瓣）不产出任何结构化数据
        if (self::isDeadTemplate()) {
            return array();
        }

        $graph    = array();
        $home     = home_url('/');
        $language = str_replace('_', '-', get_locale());
        $canonical = $c['canonical'];

        // WebSite + SearchAction：仅首页
        if (is_front_page() || is_home()) {
            $site = array(
                '@type'       => 'WebSite',
                '@id'         => $home . '#website',
                'url'         => $home,
                'name'        => (string) get_bloginfo('name'),
                'inLanguage'  => $language,
                'potentialAction' => array(
                    '@type'       => 'SearchAction',
                    'target'      => array(
                        '@type'       => 'EntryPoint',
                        'urlTemplate' => $home . '?s={search_term_string}',
                    ),
                    'query-input' => 'required name=search_term_string',
                ),
            );
            $siteDesc = self::plain((string) mget('Indexwords', ''));
            if ($siteDesc === '') {
                $siteDesc = self::plain((string) get_bloginfo('description'));
            }
            if ($siteDesc !== '') {
                $site['description'] = $siteDesc;
            }
            $graph[] = $site;
        }

        // BlogPosting：仅单篇文章，排除已取消页面模板与密码保护文章
        if ($postId > 0 && is_singular('post') && !self::isDeadTemplate() && HF_Content_Access::isPublic($postId)) {
            $authorId = (int) get_post_field('post_author', $postId);
            $article = array(
                '@type'            => 'BlogPosting',
                '@id'              => $canonical . '#article',
                'url'              => $canonical,
                'mainEntityOfPage' => array('@type' => 'WebPage', '@id' => $canonical),
                'headline'         => wp_html_excerpt(self::plain(get_the_title($postId)), self::HEADLINE_MAX, '…'),
                'datePublished'    => $c['published'],
                'dateModified'     => $c['modified'],
                'inLanguage'       => $language,
                'isPartOf'         => array('@id' => $home . '#website'),
            );
            // 无有效作者（post_author=0）时不编造 Person，也不输出空的作者归档链接
            if ($authorId > 0) {
                $article['author'] = array(
                    '@type' => 'Person',
                    'name'  => self::authorName($authorId),
                    'url'   => (string) get_author_posts_url($authorId),
                );
            }
            if ($c['description'] !== '') {
                $article['description'] = $c['description'];
            }
            if (!empty($c['image']['url'])) {
                $image = array('@type' => 'ImageObject', 'url' => $c['image']['url']);
                if (!empty($c['image']['width']) && !empty($c['image']['height'])) {
                    $image['width']  = (int) $c['image']['width'];
                    $image['height'] = (int) $c['image']['height'];
                }
                $article['image'] = $image;
            }
            if ($c['section'] !== '') {
                $article['articleSection'] = $c['section'];
            }
            $words = (int) HF_Utils::getWordsOfContentPost((string) get_post_field('post_content', $postId));
            if ($words > 0) {
                $article['wordCount'] = $words;
            }

            $publisher = array(
                '@type' => 'Organization',
                'name'  => (string) get_bloginfo('name'),
                'url'   => $home,
            );
            $logo = self::logoUrl();
            if ($logo !== '') {
                $publisher['logo'] = array('@type' => 'ImageObject', 'url' => $logo);
            }
            $article['publisher'] = $publisher;

            $graph[] = $article;
        }

        // BreadcrumbList：复用面包屑数据
        $crumbs = self::breadcrumbItems($canonical);
        if (count($crumbs) >= 2) {
            $list = array();
            $pos  = 1;
            foreach ($crumbs as $crumb) {
                $list[] = array(
                    '@type'    => 'ListItem',
                    'position' => $pos++,
                    'name'     => $crumb['name'],
                    'item'     => $crumb['url'],
                );
            }
            $graph[] = array(
                '@type'           => 'BreadcrumbList',
                '@id'             => $canonical . '#breadcrumb',
                'itemListElement' => $list,
            );
        }

        // CollectionPage：归档/分类/标签/作者/日期/搜索页，声明这是集合页而非单篇
        if (!is_singular() && !is_front_page()) {
            $graph[] = array(
                '@type'       => 'CollectionPage',
                '@id'         => $canonical . '#collection',
                'url'         => $canonical,
                'name'        => wp_strip_all_tags(wp_get_document_title()),
                'isPartOf'    => array('@id' => home_url('/') . '#website'),
                'inLanguage'  => get_bloginfo('language'),
            );
        }

        // SiteNavigationElement：主导航，帮助搜索引擎理解站点结构
        $nav = self::navItems();
        if ($nav) {
            $graph[] = array(
                '@type'           => 'SiteNavigationElement',
                '@id'             => home_url('/') . '#navigation',
                'name'            => __('主导航', 'fluentpress'),
                'hasPart'         => $nav,
            );
        }

        return $graph;
    }

    /** 主导航项（有菜单用菜单，否则用已发布页面），每请求缓存 */
    private static function navItems(): array
    {
        static $items = null;
        if ($items !== null) {
            return $items;
        }
        $items = array();
        $locations = get_nav_menu_locations();
        $menuId = isset($locations['hf_primary']) ? (int) $locations['hf_primary'] : 0;
        if ($menuId) {
            $raw = wp_get_nav_menu_items($menuId);
            foreach ((array) $raw as $mi) {
                if (!empty($mi->url) && (int) $mi->menu_item_parent === 0) {
                    $items[] = array(
                        '@type' => 'SiteNavigationElement',
                        'name'  => wp_strip_all_tags($mi->title),
                        'url'   => $mi->url,
                    );
                }
            }
        }
        if (!$items) {
            $items[] = array('@type' => 'SiteNavigationElement', 'name' => get_bloginfo('name'), 'url' => home_url('/'));
            foreach (get_pages(array('sort_column' => 'menu_order', 'number' => 8)) as $pg) {
                $items[] = array(
                    '@type' => 'SiteNavigationElement',
                    'name'  => wp_strip_all_tags(get_the_title($pg)),
                    'url'   => get_permalink($pg),
                );
            }
        }
        return $items;
    }

    /* ================================================================== *
     * 工具
     * ================================================================== */

    /** 已取消页面模板判定（每请求一次） */
    private static function isDeadTemplate(): bool
    {
        static $dead = null;
        if ($dead !== null) {
            return $dead;
        }
        $dead = false;
        if (is_page()) {
            $template = (string) get_page_template_slug((int) get_queried_object_id());
            $dead = in_array($template, self::DEAD_TEMPLATES, true);
        }
        return $dead;
    }

    /** og:locale（zh_CN 形态） */
    private static function ogLocale(): string
    {
        return str_replace('-', '_', (string) get_locale());
    }

    /** 纯文本化：去短代码/标签/注释，还原实体，压缩空白 */
    private static function plain($text): string
    {
        $text = (string) $text;
        if ($text === '') {
            return '';
        }
        $text = strip_shortcodes($text);
        // Markdown 图片与链接：保留可读文字，去掉 URL
        $text = preg_replace('/!\[[^\]]*\]\([^)]*\)/', '', $text);
        $text = preg_replace('/\[([^\]]*)\]\([^)]*\)/', '$1', $text);
        $text = wp_strip_all_tags($text, true);
        $text = wp_specialchars_decode($text, ENT_QUOTES);
        $text = preg_replace('/\s+/u', ' ', $text);
        return trim((string) $text);
    }
}

HF_Seo::register();

if (!function_exists('hf_seo_plugin_active')) {
    /** 返回命中的 SEO 插件标识，空串表示未检测到（本模块正常输出） */
    function hf_seo_plugin_active(): string
    {
        return HF_Seo::detectedPlugin();
    }
}

if (!function_exists('hf_seo_canonical')) {
    /** 本页 canonical URL（让位时返回空串，交由插件输出） */
    function hf_seo_canonical(): string
    {
        return HF_Seo::active() ? HF_Seo::canonicalValue() : '';
    }
}

if (!function_exists('hf_seo_description')) {
    /** 本页 meta description（让位时返回空串） */
    function hf_seo_description(): string
    {
        return HF_Seo::active() ? HF_Seo::descriptionValue() : '';
    }
}