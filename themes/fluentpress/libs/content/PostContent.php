<?php
/**
 * 文章渲染 —— 移植自 原主题 9.2.1 libs/content/PostContent.php。
 *
 * 正文渲染管线（顺序与原主题一致）：
 *   过期提示 → 图片 CDN/尺寸/lazyload → 相册分支 → [hide] 回复可见 → [login] 登录可见 → 短代码
 * 另含：打赏与点赞、转载声明与最后修改、TOC 目录容器。
 *
 * 原 CMS → WordPress：
 *   $obj->content / $obj->text     → apply_filters('the_content') / $post->post_content
 *   $obj->fields->x                → hf_post_meta($id, 'x')
 *   $obj->created / $obj->modified → get_post_time('U') / get_post_modified_time('U')
 *   原 stars 字段读取              → get_post_meta($id, 'stars')
 *   评论可见性查询                  → $wpdb->prepare（仅在出现 [hide] 时执行）
 *
 * 视觉层：巨型内联 lottie SVG 与旧图标字体换为 hf_icon()；动态尺寸走 --hf-* 变量。
 */

if (!defined('ABSPATH')) exit;

class HF_PostContent
{
    /**
     * 输出打赏信息
     * @param int  $cid
     * @param bool $ifHideStar   是否需要隐藏点赞按钮
     * @param bool $ifHideReward 是否需要隐藏打赏按钮
     * @return string
     */
    public static function exportPayForAuthors($cid, $ifHideStar = false, $ifHideReward = false)
    {
        $returnHtml = "";
        if ($ifHideStar && $ifHideReward) {
            return $returnHtml;
        }

        $cid = (int) $cid;
        $options = mget();
        $returnHtml .= '<div class="support-author">';

        // 1.打赏部分
        $alipay = esc_url((string) mget('AlipayPic', ''), array('http', 'https'));
        $wechat = esc_url((string) mget('WechatPic', ''), array('http', 'https'));
        if (!$ifHideReward && ($alipay !== '' || $wechat !== '')) {
            $returnHtml .= '<button type="button" id="support_author" aria-haspopup="dialog" aria-controls="myModal" data-toggle="modal" data-target="#myModal" class="box-shadow-wrap-lg btn_post_footer btn btn-pay btn-yellow btn-rounded">'
                . hf_icon('wallet') . '<span>' . esc_html__('打赏', 'fluentpress') . '</span></button>';

            $returnHtml .= '<div id="myModal" class="modal fade" tabindex="-1" role="dialog" aria-modal="true" aria-labelledby="reward-title">'
                . '<div class="modal-dialog modal-sm" role="document">'
                . '<div class="modal-content box-shadow-wrap-lg">'
                . '<div class="modal-header box-shadow-bottom-normal">'
                . '<button type="button" class="close" data-dismiss="modal" aria-label="' . esc_attr__('关闭', 'fluentpress') . '">'
                . hf_icon('close') . '</button>'
                . '<h4 class="modal-title" id="reward-title">' . esc_html__('赞赏作者', 'fluentpress') . '</h4>'
                . '</div><div class="modal-body">'
                . '<div class="solid-tab tab-container post_tab">'
                . '<ul class="nav no-padder b-b scroll-hide" role="tablist">';

            if ($alipay != null) {
                $returnHtml .= '<li class="nav-item active" role="presentation"><a class="nav-link active" data-toggle="tab" role="tab" data-target="#alipay_author">'
                    . hf_icon('wallet') . esc_html__('支付宝', 'fluentpress') . '</a></li>';
            }
            if ($wechat != null) {
                $active = ($alipay == null) ? "active" : "";
                $returnHtml .= '<li class="nav-item ' . $active . '" role="presentation"><a class="nav-link ' . $active . '" data-toggle="tab" role="tab" data-target="#wechatpay_author">'
                    . hf_icon('wallet') . esc_html__('微信', 'fluentpress') . '</a></li>';
            }
            $returnHtml .= '</ul><div class="tab-content no-border">';

            if ($alipay != null) {
                $returnHtml .= '<div role="tabpanel" id="alipay_author" class="tab-pane fade active in">'
                    . '<img noGallery class="pay-img" src="' . $alipay . '" loading="lazy" decoding="async"'
                    . ' alt="' . esc_attr__('支付宝赞赏', 'fluentpress') . '" /></div>';
            }
            if ($wechat != null) {
                $active = ($alipay == null) ? "active in" : "";
                $returnHtml .= '<div role="tabpanel" id="wechatpay_author" class="tab-pane fade ' . $active . '">'
                    . '<img noGallery class="pay-img" src="' . $wechat . '" loading="lazy" decoding="async"'
                    . ' alt="' . esc_attr__('微信赞赏', 'fluentpress') . '" /></div>';
            }

            $returnHtml .= '</div></div></div></div></div></div>';
        }

        // 2.点赞部分
        if (!$ifHideStar) {
            $star_num = (int) get_post_meta($cid, 'stars', true);
            $stars = array();
            if (!empty($_COOKIE['extend_post_stars'])) {
                foreach (explode(',', (string) wp_unslash($_COOKIE['extend_post_stars'])) as $item) {
                    $item = (int) trim($item);
                    if ($item > 0) {
                        $stars[] = $item;
                    }
                }
            }
            $star_class = in_array($cid, $stars, true) ? "like_button_active " : "";

            $returnHtml .= '<button id="star_post" data-cid="' . $cid . '" class="' . $star_class . 'box-shadow-wrap-lg btn_post_footer like_button btn btn-pay btn-rounded">'
                . '<span class="unlike_svg">' . hf_icon('heart') . '</span>'
                . '<span class="circle-rounded"></span>'
                . '<span class="liked_svg">' . hf_icon('heart') . '</span>'
                . '<span>' . esc_html__('赞', 'fluentpress') . '&nbsp;<span id="like_label" class="like_label">'
                . ($star_num == 0 ? "" : $star_num) . '</span></span></button>';
        }

        if (!$ifHideReward && ($alipay !== '' || $wechat !== '')) {
            $payTips = (string) $options->payTips ?: __('如果觉得我的文章对你有用，请随意赞赏', 'fluentpress');
            $returnHtml .= '<div class="mt20 text-center article__reward-info"><span class="mr10">' . esc_html($payTips) . '</span></div>';
        }
        $returnHtml .= '</div><!--support-author-->';
        return $returnHtml;
    }

    /**
     * 输出文章底部信息（最后修改 + 转载声明）
     * @param int   $time    最后修改时间戳
     * @param int   $obj     时区偏移
     * @param mixed $archive 文章对象
     * @return string
     */
    public static function exportPostFooter($time, $obj, $archive)
    {
        $postId = HF_CommonContent::postId($archive);
        if (!$postId) {
            $postId = get_the_ID();
        }
        $reprint = hf_post_meta($postId, 'reprint', 'standard');

        $content = "";
        $interpretation = "";
        if ($reprint == "" || $reprint == "standard") {
            $content = __('允许规范转载', 'fluentpress');
            $interpretation = __('转载请保留本文转载地址，著作权归作者所有', 'fluentpress');
        } elseif ($reprint == "pay") {
            $content = __('允许付费转载', 'fluentpress');
            $interpretation = __('您可以联系作者通过付费方式获得授权', 'fluentpress');
        } elseif ($reprint == "forbidden") {
            $content = __('禁止转载', 'fluentpress');
            $interpretation = __('除非获得原作者的单独授权，任何第三方不得转载', 'fluentpress');
        } elseif ($reprint == "trans") {
            $content = __('转载自他站', 'fluentpress');
            $interpretation = __('本文转载自他站，转载请保留原站地址', 'fluentpress');
        } elseif ($reprint == "internet") {
            $content = __('来自互联网', 'fluentpress');
            $interpretation = __('本文来自互联网，未知来源，侵权请联系删除', 'fluentpress');
        }

        $html = '<div class="show-foot">';
        if (HF_Utils::getExpertValue("show_post_last_date", true) !== false) {
            $stamp = (int) $time + (int) $obj;
            $html .= '<div class="notebook" title="' . esc_attr(date_i18n(self::dateFormat('detail'), $stamp)) . '">'
                . hf_icon('clock')
                . '<span>' . esc_html__('最后修改', 'fluentpress') . '：' . esc_html(date_i18n(self::dateFormat(), $stamp)) . '</span>'
                . '</div>';
        }
        $html .= '<div class="copyright" title="' . esc_attr($interpretation) . '"><span>© ' . esc_html($content) . '</span></div></div>';

        return $html;
    }

    /**
     * 判断图片地址需要替换（CDN 镜像）
     * @param array $matches
     * @param bool  $isImagePost
     * @return array
     */
    public static function handleCdnReplace($matches, $isImagePost)
    {
        $alt = $matches[4];
        $ignore = strpos($alt, " :ignore") !== false;
        if ($ignore) {
            $matches[4] = str_replace(" :ignore", "", $alt);
        }
        $matches[2] = esc_url(HF_Utils::returnImageSrcWithSuffix($matches[2], null, $isImagePost ? 300 : 0, 0, 'post', !$ignore));
        return $matches;
    }

    /**
     * 进行图片尺寸的控制（alt 中的 :size=WxH / :size=N%）
     * @param array $matches
     * @param bool  $isImagePost
     * @return array
     */
    public static function handleImageSize($matches, $isImagePost)
    {
        $alt = $matches[4];
        //对相册内部的图片大小不进行控制
        if ($isImagePost || strpos($alt, ":size") === false) {
            return $matches;
        }

        if (preg_match('/:size=(\d+)x(\d+)/', $alt, $ret)) {
            if ($ret[1] != -1) {
                $matches[6] .= '--hf-img-w:' . (int) $ret[1] . 'px;';
            }
            if ($ret[2] != -1) {
                $matches[6] .= '--hf-img-h:' . (int) $ret[2] . 'px;';
            }
            $matches[4] = str_replace($ret[0], "", $alt);
        } elseif (preg_match('/:size=(\d+)%/', $alt, $ret)) {
            $matches[6] .= '--hf-img-w:' . (int) $ret[1] . '%;';
            $matches[4] = str_replace($ret[0], "", $alt);
        }
        return $matches;
    }

    /**
     * 处理延迟加载的图片
     * @param array $matches
     * @param bool  $isImagePost
     * @return array
     */
    public static function handleLazyload($matches, $isImagePost)
    {
        $tag = $matches[1] . $matches[3] . $matches[5];
        if (!preg_match('/\sloading\s*=/i', $tag) && !preg_match('/\sfetchpriority\s*=\s*["\']?high/i', $tag)) {
            $matches[7] .= ' loading="lazy"';
        }

        return $matches;
    }

    /**
     * 单篇文章解析器选择
     * @param string $postOption
     * @return string
     */
    public static function getPostParseWay($postOption = '')
    {
        return 'origin';
    }

    /**
     * 正文内图片统一处理：CDN → 尺寸 → lazyload
     * @param mixed  $obj
     * @param string $content
     * @return string
     */
    public static function handleImages($obj, $content)
    {
        $isImagePost = self::isImageCategory($obj);

        $options = mget();
        $isLazy = in_array('lazyload', HF_Utils::checkArray($options->featuresetup), true);

        if (class_exists('WP_HTML_Tag_Processor')) {
            $tags = new WP_HTML_Tag_Processor((string) $content);
            while ($tags->next_tag('img')) {
                $src = $tags->get_attribute('src');
                $alt = $tags->get_attribute('alt');
                if (!is_string($src) || $src === '') {
                    continue;
                }
                $attributes = array(2 => $src, 4 => is_string($alt) ? $alt : '', 6 => '');
                $attributes = self::handleCdnReplace($attributes, $isImagePost);
                $attributes = self::handleImageSize($attributes, $isImagePost);
                if ($attributes[2] !== $src) {
                    $tags->set_attribute('src', $attributes[2]);
                }
                if ($attributes[4] !== ($alt ?? '')) {
                    $tags->set_attribute('alt', $attributes[4]);
                }
                if ($attributes[6] !== '') {
                    $style = trim((string) $tags->get_attribute('style'), ' ;');
                    $tags->set_attribute('style', ($style !== '' ? $style . ';' : '') . $attributes[6]);
                }
                if ($isLazy && $tags->get_attribute('loading') === null && $tags->get_attribute('fetchpriority') !== 'high') {
                    $tags->set_attribute('loading', 'lazy');
                }
            }
            return $tags->get_updated_html();
        }

        $content = preg_replace_callback('/(<img\s[^>]*?src=")([^>]*?)("[^>]*?alt=")([^>]*?)("[^>]*?)\/?>/',
            function ($matches) use ($isImagePost, $isLazy) {
                //$matches[2] src，$matches[4] alt
                $matches[] = '';   //[6] style 声明
                $matches[] = '';   //[7] 额外属性，比如 data-original

                $matches = HF_PostContent::handleCdnReplace($matches, $isImagePost);
                $matches = HF_PostContent::handleImageSize($matches, $isImagePost);
                if ($isLazy) {
                    $matches = HF_PostContent::handleLazyload($matches, $isImagePost);
                }

                $style = ($matches[6] !== '') ? ' style="' . esc_attr($matches[6]) . '"' : '';

                return $matches[1] . $matches[2] . $matches[3] . $matches[4] . $matches[5] . $style . $matches[7] . '>';
            }, (string) $content);

        return $content;
    }

    /**
     * 判断是否是相册分类
     * @param mixed $data WP_Post|int|WP_Term[]|array[]
     * @return bool
     */
    public static function isImageCategory($data)
    {
        if ($data instanceof WP_Post || is_numeric($data)) {
            $data = get_the_category((int) HF_CommonContent::postId($data));
        } elseif (is_object($data) && isset($data->ID)) {
            $data = get_the_category((int) $data->ID);
        }

        if (is_array($data)) {
            foreach ($data as $item) {
                if (is_array($item) && isset($item['slug']) && $item['slug'] === 'image') {
                    return true;
                }
                if (is_object($item) && isset($item->slug) && $item->slug === 'image') {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * 输入内容之前做一些有趣的替换+输出文章内容
     * @param mixed       $obj
     * @param int         $status 当前用户 ID（0 表示未登录）
     * @param string      $way
     * @param string|null $content
     * @param bool        $isIE
     * @return string
     */
    public static function postContent($obj, $status, $way = "origin", $content = null, $isIE = false)
    {
        $post = get_post($obj);
        if (!$post || !HF_Content_Access::canRead($post)) {
            return $post && post_password_required($post) ? get_the_password_form($post) : '';
        }
        $postId = (int) $post->ID;
        $useNativeFormatting = $content === null && ($isIE || $way === 'origin');
        $content = HF_Content_Access::renderRestrictedBlocks($content ?? $post->post_content, $post);
        if ($useNativeFormatting) {
            $content = apply_filters('the_content', $content);
        }

        $isImagePost = self::isImageCategory($post);
        if (!$isImagePost && trim((string) hf_post_meta($postId, 'outdatedNotice', '')) === "yes"
            && $post && 'post' === $post->post_type) {
            $created = round((time() - (int) get_post_time('U', true, $post)) / 3600 / 24);
            $updated = round((time() - (int) get_post_modified_time('U', true, $post)) / 3600 / 24);
            if ($updated >= 60) {
                $content = '<div class="tip share">'
                    . esc_html(sprintf(__('请注意，本文编写于 %d 天前，最后修改于 %d 天前，其中某些信息可能已经过时。', 'fluentpress'), $created, $updated))
                    . '</div>' . "\n" . $content;
            }
        }

        $content = self::handleImages($post, $content);

        if ($isImagePost) {//照片文章
            return trim(HF_TypePost::postImagePost($content, $post));
        }

        $content = HF_ScodeContent::parseContentPublic($content, $postId);
        return trim($content);
    }

    /**
     * TOC 目录容器
     * @param bool $isPage
     * @param bool $isPost
     * @return string
     */
    public static function returnTOC($isPage, $isPost)
    {
        $isToc = in_array('tocThree', HF_Utils::checkArray(mget('featuresetup')));
        if ($isToc && ($isPage || $isPost)) {
            $toc = __('文章目录', 'fluentpress');
            return '<div id="tag_toc_body" class="tag_toc_body">'
                . '<section id="tag_toc" class="widget widget_categories wrapper-md clear">'
                . '<h5 class="widget-title m-t-none">' . esc_html($toc) . '</h5>'
                . '<div class="tags l-h-2x box-shadow-wrap-normal">'
                . '<div id="toc" class="small-scroll-bar overflow-y-auto"></div>'
                . '</div></section></div>';
        }
        return '';
    }

    /* ------------------------------------------------------------------ *
     * 内部工具
     * ------------------------------------------------------------------ */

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
