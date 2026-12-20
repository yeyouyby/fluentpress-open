<?php
/**
 * 首页渲染 —— 移植自 原主题 9.2.1 libs/content/IndexContent.php。
 *
 * 保留：搜索浮层、背景样式（纯色 / 图片 / 10 组渐变）、首页一言。
 * 已删除：搜索浮层里的「时光机」标签页。
 *
 * 视觉层：去掉 -moz-/-o-/-ms-/-webkit- 私有前缀重复声明，只保留标准语法；
 * 渐变角度按旧规范 → 新规范换算（new = 90 - old），颜色值与原主题一致。
 * 一言由 WordPress Cron 更新缓存，模板只读取本机数据。
 */

if (!defined('ABSPATH')) exit;

class HF_IndexContent
{
    private const QUOTE_EVENT = 'hf_refresh_home_quotes';
    private const QUOTE_CACHE = 'hf_home_quotes_v1';
    private const QUOTE_URL = 'https://v1.hitokoto.cn/';
    private const POETRY_URL = 'https://v1.jinrishici.com/all.json';
    private const QUOTE_CATEGORIES = array('i', 'd', 'k');
    private const QUOTE_LIMIT = 8;

    /**
     * 搜索浮层
     * @return string
     */
    public static function returnSearchModal()
    {
        $placeholder = __('搜索', 'fluentpress');
        $close = __('关闭搜索面板', 'fluentpress');

        return '<div id="search_modal" class="modal fade" tabindex="-1" role="dialog" aria-modal="true" aria-label="' . esc_attr__('站内搜索', 'fluentpress') . '">'
            . '<div class="modal-dialog modal-lg" role="document">'
            . '<div class="modal-content">'
            . '<div class="modal-header">'
            . '<form class="hf-search" method="get" action="' . esc_url(home_url('/')) . '" role="search">'
            . '<button type="submit" id="search_modal_submit" class="hf-search__btn" aria-label="' . esc_attr__('搜索', 'fluentpress') . '">'
            . hf_icon('search')
            . '</button>'
            . '<span class="hf-search__spin" aria-hidden="true">' . hf_icon('spinner') . '</span>'
            . '<input autocomplete="off" id="search_modal_input" type="search" name="s" class="hf-search__input" required'
            . ' placeholder="' . esc_attr($placeholder) . '" aria-label="' . esc_attr__('搜索站内内容', 'fluentpress') . '">'
            . '</form>'
            . '<button type="button" class="hf-btn hf-btn--icon close_search_modal" data-dismiss="modal" aria-label="' . esc_attr($close) . '">'
            . hf_icon('close')
            . '</button>'
            . '</div>'
            . '</div></div></div>';
    }

    /**
     * 选择背景样式css： 纯色背景 + 图片背景 + 渐变背景
     * @return string
     */
    public static function exportBackground()
    {
        $html = "";
        $options = mget();
        $bgcolor = (string) $options->bgcolor;

        if ((string) $options->BGtype !== '2') {
            return HF_Appearance::background($bgcolor, (string) $options->BGtype);
        }
        if ((string) $options->BGtype === '2') {
            switch ((int) $options->GradientType) {
                case 0:
                    $html .= 'background-image: radial-gradient(ellipse farthest-corner at 0% 100%, #96DEDA 10%, rgba(255,255,227,0) 40%), linear-gradient(135deg, #1fddff 0%, #FFEDBC 100%);';
                    break;
                case 1:
                    $html .= 'background-image: radial-gradient(ellipse at -20% 140%, rgba(255,144,187,.6) 30%, rgba(255,255,227,0) 50%),'
                        . ' linear-gradient(to bottom, rgba(57,173,219,.25) 0%, rgba(42,60,87,.4) 100%),'
                        . ' radial-gradient(ellipse at 60% 40%, #d9e3e5 10%, rgba(44,70,76,0) 60%),'
                        . ' linear-gradient(135deg, rgba(18,101,101,.8) -10%, #d9e3e5 80%);';
                    break;
                case 2:
                    $html .= 'background-image: radial-gradient(ellipse at -20% 140%, rgba(235,167,171,.6) 30%, rgba(255,255,227,0) 50%),'
                        . ' radial-gradient(ellipse at 60% 40%, #d9e3e5 10%, rgba(44,70,76,0) 60%),'
                        . ' linear-gradient(135deg, rgba(62,70,92,.8) -10%, rgba(220,230,200,.8) 80%);';
                    break;
                case 3:
                    $html .= 'background-image: radial-gradient(ellipse at -20% 140%, rgba(143,192,193,.6) 30%, rgba(255,255,227,0) 50%),'
                        . ' radial-gradient(ellipse at 60% 40%, #d9e3e5 10%, rgba(44,70,76,0) 60%),'
                        . ' linear-gradient(135deg, rgba(143,181,158,.8) -10%, rgba(213,232,211,.8) 80%);';
                    break;
                case 4:
                    $html .= 'background-image: radial-gradient(ellipse at -20% 140%, rgba(214,195,224,.6) 30%, rgba(255,255,227,0) 50%),'
                        . ' radial-gradient(ellipse at 60% 40%, #d9e3e5 10%, rgba(44,70,76,0) 60%),'
                        . ' linear-gradient(135deg, rgba(97,102,158,.8) -10%, rgba(237,187,204,.8) 80%);';
                    break;
                case 5:
                    $html .= 'background-image: linear-gradient(to left, #DAD299, #B0DAB9);';
                    break;
                case 6:
                    $html .= 'background-image: linear-gradient(-20deg, #d0b782 20%, #a0cecf 80%);';
                    break;
                case 7:
                    $html .= 'background: linear-gradient(to left, #F1F2B5, #135058);';
                    break;
                case 8:
                    $html .= 'background: linear-gradient(to left, #02AAB0, #00CDAC);';
                    break;
                case 9:
                    $html .= 'background: linear-gradient(to left, #C9FFBF, #FFAFBD);';
                    break;
            }
        }
        return $html;
    }

    public static function quotesEnabled(): bool
    {
        return in_array((string) mget('home_quote_rotation', 'local'), array('local', '1', 'poetry', 'mixed', 'custom'), true);
    }

    private static function fetchOnlineQuotes(): bool
    {
        return in_array((string) mget('home_quote_rotation', 'local'), array('1','poetry','mixed'), true)
            || (!self::quotesEnabled() && self::legacyQuoteEnabled());
    }

    private static function legacyQuoteEnabled(): bool
    {
        return in_array('hitokoto', HF_Utils::checkArray(mget('featuresetup')), true);
    }

    public static function returnIndexWords(): string
    {
        if (!self::quotesEnabled() && self::legacyQuoteEnabled()) {
            $quotes = self::mergeQuotes(self::cachedQuotes(), array());
            if ($quotes) {
                return esc_html($quotes[0]['text']);
            }
        }

        return esc_html(trim((string) mget('Indexwords', '')) ?: get_bloginfo('description'));
    }

    public static function validImageIds($value, int $limit = 8): bool
    {
        if (!is_string($value)) return false;
        if (trim($value) === '') return true;
        $parts = preg_split('/[ ,，]+/u', trim($value));
        if (!$parts || count($parts) > $limit || count(array_unique($parts)) !== count($parts)) return false;
        foreach ($parts as $part) {
            if (!ctype_digit($part) || (string) (int) $part !== $part || !wp_attachment_is_image((int) $part)) return false;
        }
        return true;
    }

    public static function homeCovers(): array
    {
        if (mget('coverSource') === 'folder') return HF_Media_Folders::covers();
        $covers = array();
        $ids = preg_split('/[ ,，]+/u', trim((string) mget('homeCoverImages', '')), -1, PREG_SPLIT_NO_EMPTY);
        foreach (array_slice(array_unique($ids ?: array()), 0, 8) as $value) {
            if (!ctype_digit($value)) continue;
            $id = (int) $value;
            if (!wp_attachment_is_image($id)) continue;
            $image = wp_get_attachment_image_src($id, 'full');
            if (!$image) continue;
            $label = trim((string) get_post_meta($id, '_wp_attachment_image_alt', true));
            $covers[] = array(
                'src' => $image[0],
                'srcset' => wp_get_attachment_image_srcset($id, 'full') ?: '',
                'width' => (int) $image[1], 'height' => (int) $image[2],
                'label' => $label ?: sprintf(__('头图 %d', 'fluentpress'), count($covers) + 1),
                'night_art' => true,
            );
        }
        return $covers ?: HF_Media_Folders::covers();
    }

    public static function enqueueQuoteAssets(): void
    {
        if (!self::quotesEnabled()) {
            return;
        }
        $base = HF_Utils::staticAssetBase();
        wp_enqueue_style('hf-home-quotes', $base . 'css/home-quotes.css', array('fluentpress'),
            HF_Enqueue::ver('assets/css/home-quotes.css'));
        wp_enqueue_script('hf-home-quotes', $base . 'js/home-quotes.js', array(),
            HF_Enqueue::ver('assets/js/home-quotes.js'), array('in_footer' => true, 'strategy' => 'defer'));
    }

    public static function scheduleQuotes(): void
    {
        if (!self::fetchOnlineQuotes()) {
            if (wp_next_scheduled(self::QUOTE_EVENT)) self::unscheduleQuotes();
            return;
        }
        if (!wp_next_scheduled(self::QUOTE_EVENT)) {
            wp_schedule_event(time() + MINUTE_IN_SECONDS, 'twicedaily', self::QUOTE_EVENT);
        }
    }

    public static function unscheduleQuotes(): void
    {
        wp_clear_scheduled_hook(self::QUOTE_EVENT);
    }

    public static function changedSource($before, $after): void
    {
        if (($before['home_quote_rotation'] ?? 'local') !== ($after['home_quote_rotation'] ?? 'local')) {
            // The redirected request schedules a fresh run using the new selection.
            self::unscheduleQuotes();
        }
    }

    private static function quoteCacheKey(): string
    {
        $mode = (string) mget('home_quote_rotation', 'local');
        return self::QUOTE_CACHE . (in_array($mode, array('poetry', 'mixed'), true) ? '_' . $mode : '');
    }

    public static function refreshQuotes(): void
    {
        if (!self::fetchOnlineQuotes()) {
            return;
        }

        $mode = (string) mget('home_quote_rotation', 'local');
        $fresh = array();
        $requests = array();
        if ($mode === 'poetry' || $mode === 'mixed') {
            $requests[] = array(self::POETRY_URL, 'content', 'author', 'origin');
        }
        if ($mode !== 'poetry') {
            foreach (self::QUOTE_CATEGORIES as $category) {
                $url = add_query_arg(array('encode' => 'json', 'c' => $category, 'min_length' => 10, 'max_length' => 70), self::QUOTE_URL);
                $requests[] = array($url, 'hitokoto', 'from_who', 'from');
            }
        }
        foreach ($requests as [$url, $field, $author, $origin]) {
            $response = wp_safe_remote_get($url, array(
                'timeout' => 2,
                'redirection' => 0,
                'limit_response_size' => 4096,
            ));
            if (is_wp_error($response) || (int) wp_remote_retrieve_response_code($response) !== 200) {
                if ($url === self::POETRY_URL) continue;
                break;
            }
            $data = json_decode(wp_remote_retrieve_body($response), true);
            if (!is_array($data)) continue;
            $text = self::quoteField($data[$field] ?? '', 96);
            if ($text === '') continue;
            $credit = array_unique(array_filter(array(
                self::quoteField($data[$author] ?? '', 26),
                self::quoteField($data[$origin] ?? '', 38),
            )));
            $fresh[] = array('text' => $text, 'credit' => implode(' · ', $credit));
        }

        if ($fresh) {
            set_transient(self::quoteCacheKey(), self::mergeQuotes($fresh, self::cachedQuotes()), MONTH_IN_SECONDS);
        }
    }

    private static function quoteField($value, int $limit): string
    {
        return is_string($value) ? trim(wp_html_excerpt(sanitize_text_field($value), $limit, '…')) : '';
    }

    private static function cachedQuotes(): array
    {
        $quotes = get_transient(self::quoteCacheKey());
        return is_array($quotes) ? array_slice($quotes, 0, self::QUOTE_LIMIT) : array();
    }

    private static function mergeQuotes(array $new, array $older): array
    {
        $quotes = array();
        foreach (array_merge($new, $older) as $quote) {
            $text = self::quoteField($quote['text'] ?? '', 96);
            if ($text !== '' && !isset($quotes[$text])) {
                $quotes[$text] = array('text' => $text, 'credit' => self::quoteField($quote['credit'] ?? '', 68));
            }
        }
        return array_slice(array_values($quotes), 0, self::QUOTE_LIMIT);
    }

    public static function quotes(): array
    {
        if (mget('home_quote_rotation') === 'custom') {
            $items = array();
            foreach (preg_split('/\R/u', (string) mget('home_quote_lines', '')) ?: array() as $line) {
                $parts = explode('|', $line, 2);
                $items[] = array('text' => $parts[0], 'credit' => $parts[1] ?? '');
            }
            $custom = self::mergeQuotes($items, array());
            if ($custom) return $custom;
        }
        return self::mergeQuotes(self::fetchOnlineQuotes() ? self::cachedQuotes() : array(), array(
            array('text' => '江流天地外，山色有无中。', 'credit' => '王维《汉江临泛》'),
            array('text' => '潮平两岸阔，风正一帆悬。', 'credit' => '王湾《次北固山下》'),
            array('text' => '行到水穷处，坐看云起时。', 'credit' => '王维《终南别业》'),
            array('text' => '疏影横斜水清浅，暗香浮动月黄昏。', 'credit' => '林逋《山园小梅》'),
            array('text' => '星垂平野阔，月涌大江流。', 'credit' => '杜甫《旅夜书怀》'),
            array('text' => '月出惊山鸟，时鸣春涧中。', 'credit' => '王维《鸟鸣涧》'),
        ));
    }
}

add_action('update_option_hf_options', array('HF_IndexContent', 'changedSource'), 10, 2);
add_action('init', array('HF_IndexContent', 'scheduleQuotes'));
add_action('hf_refresh_home_quotes', array('HF_IndexContent', 'refreshQuotes'));
add_action('switch_theme', array('HF_IndexContent', 'unscheduleQuotes'));
