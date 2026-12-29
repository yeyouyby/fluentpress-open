<?php
/**
 * 评论钩子处理 —— 移植自原插件 handle/CommentHandler.php（原为空壳，逻辑散在 Plugin.php）
 * 与原主题 component/comments.php 的 AJAX 评论 / 私密评论能力。
 * WP 化：
 *  - AJAX 提交 admin-ajax.php?action=hfc_comment（nonce hfc_comment，游客可用）；
 *  - 私密评论 [secret]...[/secret]：可见性判定（验证评论所有者/文章作者/评论审核员/评论双方），
 *    不允许“任意登录用户”可见；
 *  - 点赞 action=hfc_comment_like（nonce + transient 去重/限流）；
 *  - 限流全部走 transient（间隔锁 + 小时计数），不做每请求 options 读写。
 */

if (!defined('ABSPATH')) exit;

class HFC_Comment_Handler
{
    /** 注册 AJAX 端点 */
    public static function register()
    {
        add_action('wp_ajax_hfc_comment', array(__CLASS__, 'ajaxComment'));
        add_action('wp_ajax_nopriv_hfc_comment', array(__CLASS__, 'ajaxComment'));
        add_action('wp_ajax_hfc_comment_like', array(__CLASS__, 'likeComment'));
        add_action('wp_ajax_nopriv_hfc_comment_like', array(__CLASS__, 'likeComment'));
    }

    const GUEST_COOKIE = 'hf_comment_guest_';
    const GUEST_OWNER_META = '_hfc_guest_owner';
    const PRIVATE_META = '_hfc_private_comment';
    const PRIVATE_CACHE_CONTROL = 'private, no-store, no-cache, must-revalidate, max-age=0';

    private static $guestOwner = null;
    private static $ajaxSubmission = false;
    private static $ajaxPrivate = false;

    private static function ip(): string
    {
        return HFC_Turnstile::clientIp() ?: '0.0.0.0';
    }

    private static function guestCookieName(): string
    {
        return self::GUEST_COOKIE . get_current_blog_id();
    }

    /**
     * Guest ownership belongs to the browser that submitted the comment. Never
     * grant access based on an email address a visitor can enter in a form.
     */
    private static function guestOwner(bool $create = false): string
    {
        if (self::$guestOwner !== null) {
            return self::$guestOwner;
        }

        $name = self::guestCookieName();
        $cookie = isset($_COOKIE[$name]) && is_string($_COOKIE[$name]) ? $_COOKIE[$name] : '';
        $key = wp_salt('auth') . get_current_blog_id();
        if (preg_match('/\A([a-f0-9]{64}\.[0-9]{10})\.([a-f0-9]{64})\z/', $cookie, $matches)) {
            list($token, $expires) = explode('.', $matches[1]);
            if ((int) $expires > time() && hash_equals(hash_hmac('sha256', $matches[1], $key), $matches[2])) {
                return self::$guestOwner = hash_hmac('sha256', 'hfc-comment-owner:' . $token, $key);
            }
        }

        if (!$create || headers_sent()) {
            return '';
        }

        $token = bin2hex(random_bytes(32));
        $expires = time() + YEAR_IN_SECONDS;
        $payload = $token . '.' . $expires;
        if (!setcookie($name, $payload . '.' . hash_hmac('sha256', $payload, $key), array(
            'expires'  => $expires,
            'path'     => '/',
            'secure'   => is_ssl() || wp_parse_url(home_url('/'), PHP_URL_SCHEME) === 'https',
            'httponly' => true,
            'samesite' => 'Lax',
        ))) {
            return '';
        }

        self::sendPrivateCacheHeaders();
        return self::$guestOwner = hash_hmac('sha256', 'hfc-comment-owner:' . $token, $key);
    }

    private static function hasPrivateMarker(string $text): bool
    {
        return preg_match('/\[secret(?:[ \t]+[^\]]*)?\]/i', $text) === 1;
    }

    public static function isPrivateComment($comment): bool
    {
        $comment = $comment ? get_comment($comment) : null;
        return $comment instanceof WP_Comment && (
            self::hasPrivateMarker((string) $comment->comment_content)
            || (bool) get_comment_meta($comment->comment_ID, self::PRIVATE_META, true)
        );
    }

    private static function ownsComment(WP_Comment $comment): bool
    {
        $userId = get_current_user_id();
        if ((int) $comment->user_id > 0) {
            return $userId === (int) $comment->user_id;
        }

        $owner = self::guestOwner();
        $stored = (string) get_comment_meta($comment->comment_ID, self::GUEST_OWNER_META, true);
        return $owner !== '' && $stored !== '' && hash_equals($stored, $owner);
    }

    public static function hasPersonalizedView(): bool
    {
        if (is_user_logged_in() || self::guestOwner() !== ''
            || isset($_COOKIE['comment_author_' . COOKIEHASH])
            || isset($_COOKIE['comment_author_email_' . COOKIEHASH])
            || isset($_COOKIE['comment_author_url_' . COOKIEHASH])
            || isset($_COOKIE['wp-postpass_' . COOKIEHASH])
            || (isset($_GET['unapproved']) && isset($_GET['moderation-hash']))) {
            return true;
        }
        foreach (array_keys($_COOKIE) as $name) {
            if (strpos((string) $name, 'hf_category_access_') === 0) {
                return true;
            }
        }
        return false;
    }

    public static function exemptPersonalizedResponseFromCache(): void
    {
        if (self::hasPersonalizedView()) {
            self::sendPrivateCacheHeaders();
        }
    }

    public static function sendPrivateCacheHeaders(): void
    {
        if (!defined('DONOTCACHEPAGE')) {
            define('DONOTCACHEPAGE', true);
        }
        if (!headers_sent()) {
            nocache_headers();
            header('Cache-Control: ' . self::PRIVATE_CACHE_CONTROL);
        }
    }

    /**
     * 限流：transient 间隔锁 + 小时窗口计数。
     * 返回 true 表示放行；false 表示触发限流。只在评论/点赞尝试时读写，非每请求。
     */
    public static function checkRateLimit($scope, $interval, $hourlyMax)
    {
        $hash = md5(self::ip());
        $interval = max(1, (int) $interval);
        $lockKey = 'hfc_rl_' . $scope . '_' . $hash;
        if (get_transient($lockKey) !== false) {
            return false;
        }
        $hourKey = 'hfc_rlh_' . $scope . '_' . $hash;
        $count = (int) get_transient($hourKey);
        $hourlyMax = max(1, (int) $hourlyMax);
        if ($count >= $hourlyMax) {
            return false;
        }
        set_transient($lockKey, 1, $interval);
        set_transient($hourKey, $count + 1, HOUR_IN_SECONDS);
        return true;
    }

    public static function canUnlock($post_id): bool
    {
        $post = get_post($post_id);
        if (!$post || !self::canReadPost($post)) {
            return false;
        }
        $userId = get_current_user_id();
        if (($userId && (int) $post->post_author === $userId) || current_user_can('edit_post', $post->ID)) {
            return true;
        }

        $owner = self::guestOwner();
        if (!$userId && $owner === '') {
            return false;
        }

        $query = array(
            'post_id' => $post->ID,
            'status' => 'approve',
            'type' => 'comment',
            'number' => 1,
            'fields' => 'ids',
            'no_found_rows' => true,
        );
        if ($userId) {
            $query['user_id'] = $userId;
        } else {
            $query['meta_key'] = self::GUEST_OWNER_META;
            $query['meta_value'] = $owner;
        }

        return (bool) get_comments($query);
    }

    /** Private comments may only be read by their participants and moderators. */
    public static function secretVisible($comment): bool
    {
        $comment = get_comment($comment);
        if (!$comment instanceof WP_Comment) {
            return false;
        }
        $post = get_post($comment->comment_post_ID);
        if (!$post || !self::canReadPost($post)) {
            return false;
        }
        $userId = get_current_user_id();
        if (current_user_can('moderate_comments') || ($userId && (int) $post->post_author === $userId) || self::ownsComment($comment)) {
            return true;
        }

        $parent = (int) $comment->comment_parent ? get_comment($comment->comment_parent) : null;
        return $parent instanceof WP_Comment
            && (int) $parent->comment_post_ID === (int) $comment->comment_post_ID
            && self::ownsComment($parent);
    }

    public static function canReadCommentPost($comment, bool $usePasswordCookie = true): bool
    {
        $comment = get_comment($comment);
        return $comment instanceof WP_Comment && self::canReadPost(get_post($comment->comment_post_ID), $usePasswordCookie);
    }

    private static function canReadPost($post, bool $usePasswordCookie = true): bool
    {
        if (!$post instanceof WP_Post) {
            return false;
        }
        if (!$usePasswordCookie && class_exists('HF_Content_Access')) {
            return HF_Content_Access::isPublic($post);
        }
        if (!is_post_publicly_viewable($post)) {
            if (!$usePasswordCookie) {
                return false;
            }
            $capability = get_post_status($post) === 'private' ? 'read_post' : 'edit_post';
            if (!current_user_can($capability, $post->ID)) {
                return false;
            }
        }
        if ($usePasswordCookie && current_user_can('edit_post', $post->ID)) {
            return true;
        }
        if ((!$usePasswordCookie && $post->post_password !== '') || post_password_required($post)) {
            return false;
        }
        return class_exists('HF_Content_Access')
            ? HF_Content_Access::canRead($post, $usePasswordCookie)
            : !HFC_Action::hasRestrictedCategory($post);
    }

    /**
     * Add privacy and guest ownership before inserting a comment. Keep a body
     * marker as a second privacy check if storing comment metadata fails.
     */
    public static function prepareComment(array $data, bool $useForm = true)
    {
        if (!empty($data['comment_type']) && $data['comment_type'] !== 'comment') {
            return $data;
        }

        $postId = (int) $data['comment_post_ID'];
        $frontend = !$useForm || self::isFrontendSubmission();
        if ($frontend && (!$postId || !self::canReadPost(get_post($postId)))) {
            return new WP_Error('hfc_comment_unavailable', '该文章未开放评论。', 403);
        }
        if ($frontend && !is_user_logged_in()
            && (get_option('comment_registration') || (class_exists('HF_Utils') && HF_Utils::getExpertValue('only_login_comment')))) {
            return new WP_Error('hfc_login_required', '该站点仅允许登录用户评论。', 403);
        }

        $nativePrivate = $useForm && $frontend && !self::$ajaxSubmission
            && isset($_POST['hfc_secret_comment']) && $_POST['hfc_secret_comment'] === '1';
        if ($nativePrivate) {
            $nonce = isset($_POST['hfc_comment_nonce']) && is_string($_POST['hfc_comment_nonce'])
                ? sanitize_text_field(wp_unslash($_POST['hfc_comment_nonce']))
                : '';
            if (!wp_verify_nonce($nonce, 'hfc_comment')) {
                return new WP_Error('hfc_comment_nonce', '安全校验已过期，请刷新页面后重新提交私密评论。', 403);
            }
        }

        $private = self::hasPrivateMarker((string) $data['comment_content'])
            || ($useForm && self::$ajaxPrivate) || $nativePrivate;
        $parentId = (int) ($data['comment_parent'] ?? 0);
        if ($parentId) {
            $parent = get_comment($parentId);
            if (!$parent instanceof WP_Comment || (int) $parent->comment_post_ID !== $postId) {
                return new WP_Error('hfc_invalid_parent', '父评论不存在。', 400);
            }
            if (self::isPrivateComment($parent)) {
                if (!self::secretVisible($parent)) {
                    return new WP_Error('hfc_private_parent', '该评论不可回复。', 403);
                }
                $private = true;
            }
        }

        if ($private) {
            $data['comment_meta'][self::PRIVATE_META] = 1;
            if (!self::hasPrivateMarker((string) $data['comment_content'])) {
                $data['comment_content'] = '[secret]' . $data['comment_content'] . '[/secret]';
            }
        }

        if (empty($data['user_id']) && !is_user_logged_in()) {
            $owner = self::guestOwner(true);
            if ($owner !== '') {
                $data['comment_meta'][self::GUEST_OWNER_META] = $owner;
            }
        }

        return $data;
    }

    public static function isFrontendSubmission(): bool
    {
        return self::$ajaxSubmission || (
            !is_admin() && isset($_POST['comment_post_ID'], $_POST['comment'])
            && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'
        );
    }

    public static function rejectSubmission(WP_Error $error): void
    {
        $status = $error->get_error_data();
        $status = is_int($status) && $status >= 400 && $status <= 599 ? $status : 400;
        if (self::$ajaxSubmission) {
            self::jsonOut(array('code' => $status, 'msg' => wp_strip_all_tags($error->get_error_message())), $status);
        }

        wp_die(esc_html($error->get_error_message()), '', array('response' => $status));
    }

    /** AJAX comments use the same WordPress submission policies as native comments. */
    public static function ajaxComment()
    {
        check_ajax_referer('hfc_comment', 'nonce');
        self::$ajaxSubmission = true;
        self::$ajaxPrivate = isset($_POST['secret']) && $_POST['secret'] === '1';

        $interval = (int) hfc_get_option('comment_interval', 60);
        $hourly = (int) hfc_get_option('comment_hourly', 20);
        if (!self::checkRateLimit('comment', $interval, $hourly)) {
            self::rejectSubmission(new WP_Error('hfc_comment_rate', '评论太频繁了，请稍后再试。', 429));
        }

        $postId = isset($_POST['cid']) && is_scalar($_POST['cid']) ? absint($_POST['cid']) : 0;
        if (!$postId || !self::canReadPost(get_post($postId))) {
            self::rejectSubmission(new WP_Error('hfc_comment_unavailable', '该文章未开放评论。', 403));
        }

        $data = array('comment_post_ID' => $postId);
        foreach (array('parent' => 'comment_parent', 'text' => 'comment', 'author' => 'author', 'email' => 'email', 'url' => 'url') as $source => $target) {
            if (isset($_POST[$source]) && is_string($_POST[$source])) {
                $data[$target] = wp_unslash($_POST[$source]);
            }
        }
        $comment = wp_handle_comment_submission($data);
        if (is_wp_error($comment)) {
            self::rejectSubmission($comment);
        }
        if (!$comment instanceof WP_Comment) {
            self::rejectSubmission(new WP_Error('hfc_comment_save', '评论保存失败。', 500));
        }

        $approved = $comment->comment_approved === '1';
        self::jsonOut(array(
            'code' => 0,
            'msg'  => $approved ? '评论成功' : '评论已提交，等待审核',
            'data' => array(
                'id'       => (int) $comment->comment_ID,
                'status'   => $approved ? 'approved' : 'moderation',
                'author'   => $comment->comment_author,
                'secret'   => self::isPrivateComment($comment),
                'date'     => mysql2date('Y-m-d H:i', $comment->comment_date),
            ),
        ));
    }

    /** 评论点赞端点：transient 去重（每 IP 每评论 24h 一次）+ 限流 */
    public static function likeComment()
    {
        check_ajax_referer('hfc_comment_like', 'nonce');

        $comment_id = isset($_POST['comment_id']) ? absint($_POST['comment_id']) : 0;
        $comment = get_comment($comment_id);
        if (!$comment || $comment->comment_approved !== '1' || !self::canReadCommentPost($comment)
            || (self::isPrivateComment($comment) && !self::secretVisible($comment))) {
            self::jsonOut(array('code' => 404, 'msg' => '评论不存在'), 404);
        }
        if (!self::checkRateLimit('like', 3, 100)) {
            self::jsonOut(array('code' => 429, 'msg' => '操作太频繁了'), 429);
        }
        $dedup = 'hfc_like_' . md5(self::ip() . '|' . $comment_id);
        // 首次点赞沿用原主题的 stars，以后以插件计数为准。
        $count = get_comment_meta($comment_id, '_hfc_like_count', true);
        $count = (int) ($count === '' ? get_comment_meta($comment_id, 'stars', true) : $count);
        if (get_transient($dedup) !== false) {
            self::jsonOut(array('code' => 409, 'msg' => '已经点过赞了', 'data' => array('count' => $count)), 409);
        }
        set_transient($dedup, 1, DAY_IN_SECONDS);
        ++$count;
        update_comment_meta($comment_id, '_hfc_like_count', $count);
        self::jsonOut(array('code' => 0, 'msg' => '点赞成功', 'data' => array('count' => $count)));
    }

    private static function jsonOut($data, $code = 200)
    {
        status_header($code);
        header('Content-Type: application/json; charset=utf-8');
        echo wp_json_encode($data);
        exit;
    }
}
