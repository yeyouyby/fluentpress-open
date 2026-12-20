<?php
/**
 * 可选头像镜像。未设置时保留 WordPress 头像处理方式。
 * 挂在 WP 原生头像数据链上，覆盖 get_avatar() / get_avatar_url() 的全部调用方
 * （核心评论列表、后台、小工具、REST），而不只是主题自绘的头像。
 */

if (!defined('ABSPATH')) exit;

class HF_Avatar
{
    /** 已知不可达或需替换的 gravatar 主机 */
    const BLOCKED_HOSTS = array(
        'secure.gravatar.com', 'www.gravatar.com', 'gravatar.com',
        '0.gravatar.com', '1.gravatar.com', '2.gravatar.com',
        'cn.gravatar.com', 'en.gravatar.com', 'cravatar.cn', 'cravatar.com', 'cn.cravatar.com', 'cdn.v2ex.com',
    );

    public static function mirror(): string
    {
        switch (mget('avatarSource', 'auto')) {
            case 'local': return '';
            case 'gravatar': return 'https://gravatar.com/avatar';
            case 'cravatar': return 'https://cravatar.com/avatar';
        }
        $host = trim((string) mget('CDNURL', ''));
        return HF_Utils::validStaticSource($host) ? rtrim($host, '/') : '';
    }

    public static function emailHash(string $email): string
    {
        // Older custom mirrors may only understand MD5.
        $modern = in_array(mget('avatarSource', 'auto'), array('gravatar', 'cravatar'), true);
        return hash($modern ? 'sha256' : 'md5', strtolower(trim($email)));
    }

    /** 从 get_avatar 的多种入参形态解析邮箱 */
    private static function email($idOrEmail)
    {
        if (is_object($idOrEmail)) {
            if (isset($idOrEmail->comment_author_email)) {
                return (string) $idOrEmail->comment_author_email;
            }
            if (isset($idOrEmail->user_email)) {
                return (string) $idOrEmail->user_email;
            }
            if (isset($idOrEmail->post_author)) {
                $user = get_userdata((int) $idOrEmail->post_author);
                return $user ? (string) $user->user_email : '';
            }
            return '';
        }
        if (is_numeric($idOrEmail)) {
            $user = get_userdata((int) $idOrEmail);
            return $user ? (string) $user->user_email : '';
        }
        if (is_string($idOrEmail) && is_email($idOrEmail)) {
            return $idOrEmail;
        }
        return '';
    }

    public static function filterData($args, $idOrEmail)
    {
        $email = self::email($idOrEmail);
        if (mget('avatarSource', 'auto') === 'local'
            || ($idOrEmail instanceof WP_Comment && HF_CommentContent::isPrivate($idOrEmail))
            || HF_Utils::isNumericQQEmail($email)) {
            $args['url'] = HF_Utils::defaultAvatar();
            $args['found_avatar'] = true;
            return $args;
        }
        if (!empty($args['found_avatar']) && !empty($args['url'])) {
            $args['url'] = self::rewrite($args['url']);
            return $args;
        }
        if ($email === '' || self::mirror() === '') {
            return $args;
        }
        $size = isset($args['size']) ? (int) $args['size'] : 96;
        $rating = (string) get_option('avatar_rating', 'G');
        $default = (string) mget('defaultAvator', '');
        $hash = self::emailHash($email);
        $url = self::mirror() . '/' . $hash . '?s=' . $size . '&r=' . $rating;
        if ($default !== '') {
            $url .= '&d=' . rawurlencode($default);
        }
        $args['url'] = $url;
        $args['found_avatar'] = true;
        return $args;
    }

    /** 已是第三方镜像的地址只换主机，保留原有查询参数 */
    public static function rewrite($url)
    {
        if (mget('avatarSource', 'auto') === 'local') return HF_Utils::defaultAvatar();
        $url = (string) $url;
        if ($url === '') {
            return $url;
        }
        $host = wp_parse_url($url, PHP_URL_HOST);
        if (!$host || !in_array(strtolower($host), self::BLOCKED_HOSTS, true)) {
            return $url;
        }
        $mirror = self::mirror();
        if ($mirror === '') return $url;
        $path = (string) wp_parse_url($url, PHP_URL_PATH);
        $query = (string) wp_parse_url($url, PHP_URL_QUERY);
        $hash = basename($path);
        if ($hash === '' || !preg_match('/^(?:[a-f0-9]{32}|[a-f0-9]{64})$/iD', $hash)) {
            return $url;
        }
        return $mirror . '/' . $hash . ($query !== '' ? '?' . $query : '');
    }
}

add_filter('pre_get_avatar_data', array('HF_Avatar', 'filterData'), 10, 2);
add_filter('get_avatar_url', array('HF_Avatar', 'rewrite'), 10, 1);
