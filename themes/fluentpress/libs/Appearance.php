<?php
/** Site appearance defaults and the choices presented to administrators and visitors. */

if (!defined('ABSPATH')) exit;

final class HF_Palette
{
    public static function options(): array
    {
        return array(
            'blue' => __('海蓝', 'fluentpress'),
            'teal' => __('青瓷', 'fluentpress'),
            'green' => __('松绿', 'fluentpress'),
            'amber' => __('琥珀', 'fluentpress'),
            'orange' => __('陶橙', 'fluentpress'),
            'rose' => __('玫瑰', 'fluentpress'),
            'violet' => __('紫藤', 'fluentpress'),
            'night' => __('星夜', 'fluentpress'),
            'graphite' => __('石墨', 'fluentpress'),
        );
    }

    public static function colors(): array
    {
        return array(
            'blue' => array('#005fb8', '#60c4ff'),
            'teal' => array('#00746b', '#53d6c5'),
            'green' => array('#286c42', '#83d49a'),
            'amber' => array('#885600', '#f5c36d'),
            'orange' => array('#a44419', '#ffab82'),
            'rose' => array('#ad3963', '#f9a4c5'),
            'violet' => array('#6550a4', '#bba8ff'),
            'night' => array('#434fa3', '#9babff'),
            'graphite' => array('#4e5c70', '#bcc8db'),
        );
    }

    public static function current(): string
    {
        $stored = get_option(HF_Settings::OPTION_KEY, array());
        $palette = (string) mget('accent_palette', 'blue');
        if (isset($stored['accent_palette']) && isset(self::colors()[$palette])) {
            return $palette;
        }

        // Adopt an equivalent accent for installations with a distinct legacy scheme.
        $legacy = explode('-', (string) ($stored['themetypeEdit'] ?? ''));
        $color = $legacy[1] ?? $legacy[0];
        $map = array('primary' => 'blue', 'info' => 'teal', 'success' => 'green', 'danger' => 'rose');
        if (isset($map[$color])) {
            return $map[$color];
        }
        if ($color === '') {
            $colors = array('3' => 'blue', '4' => 'teal', '5' => 'green', '6' => 'rose',
                '9' => 'teal', '10' => 'blue', '11' => 'teal', '12' => 'green', '13' => 'rose');
            return $colors[(string) ($stored['themetype'] ?? '')] ?? 'blue';
        }
        return 'blue';
    }
}

final class HF_Appearance
{
    public static function materials(): array
    {
        return array(
            'mica' => __('云母', 'fluentpress'),
            'acrylic' => __('亚克力', 'fluentpress'),
            'solid' => __('实色', 'fluentpress'),
        );
    }

    public static function modes(): array
    {
        return array(
            'auto' => __('跟随系统', 'fluentpress'),
            'time' => __('按站点时间切换', 'fluentpress'),
            'compatible' => __('系统深色优先，其余按时间切换', 'fluentpress'),
            'light' => __('浅色', 'fluentpress'),
            'dark' => __('深色', 'fluentpress'),
        );
    }

    public static function motions(): array
    {
        return array(
            'auto' => __('跟随系统', 'fluentpress'),
            'subtle' => __('轻量动效', 'fluentpress'),
            'off' => __('关闭动效', 'fluentpress'),
        );
    }

    public static function configuration(): array
    {
        $mode = (string) mget('dark_setting', 'auto');
        $motion = (string) mget('motion_setting', 'auto');
        return array(
            'mode' => isset(self::modes()[$mode]) ? $mode : 'auto',
            'day' => self::hour('dayTime', 6),
            'night' => self::hour('darkTime', 18),
            'timezone' => wp_timezone_string(),
            'motion' => isset(self::motions()[$motion]) ? $motion : 'auto',
            'palette' => HF_Palette::current(),
            'palettes' => array_keys(HF_Palette::colors()),
        );
    }

    private static function hour(string $key, int $default): int
    {
        $hour = (string) mget($key, $default);
        return preg_match('/^(?:[01]?\d|2[0-3])$/D', $hour) ? (int) $hour : $default;
    }

    public static function isDarkHour(int $hour, int $light, int $dark): bool
    {
        if ($light === $dark) {
            return false;
        }
        return $dark < $light ? $hour >= $dark && $hour < $light : $hour >= $dark || $hour < $light;
    }

    public static function rootAttributes(): string
    {
        $config = self::configuration();
        $material = (string) mget('navigation_material', 'mica');
        $material = isset(self::materials()[$material]) ? $material : 'mica';
        $motion = $config['motion'] === 'auto' ? 'full' : $config['motion'];
        $attributes = ' data-hf-palette="' . esc_attr($config['palette']) . '" data-hf-material="' . esc_attr($material)
            . '" data-hf-motion="' . esc_attr($motion) . '"';
        $mode = $config['mode'];
        if ($mode === 'time' || $mode === 'compatible') {
            $mode = self::isDarkHour((int) current_time('G'), $config['day'], $config['night']) ? 'dark' : 'light';
        }
        return $attributes . ($mode === 'light' || $mode === 'dark' ? ' data-hf-theme="' . esc_attr($mode) . '"' : '');
    }

    public static function isColor($value): bool
    {
        return $value === '' || (is_string($value) && preg_match(
            '/\A(?:#[a-f\d]{3,4}|#[a-f\d]{6}|#[a-f\d]{8}|[a-z]{3,24}|(?:rgb|hsl)a?\([\d\s.,%+-]+\))\z/i', $value
        ) === 1);
    }

    public static function isBackground($value): bool
    {
        return self::isColor($value) || (is_string($value) && preg_match('#^https?://#i', $value)
            && wp_parse_url($value, PHP_URL_HOST) && esc_url_raw($value, array('http', 'https')) !== '');
    }

    public static function background(string $value, string $type): string
    {
        if ($type === '0' && $value !== '' && self::isColor($value)) {
            return 'background:' . $value . ';';
        }
        if ($type === '1' && $value !== '' && self::isBackground($value)) {
            $url = esc_url_raw($value, array('http', 'https'));
            if (wp_parse_url($url, PHP_URL_HOST)) {
                return 'background:var(--hf-surface-base,#f3f3f3) url(' . wp_json_encode($url, JSON_HEX_TAG)
                    . ') center/cover no-repeat fixed;';
            }
        }
        return '';
    }

    public static function codeThemes(): array
    {
        return array(
            'mac_light' => array('Fluent Light', '#f4f7fb', '#1e293b', '#6941a5', '#176444', '#506072', '#8e4319'),
            'mac_dark' => array('Fluent Dark', '#171f2d', '#e1e9f4', '#ccabf8', '#8cdaa9', '#a2afbd', '#ffb788'),
            'dracula' => array('Dracula', '#282a36', '#f8f8f2', '#ff79c6', '#f1fa8c', '#a4afd2', '#bd93f9'),
            'monokai' => array('Monokai', '#272822', '#f8f8f2', '#f92672', '#e6db74', '#aeb394', '#ae81ff'),
            'paraiso-dark' => array('Paraiso Dark', '#2f1e2e', '#e7e9db', '#e4a3e1', '#b0ce6c', '#bcabbf', '#f6a46b'),
            'solarized-dark' => array('Solarized Dark', '#002b36', '#b7c9cc', '#e2b34b', '#56c4be', '#95a9ad', '#e197bd'),
            'github' => array('GitHub', '#f6f8fa', '#24292f', '#a3152d', '#075192', '#57606a', '#096346'),
            'paraiso-light' => array('Paraiso Light', '#e7e9db', '#41323f', '#7d247a', '#33610c', '#625565', '#923423'),
            'solarized-light' => array('Solarized Light', '#fdf6e3', '#35494f', '#7a4d00', '#006e73', '#53696e', '#a12760'),
            'vs' => array('Visual Studio', '#f7f7f7', '#242424', '#0000a0', '#981623', '#136a13', '#005e60'),
            'xcode' => array('Xcode', '#f7f7fb', '#222334', '#942284', '#9b263c', '#4e636d', '#292691'),
        );
    }

    public static function codeOptions(): array
    {
        return array_map(static function (array $entry): string { return $entry[0]; }, self::codeThemes());
    }

    public static function codeCss(): string
    {
        $themes = self::codeThemes();
        $light = (string) mget('codeStyle', 'mac_light');
        $dark = (string) mget('dark_codeStyle', 'mac_dark');
        $selectors = array('.entry-content pre', '.entry-content pre code', '.entry-content pre .hl-k',
            '.entry-content pre .hl-s', '.entry-content pre .hl-c', '.entry-content pre .hl-n');
        $render = static function ($root, $theme) use ($selectors) {
            list(, $background, $text, $keyword, $string, $comment, $number) = $theme;
            $colors = array($text . ';background-color:' . $background, $text, $keyword, $string, $comment, $number);
            $css = '';
            foreach ($selectors as $i => $selector) {
                $css .= $root . ' ' . $selector . '{color:' . $colors[$i] . '}';
            }
            return $css;
        };
        $bright = $themes[$light] ?? $themes['mac_light'];
        $dim = $themes[$dark] ?? $themes['mac_dark'];
        return $render('html', $bright) . $render('html[data-hf-theme=dark]', $dim)
            . '@media(prefers-color-scheme:dark){' . $render('html:not([data-hf-theme])', $dim) . '}';
    }
}
