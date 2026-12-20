<?php
/**
 * Cloudflare Turnstile 服务端校验。
 * 注册与重发操作使用所选服务的校验结果，服务不可用时拒绝当前请求。
 * secret 只从常量读取（wp-config），绝不下发前端、绝不写日志。
 */

if (!defined('ABSPATH')) exit;

class HFC_Turnstile
{
    const VERIFY_URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';
    const TOKEN_FIELD = 'cf-turnstile-response';
    const SITEKEY_OPTION = 'fp_turnstile_sitekey';

    public static function sitekey(): string
    {
        if (defined('FP_TURNSTILE_SITEKEY')) {
            return (string) FP_TURNSTILE_SITEKEY;
        }
        return (string) get_option(self::SITEKEY_OPTION, '');
    }

    public static function enabled(): bool
    {
        return trim(self::sitekey()) !== '' && defined('FP_TURNSTILE_SECRET') && trim((string) FP_TURNSTILE_SECRET) !== '';
    }

    /** 前端脚本地址（region 影响可达性） */
    public static function scriptUrl(): string
    {
        return 'https://challenges.cloudflare.com/turnstile/v0/api.js';
    }

    public static function widget(string $action): void
    {
        printf('<p class="fp-turnstile-wrap"><span class="cf-turnstile" data-sitekey="%s" data-theme="auto" data-size="flexible" data-action="%s"></span></p>',
            esc_attr(self::sitekey()), esc_attr($action));
    }

    /** Accept a successful challenge only for the intended site and form. */
    public static function verify(string $token, string $remoteIp = '', string $action = 'fp_register'): bool
    {
        if (!self::enabled() || $token === '') {
            return false;
        }
        $body = array('secret' => (string) FP_TURNSTILE_SECRET, 'response' => $token);
        if ($remoteIp !== '') {
            $body['remoteip'] = $remoteIp;
        }
        return self::verifyResponse(self::VERIFY_URL, $body, $action);
    }

    protected static function verifyResponse(string $url, array $body, ?string $action): bool
    {
        $res = wp_safe_remote_post($url, array(
            'timeout' => 10,
            'redirection' => 0,
            'limit_response_size' => 65536,
            'body' => $body,
        ));
        if (is_wp_error($res)) {
            return false;
        }
        $code = (int) wp_remote_retrieve_response_code($res);
        if ($code !== 200) {
            return false;
        }
        $data = json_decode((string) wp_remote_retrieve_body($res), true);
        if (!is_array($data) || ($data['success'] ?? false) !== true
            || ($action !== null && ($data['action'] ?? '') !== $action) || !is_string($data['hostname'] ?? null)) {
            return false;
        }
        $hostname = strtolower(rtrim($data['hostname'], '.'));
        $siteHosts = array(wp_parse_url(home_url('/'), PHP_URL_HOST), wp_parse_url(site_url('/'), PHP_URL_HOST));
        foreach ($siteHosts as $siteHost) {
            if (is_string($siteHost) && $hostname === strtolower(rtrim($siteHost, '.'))) {
                return true;
            }
        }
        return false;
    }

    /** 从请求里取 token（字段名由服务商指定） */
    public static function tokenFromRequest(): string
    {
        $key = static::TOKEN_FIELD;
        if (!isset($_POST[$key]) || !is_string($_POST[$key])) {
            return '';
        }
        // 不 sanitize_text_field：会破坏 token；仅去斜杠并限长
        $token = wp_unslash($_POST[$key]);
        return strlen($token) <= 4096 ? $token : '';
    }

    public static function clientIp(): string
    {
        // Reverse proxies must normalize REMOTE_ADDR from trusted connections.
        $ip = $_SERVER['REMOTE_ADDR'] ?? '';
        return is_string($ip) && filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '';
    }
}

/** hCaptcha binds the response to its sitekey, without Turnstile's action field. */
final class HFC_HCaptcha extends HFC_Turnstile
{
    const VERIFY_URL = 'https://api.hcaptcha.com/siteverify';
    const TOKEN_FIELD = 'h-captcha-response';

    public static function sitekey(): string
    {
        return defined('FP_HCAPTCHA_SITEKEY') ? trim((string) FP_HCAPTCHA_SITEKEY) : '';
    }

    public static function enabled(): bool
    {
        return self::sitekey() !== '' && defined('FP_HCAPTCHA_SECRET') && trim((string) FP_HCAPTCHA_SECRET) !== '';
    }

    public static function scriptUrl(): string
    {
        return 'https://js.hcaptcha.com/1/api.js';
    }

    public static function widget(string $action): void
    {
        printf('<div class="fp-turnstile-wrap"><div class="h-captcha" data-sitekey="%s" data-size="compact"></div></div>', esc_attr(self::sitekey()));
    }

    public static function verify(string $token, string $remoteIp = '', string $action = 'fp_register'): bool
    {
        if (!self::enabled() || $token === '') return false;
        $body = array('secret' => (string) FP_HCAPTCHA_SECRET, 'response' => $token, 'sitekey' => self::sitekey());
        if ($remoteIp !== '') $body['remoteip'] = $remoteIp;
        return self::verifyResponse(self::VERIFY_URL, $body, null);
    }
}
