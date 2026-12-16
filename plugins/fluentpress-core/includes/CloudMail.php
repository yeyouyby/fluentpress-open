<?php
/**
 * 可选的 CloudMail 客户端。仅访问站点管理员明确配置的 HTTPS 服务。
 *
 * 接口契约（实测自 Worker 源码）：
 *   客户端会在基址后附加 /api 前缀（Hono basePath('/api')）
 *   POST /api/login    {email,password} -> {code:200,data:{token}}
 *   POST /api/email/send {accountId,name,sendType,receiveEmail[],subject,text,content}
 *   鉴权头：Authorization: <裸 JWT>（不是 Bearer 前缀）
 *   token 有效期 30 天，本类缓存 24 小时并在 401 时重登一次。
 *
 * 登录凭据只从 wp-config 常量读取。令牌按服务地址和账号隔离缓存。
 */

if (!defined('ABSPATH')) exit;

class HFC_CloudMail
{
    const TOKEN_TRANSIENT = 'fp_cloudmail_token';
    const ACCOUNT_TRANSIENT = 'fp_cloudmail_account';
    const TOKEN_TTL = DAY_IN_SECONDS;

    public static function baseUrl(): string
    {
        $url = defined('FP_CLOUDMAIL_BASE') ? (string) FP_CLOUDMAIL_BASE : '';
        if (preg_match('/[\x00-\x20\x7f]/', $url) || strpos($url, '\\') !== false) {
            return '';
        }
        $parts = wp_parse_url($url);
        if (!is_array($parts)) {
            return '';
        }
        $host = $parts['host'] ?? '';
        if (strtolower($parts['scheme'] ?? '') !== 'https'
            || !filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)
            || filter_var($host, FILTER_VALIDATE_IP)
            || (isset($parts['port']) && $parts['port'] !== 443)
            || array_intersect(array('user', 'pass', 'query', 'fragment'), array_keys($parts))) {
            return '';
        }
        return rtrim($url, '/');
    }

    public static function configured(): bool
    {
        return self::baseUrl() !== '' && defined('FP_CLOUDMAIL_EMAIL') && FP_CLOUDMAIL_EMAIL !== ''
            && defined('FP_CLOUDMAIL_PASSWORD') && FP_CLOUDMAIL_PASSWORD !== ''
            && ((defined('FP_CLOUDMAIL_ACCOUNT_ID') && (string) FP_CLOUDMAIL_ACCOUNT_ID !== '')
                || (defined('FP_MAIL_DOMAIN') && FP_MAIL_DOMAIN !== ''));
    }

    private static function cacheKey(string $prefix, string $scope = ''): string
    {
        return $prefix . '_' . hash('sha256', self::baseUrl() . "\n" . FP_CLOUDMAIL_EMAIL . "\n" . $scope);
    }

    /** 统一请求：返回数组或 WP_Error */
    private static function request(string $path, array $body, string $token = '')
    {
        $base = self::baseUrl();
        if ($base === '') {
            return new WP_Error('fp_cloudmail_unconfigured', 'invalid mail endpoint');
        }
        $headers = array('Content-Type' => 'application/json');
        if ($token !== '') {
            $headers['Authorization'] = $token;
        }
        $res = wp_safe_remote_post($base . '/api' . $path, array(
            'timeout' => 30,
            'redirection' => 0,
            'sslverify' => true,
            'limit_response_size' => 262144,
            'headers' => $headers,
            'body' => wp_json_encode((object) $body),
        ));
        if (is_wp_error($res)) {
            return $res;
        }
        $code = (int) wp_remote_retrieve_response_code($res);
        $data = json_decode((string) wp_remote_retrieve_body($res), true);
        if ($code === 401 || $code === 403) {
            return new WP_Error('fp_cloudmail_auth', 'auth rejected', array('status' => $code));
        }
        if ($code !== 200 || !is_array($data)) {
            return new WP_Error('fp_cloudmail_http', 'unexpected response', array('status' => $code));
        }
        return $data;
    }

    private static function login()
    {
        if (!self::configured()) {
            return new WP_Error('fp_cloudmail_unconfigured', 'credentials missing');
        }
        $data = self::request('/login', array(
            'email' => (string) FP_CLOUDMAIL_EMAIL,
            'password' => (string) FP_CLOUDMAIL_PASSWORD,
        ));
        if (is_wp_error($data)) {
            return $data;
        }
        $token = $data['data']['token'] ?? null;
        if (!is_string($token) || $token === '' || preg_match('/[\x00-\x20\x7f]/', $token)) {
            return new WP_Error('fp_cloudmail_notoken', 'login returned no token');
        }
        set_transient(self::cacheKey(self::TOKEN_TRANSIENT), $token, self::TOKEN_TTL);
        return $token;
    }

    private static function token()
    {
        $cached = get_transient(self::cacheKey(self::TOKEN_TRANSIENT));
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }
        return self::login();
    }

    /** 发信账号 id：优先常量指定，否则取账号列表里属于本站域的第一个 */
    private static function accountId(string $token)
    {
        if (defined('FP_CLOUDMAIL_ACCOUNT_ID') && FP_CLOUDMAIL_ACCOUNT_ID !== '') {
            return (string) FP_CLOUDMAIL_ACCOUNT_ID;
        }
        $domain = defined('FP_MAIL_DOMAIN') ? (string) FP_MAIL_DOMAIN : '';
        if ($domain === '') {
            return new WP_Error('fp_cloudmail_domain', 'sending domain not configured');
        }
        $cache = self::cacheKey(self::ACCOUNT_TRANSIENT, $domain);
        $cached = get_transient($cache);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }
        $data = self::request('/account/list', array(), $token);
        if (is_wp_error($data)) {
            return $data;
        }
        $rows = isset($data['data']) ? $data['data'] : array();
        if (isset($rows['list']) && is_array($rows['list'])) {
            $rows = $rows['list'];
        }
        foreach ((array) $rows as $row) {
            if (!is_array($row) || !is_string($row['email'] ?? null)) {
                continue;
            }
            if (substr(strtolower($row['email']), -strlen('@' . $domain)) === '@' . strtolower($domain)) {
                $id = (string) ($row['accountId'] ?? $row['id'] ?? '');
                if ($id !== '') {
                    set_transient($cache, $id, self::TOKEN_TTL);
                    return $id;
                }
            }
        }
        return new WP_Error('fp_cloudmail_noaccount', 'no sending account for domain');
    }

    /**
     * 发送一封邮件。调用方必须先通过 Turnstile 校验。
     * @return true|WP_Error
     */
    public static function send(string $to, string $subject, string $html, string $text = '')
    {
        if (!self::configured()) {
            return new WP_Error('fp_cloudmail_unconfigured', 'mail service unavailable');
        }
        if (!is_email($to)) {
            return new WP_Error('fp_mail_badto', 'invalid recipient');
        }
        $token = self::token();
        if (is_wp_error($token)) {
            return $token;
        }
        $accountId = self::accountId($token);
        if (is_wp_error($accountId)) {
            return $accountId;
        }
        $payload = array(
            'accountId' => $accountId,
            'name' => defined('FP_MAIL_FROM_NAME') ? (string) FP_MAIL_FROM_NAME : get_bloginfo('name'),
            // 0 = Cloudflare send_email 绑定；1 = Resend。
            // Cloudflare 免费计划 recipient_mode=verified_only，只能发已验证地址，
            // 给任意注册者发信需要可发任意收件人的通道（如 Resend），故做成可配置。
            'sendType' => defined('FP_CLOUDMAIL_SEND_TYPE') ? (int) FP_CLOUDMAIL_SEND_TYPE : 0,
            'receiveEmail' => array($to),
            'subject' => $subject,
            'content' => $html,
            'text' => $text !== '' ? $text : wp_strip_all_tags($html),
        );
        $data = self::request('/email/send', $payload, $token);
        // token 过期时重登一次再试
        if (is_wp_error($data) && $data->get_error_code() === 'fp_cloudmail_auth') {
            delete_transient(self::cacheKey(self::TOKEN_TRANSIENT));
            $token = self::login();
            if (is_wp_error($token)) {
                return $token;
            }
            $data = self::request('/email/send', $payload, $token);
        }
        if (is_wp_error($data)) {
            return $data;
        }
        if (isset($data['code']) && (int) $data['code'] !== 200) {
            return new WP_Error('fp_mail_rejected', 'send rejected', array('code' => (int) $data['code']));
        }
        return true;
    }
}
