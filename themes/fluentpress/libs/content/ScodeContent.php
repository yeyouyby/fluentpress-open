<?php
/**
 * 短代码总入口 —— 移植自 原主题 9.2.1 libs/content/ScodeContent.php。
 *
 * 文章短代码按下列顺序解析。评论由独立渲染器处理：
 *   QR → countdown → tabs → tag → hplayer → vplayer → collapse → ::emoji::
 *   → post → scode → album → goal → font → link → timeline → !> 着重框 → {{拼音}}
 *   → button → column → 外链新窗口 + 外链图标
 *
 * 代码块保护由 HF_Utils::handle_preg_replace_callback() 负责（与原主题同源）。
 */

if (!defined('ABSPATH')) exit;

class HF_ScodeContent
{
    /**
     * 分栏显示
     * @param array $matches
     * @return string
     */
    public static function parseColumnCallback($matches)
    {
        if ($matches[1] == '[' && $matches[6] == ']') {
            return substr($matches[0], 1, -1);
        }

        $pattern = HF_CommonContent::get_shortcode_regex(array('block'));
        preg_match_all("/$pattern/", $matches[5], $block_matches);

        $html = '<div class="flex-column">';

        for ($i = 0; $i < count($block_matches[3]); $i++) {
            $attrs = HF_CommonContent::shortcode_parse_atts(htmlspecialchars_decode($block_matches[3][$i], ENT_QUOTES));
            $flex = !empty($attrs["size"]) ? $attrs["size"] : "auto";
            //只允许 auto / 数字 / 简单 flex 值，避免任意 CSS 注入
            if (!preg_match('/^(auto|none|\d+(\s+\d+){0,2}(\s+\d+(px|em|rem|%|fr))?)$/', (string) $flex)) {
                $flex = 'auto';
            }

            $content = $block_matches[5][$i];
            if (substr($content, 0, 4) == "<br>") {
                $content = substr($content, 4);
            }
            $html .= '<div class="flex-block" style="--hf-flex:' . esc_attr($flex) . '">' . wp_kses_post($content) . '</div>';
        }
        $html .= '</div>';

        return $html;
    }

    /**
     * 剧集列表中的单集按钮
     * @param array  $info
     * @param string $api
     * @param bool   $needActive
     * @param string $id
     * @return string
     */
    public static function parseExternalSingleVideo($info, $api, $needActive, $id)
    {
        $origin = isset($info['url']) ? $info['url'] : '';
        $url = $api . $origin;
        $title = isset($info['title']) ? $info['title'] : '';
        $active = $needActive ? "active" : "";

        return '<label class="btn btn-info ' . $active . '" data-src="' . esc_url($url) . '" data-iframe="' . esc_attr($id)
            . '" data-origin="' . esc_url($origin) . '">'
            . '<input type="radio" name="options" id="option1"> ' . esc_html($title) . '</label>';
    }

    /**
     * 视频解析的回调函数
     * @param array $matches
     * @return string
     */
    public static function videoParseCallback($matches)
    {
        if ($matches[1] == '[' && $matches[6] == ']') {
            return substr($matches[0], 1, -1);
        }

        // 判断是单个视频还是视频合集
        if (!empty($matches[5])) {
            $pattern = HF_CommonContent::get_shortcode_regex(array('Video'));
            preg_match_all("/$pattern/", $matches[5], $all);
            $playerCode = "";
            if (sizeof($all[3])) {
                $attrs = HF_CommonContent::shortcode_parse_atts(htmlspecialchars_decode($matches[3], ENT_QUOTES));
                $isCollapse = !isset($attrs["status"]) || $attrs["status"] != "true";// 默认折叠
                $collapse = $isCollapse ? "collapse" : "collapse in";

                $index = 0;
                $id = uniqid('hf-video-');

                foreach ($all[3] as $vo) {
                    $info = HF_CommonContent::shortcode_parse_atts(htmlspecialchars_decode($vo, ENT_QUOTES));
                    $api = HF_Utils::getExpertValue("video_external_api", "");
                    $origin = isset($info['url']) ? $info['url'] : '';
                    $name = isset($info['title']) ? $info['title'] : '';

                    $title = __('正在播放：', 'fluentpress');
                    $list = __('剧集列表', 'fluentpress');

                    if ($index == 0) {
                        $first_url = $isCollapse ? $api . $origin : "";
                        $iframe_url = $isCollapse ? "" : $api . $origin;
                        $playerCode .= '<div class="video-player panel panel-default box-shadow-wrap-lg collapse-panel">'
                            . '<div class="panel-heading panel-collapse" data-toggle="collapse" data-iframe="' . esc_attr($id)
                            . '" data-src="' . esc_url($first_url) . '" data-target="#video-' . esc_attr($id) . '" aria-expanded="false">'
                            . hf_icon('play') . '<span>' . esc_html($title) . '</span>'
                            . '<a id="origin_' . esc_attr($id) . '" target="_blank" rel="noopener" href="' . esc_url($origin) . '">'
                            . '<b id="title_' . esc_attr($id) . '" class="video-name">' . esc_html($name) . '</b></a></div>'
                            . '<div class="panel-body ' . $collapse . '" id="video-' . esc_attr($id) . '">'
                            . '<div class="iframe_player embed-responsive">'
                            . '<iframe id="' . esc_attr($id) . '" allowfullscreen="true" loading="lazy" src="' . esc_url($iframe_url) . '"></iframe>'
                            . '</div>'
                            . '[collapse status="true" title="' . esc_attr($list) . '"]'
                            . '<div class="btn-group" data-toggle="buttons">';
                    }
                    $playerCode .= self::parseExternalSingleVideo($info, $api, $index == 0, $id);
                    $index++;
                }

                $playerCode .= '</div>[/collapse]</div></div>';
            }
            return $playerCode;
        }

        //单个视频
        $raw = preg_replace("/<a href=.*?>(.*?)<\/a>/", '$1', $matches[3]);
        $attrs = HF_CommonContent::shortcode_parse_atts(htmlspecialchars_decode($raw, ENT_QUOTES));
        if (empty($attrs['url'])) {
            return "";
        }
        $url = $attrs['url'];
        $pic = !empty($attrs['pic']) ? $attrs['pic'] : HF_THEME_URL . 'assets/img/video.jpg';

        //把背景图片作为第一帧
        return '<video class="scode-video" src="' . esc_url($url) . '" poster="' . esc_url($pic) . '" controls preload="metadata"></video>';
    }

    /**
     * 一些公用的解析，文章、评论公用的，与用户状态无关
     * @param string $content
     * @return string
     */
    public static function parseContentPublic($content, int $musicContext = -1)
    {
        $content = (string) $content;

        //链接转二维码
        if (strpos($content, '[QR') !== false) {
            $pattern = HF_CommonContent::get_shortcode_regex(array('QR'));
            $content = preg_replace_callback("/$pattern/", array('HF_ScodeParse', 'QRParseCallback'), $content);
        }

        //倒计时
        if (strpos($content, '[countdown') !== false) {
            $pattern = HF_CommonContent::get_shortcode_regex(array('countdown'));
            $content = preg_replace_callback("/$pattern/", array('HF_ScodeParse', 'countdownParseCallback'), $content);
        }

        //文章中标签页的功能
        if (strpos($content, '[tabs') !== false) {
            $pattern = HF_CommonContent::get_shortcode_regex(array('tabs'));
            $content = preg_replace_callback("/$pattern/", array('HF_ScodeParse', 'tabsParseCallback'), $content);
        }

        //文章中标签功能
        if (strpos($content, '[tag') !== false) {
            $pattern = HF_CommonContent::get_shortcode_regex(array('tag'));
            $content = preg_replace_callback("/$pattern/", array('HF_ScodeParse', 'tagParseCallback'), $content);
        }

        //文章中播放器功能
        if (strpos($content, '[hplayer') !== false) {
            $pattern = HF_CommonContent::get_shortcode_regex(array('hplayer'));
            $content = HF_Utils::handle_preg_replace_callback("/$pattern/", static function ($matches) use ($musicContext) {
                return HF_ScodeParse::musicParseCallback($matches, $musicContext);
            }, $content);
        }

        //文章中视频播放器功能
        if (strpos($content, '[vplayer') !== false) {
            $pattern = HF_CommonContent::get_shortcode_regex(array('vplayer'));
            $content = HF_Utils::handle_preg_replace_callback("/$pattern/", array('HF_ScodeContent', 'videoParseCallback'), $content);
        }

        //文章中折叠框功能
        if (strpos($content, '[collapse') !== false) {
            $pattern = HF_CommonContent::get_shortcode_regex(array('collapse'));
            $content = preg_replace_callback("/$pattern/", array('HF_ScodeParse', 'collapseParseCallback'), $content);
        }

        //解析文章中的表情短代码
        $content = HF_Utils::handle_preg_replace_callback('/::([^:\s]*?):([^:\s]*?)::/sm', array('HF_ScodeParse', 'emojiParseCallback'), $content);

        //调用其他文章页面的摘要
        if (strpos($content, '[post') !== false) {
            $pattern = HF_CommonContent::get_shortcode_regex(array('post'));
            $content = preg_replace_callback("/$pattern/", array('HF_ScodeParse', 'quoteOtherPostCallback'), $content);
        }

        //解析短代码功能
        if (strpos($content, '[scode') !== false) {
            $pattern = HF_CommonContent::get_shortcode_regex(array('scode'));
            $content = preg_replace_callback("/$pattern/", array('HF_ScodeParse', 'scodeParseCallback'), $content);
        }

        //解析文章内图集
        if (strpos($content, '[album') !== false) {
            $pattern = HF_CommonContent::get_shortcode_regex(array('album'));
            $content = HF_Utils::handle_preg_replace_callback("/$pattern/", array('HF_ScodeParse', 'scodeAlbumParseCallback'), $content);
        }

        //解析文章内的进度条
        if (strpos($content, '[goal') !== false) {
            $pattern = HF_CommonContent::get_shortcode_regex(array('goal'));
            $content = HF_Utils::handle_preg_replace_callback("/$pattern/", array('HF_ScodeParse', 'scodeGoalParseCallback'), $content);
        }

        //解析文章内的font
        if (strpos($content, '[font') !== false) {
            $pattern = HF_CommonContent::get_shortcode_regex(array('font'));
            $content = HF_Utils::handle_preg_replace_callback("/$pattern/", array('HF_ScodeParse', 'scodeFontParseCallback'), $content);
        }

        if (strpos($content, '[link') !== false) {
            $pattern = HF_CommonContent::get_shortcode_regex(array('link'));
            $content = HF_Utils::handle_preg_replace_callback("/$pattern/", array('HF_ScodeParse', 'scodeLinkParseCallback'), $content);
        }

        //进行时间树
        if (strpos($content, '[timeline') !== false) {
            $pattern = HF_CommonContent::get_shortcode_regex(array('timeline'));
            $content = HF_Utils::handle_preg_replace_callback("/$pattern/", array('HF_ScodeParse', 'scodeTimelineParseCallback'), $content);
        }

        //解析markdown扩展语法
        $markdownExtend = HF_Utils::checkArray(mget('markdownExtend'));
        if (in_array('scode', $markdownExtend)) {
            $content = HF_Utils::handle_preg_replace_callback("/(@|√|!|x|i)&gt;\s(((?!<\/p>).)*)(<br \/>|<\/p>)/is", array('HF_ScodeParse', 'sCodeMarkdownParseCallback'), $content);
        }

        //解析拼音注解写法
        if (in_array('pinyin', $markdownExtend)) {
            $content = HF_Utils::handle_preg_replace('/\{\{\s*([^\:]+?)\s*\:\s*([^}]+?)\s*\}\}/is', "<ruby>$1<rp> (</rp><rt>$2</rt><rp>) </rp></ruby>", $content);
        }

        //解析显示按钮短代码
        if (strpos($content, '[button') !== false) {
            $pattern = HF_CommonContent::get_shortcode_regex(array('button'));
            $content = HF_Utils::handle_preg_replace_callback("/$pattern/", array('HF_ScodeParse', 'parseButtonCallback'), $content);
        }

        //解析分栏显示
        if (strpos($content, '[column') !== false) {
            $pattern = HF_CommonContent::get_shortcode_regex(array('column'));
            $content = HF_Utils::handle_preg_replace_callback("/$pattern/", array('HF_ScodeContent', 'parseColumnCallback'), $content);
        }

        //文章中的链接，以新窗口方式打开
        $home = untrailingslashit(home_url());
        $noLinkIco = HF_Utils::getExpertValue("no_link_ico", false);
        $content = preg_replace_callback("/<a href=\"([^\"]*)\">(.*?)<\/a>/", function ($matches) use ($home, $noLinkIco) {
            if (strpos($matches[1], $home) !== false || strpos(substr($matches[1], 0, 6), "http") === false) {
                return '<a href="' . $matches[1] . '">' . $matches[2] . '</a>';
            }
            if ($noLinkIco) {
                return '<a href="' . $matches[1] . '" target="_blank" rel="noopener">' . $matches[2] . '</a>';
            }
            return '<span class="external-link"><a class="no-external-link" href="' . $matches[1] . '" target="_blank" rel="noopener">'
                . hf_icon('external-link') . $matches[2] . '</a></span>';
        }, $content);

        return $content;
    }
}