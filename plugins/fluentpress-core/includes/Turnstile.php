<?php
/**
 * Cloudflare Turnstile 服务端校验。
 * 纪律：任何发信动作之前必须先通过本校验；校验失败一律 fail-closed（拒绝）。
 * secret 只从常量读取（wp-config），绝不下发前端、绝不写日志。
 */

if (!defined('ABSPATH')) exit;

class HFC_Turnstile
{
    const VERIFY_URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';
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
        return self::sitekey() !== '' && defined('FP_TURNSTILE_SECRET') && FP_TURNSTILE_SECRET !== '';
    }

    /** 前端脚本地址（region 影响可达性） */
    public static function scriptUrl(): string
    {
        return 'https://challenges.cloudflare.com/turnstile/v0/api.js';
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
        $res = wp_safe_remote_post(self::VERIFY_URL, array(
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
            || ($data['action'] ?? '') !== $action || !is_string($data['hostname'] ?? null)) {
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

    /** 从请求里取 token（字段名由 Turnstile 固定） */
    public static function tokenFromRequest(): string
    {
        $key = 'cf-turnstile-response';
        if (!isset($_POST[$key]) || !is_string($_POST[$key])) {
            return '';
        }
        // 不 sanitize_text_field：会破坏 token；仅去斜杠并限长
        return substr(wp_unslash($_POST[$key]), 0, 4096);
    }

    public static function clientIp(): string
    {
        // Reverse proxies must normalize REMOTE_ADDR from trusted connections.
        $ip = $_SERVER['REMOTE_ADDR'] ?? '';
        return is_string($ip) && filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '';
    }
}
