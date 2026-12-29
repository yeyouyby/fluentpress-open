<?php
/** The reader account links use WordPress authentication and its provider hooks. */

if (!defined('ABSPATH')) exit;

final class HF_Account
{
    private const QUERY_KEYS = array(
        'p', 'page_id', 'name', 'pagename', 'post_type', 'attachment', 'attachment_id',
        'cat', 'category_name', 'tag', 'author', 'author_name', 'year', 'monthnum', 'day',
        'm', 's', 'page', 'paged', 'cpage',
    );

    public static function returnUrl(): string
    {
        $request = $_SERVER['REQUEST_URI'] ?? '';
        return self::localReturn(is_string($request) ? $request : '', home_url('/'));
    }

    public static function localReturn(string $request, string $home): string
    {
        $parts = wp_parse_url($request);
        $base = wp_parse_url($home);
        if (strlen($request) > 2048 || !$parts || empty($parts['path']) || empty($base['host'])
            || isset($parts['scheme']) || isset($parts['host']) || $parts['path'][0] !== '/') {
            return $home;
        }

        $path = $parts['path'];
        $decoded = rawurldecode($path);
        $rootPath = trailingslashit($base['path'] ?? '/');
        if (preg_match('/[\\x00-\\x20\\x7f]/', $decoded) || strpos($decoded, '\\') !== false
            || strpos($decoded, '//') === 0 || preg_match('#/(?:\\.|\\.\\.)(?:/|$)#', $decoded)
            || ($decoded !== untrailingslashit($rootPath) && strpos($decoded, $rootPath) !== 0)) {
            return $home;
        }

        $query = array();
        wp_parse_str($parts['query'] ?? '', $query);
        $query = array_intersect_key(array_filter($query, 'is_string'), array_flip(self::QUERY_KEYS));
        $origin = ($base['scheme'] ?? 'https') . '://' . $base['host'] . (isset($base['port']) ? ':' . $base['port'] : '');
        $target = $origin . $path;
        if ($query) {
            $target .= '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        }
        return wp_validate_redirect($target, $home);
    }

    public static function menu(): void
    {
        $user = wp_get_current_user();
        $return = self::returnUrl();
        if (!$user->exists()) {
            ?>
            <li class="hf-account" id="easyLogin">
                <a class="hf-account__trigger hf-account__login" href="<?php echo esc_url(wp_login_url($return)); ?>">
                    <?php echo hf_icon('login'); ?>
                    <span class="hf-account__name"><?php esc_html_e('登录', 'fluentpress'); ?></span>
                </a>
            </li>
            <?php
            return;
        }

        $label = $user->display_name ?: __('账号', 'fluentpress');
        ?>
        <li class="hf-account" id="easyLogin">
            <details class="hf-account__details">
                <summary class="hf-account__trigger" aria-label="<?php esc_attr_e('账号选项', 'fluentpress'); ?>">
                    <?php echo hf_icon('user'); ?>
                    <span class="hf-account__name"><?php echo esc_html($label); ?></span>
                    <?php echo hf_icon('chevron-down', array('class' => 'hf-account__chevron')); ?>
                </summary>
                <div class="hf-account__panel hf-acrylic">
                    <p class="hf-account__title"><?php echo esc_html($label); ?></p>
                    <ul class="hf-account__links">
                        <?php self::link(get_edit_profile_url($user->ID), 'user', __('个人资料', 'fluentpress')); ?>
                        <?php if (current_user_can('edit_posts')) self::link(admin_url('post-new.php'), 'edit', __('新建文章', 'fluentpress')); ?>
                        <?php if (current_user_can('moderate_comments')) self::link(admin_url('edit-comments.php'), 'comments', __('评论管理', 'fluentpress')); ?>
                        <?php if (current_user_can('manage_options')) self::link(admin_url(), 'settings', __('后台管理', 'fluentpress')); ?>
                        <?php self::link(wp_logout_url($return), 'logout', __('退出登录', 'fluentpress')); ?>
                    </ul>
                </div>
            </details>
        </li>
        <?php
    }

    private static function link(string $url, string $icon, string $label): void
    {
        printf('<li><a class="hf-account__link" href="%s">%s<span>%s</span></a></li>',
            esc_url($url), hf_icon($icon), esc_html($label));
    }

    public static function enqueue(): void
    {
        wp_enqueue_style('hf-account', HF_THEME_URL . 'assets/css/account.css', array(), HF_Enqueue::ver('assets/css/account.css'));
        if (!doing_action('login_enqueue_scripts')) {
            wp_enqueue_script('hf-account', HF_THEME_URL . 'assets/js/account.js', array(), HF_Enqueue::ver('assets/js/account.js'), true);
        }
    }
}

add_action('wp_enqueue_scripts', array('HF_Account', 'enqueue'));
add_action('login_enqueue_scripts', array('HF_Account', 'enqueue'));

// The generic profile screen initializes the password twice, including after
// the strength library loads. Keep the original form and all server-side hooks.
add_action('login_enqueue_scripts', static function () {
    if (!in_array($GLOBALS['action'] ?? '', array('rp', 'resetpass'), true)
        || !wp_script_is('user-profile', 'enqueued')) {
        return;
    }
    wp_dequeue_script('user-profile');
    wp_enqueue_script('hf-reset-password', HF_THEME_URL . 'assets/js/reset-password.js',
        array('password-strength-meter', 'wp-util', 'wp-i18n'), HF_Enqueue::ver('assets/js/reset-password.js'), true);
    wp_localize_script('hf-reset-password', 'hfResetLabels', array(
        'show' => __('Show password'),
        'hide' => __('Hide password'),
        'caps' => __('Caps lock is on.'),
        'failed' => __('生成失败，请重试或自行输入新密码。', 'fluentpress'),
    ));
}, 20);

add_action('login_enqueue_scripts', static function () {
    if (!empty($GLOBALS['interim_login'])) return;
    wp_enqueue_style('hf-night-access', HF_THEME_URL . 'assets/css/night-access.css', array('hf-account'), HF_Enqueue::ver('assets/css/night-access.css'));
    $imageId = (int) mget('loginBackground', 0);
    $src = $imageId && wp_attachment_is_image($imageId) ? wp_get_attachment_image_url($imageId, 'full') : '';
    if (!$src) {
        $covers = HF_Media_Folders::covers();
        $src = $covers[0]['src'] ?? '';
        foreach ($covers as $cover) {
            if (str_contains($cover['src'], '/reading-desk.webp?')) $src = $cover['src'];
        }
    }
    if ($src && HF_Utils::validAssetUrl($src)) {
        $cssUrl = wp_json_encode(esc_url_raw($src), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG);
        wp_add_inline_style('hf-night-access', 'body.login{--hf-login-background:url(' . $cssUrl . ')}');
    }
    add_filter('login_headerurl', static fn() => home_url('/'));
    add_filter('login_headertext', static function () {
        $icon = get_site_icon_url(192);
        $image = $icon ? sprintf('<img src="%s" width="48" height="48" alt="">', esc_url($icon)) : '';
        return $image . '<span>' . esc_html(get_bloginfo('name')) . '</span>';
    });
    add_filter('login_message', static function ($message) {
        $titles = array(
            'login' => __('欢迎回来', 'fluentpress'),
            'register' => __('创建账号', 'fluentpress'),
            'lostpassword' => __('找回密码', 'fluentpress'),
            'retrievepassword' => __('找回密码', 'fluentpress'),
            'resetpass' => __('重设密码', 'fluentpress'),
            'rp' => __('重设密码', 'fluentpress'),
            'fp_resend' => __('重新发送验证邮件', 'fluentpress'),
        );
        $action = $GLOBALS['action'] ?? '';
        if (!is_string($action) || !isset($titles[$action])) return $message;
        return '<h2 class="hf-access-title">' . esc_html($titles[$action]) . '</h2>' . $message;
    }, 99);
});
