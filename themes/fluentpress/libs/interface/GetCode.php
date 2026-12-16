<?php
/**
 * 二维码接口 —— 移植自 原主题 libs/interface/GetCode.php。
 * 原为独立 GET 接口直出 PNG，现走 WP admin-ajax；QR 编码沿用原内置 phpqrcode（LGPL）。
 * 加了长度上限与按 IP 限流：QR 生成是 CPU 密集操作，不能裸暴露。
 */

if (!defined('ABSPATH')) exit;

class HF_GetCode
{
    const MAX_CONTENT = 1024;
    const RATE_LIMIT = 30;
    const RATE_WINDOW = 60;

    public static function register(): void
    {
        add_action('wp_ajax_hf_get_code', array(__CLASS__, 'render'));
        add_action('wp_ajax_nopriv_hf_get_code', array(__CLASS__, 'render'));
    }

    private static function rateLimited(): bool
    {
        $ip = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '0';
        $key = 'hf_qr_rate_' . md5($ip);
        $hits = (int) get_transient($key);
        if ($hits >= self::RATE_LIMIT) {
            return true;
        }
        set_transient($key, $hits + 1, self::RATE_WINDOW);
        return false;
    }

    public static function render(): void
    {
        if (self::rateLimited()) {
            status_header(429);
            exit;
        }
        $content = isset($_GET['content']) ? (string) wp_unslash($_GET['content']) : '';
        $content = rawurldecode($content);
        if ($content === '' || strlen($content) > self::MAX_CONTENT) {
            status_header(400);
            exit;
        }
        $type = isset($_GET['type']) ? sanitize_key($_GET['type']) : 'png';
        if ($type !== 'png') {
            status_header(400);
            exit;
        }

        require_once HF_THEME_DIR . 'libs/component/phpqrcode.php';

        nocache_headers();
        header('Content-Type: image/png');
        QRcode::png($content, false, 'L', 5, 2);
        exit;
    }
}

HF_GetCode::register();