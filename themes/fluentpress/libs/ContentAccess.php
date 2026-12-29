<?php
/** Access policy shared by templates, comments, search and public feeds. */

if (!defined('ABSPATH')) exit;

final class HF_Content_Access
{
    private const TERM_PASSWORD = '_hf_category_password';
    private const COOKIE_PREFIX = 'hf_category_access_';

    public static function register(): void
    {
        add_action('template_redirect', array(__CLASS__, 'preparePage'), 0);
        add_filter('template_include', array(__CLASS__, 'template'), 99);
        add_filter('the_posts', array(__CLASS__, 'filterPosts'), 20, 2);
        add_action('pre_get_posts', array(__CLASS__, 'restrictRestSearch'));
        add_filter('the_content', array(__CLASS__, 'filterContent'), 4);
        add_filter('get_the_excerpt', array(__CLASS__, 'filterExcerpt'), 99, 2);
        add_filter('comments_open', array(__CLASS__, 'commentsOpen'), 10, 2);
        add_filter('get_comments_number', array(__CLASS__, 'commentCount'), 10, 2);
        add_filter('widget_comments_args', array(__CLASS__, 'markPublicCommentWidget'), 99);
        add_filter('the_comments', array(__CLASS__, 'filterPublicCommentWidget'), 99, 2);
        add_filter('rest_request_before_callbacks', array(__CLASS__, 'guardRestItem'), 10, 3);
        add_filter('rest_prepare_category', array(__CLASS__, 'restCategory'), 10, 2);
        add_filter('oembed_response_data', array(__CLASS__, 'publicEmbed'), PHP_INT_MAX, 2);
        add_filter('category_description', array(__CLASS__, 'publicDescription'), 10, 2);
        add_filter('term_description', array(__CLASS__, 'publicDescription'), 10, 2);
        add_action('admin_init', array(__CLASS__, 'migrateCategoryPasswords'));
        add_action('created_category', array(__CLASS__, 'migrateCategoryPassword'));
        add_action('edited_category', array(__CLASS__, 'migrateCategoryPassword'));
    }

    private static function rule(WP_Term $term): array
    {
        $description = get_term_field('description', $term->term_id, 'category', 'raw');
        $rule = is_string($description) ? json_decode($description, true) : null;
        return is_array($rule) && !empty($rule['lock']) ? $rule : array();
    }

    private static function applies(array $rule, $timestamp): bool
    {
        if (!$rule) {
            return false;
        }
        if ($timestamp === null) {
            return true;
        }
        $start = isset($rule['start']) && is_string($rule['start']) ? strtotime($rule['start']) : false;
        $end = isset($rule['end']) && is_string($rule['end']) ? strtotime($rule['end']) : false;
        return (!$start || $timestamp >= $start) && (!$end || $timestamp <= $end);
    }

    private static function restrictedTerms(WP_Post $post): array
    {
        static $termsByPost = array();
        if (isset($termsByPost[$post->ID])) {
            return $termsByPost[$post->ID];
        }
        $timestamp = get_post_timestamp($post);
        $terms = array();
        foreach (get_the_category($post->ID) as $term) {
            if (self::applies(self::rule($term), $timestamp ?: null)) {
                $terms[] = $term;
            }
        }
        return $termsByPost[$post->ID] = $terms;
    }

    /** Shared counts must never depend on the requesting user's category grants.
     * Match applies() against local post_date in the aggregate query (posts alias p).
     */
    public static function publicStatsCondition(): string
    {
        global $wpdb;
        $terms = get_terms(array('taxonomy' => 'category', 'hide_empty' => false));
        if (is_wp_error($terms)) return ' AND 1=0';
        $blocked = array();
        foreach ($terms as $term) {
            $rule = self::rule($term);
            if (!$rule) continue;
            $match = $wpdb->prepare('tr.term_taxonomy_id = %d', $term->term_taxonomy_id);
            foreach (array('start' => '>=', 'end' => '<=') as $bound => $operator) {
                $stamp = isset($rule[$bound]) && is_string($rule[$bound]) ? strtotime($rule[$bound]) : false;
                if ($stamp) {
                    $match .= $wpdb->prepare(" AND p.post_date {$operator} %s", wp_date('Y-m-d H:i:s', $stamp));
                }
            }
            $blocked[] = '(' . $match . ')';
        }
        if (!$blocked) return '';
        return " AND NOT EXISTS (SELECT 1 FROM {$wpdb->term_relationships} tr
                    WHERE tr.object_id = p.ID AND (" . implode(' OR ', $blocked) . '))';
    }

    public static function isPublic($post): bool
    {
        $post = get_post($post);
        if (!$post) {
            return false;
        }
        if ($post->post_type === 'attachment' && $post->post_parent) {
            return self::isPublic($post->post_parent);
        }
        return is_post_publicly_viewable($post) && $post->post_password === '' && !self::restrictedTerms($post);
    }

    public static function canRead($post, bool $allowUnlock = true): bool
    {
        $post = get_post($post);
        if (!$post) {
            return false;
        }
        if ($post->post_type === 'attachment' && $post->post_parent) {
            return self::canRead($post->post_parent, $allowUnlock);
        }
        if (!is_post_publicly_viewable($post)
            && (!$allowUnlock || !is_user_logged_in() || !current_user_can('read_post', $post->ID))) {
            return false;
        }
        if ($post->post_password !== '' && (!$allowUnlock || post_password_required($post))) {
            return false;
        }
        if (current_user_can('edit_post', $post->ID)) {
            return $allowUnlock || self::isPublic($post);
        }
        foreach (self::restrictedTerms($post) as $term) {
            if (!$allowUnlock || !self::hasGrant($term)) {
                return false;
            }
        }
        return true;
    }

    private static function lockedPage()
    {
        if (is_category()) {
            $term = get_queried_object();
            if ($term instanceof WP_Term && self::rule($term) && !current_user_can('manage_categories') && !self::hasGrant($term)) {
                return $term;
            }
        }
        if (is_singular()) {
            $post = get_queried_object();
            if ($post instanceof WP_Post) {
                $owner = $post->post_type === 'attachment' && $post->post_parent ? get_post($post->post_parent) : $post;
                if ($owner && post_password_required($owner)) {
                    return $owner;
                }
                if ($owner && !current_user_can('edit_post', $owner->ID)) {
                    foreach (self::restrictedTerms($owner) as $term) {
                        if (!self::hasGrant($term)) {
                            return $term;
                        }
                    }
                }
            }
        }
        return null;
    }

    public static function preparePage(): void
    {
        if (is_feed()) {
            return;
        }
        $locked = self::lockedPage();
        $post = is_singular() ? get_queried_object() : null;
        $hasGrant = false;
        foreach (array_keys($_COOKIE) as $cookie) {
            if (strpos($cookie, self::COOKIE_PREFIX) === 0 || strpos($cookie, 'wp-postpass_') === 0
                || strpos($cookie, 'hf_comment_guest_') === 0 || strpos($cookie, 'comment_author_') === 0) {
                $hasGrant = true;
                break;
            }
        }
        if ($locked || $hasGrant || isset($_GET['unapproved']) || isset($_GET['moderation-hash'])
            || is_user_logged_in() || ($post instanceof WP_Post && !self::isPublic($post))
            || (is_category() && get_queried_object() instanceof WP_Term && self::rule(get_queried_object()))) {
            if (!defined('DONOTCACHEPAGE')) {
                define('DONOTCACHEPAGE', true);
            }
            nocache_headers();
            if (!headers_sent()) {
                header('Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0');
            }
        }
        if (!($locked instanceof WP_Term) || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
            || !isset($_POST['hf_category_password'])) {
            return;
        }

        $nonce = isset($_POST['_hf_category_nonce']) && is_string($_POST['_hf_category_nonce'])
            ? wp_unslash($_POST['_hf_category_nonce']) : '';
        $password = is_string($_POST['hf_category_password']) ? wp_unslash($_POST['hf_category_password']) : '';
        $address = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        $key = 'hf_unlock_' . md5($locked->term_id . '|' . $address);
        $attempts = (int) get_transient($key);
        if ($attempts >= 10) {
            status_header(429);
            HF_Lock::setError(__('尝试次数过多，请稍后重试。', 'fluentpress'));
            return;
        }
        if (!wp_verify_nonce($nonce, self::COOKIE_PREFIX . $locked->term_id)) {
            HF_Lock::setError(__('表单已过期，请刷新页面后重试。', 'fluentpress'));
            return;
        }
        set_transient($key, $attempts + 1, 10 * MINUTE_IN_SECONDS);
        $rule = self::rule($locked);
        $stored = (string) get_term_meta($locked->term_id, self::TERM_PASSWORD, true);
        $legacy = isset($rule['password']) && is_scalar($rule['password']) ? (string) $rule['password'] : '';
        $valid = $password !== '' && strlen($password) <= 4096
            && ($legacy !== '' ? hash_equals($legacy, $password) : ($stored !== '' && wp_check_password($password, $stored)));
        if (!$valid) {
            HF_Lock::setError(__('访问密码不正确。', 'fluentpress'));
            return;
        }
        $expires = time() + 6 * HOUR_IN_SECONDS;
        $value = $expires . '.' . self::signature($locked, $expires);
        setcookie(self::COOKIE_PREFIX . $locked->term_id, $value, array(
            'expires' => $expires,
            'path' => COOKIEPATH ?: '/',
            'secure' => is_ssl() || wp_parse_url(home_url(), PHP_URL_SCHEME) === 'https',
            'httponly' => true,
            'samesite' => 'Lax',
        ));
        $target = $post instanceof WP_Post ? get_permalink($post) : get_term_link($locked);
        wp_safe_redirect(is_wp_error($target) ? home_url('/') : $target, 303);
        exit;
    }

    private static function signature(WP_Term $term, int $expires): string
    {
        $rule = self::rule($term);
        $legacy = isset($rule['password']) && is_scalar($rule['password']) ? (string) $rule['password'] : '';
        $key = $legacy !== '' ? $legacy : (string) get_term_meta($term->term_id, self::TERM_PASSWORD, true);
        return hash_hmac('sha256', $term->term_id . '|' . $expires . '|' . $key, wp_salt('auth'));
    }

    private static function hasGrant(WP_Term $term): bool
    {
        $cookie = $_COOKIE[self::COOKIE_PREFIX . $term->term_id] ?? '';
        if (!is_string($cookie) || !preg_match('/^(\d{1,12})\.([a-f0-9]{64})$/D', $cookie, $parts)) {
            return false;
        }
        $expires = (int) $parts[1];
        return $expires > time() && $expires <= time() + 6 * HOUR_IN_SECONDS
            && hash_equals(self::signature($term, $expires), $parts[2]);
    }

    public static function template($template)
    {
        return !is_feed() && self::lockedPage() ? HF_THEME_DIR . 'protected.php' : $template;
    }

    public static function renderLock(): void
    {
        HF_Lock::render(self::lockedPage());
    }

    public static function filterPosts(array $posts, WP_Query $query): array
    {
        if (is_admin() || ($query->is_main_query() && $query->is_singular() && !$query->is_feed())) {
            return $posts;
        }
        $allowUnlock = !$query->is_feed() && !(defined('REST_REQUEST') && REST_REQUEST);
        return array_values(array_filter($posts, static function ($post) use ($allowUnlock) {
            if (!$post instanceof WP_Post) {
                return true;
            }
            if ($post->post_password !== '' && !self::restrictedTerms($post) && $post->post_type !== 'attachment') {
                // Keep WordPress's usual protected listing with a title and empty excerpt.
                return is_post_publicly_viewable($post) && $allowUnlock;
            }
            return self::canRead($post, $allowUnlock);
        }));
    }

    public static function guardRestItem($response, $handler, WP_REST_Request $request)
    {
        if ($response !== null || !in_array($request->get_method(), array('GET', 'HEAD'), true)) {
            return $response;
        }
        $id = $request->get_url_params()['id'] ?? 0;
        if ($id && ($post = get_post($id)) && function_exists('rest_get_route_for_post')) {
            $route = rest_get_route_for_post($post);
            if ($route && untrailingslashit($request->get_route()) === $route
                && !current_user_can('edit_post', $post->ID) && !self::isPublic($post)) {
                return new WP_Error('rest_post_invalid_id', __('内容不存在或不可访问。', 'fluentpress'), array('status' => 404));
            }
        }
        return $response;
    }

    public static function publicEmbed($data, WP_Post $post)
    {
        return self::isPublic($post) ? $data : false;
    }

    public static function restrictRestSearch(WP_Query $query): void
    {
        if (!defined('REST_REQUEST') || !REST_REQUEST || !$query->is_search() || !$query->get('s')) {
            return;
        }

        // WordPress stores protected blocks in post_content, so it is not a public search field.
        $query->set('search_columns', array('post_title'));
        if (version_compare(get_bloginfo('version'), '6.2', '<')) {
            // The older query API can safely match an exact title.
            $query->set('title', $query->get('s'));
            $query->set('s', '');
            if (!is_user_logged_in()) {
                $query->set('has_password', false);
            }
        }
    }

    public static function commentsOpen($open, $postId): bool
    {
        if (!$open || is_admin() && !wp_doing_ajax()) {
            return (bool) $open;
        }
        return HF_CommentContent::usesNativeComments()
            && self::canRead($postId)
            && (is_user_logged_in() || !HF_Utils::getExpertValue('only_login_comment'));
    }

    public static function commentCount($count, $postId)
    {
        return is_admin() || self::canRead($postId) ? $count : 0;
    }

    public static function markPublicCommentWidget(array $args): array
    {
        $args['hf_public_comment_widget'] = true;
        return $args;
    }

    public static function filterPublicCommentWidget(array $comments, WP_Comment_Query $query): array
    {
        if (empty($query->query_vars['hf_public_comment_widget'])) {
            return $comments;
        }
        return array_values(array_filter($comments, static function (WP_Comment $comment): bool {
            return self::isPublic($comment->comment_post_ID) && !HF_CommentContent::isPrivate($comment);
        }));
    }

    public static function publicDescription($description, $termId = 0)
    {
        $raw = is_string($description) ? json_decode(html_entity_decode(wp_strip_all_tags($description), ENT_QUOTES, 'UTF-8'), true) : null;
        return is_array($raw) && array_key_exists('lock', $raw) ? '' : $description;
    }

    public static function restCategory($response, WP_Term $term)
    {
        $data = $response->get_data();
        if (isset($data['description'])) {
            $data['description'] = self::publicDescription($term->description);
            $response->set_data($data);
        }
        return $response;
    }

    public static function migrateCategoryPasswords(): void
    {
        if (!current_user_can('manage_categories') || get_option('hf_category_password_schema') === '1') {
            return;
        }
        $terms = get_terms(array('taxonomy' => 'category', 'fields' => 'ids', 'hide_empty' => false));
        if (is_wp_error($terms)) {
            return;
        }
        foreach ($terms as $id) {
            if (!self::migrateCategoryPassword($id)) {
                return;
            }
        }
        update_option('hf_category_password_schema', '1', false);
    }

    public static function migrateCategoryPassword($termId): bool
    {
        $term = get_term($termId, 'category');
        if (!$term instanceof WP_Term) {
            return false;
        }
        $rule = self::rule($term);
        if (!isset($rule['password']) || !is_scalar($rule['password'])) {
            return true;
        }
        $password = (string) $rule['password'];
        if ($password !== '' && update_term_meta($termId, self::TERM_PASSWORD, wp_hash_password($password)) === false) {
            return false;
        }
        unset($rule['password']);
        $updated = wp_update_term($termId, 'category', array('description' => wp_slash(wp_json_encode($rule, JSON_UNESCAPED_UNICODE))));
        return !is_wp_error($updated);
    }

    public static function filterExcerpt($excerpt, $post): string
    {
        return self::canRead($post) ? self::stripRestrictedBlocks($excerpt) : '';
    }

    public static function filterContent($content): string
    {
        if (is_admin() && !wp_doing_ajax()) {
            return (string) $content;
        }
        $post = get_post();
        if (!$post) {
            return self::stripRestrictedBlocks($content);
        }
        if (!self::canRead($post)) {
            return '';
        }
        if (!is_singular() || is_feed() || (defined('REST_REQUEST') && REST_REQUEST)) {
            return self::stripRestrictedBlocks($content);
        }
        return self::renderRestrictedBlocks($content, $post);
    }

    public static function stripRestrictedBlocks($content): string
    {
        return self::restrictBlocks((string) $content, array(), false);
    }

    public static function renderRestrictedBlocks($content, WP_Post $post): string
    {
        $canUnlock = class_exists('HFC_Comment_Handler')
            ? HFC_Comment_Handler::canUnlock($post->ID) : current_user_can('edit_post', $post->ID);
        return self::restrictBlocks((string) $content, array(
            'login' => is_user_logged_in(),
            'hide' => $canUnlock,
            'secret' => $canUnlock,
        ), true);
    }

    private static function restrictBlocks(string $content, array $allowed, bool $notice): string
    {
        if (!preg_match_all('/(?<!\[)\[(\/?)(login|hide|secret)(?:[ \t]+[^\[\]\r\n]*)?\](?!\])/i', $content, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            return $content;
        }
        $stack = array();
        $visible = true;
        $out = '';
        $offset = 0;
        foreach ($matches as $match) {
            [$tag, $start] = $match[0];
            $name = strtolower($match[2][0]);
            if ($visible) {
                $out .= substr($content, $offset, $start - $offset);
            }
            if ($match[1][0] === '/') {
                if ($stack && end($stack)[0] === $name) {
                    [, $visible] = array_pop($stack);
                }
            } else {
                $stack[] = array($name, $visible);
                if ($visible && empty($allowed[$name])) {
                    if ($notice) {
                        $label = $name === 'login' ? __('请登录后查看此部分。', 'fluentpress')
                            : __('此部分仅对获得访问权限的用户开放。', 'fluentpress');
                        $out .= '<div class="hideContent hf-locked">' . esc_html($label) . '</div>';
                    }
                    $visible = false;
                }
            }
            $offset = $start + strlen($tag);
        }
        return $visible ? $out . substr($content, $offset) : $out;
    }
}

HF_Content_Access::register();
