<?php
/**
 * HF_Content —— 渲染门面，移植自 原主题 9.2.1 libs/Content.php。
 *
 * 契约：所有 public 方法名、参数顺序、返回语义与原主题完全一致，仅类名加 HF_ 前缀。
 * 子渲染器（IndexContent / PostContent / CommentContent / CommonContent /
 * ScodeContent / WidgetContent）通过 __callStatic 兜底委派，模板既可按原写法
 * 调用 HF_PostContent::xxx()，也可统一走 HF_Content::xxx()。
 *
 * 已删除：
 *   - 时光机相关的插入模态框与 Tab / TabPane 渲染方法（共 3 个，仅被已取消页面调用）
 *   - 授权/许可/联网校验与错误抑制开关
 *   - 原 CMS 兼容分支（老版本 List/CommentArchive 适配器、IE 分支）
 *
 * 原 CMS → WordPress 映射：
 *   原选项访问器                → mget('x')
 *   $this->widget(...)          → WP_Query / get_posts / get_comments
 *   原 DB 抽象层                → $wpdb（全部 prepare）
 *   _t() / _mt()                → __('…','fluentpress')
 *   $this->cid/title/permalink  → get_the_ID() / get_the_title() / get_permalink()
 *
 * 视觉层：保留原 HTML 结构与语义 class（post-panel / thumb / list-group / panel …），
 * 图标统一 hf_icon()，动态尺寸与进度走 --hf-* 变量，外观交给 Fluent 样式表。
 */

if (!defined('ABSPATH')) exit;

require_once HF_THEME_DIR . 'libs/content/CommonContent.php';
require_once HF_THEME_DIR . 'libs/content/TypePost.php';
require_once HF_THEME_DIR . 'libs/content/TagContent.php';
require_once HF_THEME_DIR . 'libs/content/ScodeParse.php';
require_once HF_THEME_DIR . 'libs/content/ScodeContent.php';
require_once HF_THEME_DIR . 'libs/content/CommentContent.php';
require_once HF_THEME_DIR . 'libs/content/PostContent.php';
require_once HF_THEME_DIR . 'libs/content/IndexContent.php';
require_once HF_THEME_DIR . 'libs/content/WidgetContent.php';

class HF_Content
{
    const version = HF_Theme::version;

    /** 门面兜底：按方法名委派到子渲染器（保持原调用形态可用） */
    public static function __callStatic($name, $args)
    {
        static $delegates = array(
            'HF_CommonContent', 'HF_PostContent', 'HF_CommentContent',
            'HF_ScodeContent', 'HF_ScodeParse', 'HF_IndexContent',
            'HF_WidgetContent', 'HF_TagContent', 'HF_TypePost',
        );
        foreach ($delegates as $class) {
            if (method_exists($class, $name)) {
                return call_user_func_array(array($class, $name), $args);
            }
        }
        return '';
    }

    /**
     * 文章以及搜索页面的导航条
     * @param mixed  $archive
     * @param string $WebUrl
     */
    public static function BreadcrumbNavigation($archive, $WebUrl)
    {
        $WebUrl = trailingslashit($WebUrl);
        $features = HF_Utils::checkArray(mget('featuresetup'));
        echo '<ol class="breadcrumb bg-white-pure" itemscope>';
        echo '<li><a href="' . esc_url($WebUrl) . '" itemprop="breadcrumb" title="' . esc_attr__('返回首页', 'fluentpress') . '">'
            . '<span class="home-icons">' . hf_icon('home') . '</span>' . esc_html__('首页', 'fluentpress') . '</a></li>';

        if (is_archive() || is_search()) {
            echo '<li class="active">';
            if (is_search()) {
                echo esc_html(get_search_query());
            } elseif (is_category() || is_tag() || is_tax()) {
                echo esc_html(single_term_title('', false));
            } elseif (is_author()) {
                echo esc_html(get_the_author_meta('display_name', get_query_var('author')));
            } else {
                echo esc_html(wp_strip_all_tags(get_the_archive_title()));
            }
            echo '</li></ol>';
            return;
        }

        if (is_page()) {
            echo '<li class="active">' . esc_html(get_the_title()) . '&nbsp;&nbsp;</li>';
        } else {
            echo '<li class="active">' . esc_html__('正文', 'fluentpress') . '&nbsp;&nbsp;</li>';
        }

        if (!in_array('no-share', $features)) {
            $permalink = rawurlencode(get_permalink());
            $title = rawurlencode(get_the_title());
            echo '<div class="breadcrumb-share">' . esc_html__('分享到', 'fluentpress') . '：'
                . '<a href="https://sns.qzone.qq.com/cgi-bin/qzshare/cgi_qzshare_onekey?url=' . $permalink . '&title=' . $title . '&site=' . rawurlencode($WebUrl)
                . '" itemprop="breadcrumb" target="_blank" rel="noopener" title="' . esc_attr__('分享到QQ空间', 'fluentpress') . '">'
                . hf_icon('share') . '</a>'
                . '<a href="https://service.weibo.com/share/share.php?url=' . $permalink . '&title=' . $title
                . '" target="_blank" rel="noopener" itemprop="breadcrumb" title="' . esc_attr__('分享到微博', 'fluentpress') . '">'
                . hf_icon('share') . '</a></div>';
        }
        echo '</ol>';
    }

    /**
     * 文章页面标题
     * @param mixed $archive
     * @param bool  $isLogin
     * @param bool  $isCustom 是否是独立页面模板
     * @return string
     */
    public static function exportPostPageHeader($archive, $isLogin, $isCustom = false)
    {
        $postId = HF_CommonContent::postId($archive);
        if (!$postId) {
            $postId = get_the_ID();
        }

        // 标题与操作分离：交互控件不放进 h1（语义与读屏都不合适）
        $html = '<header id="small_widgets" class="bg-light lter wrapper-md">'
            . '<div class="hf-title-row">'
            . '<h1 class="entry-title m-n font-thin text-black l-h">' . esc_html(get_the_title($postId)) . '</h1>'
            . '<div class="hf-title-actions">';

        if (!$isCustom) {
            $html .= '<button type="button" class="hf-btn hf-btn--subtle hf-btn--icon plus-font-size"'
                . ' aria-label="' . esc_attr__('改变文章字体大小', 'fluentpress') . '"'
                . ' title="' . esc_attr__('点击改变文章字体大小', 'fluentpress') . '">'
                . hf_icon('font') . '</button>';
        }

        if (HF_Utils::getExpertValue("post_speech", true) !== false) {
            $html .= '<button type="button" class="hf-btn hf-btn--subtle hf-btn--icon speech-button"'
                . ' aria-label="' . esc_attr__('朗读文章', 'fluentpress') . '" aria-pressed="false"'
                . ' title="' . esc_attr__('朗读文章', 'fluentpress') . '">'
                . hf_icon('read') . '</button>';
        }

        if ($isLogin) {
            $editUrl = get_edit_post_link($postId, 'raw');
            if ($editUrl) {
                $html .= '<a class="hf-btn hf-btn--subtle hf-btn--icon" href="' . esc_url($editUrl) . '" target="_blank" rel="noopener"'
                    . ' aria-label="' . esc_attr__('编辑', 'fluentpress') . '"'
                    . ' title="' . esc_attr__('编辑', 'fluentpress') . '">' . hf_icon('edit') . '</a>';
            }
        }

        if (!$isCustom && !HF_Utils::getExpertValue("off_read_mode")) {
            $html .= '<button type="button" id="morphing" class="hf-btn hf-btn--subtle hf-btn--icon read_mode"'
                . ' aria-label="' . esc_attr__('阅读模式', 'fluentpress') . '" aria-pressed="false"'
                . ' title="' . esc_attr__('阅读模式', 'fluentpress') . '">' . hf_icon('maximize') . '</button>';
        }

        $html .= '</div></div>';
        $html .= is_page($postId) ? '</header>' : '';//文章页此时不封闭 header 标签
        return $html;
    }

    /**
     * 输出DNS预加载信息
     * @return string
     */
    public static function exportDNSPrefetch()
    {
        $html = '';
        foreach (array_unique(preg_split('/\R/u', (string) mget('dnsPrefetch', '')) ?: array()) as $domain) {
            $domain = trim($domain);
            if ($domain !== '' && filter_var($domain, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)) {
                $html .= '<link rel="dns-prefetch" href="' . esc_url('//' . $domain) . "\" />\n";
            }
        }
        return $html;
    }

    /**
     * 移动端背景
     * @return string
     */
    public static function exportMobileBackground()
    {
        return HF_Appearance::background((string) mget('bgcolor_mobile', ''), (string) mget('BGtype', '0'));
    }

    /**
     * 选择全站布局设置
     * @param array $options indexsetup
     * @return string
     */
    public static function selectLayout($options)
    {
        $setup = HF_Utils::checkArray($options);
        $layout = '<div id="alllayout" class="app ';
        if (in_array('aside-fix', $setup)) {
            $layout .= 'app-aside-fix ';
        }
        if (in_array('aside-folded', $setup, true) && !in_array('aside-dock', $setup, true)) {
            $layout .= 'app-aside-folded ';
        }
        if (in_array('aside-dock', $setup)) {
            $layout .= 'app-aside-dock ';
            if (HF_Utils::getExpertValue("small-dock", true)) {
                $layout .= 'small-dock ';
            }
        }
        $layout .= in_array('container-box', $setup) ? 'container ' : 'no-container ';
        if (in_array('header-fix', $setup)) {
            $layout .= 'app-header-fixed ';
        }
        $layout .= '">';
        return $layout;
    }

    /**
     * 根据是否为盒子布局，输出相应的HTML标签
     * @param array $options indexsetup
     * @return string
     */
    public static function exportHtmlTag($options)
    {
        $setup = HF_Utils::checkArray($options);
        $html = '<html class="small-scroll-bar no-js';
        if (in_array('container-box', $setup) || in_array('opacityMode', $setup)) {
            $html .= ' bg';
        }
        if (in_array('opacityMode', $setup)) {
            $html .= ' cool-transparent';
        }
        if (mget('featuresetup__starfield')) {
            $html .= ' hf-starfield';
        }
        return $html . '"' . HF_Appearance::rootAttributes();
    }

    /**
     * 输出自定义css + 如果为盒子布局输出背景css
     * @param mixed $archive
     * @return string
     */
    public static function exportCss($archive)
    {
        $background = HF_IndexContent::exportBackground();
        $mobile = self::exportMobileBackground();

        $css = 'html.bg{' . $background . '}'
            . '.cool-transparent .off-screen+#content{' . $background . '}'
            . '@media (max-width:767px){html.bg{' . $mobile . '}.cool-transparent .off-screen+#content{' . $mobile . '}}';

        // 星空模式接管整页背景：这里输出的是内联 <style>，优先级高于样式表，
        // 若继续输出用户填的 bgcolor 会把夜空整层盖掉，故整段跳过。
        if (mget('featuresetup__starfield') && $background === '' && $mobile === '') {
            $css = '';
        }
        $tint = (string) mget('opcityColor', '');
        if ($tint !== '' && HF_Appearance::isColor($tint)) {
            $css .= '.cool-transparent{--hf-user-tint:' . $tint . ';}';
        }
        $font = (int) mget('postFontSize', 0);
        if ($font >= 12 && $font <= 30) {
            $css .= '.entry-content{font-size:' . $font . 'px;}';
        }
        $css .= HF_Appearance::codeCss();

        $options = mget();

        if (HF_Utils::getExpertValue("p_indent")) {
            $css .= '.entry-content p,#morphing-content p{text-indent:2em;}';
        }
        if (HF_Utils::getExpertValue('no_index_post_auto_array', false)) {
            $css .= '.blog-post.post-list{display:block;}';
        }
        if (mget('featuresetup__snow') && is_file(HF_THEME_DIR . 'assets/img/snow.gif')) {
            $image = defined('STATIC_PATH') ? STATIC_PATH : HF_THEME_URL . 'assets/';
            $css .= '#aside .wrapper:hover{background:url(' . esc_url($image . 'img/snow.gif') . ');background-size:cover;}';
        }
        return $css;
    }

    /**
     * 处理显示是否有图片地址的逻辑：根据thumb字段和后台外观设置的是否开启头图开关
     * @param mixed  $widget
     * @param string $select index|post|sidebar
     * @param int    $index
     * @param bool   $flag true 表示一定会返回图片（相册列表页）
     * @param bool   $preferSmall 是否优先使用小图
     * @param array  $recent 首页最近用过的封面，只在选择默认配图时避开
     * @return string
     */
    public static function returnHeaderImgSrc($widget, $select, $index = 0, $flag = false, $preferSmall = false, array $recent = array())
    {
        $postId = HF_CommonContent::postId($widget);
        if ($postId && !HF_Content_Access::canRead($postId)) {
            return '';
        }
        $thumbChoice = hf_post_meta($postId, 'thumbChoice', 'default');
        $thumb = trim((string) hf_post_meta($postId, 'thumb', ''));
        if ($thumb === 'no' || $thumbChoice === 'no') {
            return '';
        }

        if (!$flag && $thumbChoice !== 'yes') {
            $isArticle = $select === 'post';
            if ($thumbChoice === 'yes_only_index' || $thumbChoice === 'yes_only_post') {
                if ($isArticle !== ($thumbChoice === 'yes_only_post')) {
                    return '';
                }
            } elseif ($select !== 'sidebar') {
                $setup = HF_Utils::checkArray(mget('indexsetup'));
                if (in_array($isArticle ? 'NoRandomPic-post' : 'NoRandomPic-index', $setup, true)) {
                    return '';
                }
            }
        }

        // Album pages use the post-priority pool to fill the visual grid.
        $howToThumb = $flag ? '2' : (string) mget('RandomPicChoice', '2');
        if ($preferSmall && in_array($select, array('index', 'sidebar'), true) && $howToThumb !== '0') {
            $small = trim((string) hf_post_meta($postId, 'thumbSmall', ''));
            if ($small !== '') {
                $thumb = $small;
            }
        }

        $pool = $select === 'sidebar' ? 'sj2' : 'sj';
        $imgSrc = HF_CommonContent::whenSwitchHeaderImgSrc($widget, $index, $howToThumb, $thumb, '', $pool);
        if (esc_url($imgSrc) !== '') {
            return $imgSrc;
        }
        if (!in_array($howToThumb, array('0', '2', '3'), true)) {
            return '';
        }

        $post = $postId ? get_post($postId) : null;
        if (!$post || !in_array($post->post_type, array('post', 'page'), true) || !HF_Content_Access::isPublic($post)) {
            return '';
        }

        $covers = HF_Media_Folders::covers();
        if (!$covers) return '';
        // Only vary fallback artwork. Explicit post thumbnails always win above.
        $count = count($covers);
        $avoid = $count > 1 ? array_slice($recent, -min(3, $count - 1)) : array();
        for ($i = 0; $i < $count; ++$i) {
            $source = $covers[($postId - 1 + $i) % $count]['src'];
            if (!in_array($source, $avoid, true)) return $source;
        }
        return '';
    }

    /** Render cover sources without sending bundled files through a remote image mirror. */
    public static function coverImageAttributes(string $src, string $placement): string
    {
        $widths = array('article' => 1200, 'card' => 1200, 'small' => 800, 'album' => 300, 'sidebar' => 80);
        $heights = array('album' => 300, 'sidebar' => 80);
        $cover = null;
        foreach (HF_Media_Folders::covers() as $candidate) {
            if ($candidate['src'] === $src) {
                $cover = $candidate;
                break;
            }
        }
        if (!$cover) {
            return $placement === 'feature'
                ? 'src="' . esc_url($src) . '" decoding="async"'
                : HF_Utils::returnImageLazyLoadHtml(false, $src, $widths[$placement] ?? 1200, $heights[$placement] ?? 0);
        }

        if ($placement === 'sidebar' && $cover['thumb']) {
            [$thumb, $w, $h] = $cover['thumb'];
            return 'src="' . esc_url($thumb) . '" width="' . $w . '" height="' . $h . '" loading="lazy" decoding="async"';
        }

        static $sizes = array(
            'article' => '(max-width: 767px) 100vw, 960px',
            'card' => '(max-width: 767px) 100vw, 50vw',
            'feature' => '(max-width: 640px) 33vw, (max-width: 821px) 42vw, 320px',
            'small' => '(max-width: 767px) 100vw, 420px',
            'album' => '300px',
            'sidebar' => '40px',
        );
        $html = 'src="' . esc_url($src) . '" width="' . $cover['width'] . '" height="' . $cover['height'] . '" decoding="async"';
        if ($cover['srcset'] !== '') {
            $html .= ' srcset="' . esc_attr($cover['srcset']) . '"'
                . ' sizes="' . esc_attr($sizes[$placement] ?? $sizes['card']) . '"';
        }
        if ($placement !== 'article' && $placement !== 'feature') {
            $html .= ' loading="lazy"';
        }
        return $html;
    }

    /**
     * 生成分享图所需的 HTML 结构
     * @param mixed $obj
     * @return string
     */
    public static function returnSharePostDiv($obj)
    {
        if (!in_array('sreenshot', HF_Utils::checkArray(mget('featuresetup'))) || !is_singular('post')) {
            return "";
        }

        $postId = HF_CommonContent::postId($obj);
        $headImg = self::returnHeaderImgSrc($obj, "post", 0);
        if (trim($headImg) === "") {
            $headImg = HF_THEME_URL . 'assets/img/video.jpg';
        }
        $author = get_the_author_meta('display_name', (int) get_post_field('post_author', $postId));
        $title = get_the_title($postId);
        $url = get_permalink($postId);

        $album = (string) hf_post_meta($postId, 'album', '');
        $content = ($album !== "") ? $album : get_the_excerpt($postId);
        $expert = HF_CommonContent::excerpt($content, 60);
        if (trim($expert) === "") {
            $expert = esc_html__('暂无文字描述', 'fluentpress');
        }
        $stamp = (int) get_post_time('U', true, $postId);
        $year = date_i18n('Y/m', $stamp);
        $day = date_i18n('d', $stamp);
        $notice = __('扫描右侧二维码阅读全文', 'fluentpress');
        $image = self::codeUrl($url);

        return '<div class="mdx-share-img" id="mdx-share-img">'
            . '<div class="mdx-si-head" style="--hf-cover:url(' . esc_url($headImg) . ')"><p>' . esc_html($author) . '</p><span>' . esc_html($title) . '</span></div>'
            . '<div class="mdx-si-sum">' . $expert . '</div>'
            . '<div class="mdx-si-box"><span>' . esc_html($notice) . '</span>'
            . '<div class="mdx-si-qr" id="mdx-si-qr"><img src="' . esc_url($image) . '" alt="' . esc_attr($notice) . '"></div></div>'
            . '<div class="mdx-si-time">' . esc_html($day) . '<br><span class="mdx-si-time-2">' . esc_html($year) . '</span></div>'
            . '</div>';
    }

    /**
     * 阅读模式内容
     * @param mixed  $obj
     * @param int    $status
     * @param string $content
     * @return string
     */
    public static function returnReadModeContent($obj, $status, $content)
    {
        $postId = HF_CommonContent::postId($obj);
        if (HF_Utils::getExpertValue('off_read_mode') || !$postId || !HF_Content_Access::canRead($postId)) {
            return '';
        }

        $author = get_the_author_meta('display_name', (int) get_post_field('post_author', $postId));
        $time = get_the_date('', $postId);

        return '<div id="morphing-content" class="hidden read_mode_article" role="dialog" aria-modal="true" aria-labelledby="hf-reading-title"><div class="page">'
            . '<h1 class="title" id="hf-reading-title">' . esc_html(get_the_title($postId)) . '</h1>'
            . '<div class="metadata singleline"><span class="byline">' . esc_html($author) . '</span>'
            . '<span class="delimiter"></span><time class="date">' . esc_html($time) . '</time></div>'
            . '<div id="morphing-content-real_origin"></div></div></div>';
    }

    /**
     * 单个页面输出头图函数
     * @param mixed $obj
     * @param int   $index
     * @return string
     */
    public static function exportHeaderImg($obj, $index = 0)
    {
        $postId = HF_CommonContent::postId($obj);
        $parameterArray = array();
        $parameterArray['imgSrc'] = self::returnHeaderImgSrc($obj, "post", $index);
        $parameterArray['thumbDesc'] = hf_post_meta($postId, 'thumbDesc', '');
        $parameterArray['isIndex'] = false;
        $parameterArray['isFixedImg'] = in_array('FixedImageSize', HF_Utils::checkArray(mget('featuresetup')));
        return self::returnPostItem($parameterArray);
    }

    /**
     * 输出文章列表:首页和archive页面
     * @param mixed $obj WP_Query|WP_Post[]|null
     * @param array|null $recent 首页配图历史，其他列表保持原有封面顺序
     */
    public static function echoPostList($obj, ?array $recent = null)
    {
        $options = mget();
        $posts = self::normalizePosts($obj);

        //批量预热 meta 与 term 缓存，避免循环内 N+1
        $ids = array();
        foreach ($posts as $p) {
            $ids[] = (int) $p->ID;
        }
        if ($ids) {
            update_postmeta_cache($ids);
            update_object_term_cache($ids, 'post');
        }

        echo ($options->thumbArrangeStyle === "water_fall")
            ? '<div class="blog-post water-fall-container post-list">'
            : '<div class="blog-post post-list">';

        $index = 0;
        $setup = HF_Utils::checkArray($options->indexsetup);
        $features = HF_Utils::checkArray($options->featuresetup);
        $isFixedImg = in_array('FixedImageSize', $features);
        $nativeComment = (mget('commentChoice', '0') == '0');

        foreach ($posts as $post) {
            $parameterArray = array();
            $postId = (int) $post->ID;

            $protected = !HF_Content_Access::canRead($post);

            if ($protected && HF_Utils::getExpertValue("lock_hide_title", false)) {
                $parameterArray['title'] = esc_html__('此内容被加密分类保护', 'fluentpress');
            } else {
                $badge = is_sticky($postId)
                    ? '<span class="label text-sm bg-danger pull-left m-t-xs m-r">' . esc_html__('置顶', 'fluentpress') . '</span>'
                    : '';
                $parameterArray['title'] = $badge . esc_html(get_the_title($post));
            }

            //是否是大版式头图
            $styleThumb = strtoupper((string) hf_post_meta($postId, 'thumbStyle', ''));
            if ($styleThumb === "DEFAULT" || trim($styleThumb) === "") {
                $thumbStyle = (string) $options->thumbStyle;
                if ($thumbStyle === "0") {
                    $parameterArray['thumbStyle'] = "SMALL";
                } elseif ($thumbStyle === "2" || $thumbStyle === "4") {//交错显示
                    if ($index % 2 == 0) {
                        $parameterArray['thumbStyle'] = ($thumbStyle === "2") ? "LARGE" : "PICTURE";
                    } else {
                        $parameterArray['thumbStyle'] = "SMALL";
                    }
                } elseif ($thumbStyle === "1") {
                    $parameterArray['thumbStyle'] = "LARGE";
                } elseif ($thumbStyle === "3") {
                    $parameterArray['thumbStyle'] = "PICTURE";
                } else {
                    $parameterArray['thumbStyle'] = "LARGE";
                }
            } else {
                $parameterArray['thumbStyle'] = $styleThumb;
            }

            $parameterArray["nothumbStyle"] = (string) hf_post_meta($postId, 'noThumbInfoStyle', '');
            if ($parameterArray["nothumbStyle"] === "default" || $parameterArray["nothumbStyle"] === "") {
                $parameterArray["nothumbStyle"] = (string) hf_post_meta($postId, 'noThumbInfoEmoji', '');
            }

            $parameterArray['imgSrc'] = $protected ? '' : self::returnHeaderImgSrc(
                $post, 'index', $index, false, $parameterArray['thumbStyle'] === 'SMALL', $recent ?? array()
            );
            if ($recent !== null && $parameterArray['imgSrc'] !== '') {
                $recent[] = $parameterArray['imgSrc'];
                $recent = array_slice($recent, -3);
            }
            if ($parameterArray['imgSrc'] === "") {
                $parameterArray['thumbStyle'] = ($parameterArray["nothumbStyle"] !== "") ? "NO_PIC_WITH_ICON" : "NO_PIC";
            }

            //分版式摘要字数（选项未保存时回落原主题默认值）
            $expertNum = 80;
            if (in_array('NoSummary-index', $setup)) {
                $expertNum = 0;
            } elseif ($parameterArray['thumbStyle'] === "SMALL") {
                $n = $options->numberOfSmallPic;
                $expertNum = ($n === null || $n === "") ? 80 : (int) $n;
            } elseif ($parameterArray['thumbStyle'] === "LARGE" || $parameterArray['thumbStyle'] === "PICTURE") {
                $n = $options->numberOfBigPic;
                $expertNum = ($n === null || $n === "") ? 200 : (int) $n;
            } elseif ($parameterArray['thumbStyle'] === "NO_PIC") {
                $n = $options->numberOfNonePic;
                $expertNum = ($n === null || $n === '') ? 80 : (int) $n;
            } elseif ($parameterArray['thumbStyle'] === "NO_PIC_WITH_ICON") {
                $n = $options->numberOfNonePicWithIcon;
                $expertNum = ($n === null || $n === '') ? 80 : (int) $n;
            }

            $excerpt = get_the_excerpt($post);
            $customSummary = trim((string) hf_post_meta($postId, 'customSummary', ''));
            if ($customSummary !== "") {
                $excerpt = $customSummary;
            }
            $parameterArray['summary'] = $protected ? ''
                : HF_CommonContent::excerpt(HF_Content_Access::stripRestrictedBlocks($excerpt), $expertNum);

            $parameterArray['linkUrl'] = get_permalink($post);
            $authorId = (int) $post->post_author;
            $parameterArray['author'] = get_the_author_meta('display_name', $authorId);
            $parameterArray['authorUrl'] = get_author_posts_url($authorId);
            $parameterArray['date'] = (int) get_post_time('U', true, $post);
            $parameterArray['commentNum'] = (int) get_comments_number($post);
            //原生评论时不做 view 查询，避免性能问题（与原主题一致）
            $parameterArray['viewNum'] = $nativeComment ? 0 : (int) get_post_meta($postId, 'views', true);
            $parameterArray['isIndex'] = true;
            $parameterArray['isIndexFooter'] = trim((string) hf_post_meta($postId, 'pic_index_footer', '')) !== "false";
            $parameterArray['isFixedImg'] = $isFixedImg;
            $parameterArray['allowComment'] = comments_open($postId) ? 1 : 0;

            echo self::returnPostItem($parameterArray);
            $index++;
        }
        echo '</div>';
    }

    /**
     * 返回单篇文章头部的HTML代码（5 种卡片版式）
     * @param array $parameterArray
     * @return string
     */
    public static function returnPostItem($parameterArray)
    {
        $options = mget();
        $html = "";

        $thumbStyle = isset($parameterArray['thumbStyle']) ? $parameterArray['thumbStyle'] : 'LARGE';
        $imgSrc = isset($parameterArray['imgSrc']) ? $parameterArray['imgSrc'] : '';
        $linkUrl = isset($parameterArray['linkUrl']) ? $parameterArray['linkUrl'] : '';
        $title = isset($parameterArray['title']) ? wp_kses_post($parameterArray['title']) : '';
        $summary = isset($parameterArray['summary']) ? $parameterArray['summary'] : '';
        $isFixedImg = !empty($parameterArray['isFixedImg']);

        if (!empty($parameterArray['isIndex'])) {
            $dateString = '';
            if (!empty($parameterArray['date'])) {
                $dateString = date_i18n(self::dateFormat(), (int) $parameterArray['date']);
            }
            if (!empty($parameterArray['allowComment'])) {
                $commentNumString = empty($parameterArray['commentNum'])
                    ? __('暂无评论', 'fluentpress')
                    : (int) $parameterArray['commentNum'] . ' ' . __('条评论', 'fluentpress');
            } else {
                $commentNumString = __('关闭评论', 'fluentpress');
            }
            $author = isset($parameterArray['author']) ? $parameterArray['author'] : '';
            $authorUrl = isset($parameterArray['authorUrl']) ? $parameterArray['authorUrl'] : '';
            $nativeComment = (mget('commentChoice', '0') == '0');

            //头图部分
            if ($thumbStyle === "NO_PIC") {
                $html .= '<div class="single-post panel panel-no-pic box-shadow-wrap-normal">';
            } elseif ($thumbStyle === "NO_PIC_WITH_ICON") {
                $html .= '<div class="single-post panel panel-no-pic with-icon box-shadow-wrap-normal">';
            } elseif ($thumbStyle === "LARGE") {
                $html .= '<div class="single-post panel panel-large box-shadow-wrap-normal">';
                $imageHtml = self::coverImageAttributes($imgSrc, 'card');
                $html .= '<div class="index-post-img"><a href="' . esc_url($linkUrl) . '">'
                    . '<img ' . $imageHtml . ' class="img-full' . ($isFixedImg ? ' hf-cover-fixed' : '')
                    . '" alt="' . esc_attr(wp_strip_all_tags($title)) . '"></a></div>';
            } elseif ($thumbStyle === "SMALL") {
                $img = self::coverImageAttributes($imgSrc, 'small');
                $html .= '<div class="panel-small single-post box-shadow-wrap-normal">'
                    . '<div class="index-post-img-small post-feature index-img-small">'
                    . '<a href="' . esc_url($linkUrl) . '"><div class="item-thumb-small lazy">'
                    . '<img ' . $img . ' class="post-pic lazy" alt="' . esc_attr(wp_strip_all_tags($title)) . '">'
                    . '</div></a></div>';
            } else {//PICTURE 图片版式
                $img = self::coverImageAttributes($imgSrc, 'card');
                $html .= '<div class="single-post panel-picture border-radius-6 box-shadow-wrap-normal">'
                    . '<figure class="post-thumbnail border-radius-6">'
                    . '<a class="post-thumbnail-inner index-image lazy" href="' . esc_url($linkUrl) . '">'
                    . '<img ' . $img . ' class="lazy post-pic border-radius-6" alt="' . esc_attr(wp_strip_all_tags($title)) . '"></a></figure>'
                    . '<header class="entry-header wrapper-lg">'
                    . '<h3 class="m-t-none m-b-md text-ellipsis index-post-title"><a href="' . esc_url($linkUrl) . '" rel="bookmark">' . $title . '</a></h3>'
                    . '<div class="entry-meta text-ellipsis"><span class="byline"><span class="author vcard">'
                    . '<a href="' . esc_url($linkUrl) . '">' . $summary . '</a></span></span></div>';

                if (!empty($parameterArray['isIndexFooter'])) {
                    $html .= '<div class="m-t-sm post-item-foot-icon text-ellipsis list-inline">'
                        . (trim((string) $author) !== '' ? '<li><span class="m-r-sm right-small-icons">' . hf_icon('user') . '</span><a href="' . esc_url($authorUrl) . '">' . esc_html($author) . '</a></li>' : '')
                        . '<li><span class="right-small-icons m-r-sm">' . hf_icon('clock') . '</span>' . esc_html($dateString) . '</li>';
                    if ($nativeComment) {
                        $html .= '<li><span class="right-small-icons m-r-sm">' . hf_icon('comment') . '</span>'
                            . '<a href="' . esc_url($linkUrl) . '#comments">' . esc_html($commentNumString) . '</a></li>';
                    }
                    $html .= '</div>';
                }
                $html .= '</header></div>';
            }

            //图片样式不用添加标题/摘要/页脚部分
            if ($thumbStyle !== "PICTURE") {
                $html .= '<div class="post-meta wrapper-lg padder-v"><div class="post_title_wrapper">';

                //个性化徽标
                $nothumbStyle = isset($parameterArray['nothumbStyle']) ? $parameterArray['nothumbStyle'] : '';
                if ($imgSrc === "" && $nothumbStyle !== "default" && $nothumbStyle !== "") {
                    $icons = array(
                        'book' => 'bookmark', 'game' => 'play', 'note' => 'edit', 'chat' => 'comment',
                        'code' => 'code', 'image' => 'image', 'web' => 'globe', 'link' => 'link',
                        'design' => 'grid', 'lock' => 'lock',
                    );
                    $content = isset($icons[$nothumbStyle]) ? hf_icon($icons[$nothumbStyle]) : esc_html($nothumbStyle);
                    $html .= '<div class="item-meta-ico" aria-hidden="true">' . $content . '</div>';
                }

                $html .= '<h2 class="m-t-xs text-ellipsis index-post-title text-title"><a href="' . esc_url($linkUrl) . '">' . $title . '</a></h2>'
                    . '</div>'
                    . (trim((string) $summary) !== '' ? '<p class="summary l-h-2x text-muted">' . $summary . '</p>' : '')
                    . '<div class="text-muted post-item-foot post-item-foot-icon text-ellipsis list-inline">'
                    . (trim((string) $author) !== '' ? '<li><span class="m-r-sm right-small-icons">' . hf_icon('user') . '</span><a href="' . esc_url($authorUrl) . '">' . esc_html($author) . '</a></li>' : '')
                    . '<li><span class="right-small-icons m-r-sm">' . hf_icon('clock') . '</span>' . esc_html($dateString) . '</li>';
                if ($nativeComment) {
                    $html .= '<li><span class="right-small-icons m-r-sm">' . hf_icon('comment') . '</span>'
                        . '<a href="' . esc_url($linkUrl) . '#comments">' . esc_html($commentNumString) . '</a></li>';
                }
                $html .= '</div></div></div>';
            }
        } else {//文章页面：只有头图
            if ($imgSrc !== "") {
                $copyright = "";
                $thumbDesc = isset($parameterArray['thumbDesc']) ? trim($parameterArray['thumbDesc']) : '';
                if ($thumbDesc !== "") {
                    $copyright = '<div class="img_copyright" data-placement="left" title="' . esc_attr($thumbDesc) . '">'
                        . hf_icon('info') . '</div>';
                }
                $html .= '<div class="entry-thumbnail"><img '
                    . self::coverImageAttributes($imgSrc, 'article')
                    . ' class="img-responsive' . ($isFixedImg ? ' hf-cover-fixed' : '') . '" alt="">'
                    . $copyright . '</div>';
            }
        }
        return $html;
    }

    /**
     * 浏览器顶部标题
     * @param mixed  $obj
     * @param string $title
     * @param int    $currentPage
     * @param int    $commentPage
     */
    public static function echoTitle($obj, $title, $currentPage, $commentPage)
    {
        if ((int) $currentPage > 1) {
            echo esc_html(sprintf(__('第%s页 - ', 'fluentpress'), (int) $currentPage));
        }
        if ((int) $commentPage > 1) {
            echo esc_html(sprintf(__('第%s页 - ', 'fluentpress'), (int) $commentPage));
        }

        if (is_category()) {
            echo esc_html(sprintf(__('分类 %s 下的文章', 'fluentpress'), single_cat_title('', false))) . ' - ';
        } elseif (is_search()) {
            echo esc_html(sprintf(__('包含关键字 %s 的文章', 'fluentpress'), get_search_query())) . ' - ';
        } elseif (is_tag()) {
            echo esc_html(sprintf(__('标签 %s 下的文章', 'fluentpress'), single_tag_title('', false))) . ' - ';
        } elseif (is_author()) {
            echo esc_html(sprintf(__('%s 发布的文章', 'fluentpress'), get_the_author_meta('display_name', get_query_var('author')))) . ' - ';
        }

        echo esc_html($title);

        $titleIntro = (string) mget('titleintro', '');
        if (is_home() && trim($titleIntro) !== "") {
            echo ' - ' . esc_html($titleIntro);
        }
    }

    /**
     * 全局播放器
     * @return string
     */
    public static function parseGlobalPlayer()
    {
        $options = mget();
        $playerSetting = HF_Utils::checkArray($options->playerSetting);

        $setting = array(
            'listMaxHeight' => '200px',
            'theme'         => '#8ea9a7',
            'listFolded'    => 'true',
            'fix_position'  => 'true',
            'preload'       => 'false',
            'order'         => in_array('randomPlay', $playerSetting) ? "random" : "list",
        );
        $playerCode = HF_ScodeParse::parsePlayerAttribute($setting, true);

        foreach (self::globalMusicSources() as $source) {
            $playerCode .= HF_ScodeParse::parseSingleMusic($source, array(), 0);
        }

        return $playerCode . "</div>\n";
    }

    /** 首页播放和代理授权必须使用同一份歌单。 */
    public static function globalMusicSources(): array
    {
        if (!mget('featuresetup__musicplayer')) {
            return array();
        }
        $mode = mget('musicSource', 'auto');
        if ($mode === 'folder') return HF_Media_Folders::tracks();
        $sources = $mode === 'both' ? HF_Media_Folders::tracks() : array();
        if (count($sources) >= 100) return $sources;
        foreach (preg_split('/\r?\n/', (string) mget('musicUrl', '')) as $line) {
            $item = trim(rtrim(trim($line), ','));
            if ($item === '') {
                continue;
            }
            $decoded = json_decode($item, true);
            if (is_array($decoded)) {
                $entries = isset($decoded[0]) ? $decoded : array($decoded);
            } elseif (stripos($item, '163.com') !== false || stripos($item, 'qq.com') !== false) {
                $entries = array(HF_Utils::parseMusicUrlText($item));
            } else {
                continue;
            }
            foreach ($entries as $entry) {
                if (is_array($entry) && $entry && self::matchesMusicSource($entry, $mode)) {
                    $sources[] = $entry;
                    if (count($sources) >= 100) {
                        return $sources;
                    }
                }
            }
        }
        if (!$sources && $mode === 'auto') return HF_Media_Folders::tracks();
        return $sources;
    }

    /** Keep the global UI and the music proxy's source check on the same selection. */
    private static function matchesMusicSource(array $entry, string $mode): bool
    {
        if (in_array($mode, array('auto', 'manual', 'both'), true)) return true;
        $server = $entry['server'] ?? $entry['media'] ?? 'netease';
        $type = $entry['type'] ?? 'playlist';
        $id = $entry['id'] ?? '';
        if (is_int($id)) $id = (string) $id;
        if (class_exists('HFC_Meting_Action') && HFC_Meting_Action::playlistType($server, $type, $id)) {
            return $mode === $server;
        }
        // A direct URL may carry arbitrary provider labels. Never treat it as
        // a cloud playlist, even when Core is disabled or its ID is invalid.
        return $mode === 'local' && is_string($entry['url'] ?? null)
            && trim($entry['url']) !== '' && HF_Utils::validAssetUrl($entry['url']);
    }

    /**
     * 友情链接列表
     * @param string $sort
     * @param string $id
     * @return string
     */
    public static function returnLinkList($sort, $id)
    {
        $mypattern = '<div class="link-list-item">'
            . '<a href="{url}" target="_blank" rel="noopener nofollow" class="list-group-item no-borders box-shadow-wrap-lg">'
            . '<span class="pull-left thumb-sm avatar m-r"><img src="{image}" alt="{name}" class="img-square" loading="lazy">'
            . '<i class="{color} right"></i></span>'
            . '<span class="clear"><span class="text-ellipsis">{name}</span>'
            . '<small class="text-muted clear text-ellipsis">{title}</small></span></a></div>';

        return '<div class="tab-pane fade in" id="' . esc_attr($id) . '">'
            . '<div class="list-group list-group-lg list-group-sp link-list">'
            . self::linksOutput($mypattern, 0, $sort)
            . '</div></div>';
    }

    /**
     * 文章正文渲染入口
     * @param mixed $obj
     * @param int   $status 当前用户 ID
     * @return string
     */
    public static function postContentHtml($obj, $status)
    {
        $postId = HF_CommonContent::postId($obj);
        $content = HF_PostContent::postContent($obj, $status, 'origin', null, false);

        //高亮搜索关键词
        $keyword = isset($_GET['keyword']) ? trim(sanitize_text_field(wp_unslash($_GET['keyword']))) : '';
        if ($keyword !== '') {
            $parts = array_values(array_unique(preg_split('/\s+/u', $keyword)));
            $reg_str = "";
            foreach ($parts as $key) {
                if (trim($key) !== "" && preg_match("/[\x7f-\xff]/", $key)) {//目前只支持包含中文的关键词
                    $reg_str .= "(" . preg_quote($key, '/') . ")|";
                }
            }
            if ($reg_str !== '') {
                $reg_str = rtrim($reg_str, '|');
                $content = HF_Utils::handle_preg_replace_callback("/$reg_str/u", function ($matches) {
                    return '<mark>' . $matches[0] . '</mark>';
                }, $content);
            }
        }

        echo '<div class="entry-content l-h-2x" id="md_fp_origin">' . $content . '</div>';

        //显示文章tip
        $tip = (string) hf_post_meta($postId, 'tip', '');
        if ($tip !== "") {
            $title = __('文章提示', 'fluentpress');
            $ret = explode("|", $tip);
            if (count($ret) === 2) {
                $title = trim($ret[0]);
                $tip_content = trim($ret[1]);
            } else {
                $tip_content = $tip;
            }
            echo '<script>window.LocalConst=window.LocalConst||{};'
                . 'LocalConst.TIP_TITLE=' . wp_json_encode($title) . ';'
                . 'LocalConst.TIP_CONTENT=' . wp_json_encode($tip_content) . ';</script>';
        }

        return $content;
    }

    /**
     * 输出评论必须的 js（WordPress 原生 comment-reply 接管楼层跳转）
     * @param mixed  $archive
     * @param mixed  $security 保留参数（WP 由评论表单 nonce 承担）
     * @param string $request_url
     */
    public static function outputCommentJS($archive, $security, $request_url)
    {
        if (!is_singular()) {
            return;
        }
        if (mget('commentsThreaded', 1) && comments_open()) {
            wp_enqueue_script('comment-reply');
        }

        $respondId = 'respond';
        echo '<script>window.HFComment={respondId:' . wp_json_encode($respondId) . ','
            . 'reply:function(cid,coid){if(window.addComment&&window.addComment.moveForm){'
            . 'return window.addComment.moveForm("comment-"+cid,coid,this.respondId,' . (int) get_the_ID() . ');}return false;},'
            . 'cancelReply:function(){if(window.addComment&&window.addComment.cancelReply){'
            . 'window.addComment.cancelReply();return false;}return true;}};</script>';
    }

    /**
     * 头部输出过滤标志（保留原返回语义，供模板沿用）
     * @param mixed $archive
     * @return string
     */
    public static function exportGeneratorRules($archive)
    {
        $rules = array("commentReply");

        if (!is_front_page() && !is_home()) {
            if (is_category()) {
                $content = json_decode((string) category_description(), true);
                if (is_array($content) && !empty($content['lock'])) {
                    $rules[] = "description";
                }
            } else {
                $categories = get_the_category();
                $content = !empty($categories[0]->description) ? json_decode($categories[0]->description, true) : null;
                if (is_array($content) && !empty($content['lock'])) {
                    $rules[] = "description";
                    $rules[] = "keywords";
                }
            }
        }
        $rules[] = "antiSpam";
        return join("&", $rules);
    }

    /** 选择 最左上边的交集的地方 的颜色【1】 */
    public static function slectNavbarHeader()
    {
        return '<div id="header_left" class="text-ellipsis navbar-header bg-' . self::getThemeColor()[0] . '">';
    }

    /** 选择顶部的导航栏的颜色【2】 */
    public static function selectNavbarCollapse()
    {
        return '<div id="header_right" class="collapse pos-rlt navbar-collapse bg-' . self::getThemeColor()[1] . '">';
    }

    /** 选择左侧边栏配色【3】 */
    public static function selectAsideStyle()
    {
        return '<aside id="aside" class="gpu-speed app-aside hidden-xs bg-' . self::getThemeColor()[2] . '">';
    }

    /** 主题预设配色（token 名沿用原主题，由 Fluent 样式表着色） */
    public static function getThemePresetColorArray()
    {
        return array(
            array("black", "white-only", "black"),
            array("dark", "white-only", "dark"),
            array("white", "white-only", "black"),
            array("primary", "white-only", "dark"),
            array("info", "white-only", "black"),
            array("success", "white-only", "dark"),
            array("danger", "white-only", "dark"),
            array("black", "black", "white"),
            array("dark", "dark", "light"),
            array("info dker", "info dker", "light"),
            array("primary", "primary", "dark"),
            array("info dker", "info dk", "black"),
            array("success", "success", "dark"),
            array("danger", "danger", "dark"),
        );
    }

    /** 浏览器地址栏颜色（Fluent 色板） */
    public static function getToolbarColor()
    {
        $options = mget();
        if (trim((string) $options->ChromeThemeColor) !== "") {
            return trim($options->ChromeThemeColor);
        }
        $colorArray = array(
            "black"      => "#202020",
            "dark"       => "#2b2b2b",
            "white"      => "#f3f3f3",
            "white-only" => "#f3f3f3",
            "primary"    => "#0078d4",
            "info"       => "#038387",
            "info dk"    => "#026b6f",
            "info dker"  => "#025c5f",
            "success"    => "#0f7b0f",
            "danger"     => "#c42b1c",
            "light"      => "#fafafa",
        );

        $custom = (string) $options->themetypeEdit;
        if (trim($custom) !== "") {
            $themeArray = explode("-", $custom);
        } else {
            $color = self::getThemePresetColorArray();
            $index = (int) $options->themetype;
            $themeArray = isset($color[$index]) ? $color[$index] : $color[0];
        }
        $token = isset($themeArray[0]) ? $themeArray[0] : '';
        return isset($colorArray[$token]) ? $colorArray[$token] : "";
    }

    /** 0-交集部分 1-导航栏 2-左侧边栏 3-对比色 */
    public static function getThemeColor()
    {
        $options = mget();
        $colorArray = self::getThemePresetColorArray();
        $ret = $colorArray[0];
        $custom = (string) $options->themetypeEdit;
        $isCustom = false;

        if (trim($custom) !== "") {
            $customArray = explode("-", $custom);
            if (count($customArray) === 3) {
                $isCustom = true;
                $ret = $customArray;
                $ret[] = "danger";
            } elseif (count($customArray) === 4) {
                $isCustom = true;
                $ret = $customArray;
            }
        } else {
            $ret[] = "danger";
        }

        if (!$isCustom && $options->themetype !== null) {
            $index = (int) $options->themetype;
            if (isset($colorArray[$index])) {
                $ret = $colorArray[$index];
            }
        }
        return $ret;
    }

    /**
     * 页面切换动画的配色变量（具体动画外观由 Fluent 样式表实现）
     * @return string
     */
    public static function returnPjaxAnimateCss()
    {
        $options = mget();
        $color = trim((string) $options->progressColor);
        if ($color === '') {
            $color = 'var(--hf-accent)';
        }
        $css = ':root{--hf-progress-color:' . esc_html($color) . ';}';

        if (trim((string) $options->pjaxAnimate) === "customise") {
            $css .= (string) $options->pjaxCusomterAnimateCSS;
        }
        return $css;
    }

    /**
     * 热门文章，按照评论数目或浏览数排序
     * @param mixed $hot
     */
    public static function returnHotPosts($hot)
    {
        $options = mget();
        $orderType = $options->hotPostOrderType;
        if (empty($orderType)) {
            $orderType = 'commentsNum';
        }

        $args = array(
            'post_type'           => 'post',
            'post_status'         => 'publish',
            'posts_per_page'      => 5,
            'ignore_sticky_posts' => true,
            'no_found_rows'       => true,
            'has_password'        => false,
        );
        if ($orderType === 'views') {
            $args['meta_key'] = 'views';
            $args['orderby'] = 'meta_value_num';
        } else {
            $args['orderby'] = 'comment_count';
        }
        $args['order'] = 'DESC';

        self::renderSidePostList(get_posts($args), $orderType === 'views');
    }

    /**
     * 随机文章，显示5篇
     * @param mixed $random
     */
    public static function returnRandomPosts($random)
    {
        $posts = get_posts(array(
            'post_type'           => 'post',
            'post_status'         => 'publish',
            'posts_per_page'      => 5,
            'orderby'             => 'rand',
            'ignore_sticky_posts' => true,
            'no_found_rows'       => true,
            'has_password'        => false,
        ));
        self::renderSidePostList($posts, mget('hotPostOrderType') === 'views');
    }

    /**
     * 右侧边栏缩略图
     * @param bool  $isShowImage
     * @param mixed $obj
     * @param int   $index
     * @return string
     */
    public static function returnRightSideImageHtml($isShowImage, $obj, $index)
    {
        if (!$isShowImage || !HF_Content_Access::isPublic($obj)) {
            return '';
        }
        $src = self::returnHeaderImgSrc($obj, 'sidebar', $index, false, true);
        if ($src === '') {
            return '';
        }
        return '<img ' . self::coverImageAttributes($src, 'sidebar')
            . ' class="img-40px normal-shadow img-square" alt="">';
    }

    /**
     * 返回主题的文章显示动画class
     * @param mixed $obj
     */
    public static function returnPageAnimateClass($obj)
    {
        $features = HF_Utils::checkArray(mget('featuresetup'));
        $isSingle = is_singular(array('post', 'page'));
        if (in_array('isPageAnimate', $features) && $isSingle) {
            echo "animated fadeIn";
        } elseif (in_array('isOtherAnimate', $features) && !$isSingle) {
            echo "animated fadeIn";
        } else {
            echo "";
        }
    }

    /**
     * 评论列表
     * @param mixed $obj         文章对象
     * @param mixed $security    保留参数
     * @param mixed $comments    WP_Comment[]|wp_list_comments 参数数组|null
     * @param string $request_url
     */
    public static function returnCommentList($obj, $security, $comments, $request_url)
    {
        echo '<div id="post-comment-list" class="skt-loading">';

        $postId = HF_CommonContent::postId($obj);
        if (!$postId) {
            $postId = get_the_ID();
        }

        $listArgs = array();
        $list = null;
        if (is_array($comments)) {
            if (isset($comments['callback']) || isset($comments['style']) || isset($comments['walker'])) {
                $listArgs = $comments;
            } else {
                $list = $comments;
            }
        }
        if ($list === null && $listArgs === array()) {
            $list = get_comments(array(
                'post_id' => $postId,
                'status'  => 'approve',
                'order'   => 'DESC',
                'orderby' => 'comment_date_gmt',
            ));
        }

        $total = (int) get_comments_number($postId);
        if ($total > 0) {
            echo '<h4 class="comments-title m-t-lg m-b">';
            if ($total === 1) {
                echo esc_html__('1 条评论', 'fluentpress');
            } else {
                echo esc_html(sprintf(__('%d 条评论', 'fluentpress'), $total));
            }
            echo '</h4>';
            echo '<nav class="loading-nav text-center m-t-lg m-b-lg hide"><p class="infinite-scroll-request">'
                . hf_icon('spinner', array('class' => 'animate-spin')) . 'Loading...</p></nav>';

            $args = array_merge(array(
                'style'        => 'ul',
                'short_ping'   => true,
                'avatar_size'  => 40,
                'callback'     => array('HF_CommentContent', 'threadedComments'),
                'end-callback' => array('HF_Content', 'endCommentItem'),
            ), $listArgs);
            if (class_exists('HF_Comment_Walker') && !isset($args['walker'])) {
                $args['walker'] = new HF_Comment_Walker();
            }
            if ($list !== null) {
                $args['per_page'] = 0;
                wp_list_comments($args, $list);
            } else {
                wp_list_comments($args);
            }

            echo '<nav id="comment-navigation" class="text-center m-t-lg m-b-lg" role="navigation">';
            paginate_comments_links(array(
                'prev_text' => hf_icon('chevron-left'),
                'next_text' => hf_icon('chevron-right'),
                'type'      => 'list',
            ));
            echo '</nav>';
        } else {
            echo '<h4 class="comments-title m-t-lg m-b">' . esc_html__('暂无评论', 'fluentpress') . '</h4>';
        }

        self::outputCommentJS($obj, $security, $request_url);
        echo '</div>';
    }

    /** wp_list_comments 的收尾回调（闭合 li） */
    public static function endCommentItem($comment, $args, $depth)
    {
        echo '</li>';
    }

    /**
     * 侧栏/导航 JSON 配置解析
     * @param string $json
     * @return array
     */
    public static function parseJson2Array($json)
    {
        $decoded = self::decodeItemList((string) $json);
        return $decoded === null ? array() : $decoded;
    }

    public static function validItemList($json): bool
    {
        return self::decodeItemList((string) $json) !== null;
    }

    public static function brandMarkup(string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            return '';
        }
        if (preg_match('#^https?://#i', $value) && HF_Utils::validAssetUrl($value)) {
            return '<img src="' . esc_url($value) . '" alt="" decoding="async">';
        }
        $allowed = array(
            'img' => array('src' => true, 'alt' => true, 'width' => true, 'height' => true, 'class' => true),
            'span' => array('class' => true),
            'strong' => array(), 'em' => array(), 'small' => array(),
            'svg' => array('viewbox' => true, 'width' => true, 'height' => true, 'class' => true, 'fill' => true),
            'title' => array(),
            'g' => array('fill' => true, 'transform' => true),
            'path' => array('d' => true, 'fill' => true, 'stroke' => true, 'stroke-width' => true, 'fill-rule' => true),
            'circle' => array('cx' => true, 'cy' => true, 'r' => true, 'fill' => true),
            'rect' => array('x' => true, 'y' => true, 'width' => true, 'height' => true, 'rx' => true, 'fill' => true),
        );
        return trim(wp_kses($value, $allowed));
    }

    private static function decodeItemList(string $json): ?array
    {
        $json = trim($json);
        if ($json === '') {
            return array();
        }
        if ($json[0] !== '[') {
            $json = '[' . rtrim(rtrim($json, ',')) . ']';
        }
        $items = json_decode($json, false, 15);
        if (!is_array($items)) {
            return null;
        }
        foreach ($items as $item) {
            if (!self::validItem($item)) {
                return null;
            }
        }
        return $items;
    }

    private static function validItem($item): bool
    {
        if (!$item instanceof stdClass) {
            return false;
        }
        foreach (get_object_vars($item) as $key => $value) {
            if ($key === 'sub' && is_array($value)) {
                foreach ($value as $child) {
                    if (!self::validItem($child)) {
                        return false;
                    }
                }
            } elseif ($value !== null && !is_string($value)) {
                return false;
            }
        }
        return true;
    }

    /**
     * 左侧底部图标按钮
     * @param object $asideItem
     * @return string
     */
    public static function returnBottomItem($asideItem)
    {
        if (strtoupper($asideItem->status ?? '') === 'HIDE') {
            return '';
        }
        $itemName = isset($asideItem->name) ? $asideItem->name : '';
        $itemLink = isset($asideItem->link) ? $asideItem->link : '';
        $itemClass = isset($asideItem->class) ? $asideItem->class : '';
        $itemFeather = isset($asideItem->feather) ? $asideItem->feather : '';
        $itemTarget = isset($asideItem->target) ? $asideItem->target : '';

        $linkStatus = $itemTarget === '_blank' ? 'target="_blank" rel="noopener"' : 'target="_self"';
        $iconName = (trim($itemFeather) !== "") ? $itemFeather : $itemClass;

        // 内置应用判断
        if ($itemName === "admin") {
            if (in_array('hideLogin', HF_Utils::checkArray(mget('featuresetup')))) {
                return "";
            }
            $itemName = __('后台管理', 'fluentpress');
            $iconName = "settings";
            $itemLink = admin_url();
            $linkStatus = 'target="_blank" rel="noopener"';
        } elseif ($itemName === "post_rss") {
            $itemName = __('文章RSS订阅', 'fluentpress');
            $iconName = "rss";
            $itemLink = get_feed_link();
            $linkStatus = 'target="_blank" rel="noopener"';
        } elseif ($itemName === "comment_rss") {
            $itemName = __('评论RSS订阅', 'fluentpress');
            $iconName = "comments";
            $itemLink = get_feed_link('comments_rss2');
            $linkStatus = 'target="_blank" rel="noopener"';
        }

        if ($itemName === '' || esc_url($itemLink) === '') {
            return '';
        }
        $label = __($itemName, 'fluentpress');
        return '<a data-placement="top" title="' . esc_attr($label) . '" ' . $linkStatus . ' href="' . esc_url($itemLink)
            . '" class="aside-item btn btn-sm btn-icon" aria-label="' . esc_attr($label) . '">'
            . '<span class="left-bottom-icons block">' . HF_ScodeParse::returnIconHtml($iconName) . '</span></a>';
    }

    /**
     * 左侧导航条目
     * @param object $asideItem
     * @param bool   $haveSub
     * @param string $subListHtml
     * @return string
     */
    public static function returnLeftItem($asideItem, $haveSub, $subListHtml)
    {
        if (strtoupper($asideItem->status ?? '') === 'HIDE') {
            return '';
        }
        $itemName = isset($asideItem->name) ? $asideItem->name : '';
        $itemLink = isset($asideItem->link) ? $asideItem->link : '';
        $itemClass = isset($asideItem->class) ? $asideItem->class : '';
        $itemFeather = isset($asideItem->feather) ? $asideItem->feather : '';
        $itemTarget = isset($asideItem->target) ? $asideItem->target : '';

        $linkStatus = $itemTarget === '_blank' ? 'target="_blank" rel="noopener"' : 'target="_self"';
        $iconName = (trim($itemFeather) !== "") ? $itemFeather : $itemClass;
        if ($itemName === '' || (!$haveSub && esc_url($itemLink) === '')) {
            return '';
        }

        $right_arrow = $haveSub
            ? '<span class="pull-right text-muted nav-arrow"><span class="text">' . hf_icon('chevron-right')
                . '</span><span class="text-active">' . hf_icon('chevron-down') . '</span></span>'
            : "";

        $target = esc_url($itemLink);
        return '<li><a ' . $linkStatus . ' href="' . ($target !== '' ? $target : '#') . '" class="auto">' . $right_arrow
            . '<span class="nav-icon">' . HF_ScodeParse::returnIconHtml($iconName) . '</span>'
            . '<span>' . esc_html(__($itemName, 'fluentpress')) . '</span></a>' . $subListHtml . '</li>';
    }

    /**
     * 分类导航（含子分类）
     * @param mixed $categories WP_Term[]|null
     * @return string
     */
    public static function returnCategories($categories)
    {
        if (!is_array($categories)) {
            $categories = get_categories(array('hide_empty' => false, 'orderby' => 'name'));
        }
        $html = "";
        foreach ($categories as $category) {
            if (!is_object($category) || (int) $category->parent !== 0) {
                continue;
            }
            $children = get_categories(array('hide_empty' => false, 'parent' => (int) $category->term_id));
            $link = get_category_link($category->term_id);
            if (is_wp_error($link)) {
                continue;
            }

            if (!empty($children)) {
                $html .= '<li><a class="auto"><span class="pull-right text-muted nav-arrow">'
                    . '<span class="text">' . hf_icon('chevron-right') . '</span>'
                    . '<span class="text-active">' . hf_icon('chevron-down') . '</span></span>'
                    . '<span>' . esc_html($category->name) . '</span></a>';
                $html .= '<ul class="nav nav-sub dk child-nav">';
                foreach ($children as $child) {
                    $childLink = get_category_link($child->term_id);
                    if (is_wp_error($childLink)) {
                        continue;
                    }
                    $html .= '<li><a href="' . esc_url($childLink) . '"><b class="badge pull-right">' . (int) $child->count
                        . '</b><span>' . esc_html($child->name) . '</span></a></li>';
                }
                $html .= '</ul></li>';
            } else {
                $html .= '<li><a href="' . esc_url($link) . '"><b class="badge pull-right">' . (int) $category->count
                    . '</b><span>' . esc_html($category->name) . '</span></a></li>';
            }
        }
        return $html;
    }

    /**
     * 页面切换动画容器
     * @return string
     */
    public static function returnPjaxAnimateHtml()
    {
        $options = mget();
        $is_hide = HF_Utils::getExpertValue("first_screen_animate") ? "" : "hide";
        $html = "";
        $animate = mget('pjaxAnimate', 'default');
        if ($animate === "default") {
            $html .= '<div id="loading" class="butterbar active ' . $is_hide . '"><span class="bar"></span></div>';
        } elseif ($animate === "whiteRound") {
            $html .= '<section id="loading" class="loading ' . $is_hide . '"><div class="preloader-inner">'
                . '<div class="loader-inner ball-scale-multiple"><div></div><div></div><div></div></div>'
                . '</div></section>';
        } elseif ($animate === "customise") {
            $html .= (string) $options->pjaxCusomterAnimateHtml;
        }
        return $html;
    }

    /**
     * 独立页面页脚：广告 + 打赏点赞
     * @param mixed $options
     * @param mixed $obj
     */
    public static function pageFooter($options, $obj)
    {
        $ad = (string) mget('adContentPage', '');
        if ($ad !== "") {
            echo wp_kses_post($ad);
        }
        $postId = HF_CommonContent::postId($obj);
        $ifHideStar = hf_post_meta($postId, 'off_star', '') === "true" || HF_Utils::getExpertValue("off_star_page");
        $ifHideReward = !in_array('payforauthorinpage', HF_Utils::checkArray(mget('featuresetup')));

        echo HF_PostContent::exportPayForAuthors($postId, $ifHideStar, $ifHideReward);
    }

    /**
     * 首页轮播
     * @param string $content JSON 片段
     * @return string
     */
    public static function returnWheelHtml($content)
    {
        $wheelItems = array_values(array_filter(self::parseJson2Array($content), static function ($item) {
            return esc_url($item->cover ?? '', array('http', 'https')) !== '';
        }));
        if (!$wheelItems) {
            return '';
        }
        $output = '<section id="index-carousel" class="box-shadow-wrap-normal border-radius-6 carousel m-b-md" data-hf-carousel'
            . ' aria-label="' . esc_attr__('首页精选', 'fluentpress') . '">';
        $indicators = '<ol class="carousel-indicators">';
        $inner = '<div class="carousel-inner border-radius-6">';
        $count = count($wheelItems);

        foreach ($wheelItems as $index => $item) {
            $itemTitle = isset($item->title) ? $item->title : '';
            $itemDesc = isset($item->desc) ? $item->desc : '';
            $itemLink = esc_url($item->link ?? '');
            $itemCover = esc_url($item->cover, array('http', 'https'));
            $selected = $index === 0;
            $slideId = 'hf-slide-' . $index;
            $position = sprintf(__('第 %1$d 张，共 %2$d 张', 'fluentpress'), $index + 1, $count);

            $indicators .= '<li class="' . ($selected ? 'active' : '') . '"><button type="button" data-slide-to="' . $index
                . '" aria-controls="' . esc_attr($slideId) . '" aria-label="' . esc_attr($position) . '" aria-current="'
                . ($selected ? 'true' : 'false') . '"></button></li>';
            $inner .= '<div id="' . esc_attr($slideId) . '" class="item border-radius-6' . ($selected ? ' active' : '')
                . '" aria-label="' . esc_attr($position) . '"' . ($selected ? '' : ' hidden') . '>'
                . ($itemLink !== '' ? '<a href="' . $itemLink . '">' : '')
                . '<img class="border-radius-6" src="' . $itemCover . '" alt="' . esc_attr($itemTitle) . '"'
                . ($selected ? '' : ' loading="lazy"') . ' decoding="async">'
                . ($itemTitle !== '' || $itemDesc !== '' ? '<div class="carousel-caption"><h3>' . esc_html($itemTitle)
                    . '</h3><p>' . esc_html($itemDesc) . '</p></div>' : '')
                . ($itemLink !== '' ? '</a>' : '') . '</div>';
        }
        $indicators .= '</ol>';
        $inner .= '</div>';
        if ($count === 1) {
            return $output . $inner . '</section>';
        }

        $control = '<button class="left carousel-control" type="button" data-slide="prev" aria-label="'
            . esc_attr__('上一张', 'fluentpress') . '">' . hf_icon('chevron-left') . '</button>'
            . '<button class="right carousel-control" type="button" data-slide="next" aria-label="'
            . esc_attr__('下一张', 'fluentpress') . '">' . hf_icon('chevron-right') . '</button>';

        return $output . $inner . $indicators . $control
            . '<p class="screen-reader-text" data-hf-carousel-status aria-live="polite"></p></section>';
    }

    public static function validWheelItems($value): bool
    {
        if ($value === null || (is_string($value) && trim($value) === '')) {
            return true;
        }
        $items = self::decodeItemList((string) $value);
        if ($items === null) {
            return false;
        }
        foreach ($items as $item) {
            if (!isset($item->cover) || trim($item->cover) === '' || esc_url($item->cover, array('http', 'https')) === '') {
                return false;
            }
        }
        return true;
    }

    /**
     * 统计图表数据
     * @param string $type post-calendar|category-radar|posts-chart|categories-chart|tags-chart
     * @param mixed  $obj  WP_Term[]|null
     * @param int    $monthNum
     * @return array
     */
    public static function getStatisticContent($type, $obj, $monthNum = 10)
    {
        $object = array();

        if ($type === "post-calendar" || $type === "posts-chart") {
            $months = ($type === "post-calendar") ? max(1, (int) $monthNum) : 6;
            // WordPress stores post_date and comment_date in the site's local time.
            $today = current_datetime()->setTime(0, 0);
            $start = $today->modify('first day of this month')->modify('-' . ($months - 1) . ' months');
            $startStr = $start->format('Y-m-d');

            $postCounts = self::statCounts('post', $startStr, $type === 'post-calendar');
            $commentCounts = ($type === 'post-calendar') ? self::statCounts('comment', $startStr, true) : array();

            $data = array();
            $max_single = 0;
            $xAxis = array();

            if ($type === "post-calendar") {
                $cursor = $start;
                $end = $today;
                while ($cursor <= $end) {
                    $day = $cursor->format('Y-m-d');
                    $num = (isset($postCounts[$day]) ? $postCounts[$day] : 0) + (isset($commentCounts[$day]) ? $commentCounts[$day] : 0);
                    $max_single = max($max_single, $num);
                    $data[] = array($day, $num);
                    $cursor = $cursor->modify('+1 day');
                }
                $max_single = ($max_single > 3) ? 4 : $max_single;
                $object['series'] = $data;
                $object['range'] = array($startStr, $today->format('Y-m-d'));
                $object['categories'] = range(0, $max_single);
                $object['max'] = $max_single;
            } else {
                $cursor = $start;
                $end = $today->modify('first day of this month');
                while ($cursor <= $end) {
                    $month = $cursor->format('Y-m');
                    $num = isset($postCounts[$month]) ? $postCounts[$month] : 0;
                    $max_single = max($max_single, $num);
                    $xAxis[] = $month;
                    $data[] = $num;
                    $cursor = $cursor->modify('+1 month');
                }
                $object['series'] = $data;
                $object['xAxis'] = $xAxis;
                $object['categories'] = range(0, $max_single);
            }
            return $object;
        }

        if ($type === "category-radar" || $type === "categories-chart" || $type === "tags-chart") {
            $taxonomy = ($type === 'tags-chart') ? 'post_tag' : 'category';
            if (!is_array($obj)) {
                $obj = get_terms(array('taxonomy' => $taxonomy, 'hide_empty' => false));
            }
            if (is_wp_error($obj) || !is_array($obj)) {
                $obj = array();
            }

            $name = array();
            $num = array();
            $i = -1;
            $root = false;
            foreach ($obj as $term) {
                if (!is_object($term)) {
                    continue;
                }
                $isRoot = !isset($term->parent) || (int) $term->parent === 0;
                if ($isRoot) {
                    $i++;
                    $name[] = $term->name;
                    $num[] = (int) $term->count;
                    $root = true;
                } elseif ($i >= 0) {
                    //子分类把父分类自身计数替换/累加（与原主题一致）
                    $num[$i] = $root ? (int) $term->count : $num[$i] + (int) $term->count;
                    $root = false;
                }
            }

            $max_single = $num ? max($num) : 0;
            $indicator = array();
            for ($i = 0; $i < count($num); $i++) {
                if ($type === "category-radar") {
                    $indicator[] = (object) array("name" => $name[$i], "max" => $max_single);
                } elseif ($type === "categories-chart") {
                    $indicator[] = (object) array("name" => $name[$i], "value" => $num[$i]);
                } else {
                    $indicator[] = $name[$i];
                }
            }

            if ($type === "categories-chart") {
                $color = array('#0078d4', '#038387', '#0f7b0f', '#5c2e91', '#c42b1c', '#ca5010', '#005fb8', '#8764b8', '#498205', '#00b7c3');
                $cColor = array();
                for ($i = 0; $i < count($num); $i++) {
                    $cColor[] = $color[$i % count($color)];
                }
                $object["color"] = $cColor;
            }
            if ($type === "tags-chart") {
                $indicator = array_slice($indicator, 0, min(8, count($indicator)));
                $num = array_slice($num, 0, min(8, count($num)));
            }

            $object["indicator"] = $indicator;
            $object["series"] = $num;
        }
        return $object;
    }

    /**
     * 首页公告
     */
    public static function getNoticeContent()
    {
        $notice = (string) mget('blogNotice', '');
        if ($notice === '') {
            return;
        }
        echo '<div class="alert bg-light lter blogNotice"><div class="alert-warning alert-block box-shadow-wrap-lg">'
            . '<button type="button" class="close" data-dismiss="alert" aria-label="' . esc_attr__('关闭', 'fluentpress') . '">'
            . hf_icon('close') . '</button>'
            . '<p>' . hf_icon('alert') . '&nbsp;' . wp_kses_post($notice) . '</p>'
            . '</div></div>';
    }

    /* ------------------------------------------------------------------ *
     * 内部工具
     * ------------------------------------------------------------------ */

    /** 把 WP_Query / 文章数组 / null 归一为 WP_Post[] */
    private static function normalizePosts($obj)
    {
        if ($obj instanceof WP_Query) {
            return is_array($obj->posts) ? $obj->posts : array();
        }
        if (is_array($obj)) {
            $posts = array();
            foreach ($obj as $item) {
                $post = get_post($item);
                if ($post) {
                    $posts[] = $post;
                }
            }
            return $posts;
        }
        if ($obj instanceof WP_Post) {
            return array($obj);
        }
        global $wp_query;
        return ($wp_query && is_array($wp_query->posts)) ? $wp_query->posts : array();
    }

    /** 侧栏文章列表（热门 / 随机共用） */
    private static function renderSidePostList($posts, $byViews)
    {
        if (!$posts) {
            return;
        }
        $ids = array();
        foreach ($posts as $p) {
            $ids[] = (int) $p->ID;
        }
        update_postmeta_cache($ids);
        update_object_term_cache($ids, 'post');

        $isShowImage = !mget('indexsetup__notShowRightSideThumb');
        if ($isShowImage) {
            HF_CommonContent::prefetchImageAttachments($ids);
        }
        $index = 0;
        foreach ($posts as $post) {
            if (!HF_Content_Access::isPublic($post)) {
                continue;
            }
            $permalink = get_permalink($post);
            $title = get_the_title($post);
            $thumbnail = self::returnRightSideImageHtml($isShowImage, $post, $index);
            echo '<li class="list-group-item">';
            if ($thumbnail !== '') {
                echo '<a href="' . esc_url($permalink) . '" class="pull-left thumb-sm m-r" tabindex="-1" aria-hidden="true">'
                    . $thumbnail . '</a>';
            }
            echo '<div class="clear"><h4 class="h5 l-h text-second text-ellipsis">'
                . '<a href="' . esc_url($permalink) . '" title="' . esc_attr($title) . '">' . esc_html($title) . '</a></h4>'
                . '<small class="text-muted post-head-icon text-second">';
            if ($byViews) {
                echo '<span class="meta-date">' . hf_icon('eye') . '<span class="sr-only">' . esc_html__('浏览次数:', 'fluentpress')
                    . '</span><span class="meta-value">' . (int) get_post_meta($post->ID, 'views', true) . '</span></span>';
            } else {
                echo '<span class="meta-views"><span class="right-small-icons">' . hf_icon('comment') . '</span>'
                    . '<span class="sr-only">' . esc_html__('评论数：', 'fluentpress') . '</span>'
                    . '<span class="meta-value">' . (int) get_comments_number($post) . '</span></span>';
            }
            echo '</small></div></li>';
            $index++;
        }
    }

    /** 统计仅用于公开图表，统一由 HF_Stats 缓存，避免失效后读回旧数据。 */
    private static function statCounts($kind, $startStr, $byDay)
    {
        global $wpdb;
        if ($kind === 'comment') {
            $group = $byDay ? "DATE(comment_date)" : "DATE_FORMAT(comment_date,'%%Y-%%m')";
            $sql = $wpdb->prepare(
                "SELECT {$group} AS k, COUNT(*) AS n FROM {$wpdb->comments} c
                 JOIN {$wpdb->posts} p ON p.ID = c.comment_post_ID
                 WHERE c.comment_approved = '1' AND c.comment_date >= %s
                   AND p.post_status = 'publish' AND p.post_password = ''
                   AND c.comment_content NOT LIKE %s
                   AND NOT EXISTS (SELECT 1 FROM {$wpdb->commentmeta} m
                       WHERE m.comment_id = c.comment_ID AND m.meta_key = '_hfc_private_comment'
                         AND m.meta_value NOT IN ('', '0'))",
                $startStr, '%' . $wpdb->esc_like('[secret') . '%'
            );
        } else {
            $group = $byDay ? "DATE(post_date)" : "DATE_FORMAT(post_date,'%%Y-%%m')";
            $sql = $wpdb->prepare(
                "SELECT {$group} AS k, COUNT(*) AS n FROM {$wpdb->posts} p
                 WHERE p.post_type = 'post' AND p.post_status = 'publish'
                   AND p.post_password = '' AND p.post_date >= %s",
                $startStr
            );
        }

        $sql .= HF_Content_Access::publicStatsCondition() . ' GROUP BY k';
        $rows = $wpdb->get_results($sql, ARRAY_A);
        $counts = array();
        if (is_array($rows)) {
            foreach ($rows as $row) {
                if (!empty($row['k'])) {
                    $counts[$row['k']] = (int) $row['n'];
                }
            }
        }
        return $counts;
    }

    /** 友链输出：优先交给配套插件，其次直读友链表 */
    private static function linksOutput($pattern, $num, $sort)
    {
        $filtered = apply_filters('hf_links_output_str', null, $pattern, $num, $sort);
        if (is_string($filtered)) {
            return $filtered;
        }

        global $wpdb;
        static $table = null;
        if ($table === null) {
            foreach (array($wpdb->prefix . 'hfc_links', $wpdb->prefix . 'hf_links', $wpdb->prefix . 'links') as $candidate) {
                if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $candidate)) === $candidate) {
                    $table = $candidate;
                    break;
                }
            }
            if ($table === null) {
                $table = '';
            }
        }
        if ($table === '') {
            return '';
        }

        if ($sort) {
            $links = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$table} WHERE sort = %s ORDER BY `order` ASC", $sort), ARRAY_A);
        } else {
            $links = $wpdb->get_results("SELECT * FROM {$table} ORDER BY `order` ASC", ARRAY_A);
        }
        if (!$links) {
            return '';
        }

        $colors = array('bg-danger', 'bg-info', 'bg-warning');
        $nopic = HF_THEME_URL . 'assets/icons/link.svg';
        $str = '';
        $i = 0;
        foreach ($links as $link) {
            $image = !empty($link['image']) ? $link['image'] : $nopic;
            $desc = !empty($link['description']) ? $link['description'] : __('一个神秘的人', 'fluentpress');
            $str .= str_replace(
                array('{lid}', '{name}', '{url}', '{sort}', '{title}', '{description}', '{image}', '{user}', '{color}'),
                array(
                    isset($link['lid']) ? (int) $link['lid'] : 0,
                    esc_html($link['name']),
                    esc_url($link['url']),
                    esc_attr(isset($link['sort']) ? $link['sort'] : ''),
                    esc_html($desc),
                    esc_html($desc),
                    esc_url($image),
                    isset($link['user']) ? (int) $link['user'] : 0,
                    $colors[$i % 3],
                ),
                $pattern
            );
            $i++;
        }
        return $str;
    }

    /** 二维码接口地址：优先主题内置接口文件，其次配套插件 ajax，均可用 hf_code_image_url 覆盖 */
    private static function codeUrl($content, $type = 'url')
    {
        if (is_file(HF_THEME_DIR . 'libs/interface/GetCode.php')) {
            $default = HF_THEME_URL . 'libs/interface/GetCode.php?type=' . rawurlencode($type)
                . '&content=' . rawurlencode((string) $content);
        } else {
            $default = add_query_arg(
                array('action' => 'hf_get_code', 'type' => $type, 'content' => rawurlencode((string) $content)),
                admin_url('admin-ajax.php')
            );
        }
        return apply_filters('hf_code_image_url', $default, $content, $type);
    }

    /** 日期格式：优先 HF_I18n，其次站点设置 */
    private static function dateFormat($type = 'simple')
    {
        if (class_exists('HF_I18n') && method_exists('HF_I18n', 'dateFormat')) {
            return HF_I18n::dateFormat($type);
        }
        if ($type === 'detail') {
            return trim(get_option('date_format', 'Y-m-d') . ' ' . get_option('time_format', 'H:i'));
        }
        return get_option('date_format', 'Y-m-d');
    }
}
