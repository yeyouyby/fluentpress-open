<?php
/**
 * 有上限的直连抓取。URL、DNS 和实际连接地址共用一套校验。
 */

if (!defined('ABSPATH')) exit;

class HFC_Http
{
    const METING_HOSTS = array('music.163.com', 'c.y.qq.com', 'u.y.qq.com', 'y.qq.com', 'y.gtimg.cn');
    const CDN_SUFFIXES = array('.126.net', '.163.com', '.qq.com', '.gtimg.cn');
    const DEFAULT_LIMIT = 2097152;
    const DEFAULT_TIMEOUT = 8;

    private static function endpoint($url, array $allowed_hosts = array())
    {
        if (!is_string($url) || strlen($url) > 4096 || preg_match('/[\x00-\x20\x7f\\\\]/', $url)) {
            return null;
        }
        $parts = wp_parse_url($url);
        if (empty($parts['host']) || empty($parts['scheme']) || isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }
        $scheme = strtolower($parts['scheme']);
        if (!in_array($scheme, array('http', 'https'), true)) {
            return null;
        }
        $port = $scheme === 'https' ? 443 : 80;
        if (isset($parts['port']) && (int) $parts['port'] !== $port) {
            return null;
        }
        $host = strtolower($parts['host']);
        if ($allowed_hosts && !in_array($host, $allowed_hosts, true)) {
            return null;
        }
        if (!filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)
            && !preg_match('/\A(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]{0,61}[a-z0-9]\z/D', $host)) {
            return null;
        }
        return array($host, $port);
    }

    private static function publicIp($ip): bool
    {
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return false;
        }
        $parts = explode('.', $ip);
        list($a, $b, $c) = array_map('intval', $parts);
        // 补充 PHP 旧版本的保留地址过滤。
        return $a < 224
            && !($a === 100 && $b >= 64 && $b <= 127)
            && !($a === 192 && (($b === 0 && ($c === 0 || $c === 2)) || ($b === 88 && $c === 99)))
            && !($a === 198 && ($b === 18 || $b === 19 || ($b === 51 && $c === 100)))
            && !($a === 203 && $b === 0 && $c === 113);
    }

    private static function resolvePublicIp($host)
    {
        $ips = filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) ? array($host) : @gethostbynamel($host);
        if (!is_array($ips) || !$ips) {
            return null;
        }
        foreach ($ips as $ip) {
            if (!self::publicIp($ip)) {
                return null;
            }
        }
        return $ips[0];
    }

    public static function validate($url, array $allowed_hosts = array()): bool
    {
        $endpoint = self::endpoint($url, $allowed_hosts);
        return $endpoint !== null && self::resolvePublicIp($endpoint[0]) !== null;
    }

    /**
     * 禁用代理和跳转，确保连接实际使用已校验的地址。
     * 返回 WP_Error 或 WP HTTP 响应体/状态结构。
     */
    public static function request($url, array $args = array(), array $allowed_hosts = array())
    {
        if (!function_exists('curl_init') || !defined('CURLOPT_RESOLVE')) {
            return new WP_Error('hfc_http_transport', 'Secure direct HTTP transport unavailable');
        }
        $endpoint = self::endpoint($url, $allowed_hosts);
        $ip = $endpoint === null ? null : self::resolvePublicIp($endpoint[0]);
        if ($ip === null) {
            return new WP_Error('hfc_http_blocked', 'Remote host not allowed');
        }
        list($host, $port) = $endpoint;
        $timeout = max(1, min(12, (int) ($args['timeout'] ?? self::DEFAULT_TIMEOUT)));
        $limit = max(1, min(5242880, (int) ($args['limit_response_size'] ?? self::DEFAULT_LIMIT)));
        $method = ($args['method'] ?? 'GET') === 'POST' ? 'POST' : 'GET';
        $headers = array();
        foreach ((array) ($args['headers'] ?? array()) as $key => $value) {
            if (is_string($key) && is_string($value) && preg_match('/\A[A-Za-z0-9-]+\z/D', $key)
                && !preg_match('/[\r\n]/', $value) && $allowed_hosts) {
                $headers[] = $key . ': ' . $value;
            }
        }

        $handle = curl_init($url);
        if ($handle === false) {
            return new WP_Error('hfc_http_transport', 'Secure direct HTTP transport unavailable');
        }
        $body = '';
        $options = array(
            CURLOPT_PROXY          => '',
            CURLOPT_RESOLVE        => array($host . ':' . $port . ':' . $ip),
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_MAXREDIRS      => 0,
            CURLOPT_CONNECTTIMEOUT => min(4, $timeout),
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_ENCODING       => '',
            CURLOPT_WRITEFUNCTION  => static function ($handle, $chunk) use (&$body, $limit) {
                $length = strlen($chunk);
                if ($length > $limit - strlen($body)) {
                    return 0;
                }
                $body .= $chunk;
                return $length;
            },
        );
        if (defined('CURLOPT_PROTOCOLS_STR')) {
            $options[CURLOPT_PROTOCOLS_STR] = 'HTTP,HTTPS';
        } else {
            $options[CURLOPT_PROTOCOLS] = CURLPROTO_HTTP | CURLPROTO_HTTPS;
        }
        if ($method === 'POST') {
            $options[CURLOPT_POST] = true;
            $options[CURLOPT_POSTFIELDS] = (string) ($args['body'] ?? '');
        }
        try {
            if (!curl_setopt_array($handle, $options) || curl_exec($handle) === false
                || curl_getinfo($handle, CURLINFO_PRIMARY_IP) !== $ip) {
                return new WP_Error('hfc_http_request', 'Remote request failed');
            }
            return array(
                'response' => array('code' => (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE)),
                'body' => $body,
            );
        } finally {
            curl_close($handle);
        }
    }

    public static function get($url, array $args = array(), array $allowed_hosts = array())
    {
        $args['method'] = 'GET';
        return self::request($url, $args, $allowed_hosts);
    }

    public static function post($url, $body, array $args = array(), array $allowed_hosts = array())
    {
        $args['method'] = 'POST';
        $args['body'] = is_array($body) ? http_build_query($body) : $body;
        return self::request($url, $args, $allowed_hosts);
    }

    public static function body($response): string
    {
        if (is_wp_error($response)) {
            return '';
        }
        $code = (int) wp_remote_retrieve_response_code($response);
        return ($code >= 200 && $code < 300) ? (string) wp_remote_retrieve_body($response) : '';
    }

    public static function safeRedirectUrl($url): string
    {
        $url = trim((string) $url);
        $endpoint = self::endpoint($url);
        if ($endpoint === null || $endpoint[1] !== 443) {
            return '';
        }
        $host = $endpoint[0];
        foreach (self::CDN_SUFFIXES as $suffix) {
            if (substr($host, -strlen($suffix)) === $suffix && self::resolvePublicIp($host) !== null) {
                return esc_url_raw($url, array('https'));
            }
        }
        return '';
    }
}
