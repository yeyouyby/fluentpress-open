<?php
/**
 * 短代码解析回调 —— 移植自 原主题 9.2.1 libs/content/ScodeParse.php。
 *
 * 全部回调方法名、参数顺序、返回语义与原主题一致（门面与模板按原名调用）。
 * 视觉层替换：
 *   - 旧图标字体 / 图标库写法 → hf_icon()（Fluent 官方图标）
 *   - bootstrap 栅格 class 与内联 style → 语义 class + --hf-* 变量，由 Fluent 样式表着色
 * 安全加固：
 *   - 用户可控的 style 属性统一走 safecss_filter_attr()
 *   - 按钮短代码由 onclick 拼接改为 href（消除 JS 注入面）
 *   - 所有属性输出按语境 esc_attr / esc_url / esc_html
 */

if (!defined('ABSPATH')) exit;

class HF_ScodeParse
{
    /**
     * 短代码解析正则替换回调函数
     * [scode type="share"]内容[/scode]
     * @param array $matches
     * @return string
     */
    public static function scodeParseCallback($matches)
    {
        // 不解析类似 [[player]] 双重括号的代码
        if ($matches[1] == '[' && $matches[6] == ']') {
            return substr($matches[0], 1, -1);
        }

        $attrs = self::attrs($matches[3]);
        $type = "info";
        switch (isset($attrs['type']) ? $attrs['type'] : '') {
            case 'yellow':
                $type = "warning";
                break;
            case 'red':
                $type = "error";
                break;
            case 'lblue':
                $type = "info";
                break;
            case 'green':
                $type = "success";
                break;
            case 'share':
                $type = "share";
                break;
        }
        $simple = isset($attrs['simple']) ? $attrs['simple'] : '';
        $size = isset($attrs['size']) ? $attrs['size'] : '';
        if ($simple != "" || $size == "simple") {
            $type .= " simple";
        } elseif ((isset($attrs['small']) && $attrs['small'] != "") || $size == "small") {
            $type .= " simple small";
        }
        return '<div class="tip inlineBlock ' . esc_attr($type) . '">' . "\n\n" . $matches[5] . "\n" . '</div>';
    }

    /**
     * 文章内相册解析
     * @param array $matches
     * @return string
     */
    public static function scodeAlbumParseCallback($matches)
    {
        if ($matches[1] == '[' && $matches[6] == ']') {
            return substr($matches[0], 1, -1);
        }
        $attrs = self::attrs($matches[3]);
        return HF_TypePost::parseContentToImage($matches[5], isset($attrs["type"]) ? $attrs["type"] : '');
    }

    /**
     * 文章内友链卡片列表
     * @param array $matches
     * @return string
     */
    public static function scodeLinkParseCallback($matches)
    {
        if ($matches[1] == '[' && $matches[6] == ']') {
            return substr($matches[0], 1, -1);
        }

        $pattern = HF_CommonContent::get_shortcode_regex(array('item'));
        preg_match_all("/$pattern/", $matches[5], $items);
        $ret = '<div class="list-group list-group-lg list-group-sp link-list">';

        for ($i = 0; $i < count($items[3]); $i++) {
            $attrs = self::attrs($items[3][$i]);
            $name = isset($attrs["name"]) ? $attrs["name"] : '';
            $link = isset($attrs["link"]) ? $attrs["link"] : '';
            $pic = isset($attrs["pic"]) ? $attrs["pic"] : '';
            $desc = isset($attrs["desc"]) ? $attrs["desc"] : '';

            if (empty($name)) {
                $name = __('不知名', 'fluentpress');
            }
            if (empty($link)) {
                $link = "https://example.com";
            }
            if (empty($desc)) {
                $desc = __('一个神秘的人', 'fluentpress');
            }
            if (empty($pic)) {
                $pic = HF_THEME_URL . 'assets/icons/link.svg';
            }

            $ret .= '<div class="link-list-item">'
                . '<a href="' . esc_url($link) . '" target="_blank" rel="noopener nofollow" class="no-external-link no-underline-link list-group-item no-borders box-shadow-wrap-lg">'
                . '<span class="pull-left thumb-sm avatar m-r"><img noGallery src="' . esc_url($pic) . '" alt="' . esc_attr($name) . '" class="img-square" loading="lazy"></span>'
                . '<span class="clear"><span class="text-ellipsis">' . esc_html($name) . '</span>'
                . '<small class="text-muted clear text-ellipsis">' . esc_html($desc) . '</small></span></a></div>';
        }

        $ret .= "</div>";
        return $ret;
    }

    /**
     * 自定义字体/颜色短代码
     * @param array $matches
     * @return string
     */
    public static function scodeFontParseCallback($matches)
    {
        if ($matches[1] == '[' && $matches[6] == ']') {
            return substr($matches[0], 1, -1);
        }

        $attrs = self::attrs($matches[3]);
        $css = '';
        foreach ($attrs as $key => $value) {
            if (is_string($key)) {
                $css .= $key . ':' . $value . ';';
            }
        }
        //只保留 WordPress 白名单内的安全 CSS 声明，杜绝 expression/url(javascript:) 注入
        $css = safecss_filter_attr($css);
        if ($css === '') {
            return $matches[5];
        }
        return '<span class="scode-font" style="' . esc_attr($css) . '">' . $matches[5] . '</span>';
    }

    /**
     * 小目标 / 进度条 / to-do
     * @param array $matches
     * @return string
     */
    public static function scodeGoalParseCallback($matches)
    {
        if ($matches[1] == '[' && $matches[6] == ']') {
            return substr($matches[0], 1, -1);
        }

        $attrs = self::attrs($matches[3]);
        $title = !empty($attrs["title"]) ? $attrs["title"] : __('小目标', 'fluentpress');

        $ret = '<div class="panel panel-default box-shadow-wrap-lg goal-panel">'
            . '<div class="panel-heading">' . esc_html($title) . '</div>'
            . '<div class="list-group">';

        $pattern = HF_CommonContent::get_shortcode_regex(array('item'));
        preg_match_all("/$pattern/", $matches[5], $items);
        $ret .= '<div class="list-group-item">';

        for ($i = 0; $i < count($items[3]); $i++) {
            $text = $items[5][$i];
            $attr = self::attrs($items[3][$i]);
            $start = isset($attr["start"]) ? $attr["start"] : '';
            $end = isset($attr["end"]) ? $attr["end"] : '';
            $progressAttr = isset($attr["progress"]) ? $attr["progress"] : '';

            if ($progressAttr !== '' || $start !== '') {//进度条
                if (!empty($start) && !empty($end)) {
                    $from = strtotime($start);
                    $to = strtotime($end);
                    $progress = ($to > $from) ? (time() - $from) * 1.0 / ($to - $from) : 1;
                } else {
                    $progress = (float) $progressAttr / 100;
                }
                $progress = max(0, min(1, $progress));

                $color = "warning";
                if ($progress > 0 && $progress < 0.3) {
                    $color = "danger";
                } elseif ($progress > 0.6 && $progress < 0.8) {
                    $color = "info";
                } elseif ($progress >= 0.8) {
                    $color = "success";
                }

                $percent = round($progress, 2) * 100 . "%";

                $ret .= '<p class="goal_name">' . $text . '：</p>'
                    . '<div class="progress-striped active m-b-sm progress" value="dynamic">'
                    . '<div class="progress-bar progress-bar-' . esc_attr($color) . '" role="progressbar" aria-valuenow="' . esc_attr(rtrim($percent, '%')) . '" aria-valuemin="0" aria-valuemax="100" style="--hf-progress:' . esc_attr($percent) . '">'
                    . '<span>' . esc_html($percent) . '</span></div></div>';
            } else {//to do类型
                $isCheck = (isset($attr["check"]) && $attr["check"] == "true") ? ' checked' : "";
                $ret .= '<div class="checkbox"><label class="i-checks">'
                    . '<input type="checkbox"' . $isCheck . ' disabled value="">'
                    . '<i></i>' . $text . '</label></div>';
            }
        }
        $ret .= '</div>';
        $ret .= '</div></div>';
        return $ret;
    }

    /**
     * 时间树
     * @param array $matches
     * @return string
     */
    public static function scodeTimelineParseCallback($matches)
    {
        if ($matches[1] == '[' && $matches[6] == ']') {
            return substr($matches[0], 1, -1);
        }

        $attrs = self::attrs($matches[3]);
        $title = !empty($attrs["title"]) ? $attrs["title"] : __('大事记', 'fluentpress');
        $type = !empty($attrs["type"]) ? $attrs["type"] : "small";
        $random = isset($attrs["random"]) ? $attrs["random"] : "true";
        $random = ($random == "true");
        $start = isset($attrs["start"]) ? $attrs["start"] : '';
        $end = isset($attrs["end"]) ? $attrs["end"] : '';

        $ret = '<div class="panel panel-default box-shadow-wrap-lg goal-panel">'
            . '<div class="panel-heading">' . esc_html($title) . '</div>'
            . '<div class="padder-md wrapper">';

        if ($type == "small") {
            $ret .= '<div class="streamline b-l m-b">';
        } else {
            $ret .= '<ul class="timeline">';
            if (!empty($start)) {
                $ret .= HF_Utils::getTimelineHeader($start, $type, -1, false);
            }
        }

        $pattern = HF_CommonContent::get_shortcode_regex(array('item'));
        preg_match_all("/$pattern/", $matches[5], $items);

        for ($i = 0; $i < count($items[3]); $i++) {
            $text = trim($items[5][$i]);
            if ($type == "small") {//小样式过滤换行，不然样式会变的很难看
                $text = str_replace(array("\r\n", "\r", "\n"), "", $text);
            }
            $attr = self::attrs($items[3][$i]);
            $date = isset($attr["date"]) ? $attr["date"] : '';
            $color_ = isset($attr["color"]) ? $attr["color"] : '';
            if ($color_ == "") {
                $color_ = "light";
            }

            if (!empty($date)) {
                $ret .= HF_Utils::getTimeLineItem($date, $text, $type, $i, $random, $color_);
            } else {
                $ret .= HF_Utils::getTimelineHeader($text, $type, $i, $random, $color_);
            }
        }

        if ($type == "small") {
            $ret .= '</div>';
        } else {
            if (!empty($end)) {
                $ret .= HF_Utils::getTimelineHeader($end, $type, -1, false, "light");
            }
            $ret .= '</ul>';
        }
        $ret .= '</div></div>';
        return $ret;
    }

    /**
     * 文档助手 markdown 正则替换回调函数（!> x> i> √> @>）
     * @param array $matches
     * @return string
     */
    public static function sCodeMarkdownParseCallback($matches)
    {
        $type = "info";
        switch ($matches[1]) {
            case '!':
                $type = "warning";
                break;
            case 'x':
                $type = "error";
                break;
            case 'i':
                $type = "info";
                break;
            case '√':
                $type = "success";
                break;
            case '@':
                $type = "share";
                break;
        }
        return '<div class="tip inlineBlock ' . $type . '">' . $matches[2] . '</div>';
    }

    /**
     * 标签短代码
     * @param array $matches
     * @return string
     */
    public static function tagParseCallback($matches)
    {
        if ($matches[1] == '[' && $matches[6] == ']') {
            return substr($matches[0], 1, -1);
        }

        $attrs = self::attrs($matches[3]);
        $type = isset($attrs["type"]) ? $attrs["type"] : '';
        $tid = isset($attrs["id"]) ? $attrs["id"] : '';
        if ($type == "") {
            $type = "light dk";
        }
        $content = isset($matches[5]) ? $matches[5] : '';

        if ($tid) {
            $term = get_term((int) $tid, 'post_tag');
            $url = ($term && !is_wp_error($term)) ? get_term_link($term) : '';
            if (is_wp_error($url) || $url === '') {
                $url = HF_Utils::get_tag_base_url() . '?tag=' . (int) $tid;
            }
            return '<a class="bg-tag-a" href="' . esc_url($url) . '"><span class="label bg-tag">'
                . HF_TagContent::getTagName($tid, $content) . '</span></a>';
        }
        return '<span class="label bg-' . esc_attr($type) . '">' . $content . '</span>';
    }

    /**
     * 标签页
     * @param array $matches
     * @return string
     */
    public static function tabsParseCallback($matches)
    {
        if ($matches[1] == '[' && $matches[6] == ']') {
            return substr($matches[0], 1, -1);
        }

        $pattern = HF_CommonContent::get_shortcode_regex(array('tab'));
        preg_match_all("/$pattern/", $matches[5], $items);
        $tabs = "";
        $tabContents = "";
        for ($i = 0; $i < count($items[3]); $i++) {
            $text = $items[5][$i];
            $id = "tabs-" . md5(uniqid('', true)) . wp_rand(0, 100) . $i;
            $attrs = self::attrs($items[3][$i]);
            $name = isset($attrs['name']) ? $attrs['name'] : '';
            $active = isset($attrs['active']) ? $attrs['active'] : '';

            $css = '';
            foreach ($attrs as $key => $value) {
                if (is_string($key) && $key !== "name" && $key !== "active") {
                    $css .= $key . ':' . $value . ';';
                }
            }
            $css = safecss_filter_attr($css);
            $style = ($css !== '') ? ' style="' . esc_attr($css) . '"' : '';

            $in = "";
            if ($active == "true") {
                $active = "active";
                $in = "in";
            } else {
                $active = "";
            }
            $tabs .= "<li class='nav-item $active' role=\"presentation\"><a class='nav-link $active'$style data-toggle=\"tab\" aria-controls='"
                . esc_attr($id) . "' role=\"tab\" data-target='#" . esc_attr($id) . "'>" . esc_html($name) . "</a></li>";
            $tabContents .= "<div role=\"tabpanel\" id='" . esc_attr($id) . "' class=\"tab-pane fade $active $in\">" . $text . "</div>";
        }

        return '<div class="tab-container post_tab box-shadow-wrap-lg">'
            . '<ul class="nav no-padder b-b scroll-hide" role="tablist">' . $tabs . '</ul>'
            . '<div class="tab-content no-border">' . $tabContents . '</div>'
            . '</div>';
    }

    /**
     * 链接转二维码
     * @param array $matches
     * @return string
     */
    public static function QRParseCallback($matches)
    {
        if ($matches[1] == '[' && $matches[6] == ']') {
            return substr($matches[0], 1, -1);
        }
        $attrs = self::attrs($matches[3]);
        $title = isset($attrs["title"]) ? $attrs["title"] : '';
        $sub = isset($attrs["sub"]) ? $attrs["sub"] : '';
        $desc = isset($attrs["desc"]) ? $attrs["desc"] : '';
        $url = isset($attrs["url"]) ? $attrs["url"] : '';
        $img = self::codeUrl($url);

        return '<div class="m-b-md text-center countdown border-radius-6 box-shadow-wrap-normal">'
            . '<div class="r item hbox no-border">'
            . '<div class="col bg-light w-210 v-middle wrapper-md">'
            . '<div class="entry-title font-thin h4 text-black l-h margin-b"><span>' . esc_html($title) . '</span></div>'
            . '<div class="font-thin h5"><span>' . esc_html($sub) . '</span></div>'
            . '</div>'
            . '<div class="col bg-white padder-v r-r vertical-flex">'
            . '<div class="text-center w-full padder-sm"><div class="font-thin">'
            . '<img class="img-QR" src="' . esc_url($img) . '" alt="' . esc_attr($desc) . '" loading="lazy">'
            . '<span class="font-bold">' . esc_html($desc) . '</span>'
            . '</div></div></div></div></div>';
    }

    /**
     * 倒计时
     * @param array $matches
     * @return string
     */
    public static function countdownParseCallback($matches)
    {
        if ($matches[1] == '[' && $matches[6] == ']') {
            return substr($matches[0], 1, -1);
        }

        $attrs = self::attrs($matches[3]);
        $id = "countdown-" . md5(uniqid('', true)) . wp_rand(0, 100);
        $end = isset($attrs["time"]) ? $attrs["time"] : '';
        $title = isset($attrs['title']) ? $attrs['title'] : '';
        $head = "";
        if (trim($title) !== "") {
            $head = '<div class="entry-title font-thin h4 text-black l-h margin-b"><span>' . esc_html($title) . '</span></div>';
        }
        $link = isset($attrs["url"]) ? $attrs["url"] : '';
        $button = "";
        if (trim($link) !== "") {
            $button = '<a class="btn m-b-xs btn-danger btn-addon margin-t" href="' . esc_url($link) . '" target="_blank" rel="noopener">'
                . esc_html__('查看详情', 'fluentpress') . '</a>';
        }
        $desc = isset($attrs["desc"]) ? $attrs["desc"] : '';
        if (trim($desc) == "") {
            $desc = __('倒计时', 'fluentpress');
        }

        //当前距离截止时间的秒数
        $leaveTime = strtotime($end);
        $open = '<div class="m-b-md text-center countdown border-radius-6 box-shadow-wrap-normal" id="' . esc_attr($id) . '"'
            . ' data-hf-countdown="' . (int) $leaveTime . '">'
            . '<div class="r item hbox no-border">'
            . '<div class="col bg-light w-210 v-middle wrapper-md">' . $head
            . '<div class="font-thin h5"><span>' . esc_html($desc) . '</span></div>' . $button . '</div>'
            . '<div class="col bg-white padder-v r-r vertical-flex"><div class="text-center w-full">';

        if ($leaveTime === false || $leaveTime < 0) {
            return $open . '<div class="font-thin text-muted"><span>'
                . esc_html(sprintf(__('已结束，截止日期：%s', 'fluentpress'), $end))
                . '</span></div></div></div></div></div>';
        }

        $units = array(
            'days'    => __('天', 'fluentpress'),
            'hours'   => __('小时', 'fluentpress'),
            'minutes' => __('分钟', 'fluentpress'),
            'seconds' => __('秒', 'fluentpress'),
        );
        $html = $open;
        foreach ($units as $key => $label) {
            $html .= '<div class="countdown-unit"><div class="inline m-t-sm">'
                . '<div class="easyPieChart pie-' . $key . '"><div class="text-muted">'
                . '<span class="span-' . $key . '">0</span>' . esc_html($label)
                . '</div></div></div></div>';
        }
        $html .= '</div></div></div></div>';

        // 计时由 assets/js/ui.js 读 data-hf-countdown 驱动（原 jQuery.Module_Timer 未移植）

        return $html;
    }

    /**
     * 折叠框解析
     * @param array $matches
     * @return string
     */
    public static function collapseParseCallback($matches)
    {
        if ($matches[1] == '[' && $matches[6] == ']') {
            return substr($matches[0], 1, -1);
        }

        $attrs = self::attrs($matches[3]);
        $css = '';
        foreach ($attrs as $key => $value) {
            if (is_string($key) && $key !== "title" && $key !== "status") {
                $css .= $key . ':' . $value . ';';
            }
        }
        $css = safecss_filter_attr($css);
        $style = ($css !== '') ? ' style="' . esc_attr($css) . '"' : '';

        $title = isset($attrs['title']) ? $attrs['title'] : '';
        $default = isset($attrs['status']) ? $attrs['status'] : '';
        if ($default === '') {
            $default = "true";
        }
        $class = ($default == "false") ? "collapse" : "collapse in";
        $class .= " collapse-content";
        $content = $matches[5];
        $id = "collapse-" . md5(uniqid('', true)) . wp_rand(0, 100);

        return '<div class="panel panel-default collapse-panel box-shadow-wrap-lg">'
            . '<div class="panel-heading panel-collapse" data-toggle="collapse" data-target="#' . esc_attr($id) . '" aria-expanded="true">'
            . '<div class="accordion-toggle"><span' . $style . '>' . esc_html($title) . '</span>'
            . '<span class="pull-right collapse-arrow">' . hf_icon('chevron-right') . '</span>'
            . '</div></div>'
            . '<div class="panel-body collapse-panel-body">'
            . '<div id="' . esc_attr($id) . '" class="' . esc_attr($class) . '"><p></p>' . $content . '<p></p></div>'
            . '</div></div>';
    }

    /**
     * 单曲信息（本地资源 / 云解析）
     * @param array $info
     * @param array $setting
     * @return string
     */
    public static function parseSingleMusic($info, $setting, $context = -1)
    {
        $artist = !empty($info['artist']) ? $info['artist'] : ($info['author'] ?? '');
        $source = self::playlistTuple($info);

        if ($source !== null) {
            if ($context < 0) {
                return '';
            }
            list($server, $type, $id) = $source;
            return '<div class="fp_aplayer_music" data-id="' . esc_attr($id)
                . '" data-server="' . esc_attr($server) . '" data-type="' . esc_attr($type)
                . '" data-context="' . esc_attr((string) $context) . '"></div>' . "\n";
        }

        $url = esc_url(is_string($info['url'] ?? null) ? $info['url'] : '', array('https', 'http'));
        if ($url === '') {
            return '';
        }
        return '<div class="fp_aplayer_music" data-name="' . esc_attr($info['title'] ?? $info['name'] ?? '')
            . '" data-artist="' . esc_attr($artist)
            . '" data-url="' . $url
            . '" data-cover="' . esc_url((string) ($info['pic'] ?? $info['cover'] ?? ''), array('https', 'http'))
            . '" data-lrc="' . esc_url((string) ($info['lrc'] ?? ''), array('https', 'http'))
            . '"></div>' . "\n";
    }

    private static function playlistTuple(array $info)
    {
        $id = $info['id'] ?? '';
        $id = is_int($id) ? (string) $id : $id;
        $server = $info['server'] ?? $info['media'] ?? 'netease';
        $type = $info['type'] ?? 'playlist';
        if (!class_exists('HFC_Meting_Action') || !HFC_Meting_Action::playlistType($server, $type, $id)) {
            return null;
        }
        return array($server, $type, $id);
    }

    /** 解析播放器设置及来源，文章显示和代理授权共用。 */
    private static function musicBlock(array $matches): array
    {
        $attrs = self::attrs($matches[3]);
        $pattern = HF_CommonContent::get_shortcode_regex(array('Music'));
        preg_match_all("/$pattern/", $matches[5] ?? '', $tracks);
        $sources = array();
        foreach (array_slice($tracks[3], 0, 100) as $raw) {
            $sources[] = self::attrs($raw);
        }
        return array($attrs, $sources ?: array($attrs));
    }

    public static function musicParseCallback($matches, $context = -1)
    {
        if ($matches[1] === '[' && $matches[6] === ']') {
            return substr($matches[0], 1, -1);
        }
        if ($context > 0 && !self::publicMusicPost(get_post($context))) {
            $context = -1;
        }
        list($attrs, $sources) = self::musicBlock($matches);
        $content = '';
        foreach ($sources as $source) {
            $content .= self::parseSingleMusic($source, $attrs, $context);
        }
        return $content === '' ? '' : self::parsePlayerAttribute($attrs) . $content . "</div>\n";
    }

    private static function publicMusicPost($post): bool
    {
        if (!$post || !in_array($post->post_type, array('post', 'page'), true)
            || $post->post_status !== 'publish' || $post->post_password !== '') {
            return false;
        }
        if (class_exists('HF_Content_Access') && !HF_Content_Access::isPublic($post)) {
            return false;
        }
        $editor = (int) get_post_meta($post->ID, '_edit_last', true);
        return user_can($editor ?: (int) $post->post_author, 'manage_options');
    }

    /** 代理重新读取站点设置或公开文章，不授权前端自行指定的音源。 */
    public static function musicSourceAllowed($allowed, $server, $type, $id, $context): bool
    {
        if ($allowed) {
            return true;
        }
        $tuple = array($server, $type, $id);
        if ($context === 0) {
            foreach (HF_Content::globalMusicSources() as $info) {
                if (self::playlistTuple($info) === $tuple) {
                    return true;
                }
            }
            return false;
        }
        if (!mget('featuresetup__musicplayer')) {
            return false;
        }
        $post = get_post($context);
        if (!self::publicMusicPost($post)) {
            return false;
        }
        $content = HF_Content_Access::stripRestrictedBlocks($post->post_content);
        if (!is_string($content) || strpos($content, '[hplayer') === false) {
            return false;
        }
        $pattern = HF_CommonContent::get_shortcode_regex(array('hplayer'));
        $match = false;
        HF_Utils::handle_preg_replace_callback("/$pattern/", function ($block) use ($tuple, &$match) {
            if (!$match && !($block[1] === '[' && $block[6] === ']')) {
                list(, $sources) = self::musicBlock($block);
                foreach ($sources as $info) {
                    if (self::playlistTuple($info) === $tuple) {
                        $match = true;
                        break;
                    }
                }
            }
            return $block[0];
        }, $content);
        return $match;
    }

    /**
     * 播放器容器与设置
     * @param array|mixed $setting
     * @param bool        $isGlobal
     * @return string
     */
    public static function parsePlayerAttribute($setting, $isGlobal = false)
    {
        $player = array(
            'preload'       => 'auto',
            'listMaxHeight' => '340px',
            'order'         => 'list',
        );
        $global = ($isGlobal) ? " player-global" : " player-content";
        $head = "<div class='fp_aplayer" . $global . "'";

        if (is_array($setting)) {
            foreach ($setting as $key => $vo) {
                if (array_key_exists($key, $player)) {
                    $player[$key] = $vo;
                }
            }
        }
        foreach ($player as $key => $vo) {
            if (is_bool($vo)) {
                $vo = $vo ? 'true' : 'false';
            }
            $head .= ' data-' . esc_attr($key) . '="' . esc_attr($vo) . '"';
        }
        $head .= ">\n";
        $head .= '<div class="fpPlayer-tip-loading"><span></span> <span></span> <span></span> <span></span><span></span></div>';

        return $head;
    }

    /**
     * ::set:name:: 表情
     * @param array $matches
     * @return string
     */
    public static function emojiParseCallback($matches)
    {
        $set = isset($matches[1]) ? sanitize_key($matches[1]) : '';
        $name = isset($matches[2]) ? sanitize_file_name($matches[2]) : '';
        if ($set === '' || $name === '') {
            return $matches[0];
        }
        $path = HF_THEME_DIR . 'assets/img/emotion/' . $set . '/' . $name . '.png';
        $url = HF_THEME_URL . 'assets/img/emotion/' . $set . '/' . $name . '.png';
        if (is_file($path)) {
            return '<img src="' . esc_url($url) . '" class="emotion-' . esc_attr($set) . '" alt="' . esc_attr($name) . '">';
        }
        return $matches[0];
    }

    /**
     * 一篇文章中引用另一篇文章
     * @param array $matches
     * @return string
     */
    public static function quoteOtherPostCallback($matches)
    {
        if ($matches[1] == '[' && $matches[6] == ']') {
            return substr($matches[0], 1, -1);
        }

        $matches[3] = preg_replace("/<a href=.*?>(.*?)<\/a>/", '$1', $matches[3]);
        $attrs = self::attrs($matches[3]);

        $cid = isset($attrs["cid"]) ? (int) $attrs["cid"] : 0;
        $url = isset($attrs['url']) ? $attrs['url'] : '';
        $cover = isset($attrs['cover']) ? $attrs['cover'] : '';
        $targetTitle = "";
        $targetUrl = "";
        $targetSummary = "";
        $targetImgSrc = "";

        if (!empty($cid)) {
            $post = get_post($cid);
            if (!HF_Content_Access::isPublic($post)) {
                $targetTitle = __('文章不存在，或文章是加密、私密文章', 'fluentpress');
            } else {
                if ($cover == "" || $cover == "http://") {
                    $targetImgSrc = HF_CommonContent::whenSwitchHeaderImgSrc(
                        null, 0, 2, hf_post_meta($cid, 'thumb', ''), $post->post_content
                    );
                } else {
                    $targetImgSrc = $cover;
                }
                $targetSummary = HF_CommonContent::excerpt(HF_Content_Access::stripRestrictedBlocks($post->post_content), 60);
                $targetTitle = get_the_title($post);
                $targetUrl = get_permalink($post);
            }
        } elseif ($url !== "") {
            $targetUrl = $url;
            $targetSummary = isset($attrs['intro']) ? $attrs['intro'] : '';
            $targetTitle = isset($attrs['title']) ? $attrs['title'] : '';
            $targetImgSrc = $cover;
        } else {
            $targetTitle = __('文章不存在，请检查文章CID', 'fluentpress');
        }

        $size = isset($attrs["size"]) ? $attrs["size"] : '';
        if ($size == "small") {
            return '<a class="post_link" href="' . esc_url($targetUrl) . '">' . hf_icon('file') . esc_html($targetTitle) . '</a>';
        }

        $imageHtml = "";
        $noImageClass = "";
        if (trim($targetImgSrc) !== "") {
            $targetImgSrc = HF_Utils::returnImageSrcWithSuffix($targetImgSrc, null, 800, 0);
            $imageHtml = '<div class="inner-image bg" style="--hf-cover:url(' . esc_url($targetImgSrc) . ')"></div>';
        } else {
            $noImageClass = " no-image";
        }

        return '<div class="preview"><div class="post-inser post box-shadow-wrap-normal">'
            . '<a href="' . esc_url($targetUrl) . '" target="_blank" rel="noopener" class="post_inser_a no-external-link no-underline-link">'
            . $imageHtml
            . '<div class="inner-content' . $noImageClass . '">'
            . '<p class="inser-title">' . esc_html($targetTitle) . '</p>'
            . '<div class="inster-summary text-muted">' . wp_kses_post($targetSummary) . '</div>'
            . '</div></a></div></div>';
    }

    /**
     * 图标 HTML：旧图标字体 / 图标库名统一映射到 Fluent 官方图标
     * @param string $name
     * @param bool   $needParcel 是否额外包一层（按钮内图标）
     * @return string
     */
    public static function returnIconHtml($name, $needParcel = false)
    {
        $name = trim((string) $name);
        if ($name === '') {
            return '';
        }

        if (HF_Utils::has_special_char($name)) {//emoji 直接输出
            $emoji = esc_html($name);
            return $needParcel ? '<i class="icon-emoji">' . $emoji . '</i>' : $emoji;
        }

        $icon = self::iconName($name);
        $html = hf_icon($icon);
        return $needParcel ? '<i class="btn-icon-wrap">' . $html . '</i>' : $html;
    }

    /**
     * 按钮短代码
     * @param array $matches
     * @return string
     */
    public static function parseButtonCallback($matches)
    {
        if ($matches[1] == '[' && $matches[6] == ']') {
            return substr($matches[0], 1, -1);
        }

        $attrs = self::attrs($matches[3]);
        $type = "";
        $color = "primary";
        $icon = "";
        $addOn = " ";
        $linkUrl = "";
        $target = "";

        if (isset($attrs['type']) && $attrs['type'] == "round") {
            $type = "btn-rounded";
        }
        $size = isset($attrs['size']) ? $attrs['size'] : '';
        $size = ($size == "") ? "" : "btn-" . sanitize_html_class($size);

        if (!empty($attrs['url'])) {
            $linkUrl = $attrs['url'];
            //只接受 http(s) 与站内相对地址，杜绝 javascript: / data: 等协议
            if (preg_match('#^[a-z][a-z0-9+.\-]*:#i', $linkUrl) && !preg_match('#^https?://#i', $linkUrl)) {
                $linkUrl = '';
            } elseif (HF_Utils::startWith($linkUrl, "http")) {
                $target = ' target="_blank" rel="noopener"';
            }
        }
        if (!empty($attrs['color'])) {
            $color = sanitize_html_class($attrs['color']);
        }
        if (!empty($attrs['icon'])) {
            $icon = self::returnIconHtml($attrs['icon'], true);
            $addOn = 'btn-addon';
        }

        $class = trim("$size btn m-b-xs btn-$color $type $addOn");
        if ($linkUrl === '') {
            return '<button type="button" class="' . esc_attr($class) . '">' . $icon . $matches[5] . '</button>';
        }
        return '<a class="' . esc_attr($class) . '" href="' . esc_url($linkUrl) . '"' . $target . '>' . $icon . $matches[5] . '</a>';
    }

    /* ------------------------------------------------------------------ *
     * 内部工具
     * ------------------------------------------------------------------ */

    /** 还原转义并解析短代码属性 */
    private static function attrs($raw)
    {
        $raw = preg_replace("/<a href=.*?>(.*?)<\/a>/", '$1', (string) $raw);
        return HF_CommonContent::shortcode_parse_atts(htmlspecialchars_decode($raw, ENT_QUOTES));
    }

    /** 二维码/分享图生成接口：优先主题内置接口文件，其次配套插件 ajax，可用 hf_code_image_url 覆盖 */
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

    /**
     * 旧图标名 → Fluent 图标名。
     * 支持单词名与旧的多 class 写法：取最后一段，再逐级剥离厂商前缀直到命中。
     */
    private static function iconName($name)
    {
        static $map = array(
            'home' => 'home', 'search' => 'search', 'settings' => 'settings', 'menu' => 'menu',
            'x' => 'close', 'x-circle' => 'close', 'close' => 'close', 'times' => 'close',
            'moon' => 'moon', 'sun' => 'sun', 'night-sky' => 'night-sky',
            'play' => 'play', 'pause' => 'pause', 'airplay' => 'play',
            'skip-forward' => 'next', 'skip-back' => 'prev', 'next' => 'next', 'prev' => 'prev',
            'music' => 'music', 'volume' => 'volume', 'volume-2' => 'volume', 'volume-x' => 'volume-mute',
            'message-square' => 'comment', 'message-circle' => 'comment', 'comment' => 'comment',
            'comments' => 'comments', 'comments-o' => 'comments',
            'heart' => 'heart', 'heart-empty' => 'heart', 'thumbs-up' => 'heart', 'star' => 'star',
            'award' => 'star', 'bookmark' => 'bookmark',
            'tag' => 'tag', 'tags' => 'tag', 'hash' => 'tag',
            'folder' => 'folder', 'file' => 'file', 'file-text' => 'file', 'archive' => 'archive',
            'calendar' => 'calendar', 'clock' => 'clock', 'clock-o' => 'clock', 'time' => 'clock',
            'user' => 'user', 'users' => 'friends', 'friends' => 'friends',
            'lock' => 'lock', 'key' => 'key', 'mail' => 'mail', 'envelope' => 'mail',
            'link' => 'link', 'external-link' => 'external-link',
            'share' => 'share', 'share-2' => 'share', 'weibo' => 'share', 'qzone' => 'share',
            'rss' => 'rss', 'image' => 'image', 'camera' => 'image', 'picture-o' => 'image',
            'grid' => 'grid', 'sidebar' => 'grid', 'refresh' => 'refresh', 'refresh-cw' => 'refresh',
            'loader' => 'spinner', 'spinner' => 'spinner',
            'info' => 'info', 'alert-circle' => 'alert', 'alert-triangle' => 'alert', 'bell' => 'alert',
            'x-octagon' => 'error', 'error' => 'error', 'check' => 'check', 'check-circle' => 'check-circle',
            'more' => 'more', 'more-horizontal' => 'more', 'copy' => 'copy', 'download' => 'download',
            'upload' => 'arrow-up', 'eye' => 'eye', 'eye-open' => 'eye',
            'edit' => 'edit', 'edit-2' => 'edit', 'edit-3' => 'edit', 'pen-tool' => 'edit', 'pencil' => 'edit',
            'trash' => 'delete', 'trash-2' => 'delete', 'delete' => 'delete',
            'map-pin' => 'location', 'location' => 'location', 'flame' => 'fire', 'fire' => 'fire',
            'list' => 'toc', 'toc' => 'toc', 'code' => 'code',
            'credit-card' => 'wallet', 'wallet' => 'wallet', 'alipay' => 'wallet', 'wechatpay' => 'wallet',
            'gift' => 'gift', 'globe' => 'globe', 'history' => 'history', 'activity' => 'history',
            'shuffle' => 'shuffle', 'random' => 'random', 'repeat' => 'loop', 'loop' => 'loop',
            'maximize' => 'maximize', 'minimize' => 'minimize', 'playlist' => 'playlist',
            'log-in' => 'login', 'login' => 'login', 'log-out' => 'logout', 'logout' => 'logout',
            'user-plus' => 'register', 'register' => 'register',
            'shield' => 'shield-check', 'shield-check' => 'shield-check', 'zap' => 'shield-check',
            'book-open' => 'read', 'book' => 'read', 'read' => 'read', 'mic' => 'read',
            'type' => 'font', 'font' => 'font', 'qrcode' => 'qrcode', 'qr' => 'qrcode',
            'phone' => 'phone', 'guestbook' => 'guestbook', 'pin' => 'pin', 'top' => 'top',
            'arrow-up' => 'arrow-up', 'arrow-left' => 'arrow-left', 'arrow-right' => 'arrow-right',
            'chevron-up' => 'chevron-up', 'chevron-down' => 'chevron-down',
            'chevron-left' => 'chevron-left', 'chevron-right' => 'chevron-right',
            'angle-right' => 'chevron-right', 'angle-down' => 'chevron-down',
            'angle-left' => 'chevron-left', 'angle-up' => 'chevron-up',
            'copyright-mark' => 'info', 'notice' => 'alert',
        );

        //多 class 旧写法：取最后一段
        $parts = preg_split('/\s+/', $name);
        $token = sanitize_key(strtolower(end($parts)));

        //逐级剥离厂商前缀（如 xxx-heart-empty → heart-empty → heart），命中即止
        while ($token !== '') {
            if (isset($map[$token])) {
                return $map[$token];
            }
            if (HF_Icons::has($token)) {
                return $token;
            }
            $pos = strpos($token, '-');
            if ($pos === false) {
                break;
            }
            $token = substr($token, $pos + 1);
        }
        return 'link';
    }
}

add_filter('hfc_meting_source_allowed', array('HF_ScodeParse', 'musicSourceAllowed'), 10, 5);
