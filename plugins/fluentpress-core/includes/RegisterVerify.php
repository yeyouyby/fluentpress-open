<?php
/**
 * 公开注册通过人机验证后建立待验证账号。用 WordPress 的一次性密码链接
 * 同时验证邮箱和设置首次密码。旧版验证链接在原有效期内仍可使用。
 */

if (!defined('ABSPATH')) exit;

class HFC_Register_Verify
{
    const META_PENDING = 'fp_mail_pending';
    const META_TOKEN = 'fp_mail_token_hash';
    const META_EXPIRE = 'fp_mail_token_expire';
    const META_SENT = 'fp_mail_last_sent';
    const RESEND_GAP = 120;
    const RESEND_HOURLY = 5;
    const QUERY = 'fp_activate';
    const RESEND_ACTION = 'fp_resend';
    const REGISTRATION_RECEIVED = 'fp_registration_received';

    // Only retain hashes for the duration of the request, never the emailed key.
    private static $delivery = null;

    public static function register(): void
    {
        add_filter('registration_errors', array(__CLASS__, 'gateRegistration'), PHP_INT_MAX);
        add_filter('registration_redirect', array(__CLASS__, 'registrationRedirect'), 10, 2);
        add_action('user_register', array(__CLASS__, 'onUserRegister'), 10, 1);
        add_filter('wp_send_new_user_notification_to_user', array(__CLASS__, 'allowWelcomeMail'), 10, 2);
        add_filter('send_retrieve_password_email', array(__CLASS__, 'reserveDelivery'), PHP_INT_MAX, 3);
        add_filter('retrieve_password_notification_email', array(__CLASS__, 'passwordMail'), 10, 4);
        add_filter('pre_wp_mail', array(__CLASS__, 'mailTransport'), PHP_INT_MAX, 2);
        add_action('wp_mail_failed', array(__CLASS__, 'mailFailed'));
        add_action('wp_mail_succeeded', array(__CLASS__, 'mailSent'));
        add_action('after_password_reset', array(__CLASS__, 'completeRegistration'), 5, 1);
        add_action('lostpassword_form', array(__CLASS__, 'resetHint'));
        add_filter('authenticate', array(__CLASS__, 'blockPending'), PHP_INT_MAX, 1);
        add_filter('send_auth_cookies', array(__CLASS__, 'blockPendingCookies'), PHP_INT_MAX, 4);
        add_filter('determine_current_user', array(__CLASS__, 'blockPendingSession'), PHP_INT_MAX, 1);
        add_action('init', array(__CLASS__, 'handleActivation'));
        add_action('register_form', array(__CLASS__, 'renderWidget'), 10, 0);
        add_action('login_enqueue_scripts', array(__CLASS__, 'enqueueWidget'));
        add_action('wp_ajax_nopriv_fp_resend_activation', array(__CLASS__, 'ajaxResend'));
        add_action('wp_ajax_fp_resend_activation', array(__CLASS__, 'ajaxResend'));
        add_filter('wp_login_errors', array(__CLASS__, 'loginErrors'), 10, 2);
        add_action('login_form', array(__CLASS__, 'renderResendLink'));
        add_action('login_form_' . self::RESEND_ACTION, array(__CLASS__, 'renderResendPage'));
    }

    // A fresh site keeps its WordPress registration policy. Once the site
    // starts configuring verification, partial configuration stays closed.
    public static function verificationRequested(): bool
    {
        return HFC_Account_Providers::settings()['captcha'] !== 'auto'
            || defined('FP_TURNSTILE_SITEKEY') || defined('FP_TURNSTILE_SECRET')
            || HFC_Turnstile::sitekey() !== '' || defined('FP_CLOUDMAIL_EMAIL')
            || defined('FP_CLOUDMAIL_PASSWORD') || (defined('FP_REQUIRE_VERIFICATION') && FP_REQUIRE_VERIFICATION);
    }

    public static function enabled(): bool
    {
        $captcha = HFC_Account_Providers::challenge();
        return $captcha::enabled() && HFC_Account_Providers::mailReady();
    }

    /* ---------------- 注册闸门 ---------------- */

    public static function gateRegistration(WP_Error $errors): WP_Error
    {
        if (!self::verificationRequested()) return $errors;
        if (!self::enabled() || get_option('default_role') !== 'subscriber') {
            return new WP_Error('fp_verify_unavailable', __('注册验证服务尚未就绪，请稍后再试。', 'fluentpress-core'));
        }
        $captcha = HFC_Account_Providers::challenge();
        $token = $captcha::tokenFromRequest();
        if ($token === '' || !$captcha::verify($token, HFC_Turnstile::clientIp())) {
            return new WP_Error('fp_captcha_failed', __('人机校验未通过，请重试。', 'fluentpress-core'));
        }

        if (array_intersect(array('username_exists', 'email_exists'), $errors->get_error_codes())) {
            $errors->remove('username_exists');
            $errors->remove('email_exists');
            if (!$errors->has_errors()) {
                return new WP_Error(self::REGISTRATION_RECEIVED, self::registrationMessage());
            }
        }
        return $errors;
    }

    public static function registrationRedirect($location, $errors)
    {
        if (!$errors instanceof WP_Error || $errors->get_error_codes() !== array(self::REGISTRATION_RECEIVED)) {
            return $location;
        }
        // Match the normal wp-login.php success destination without creating an account.
        $redirect = isset($_POST['redirect_to']) && is_string($_POST['redirect_to']) ? wp_unslash($_POST['redirect_to']) : '';
        wp_safe_redirect($redirect === '' ? 'wp-login.php?checkemail=registered' : $redirect);
        exit;
    }

    private static function registrationMessage(): string
    {
        return __('已收到注册请求。新账号请打开邮件中的链接，设置密码后即可登录。', 'fluentpress-core')
            . ' ' . self::mailHelp(true);
    }

    /* ---------------- 建号后发信 ---------------- */

    public static function onUserRegister($userId): void
    {
        if (!self::verificationRequested()) return;
        $user = get_userdata($userId);
        if (!$user || !is_email($user->user_email)) {
            return;
        }
        // 管理员在后台建号不需要邮箱验证
        if (is_admin() && current_user_can('create_users')) {
            return;
        }
        update_user_meta($userId, self::META_PENDING, 1);
        // WordPress 6.0 predates wp_send_new_user_notification_to_user.
        if (version_compare(get_bloginfo('version'), '6.1', '<') && remove_action('register_new_user', 'wp_send_new_user_notifications')) {
            add_action('register_new_user', static function ($id) use ($userId) {
                wp_send_new_user_notifications($id, (int) $id === (int) $userId ? 'admin' : 'both');
            });
        }
        self::issueAndSend($user);
    }

    public static function allowWelcomeMail($send, $user): bool
    {
        // A second WordPress welcome email would invalidate the first link.
        return (bool) $send && !self::isPending((int) $user->ID);
    }

    private static function issueAndSend(WP_User $user): void
    {
        $result = retrieve_password($user->user_email);
        if (is_wp_error($result)) {
            // Keep anonymous responses neutral. Never log the recipient, URL or SMTP details.
            error_log('FluentPress: account email failed (' . sanitize_key($result->get_error_code()) . ')');
        }
    }

    public static function reserveDelivery($send, $login, $user): bool
    {
        if (!$send || !($user instanceof WP_User)) return (bool) $send;
        global $wpdb;
        $id = (int) $user->ID;
        $name = 'fp_reset_lock_' . $id;
        $now = time();
        // Serialize requests while WordPress generates a key and SMTP is in flight.
        // The unique option_name index also covers two simultaneous PHP workers.
        $wpdb->query($wpdb->prepare(
            "DELETE FROM $wpdb->options WHERE option_name = %s AND CAST(option_value AS UNSIGNED) < %d",
            $name, $now - self::RESEND_GAP
        ));
        $locked = $wpdb->query($wpdb->prepare(
            "INSERT IGNORE INTO $wpdb->options (option_name, option_value, autoload) VALUES (%s, %d, 'no')",
            $name, $now
        ));
        if ($locked === false) return true; // Keep the native recovery path on a database error.
        if (!$locked) return false;
        $unlock = static function () use ($wpdb, $name, $now) {
            $wpdb->delete($wpdb->options, array('option_name' => $name, 'option_value' => (string) $now));
        };
        $previous = (string) $wpdb->get_var($wpdb->prepare(
            "SELECT user_activation_key FROM $wpdb->users WHERE ID = %d", $id
        ));
        // Core stores the issuance timestamp alongside the hash. Password changes
        // and successful logins clear the key, so a fresh reset is then allowed.
        if (preg_match('/^([0-9]+):/', $previous, $m) && $now - (int) $m[1] < self::RESEND_GAP) {
            $unlock();
            return false;
        }
        self::$delivery = array('id' => $id, 'previous' => $previous, 'unlock' => $unlock);
        add_action('shutdown', $unlock);
        return true;
    }

    public static function passwordMail($mail, $key, $login, $user)
    {
        if (!is_array($mail) || !($user instanceof WP_User)) return $mail;
        $pending = self::isPending((int) $user->ID);
        $site = wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES);
        $link = network_site_url('wp-login.php?login=' . rawurlencode($login) . '&key=' . rawurlencode($key) . '&action=rp', 'login');
        $mail['subject'] = '[' . $site . '] ' . ($pending
            ? __('验证邮箱并设置密码', 'fluentpress-core') : __('重置密码', 'fluentpress-core'));
        $intro = $pending
            ? __('请打开下面的链接并设置密码，保存后将同时完成邮箱验证。', 'fluentpress-core')
            : __('请打开下面的链接，为你的账号设置新密码。', 'fluentpress-core');
        $mail['message'] = sprintf(__('用户名：%s', 'fluentpress-core'), $login) . "\r\n\r\n"
            . $intro . "\r\n\r\n" . $link . "\r\n\r\n"
            . __('请使用最新邮件中的完整链接，在同一浏览器内完成操作。密码设置成功后，链接即失效。', 'fluentpress-core')
            . "\r\n" . __('如果这不是你的操作，请忽略此邮件。请勿转发此链接。', 'fluentpress-core');
        if ((self::$delivery['id'] ?? 0) === (int) $user->ID) {
            $current = check_password_reset_key($key, $login);
            if ($current instanceof WP_User && (int) $current->ID === (int) $user->ID) {
                self::$delivery['issued'] = $current->user_activation_key;
                self::$delivery['digest'] = hash('sha256', $mail['message']);
                self::$delivery['pending'] = $pending;
            }
        }
        return $mail;
    }

    private static function matchesMail($mail): bool
    {
        return isset(self::$delivery['digest'], $mail['message']) && is_string($mail['message'])
            && hash_equals(self::$delivery['digest'], hash('sha256', $mail['message']));
    }

    public static function mailTransport($handled, $mail)
    {
        if (!self::matchesMail($mail)) return $handled;
        // Other wp_mail hooks may already have handled this message. Never send twice.
        if ($handled === null && HFC_Account_Providers::transport(self::$delivery['pending']) === 'cloudmail') {
            $text = $mail['message'];
            $to = $mail['to'] ?? null;
            if (is_array($to) && count($to) === 1) $to = reset($to);
            $handled = is_string($to) && HFC_CloudMail::send($to, $mail['subject'], make_clickable(nl2br(esc_html($text))), $text) === true;
        }
        if ($handled !== null) self::finishDelivery((bool) $handled);
        return $handled;
    }

    public static function mailFailed($error): void
    {
        if (self::matchesMail($error->get_error_data())) self::finishDelivery(false);
    }

    public static function mailSent($mail): void
    {
        if (self::matchesMail($mail)) self::finishDelivery(true);
    }

    private static function finishDelivery(bool $success): void
    {
        global $wpdb;
        $delivery = self::$delivery;
        self::$delivery = null;
        if (!$success) {
            // A failed send must not revoke the last usable link. Never overwrite
            // a concurrent login, a changed password, or a newer key.
            $wpdb->update($wpdb->users, array('user_activation_key' => $delivery['previous']),
                array('ID' => $delivery['id'], 'user_activation_key' => $delivery['issued']));
            clean_user_cache($delivery['id']);
        }
        remove_action('shutdown', $delivery['unlock']);
        $delivery['unlock']();
    }

    public static function completeRegistration($user): void
    {
        if (!($user instanceof WP_User) || !self::isPending((int) $user->ID)) return;
        WP_Session_Tokens::get_instance($user->ID)->destroy_all();
        foreach (array(self::META_TOKEN, self::META_EXPIRE, self::META_SENT, self::META_PENDING) as $meta) {
            delete_user_meta($user->ID, $meta);
        }
    }

    /* ---------------- 兼容旧版验证邮件 ---------------- */

    public static function handleActivation(): void
    {
        if (!isset($_GET[self::QUERY]) || !is_string($_GET[self::QUERY])) {
            return;
        }
        $raw = wp_unslash($_GET[self::QUERY]);
        if (!preg_match('/\A[a-f0-9]{64}\z/', $raw)) {
            self::redirectResult('bad');
        }
        $hash = hash('sha256', $raw);
        $users = get_users(array(
            'meta_key' => self::META_TOKEN,
            'meta_value' => $hash,
            'number' => 1,
            'fields' => array('ID'),
        ));
        if (!$users) {
            self::redirectResult('bad');
        }
        $userId = (int) $users[0]->ID;
        $expire = (int) get_user_meta($userId, self::META_EXPIRE, true);
        if ($expire < time()) {
            self::redirectResult('expired');
        }
        if (!delete_user_meta($userId, self::META_TOKEN, $hash)) {
            self::redirectResult('bad');
        }
        WP_Session_Tokens::get_instance($userId)->destroy_all();
        delete_user_meta($userId, self::META_PENDING);
        delete_user_meta($userId, self::META_EXPIRE);
        self::redirectResult('ok');
    }

    private static function redirectResult(string $state): void
    {
        nocache_headers();
        header('Referrer-Policy: no-referrer');
        wp_safe_redirect(add_query_arg('fp_activated', $state, site_url('wp-login.php', 'login')));
        exit;
    }

    private static function mailHelp(bool $registration): string
    {
        $retry = $registration && self::enabled() ? self::resendUrl() : wp_lostpassword_url();
        return __('请检查收件箱和垃圾邮件。2 分钟内重复请求不会再次发送，请使用最新邮件中的链接。', 'fluentpress-core')
            . ' <a href="' . esc_url($retry) . '">' . esc_html__('重新申请', 'fluentpress-core') . '</a> · '
            . '<a href="' . esc_url(wp_login_url()) . '">' . esc_html__('返回登录', 'fluentpress-core') . '</a>';
    }

    public static function resetHint(): void
    {
        if (isset($_GET['error']) && in_array($_GET['error'], array('invalidkey', 'expiredkey'), true)) {
            echo '<p>' . esc_html__('请从最新一封邮件打开完整链接，并允许本站使用 Cookie。若已成功修改密码，请直接登录。', 'fluentpress-core') . '</p>';
        } else {
            echo '<p>' . esc_html__('提交一次即可。2 分钟内重复申请不会替换已发送的链接。', 'fluentpress-core') . '</p>';
        }
    }

    public static function loginErrors($errors, $redirect_to)
    {
        if (in_array('confirm', $errors->get_error_codes(), true)) {
            $errors->remove('confirm');
            $errors->add('confirm', self::mailHelp(false), 'message');
        }
        if (self::verificationRequested() && in_array('registered', $errors->get_error_codes(), true)) {
            $errors->remove('registered');
            $errors->add('registered', self::registrationMessage(), 'message');
        }
        if (!isset($_GET['fp_activated']) || !is_string($_GET['fp_activated'])) {
            return $errors;
        }
        $state = sanitize_key(wp_unslash($_GET['fp_activated']));
        if ($state === 'ok') {
            $errors->add('fp_activated_ok', __('邮箱已验证。如尚未设置密码，请使用下方的“忘记密码”申请设置链接。', 'fluentpress-core'), 'message');
        } elseif ($state === 'expired') {
            $errors->add('fp_activated_expired', __('验证链接已过期，请重新发送验证邮件。', 'fluentpress-core'));
        } else {
            $errors->add('fp_activated_bad', __('验证链接无效。', 'fluentpress-core'));
        }
        return $errors;
    }

    /* ---------------- 登录拦截 ---------------- */

    public static function blockPending($user)
    {
        if (!($user instanceof WP_User)) {
            return $user;
        }
        if (!self::isPending($user->ID)) {
            return $user;
        }
        return new WP_Error(
            'fp_mail_pending',
            __('请先通过邮箱中的链接设置密码并完成验证。', 'fluentpress-core')
        );
    }

    /** Preserve local activation for ordinary logins and provider-created sessions. */
    public static function blockPendingCookies($send, $expire, $expiration, $userId): bool
    {
        return (bool) $send && !self::isPending((int) $userId);
    }

    public static function blockPendingSession($userId)
    {
        return self::isPending((int) $userId) ? 0 : $userId;
    }

    private static function isPending(int $userId): bool
    {
        return $userId > 0 && (int) get_user_meta($userId, self::META_PENDING, true) === 1;
    }

    public static function ajaxResend(): void
    {
        check_ajax_referer(self::RESEND_ACTION, 'nonce');
        $result = self::resend();
        if (is_wp_error($result)) {
            wp_send_json_error(array('msg' => $result->get_error_message()), (int) $result->get_error_data());
        }
        wp_send_json_success(array('msg' => $result));
    }

    private static function resend()
    {
        if (!self::enabled()) {
            return new WP_Error('fp_resend_unavailable', __('服务尚未就绪。', 'fluentpress-core'), 503);
        }
        $captcha = HFC_Account_Providers::challenge();
        $token = $captcha::tokenFromRequest();
        if ($token === '' || !$captcha::verify($token, HFC_Turnstile::clientIp(), self::RESEND_ACTION)) {
            return new WP_Error('fp_resend_challenge', __('人机校验未通过，请重试。', 'fluentpress-core'), 403);
        }
        $email = isset($_POST['email']) && is_string($_POST['email']) ? sanitize_email(wp_unslash($_POST['email'])) : '';
        if (!is_email($email)) {
            return new WP_Error('fp_resend_email', __('邮箱格式不正确。', 'fluentpress-core'), 400);
        }

        $ipKey = 'fp_resend_ip_' . md5(HFC_Turnstile::clientIp());
        $hits = (int) get_transient($ipKey);
        if ($hits >= self::RESEND_HOURLY) {
            return new WP_Error('fp_resend_limit', __('操作过于频繁，请稍后再试。', 'fluentpress-core'), 429);
        }
        set_transient($ipKey, $hits + 1, HOUR_IN_SECONDS);

        $generic = __('如果该邮箱有待验证账号，请检查收件箱和垃圾邮件。2 分钟内不会重复发送。', 'fluentpress-core');
        $user = get_user_by('email', $email);
        if ($user && self::isPending($user->ID)) {
            self::issueAndSend($user);
        }
        return $generic;
    }

    public static function enqueueWidget(): void
    {
        if (did_action('login_form_register') || did_action('login_form_lostpassword')
            || did_action('login_form_retrievepassword') || did_action('login_form_' . self::RESEND_ACTION)) {
            wp_enqueue_script('hfc-account-mail', HFC_CORE_URL . 'assets/js/account-mail.js', array(), HFC_CORE_VERSION, true);
        }
        if (self::enabled() && (did_action('login_form_register') || did_action('login_form_' . self::RESEND_ACTION))) {
            $captcha = HFC_Account_Providers::challenge();
            wp_enqueue_script($captcha === HFC_HCaptcha::class ? 'fp-hcaptcha' : 'fp-turnstile', $captcha::scriptUrl(), array(), null, array('strategy' => 'defer'));
        }
    }

    public static function renderWidget(string $action = 'fp_register'): void
    {
        if (self::enabled()) {
            if ($action === 'fp_register') {
                echo '<p>' . esc_html__('注册后请查收邮件，通过同一个链接验证邮箱并设置密码。', 'fluentpress-core') . '</p>';
            }
            $captcha = HFC_Account_Providers::challenge();
            $captcha::widget($action);
        }
    }

    public static function renderResendLink(): void
    {
        if (self::enabled()) {
            printf('<p class="fp-resend-link"><a href="%s">%s</a></p>', esc_url(self::resendUrl()),
                esc_html__('重新发送验证邮件', 'fluentpress-core'));
        }
    }

    private static function resendUrl(): string
    {
        return add_query_arg('action', self::RESEND_ACTION, site_url('wp-login.php', 'login'));
    }

    public static function renderResendPage(): void
    {
        $title = __('重新发送验证邮件', 'fluentpress-core');
        $errors = new WP_Error();
        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
            check_admin_referer(self::RESEND_ACTION);
            $result = self::resend();
            if (is_wp_error($result)) {
                $errors = $result;
            } else {
                $errors->add('fp_resend_sent', $result, 'message');
            }
        }
        login_header($title, '', $errors);
        if (self::enabled()) {
            echo '<form id="fp-resend-form" method="post" action="' . esc_url(self::resendUrl()) . '">';
            wp_nonce_field(self::RESEND_ACTION);
            echo '<p><label for="fp-resend-email">' . esc_html__('注册邮箱', 'fluentpress-core') . '</label>';
            echo '<input class="input" type="email" name="email" id="fp-resend-email" autocomplete="email" required></p>';
            self::renderWidget(self::RESEND_ACTION);
            echo '<p class="submit"><button type="submit" class="button button-primary button-large" id="wp-submit">'
                . esc_html($title) . '</button></p></form>';
        } else {
            echo '<p class="message">' . esc_html__('验证邮件服务暂不可用。', 'fluentpress-core') . '</p>';
        }
        echo '<p id="nav"><a href="' . esc_url(wp_login_url()) . '">' . esc_html__('返回登录', 'fluentpress-core') . '</a></p>';
        login_footer();
        exit;
    }
}
