<?php
/**
 * 通用渲染工具 —— 移植自 原主题 9.2.1 libs/content/CommonContent.php。
 *
 * 原注释约定保留：本类不引用 content 目录外的渲染器，其它子渲染器之间不互相调用，
 * 只由门面 HF_Content 与本类对外提供，避免循环引用。
 *
 * 原 CMS → WordPress 映射：
 *   $widget->fields->thumb        → hf_post_meta($id, 'thumb')
 *   $widget->attachments(1)       → 图片附件查询（每请求静态缓存，避免 N+1）
 *   $widget->content              → get_post_field('post_content')
 *   原多字节截断函数              → wp_html_excerpt（多字节安全）
 *   INDEX_IMAGE_ARRAY/STATIC_PATH → 同名常量存在时沿用，否则回落主题 assets 目录
 */

if (!defined('ABSPATH')) exit;

class HF_CommonContent
{
    /** @var array 每请求缓存：文章 ID => 首个图片附件地址 */
    private static $attachCache = array();

    /** @var array 每请求缓存：目录 => 随机图池 */
    private static $randomPool = array();

    /**
     * 处理具体的头图显示逻辑：当有头图时候，显示随机图片还是第一个附件还是一张图片还是thumb字段
     * @param mixed  $widget        WP_Post|int|null
     * @param int    $index
     * @param string $howToThumb    显示缩略图的方式，0，1，2，3，4
     * @param string $thumbField    thumb字段
     * @param string $extra_content
     * @param string $randomDir     sj = 普通头图池，sj2 = 侧栏旧图池
     * @return string
     */
    public static function whenSwitchHeaderImgSrc($widget, $index, $howToThumb, $thumbField, $extra_content = "", $randomDir = 'sj')
    {
        if ($howToThumb == '4') {//该种方式解析速度最快
            return !empty($thumbField) ? $thumbField : "";
        }

        $random = self::randomThumb($index, $randomDir);

        $pattern = '/\<img.*?src\=\"(.*?)\"[^>]*>/i';
        $patternMD = '/\!\[.*?\]\((http(s)?:\/\/.*?(jpg|png|JPEG|webp|jpeg|bmp|gif))/i';
        $patternMDfoot = '/\[.*?\]:\s*(http(s)?:\/\/.*?(jpg|png|JPEG|webp|jpeg|bmp|gif))/i';

        if ($howToThumb == '0') {
            return $random;
        } elseif ($howToThumb == '1' || $howToThumb == '2') {
            if (!empty($thumbField)) {
                return $thumbField;
            }

            $postId = self::postId($widget);

            //解析附件
            if ($postId) {
                $featured = get_the_post_thumbnail_url($postId, 'full');
                if ($featured) {
                    return $featured;
                }
                $attach = self::firstImageAttachment($postId);
                if ($attach !== '') {
                    return $attach;
                }
                $content = HF_Content_Access::stripRestrictedBlocks(get_post_field('post_content', $postId));
            } else {
                $content = (string) $extra_content;
            }

            if (preg_match_all($pattern, $content, $thumbUrl)) {
                $thumb = $thumbUrl[1][0];
            } elseif (preg_match_all($patternMD, $content, $thumbUrl)) {
                $thumb = $thumbUrl[1][0];
            } elseif (preg_match_all($patternMDfoot, $content, $thumbUrl)) {
                $thumb = $thumbUrl[1][0];
            } else {//文章中没有图片
                return ($howToThumb == '1') ? '' : $random;
            }
            return $thumb;
        } elseif ($howToThumb == '3') {
            return !empty($thumbField) ? $thumbField : $random;
        }
        return "";
    }

    /**
     * 过滤掉短代码，根据是否登陆来区分
     * @param string $content
     * @param bool   $isExceptLock 是否排除加密的短代码，比如lock、login、hide
     * @return string
     */
    public static function returnExceptShortCodeContent($content, $isExceptLock = true)
    {
        $content = (string) $content;
        $exceptArray = array();

        //与原主题一致的短代码排除清单（QR/图集/进度/字体/友链/时间轴/倒计时/折叠/标签/标签页/播放器/引用/框/按钮）
        $tags = array(
            'QR', 'album', 'goal', 'font', 'link', 'timeline', 'countdown',
            'collapse', 'tag', 'tabs', 'vplayer', 'hplayer', 'post', 'scode', 'button',
        );
        foreach ($tags as $tag) {
            if (strpos($content, '[' . $tag) !== false) {
                $pattern = self::get_shortcode_regex(array($tag));
                $exceptArray[] = "/$pattern/";
            }
        }

        //排除摘要中的块级公式
        $exceptArray[] = '/\$\$[\s\S]*\$\$/sm';

        //排除文档助手
        if (strpos($content, '>') !== false) {
            $exceptArray[] = "/(@|√|!|x|i)&gt;/";
        }

        if ($isExceptLock) {
            foreach (array('hide', 'login') as $tag) {
                if (strpos($content, '[' . $tag) !== false) {
                    $pattern = self::get_shortcode_regex(array($tag));
                    $exceptArray[] = "/$pattern/";
                }
            }
        }

        $result = preg_replace($exceptArray, '', $content);
        return ($result === null) ? $content : $result;
    }

    /**
     * 输出文章摘要
     * @param string $content
     * @param int    $limit 字数限制
     * @param string $emptyText
     * @return string
     */
    public static function excerpt($content, $limit, $emptyText = null)
    {
        if ($emptyText === null) {
            // 无摘要时不再输出占位文案：列表里十张卡片重复同一句是视觉噪音，
            // 调用方据空串省略整个摘要行。
            $emptyText = '';
        }
        if ($limit == 0) {
            return "";
        }

        $content = self::returnExceptShortCodeContent($content);
        if (trim($content) === "") {
            return esc_html(__($emptyText, 'fluentpress'));
        }

        //纯文本语境输出：先还原实体再统一转义，避免出现 &amp;amp;
        $text = wp_specialchars_decode((string) $content, ENT_QUOTES);
        return esc_html(wp_html_excerpt($text, (int) $limit, '...'));
    }

    public static function get_markdown_regex($tagName = '?')
    {
        return '\\' . $tagName . '&gt; (.*)(\n\n)?';
    }

    /**
     * 获取匹配短代码的正则表达式（与 WordPress 短代码引擎同源，保持原主题实现）
     * @param array|null $tagnames
     * @return string
     */
    public static function get_shortcode_regex($tagnames = null)
    {
        global $shortcode_tags;
        if (empty($tagnames)) {
            $tagnames = is_array($shortcode_tags) ? array_keys($shortcode_tags) : array();
        }
        if (empty($tagnames)) {
            //没有注册任何短代码时返回一个永不匹配的模式，避免生成 () 空分组
            return '(?!)';
        }
        $tagregexp = join('|', array_map('preg_quote', $tagnames));

        return
            '\\['
            . '(\\[?)'
            . "($tagregexp)"
            . '(?![\\w-])'
            . '('
            . '[^\\]\\/]*'
            . '(?:'
            . '\\/(?!\\])'
            . '[^\\]\\/]*'
            . ')*?'
            . ')'
            . '(?:'
            . '(\\/)'
            . '\\]'
            . '|'
            . '\\]'
            . '(?:'
            . '('
            . '[^\\[]*+'
            . '(?:'
            . '\\[(?!\\/\\2\\])'
            . '[^\\[]*+'
            . ')*+'
            . ')'
            . '\\[\\/\\2\\]'
            . ')?'
            . ')'
            . '(\\]?)';
    }

    /**
     * 获取短代码属性数组
     * @param string $text
     * @return array
     */
    public static function shortcode_parse_atts($text)
    {
        $atts = array();
        $pattern = self::get_shortcode_atts_regex();
        $text = preg_replace("/[\x{00a0}\x{200b}]+/u", ' ', (string) $text);
        if (preg_match_all($pattern, $text, $match, PREG_SET_ORDER)) {
            foreach ($match as $m) {
                if (!empty($m[1])) {
                    $atts[strtolower($m[1])] = stripcslashes($m[2]);
                } elseif (!empty($m[3])) {
                    $atts[strtolower($m[3])] = stripcslashes($m[4]);
                } elseif (!empty($m[5])) {
                    $atts[strtolower($m[5])] = stripcslashes($m[6]);
                } elseif (isset($m[7]) && strlen($m[7])) {
                    $atts[] = stripcslashes($m[7]);
                } elseif (isset($m[8]) && strlen($m[8])) {
                    $atts[] = stripcslashes($m[8]);
                } elseif (isset($m[9])) {
                    $atts[] = stripcslashes($m[9]);
                }
            }
            // Reject any unclosed HTML elements
            foreach ($atts as &$value) {
                if (false !== strpos($value, '<')) {
                    if (1 !== preg_match('/^[^<]*+(?:<[^>]*+>[^<]*+)*+$/', $value)) {
                        $value = '';
                    }
                }
            }
            unset($value);
        } else {
            $atts = ltrim($text);
        }

        if (!is_array($atts)) {
            $atts = array();
        }
        return $atts;
    }

    /**
     * Retrieve the shortcode attributes regex.
     * @return string
     */
    public static function get_shortcode_atts_regex()
    {
        return '/([\w-]+)\s*=\s*"([^"]*)"(?:\s|$)|([\w-]+)\s*=\s*\'([^\']*)\'(?:\s|$)|([\w-]+)\s*=\s*([^\s\'"]+)(?:\s|$)|"([^"]*)"(?:\s|$)|\'([^\']*)\'(?:\s|$)|(\S+)(?:\s|$)/';
    }

    /* ------------------------------------------------------------------ *
     * 内部工具（不对外契约）
     * ------------------------------------------------------------------ */

    /** 把 WP_Post / 文章 ID / null 归一为文章 ID */
    public static function postId($widget)
    {
        if ($widget instanceof WP_Post) {
            return (int) $widget->ID;
        }
        if (is_object($widget) && isset($widget->ID)) {
            return (int) $widget->ID;
        }
        if (is_numeric($widget)) {
            return (int) $widget;
        }
        return 0;
    }

    /**
     * 批量预取整个循环的首图附件，把 N 次 post_parent 查询压成 1 次。
     * 由 the_posts 钩子在渲染前调用。
     */
    public static function prefetchImageAttachments(array $postIds): void
    {
        $missing = array();
        foreach ($postIds as $id) {
            $id = (int) $id;
            if ($id > 0 && !isset(self::$attachCache[$id])) {
                $missing[$id] = true;
            }
        }
        if (!$missing) {
            return;
        }
        $parents = array_keys($missing);
        foreach ($parents as $pid) {
            self::$attachCache[$pid] = '';
        }
        $attachments = get_posts(array(
            'post_type'        => 'attachment',
            'post_parent__in'  => $parents,
            'post_mime_type'   => 'image',
            'post_status'      => 'inherit',
            'numberposts'      => -1,
            'orderby'          => 'post_parent menu_order ID',
            'order'            => 'ASC',
            'suppress_filters' => true,
        ));
        foreach ($attachments as $att) {
            $pid = (int) $att->post_parent;
            if (isset(self::$attachCache[$pid]) && self::$attachCache[$pid] === '') {
                self::$attachCache[$pid] = (string) wp_get_attachment_url($att->ID);
            }
        }
    }

    /** 首个图片附件地址（每请求缓存） */
    private static function firstImageAttachment($postId)
    {
        if (isset(self::$attachCache[$postId])) {
            return self::$attachCache[$postId];
        }
        $ids = get_posts(array(
            'post_type'      => 'attachment',
            'post_parent'    => $postId,
            'post_mime_type' => 'image',
            'post_status'    => 'inherit',
            'numberposts'    => 1,
            'orderby'        => 'menu_order ID',
            'order'          => 'ASC',
            'fields'         => 'ids',
        ));
        $url = $ids ? (string) wp_get_attachment_url($ids[0]) : '';
        self::$attachCache[$postId] = $url;
        return $url;
    }

    /**
     * 随机缩略图：沿用原主题的 assets/img/sj 图片池与 INDEX_IMAGE_ARRAY 序号表
     * @param int    $index
     * @param string $dir sj = 首页头图池，sj2 = 右侧边栏头图池
     * @return string
     */
    public static function randomThumb($index, $dir = 'sj')
    {
        $const = ($dir === 'sj2') ? 'SIDEBAR_IMAGE_ARRAY' : 'INDEX_IMAGE_ARRAY';
        if (defined($const)) {
            $pool = @unserialize(constant($const));
        } else {
            $pool = self::scanImagePool($dir);
        }
        if (!is_array($pool) || !isset($pool[$index])) {
            return '';
        }
        $base = defined('STATIC_PATH') ? STATIC_PATH : HF_THEME_URL . 'assets/';
        return $base . 'img/' . $dir . '/' . $pool[$index];
    }

    /** 扫描随机图目录（每请求缓存，目录不存在时返回空池） */
    private static function scanImagePool($dir)
    {
        if (isset(self::$randomPool[$dir])) {
            return self::$randomPool[$dir];
        }
        $path = HF_THEME_DIR . 'assets/img/' . $dir;
        $pool = array();
        if (is_dir($path)) {
            $files = scandir($path);
            foreach ($files as $file) {
                if ($file === '.' || $file === '..' || $file[0] === '.') {
                    continue;
                }
                if (preg_match('/\.(jpe?g|png|webp|gif)$/i', $file)) {
                    $pool[] = $file;
                }
            }
            if ($pool) {
                shuffle($pool);
            }
        }
        self::$randomPool[$dir] = $pool;
        return $pool;
    }
}
