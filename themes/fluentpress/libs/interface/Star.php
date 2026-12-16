<?php
/**
 * 点赞与浏览数 —— 移植自 原主题 libs/interface/Star.php。
 * 原 star_talk 服务于时光机说说，该页面已取消，故只保留 star_post。
 * 存储由 Typecho 扩展字段改为 WP post meta；去重仍用 cookie。
 */

if (!defined('ABSPATH')) exit;

class HF_Star
{
    const COOKIE = 'hf_star_posts';
    const VIEW_COOKIE = 'hf_view_posts';

    public static function register(): void
    {
        add_action('wp_ajax_hf_star_post', array(__CLASS__, 'starPost'));
        add_action('wp_ajax_nopriv_hf_star_post', array(__CLASS__, 'starPost'));
        add_action('wp', array(__CLASS__, 'countView'));
    }

    /** 服务端去重：IP + 文章 ID，客户端 cookie 只是 UX 提示，不作为唯一依据 */
    private static function serverLiked(int $id): bool
    {
        return (bool) get_transient(self::dedupKey($id));
    }

    private static function markServerLiked(int $id): void
    {
        set_transient(self::dedupKey($id), 1, DAY_IN_SECONDS);
    }

    private static function dedupKey(int $id): string
    {
        $ip = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '0';
        return 'hf_star_' . md5($ip . '|' . $id);
    }

    private static function liked(int $id): bool
    {
        $raw = isset($_COOKIE[self::COOKIE]) ? sanitize_text_field(wp_unslash($_COOKIE[self::COOKIE])) : '';
        if ($raw === '') {
            return false;
        }
        return in_array((string) $id, explode(',', $raw), true);
    }

    private static function remember(int $id): void
    {
        $raw = isset($_COOKIE[self::COOKIE]) ? sanitize_text_field(wp_unslash($_COOKIE[self::COOKIE])) : '';
        $ids = $raw === '' ? array() : explode(',', $raw);
        $ids[] = (string) $id;
        $ids = array_slice(array_unique($ids), -200);
        setcookie(self::COOKIE, implode(',', $ids), time() + YEAR_IN_SECONDS, COOKIEPATH ?: '/', COOKIE_DOMAIN, is_ssl(), true);
    }

    /** Statistics follow the same access rules as the article being read. */
    private static function canCount(int $id): bool
    {
        $post = $id > 0 ? get_post($id) : null;
        return $post instanceof WP_Post
            && in_array($post->post_type, array('post', 'page'), true)
            && $post->post_status === 'publish'
            && HF_Content_Access::canRead($post);
    }

    /** 返回码沿用原语义：1 成功 / 2 已赞 / -1 失败 */
    public static function starPost(): void
    {
        check_ajax_referer('hf_frontend', 'nonce');
        $id = isset($_POST['cid']) ? filter_var($_POST['cid'], FILTER_VALIDATE_INT) : false;
        if (!$id || !self::canCount($id)) {
            wp_send_json(array('code' => -1));
            return;
        }
        if (self::liked($id) || self::serverLiked($id)) {
            wp_send_json(array('code' => 2, 'stars' => (int) get_post_meta($id, 'stars', true)));
        }
        $stars = (int) get_post_meta($id, 'stars', true) + 1;
        update_post_meta($id, 'stars', $stars);
        self::remember($id);
        self::markServerLiked($id);
        wp_send_json(array('code' => 1, 'stars' => $stars));
    }

    /** 文章浏览数：同一 cookie 24h 内不重复计数 */
    public static function countView(): void
    {
        if (!is_singular('post') || is_preview() || is_user_logged_in()) {
            return;
        }
        $id = get_queried_object_id();
        if (!self::canCount($id)) {
            return;
        }
        $raw = isset($_COOKIE[self::VIEW_COOKIE]) ? sanitize_text_field(wp_unslash($_COOKIE[self::VIEW_COOKIE])) : '';
        $seen = $raw === '' ? array() : explode(',', $raw);
        $viewKey = 'hf_view_' . md5(($ip = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '0') . '|' . $id);
        if (in_array((string) $id, $seen, true) || get_transient($viewKey)) {
            return;
        }
        set_transient($viewKey, 1, DAY_IN_SECONDS);
        update_post_meta($id, 'views', (int) get_post_meta($id, 'views', true) + 1);
        $seen[] = (string) $id;
        $seen = array_slice(array_unique($seen), -300);
        setcookie(self::VIEW_COOKIE, implode(',', $seen), time() + DAY_IN_SECONDS, COOKIEPATH ?: '/', COOKIE_DOMAIN, is_ssl(), true);
    }
}

HF_Star::register();
