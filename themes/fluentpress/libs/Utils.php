<?php
/**
 * Utils.php —— 移植自 原主题 libs/Utils.php（原 1690 行核心工具类）。
 *
 * 架构与调用契约照搬原主题：public 方法名、参数顺序、返回语义保持一致，
 * 仅类名加 HF_ 前缀。原 CMS 机制按以下方式等价映射：
 *   原全局选项对象 / 外观选项 Widget         → mget('x')
 *   原数据库抽象层                          → $wpdb（全部 prepare）或 WP 元数据 API
 *   原 Cookie 组件                          → $_COOKIE（净化后读取）
 *   原请求组件                              → $_SERVER / $_GET（净化后读取）
 *   原插件注册表                            → WP 插件激活状态
 *   原 Widget_*                             → WP 原生对象（WP_Post / WP_Comment / WP_Term / WP_User）
 *
 * 已删除：授权/时间校验码相关方法、license 文件校验、旧版本兼容分支、
 * 时光机页面专属方法，以及原 bootstrap 中的错误压制语句。
 *
 * 性能：目录扫描、图片列表、远程抓取、聚合查询均做静态缓存或 transient 缓存。
 */

if (!defined('ABSPATH')) exit;

require_once HF_THEME_DIR . 'libs/CDN.php';
require_once HF_THEME_DIR . 'libs/I18n.php';
require_once HF_THEME_DIR . 'libs/Theme.php';

class HF_Utils
{
    public static $isGlobalDefine = false;

    /** @var array 请求内通用缓存 */
    private static $cache = array();

    /* ==================== 选项与插件 ==================== */

    public static function getCateDesc($desc)
    {
        $content = json_decode((string) $desc, true);
        if (is_array($content)) {
            return empty($content['desc']) ? '' : $content['desc'];
        }
        return $desc;
    }

    public static function initExpertSetting()
    {
        $expert = mget('expert');
        if (!is_array($expert)) {
            $decoded = json_decode((string) $expert, true);
            $expert = is_array($decoded) ? $decoded : array();
            mset('expert', $expert);
        }
        $images = self::imageMirrorLines((string) mget('cdn_add', ''));
        $provider = mget('imageMirrorSource', 'auto');
        if ($provider !== 'auto') {
            // Do not send images to another provider if the selected one is absent.
            $images = array_values(array_filter($images, static function ($line) use ($provider) {
                return explode('|', $line, 2)[1] === $provider;
            }));
        }
        mset('cdnAdds', $images);
    }

    public static function initPluginOptions()
    {
        if (self::isPluginAvailable('HF_Plugin', HF_Theme::PLUGIN_SLUG)) {
            // 配套插件选项存于 hfc_options（扁平键值），优先走插件访问器以合并其默认值
            if (class_exists('HFC_Options') && method_exists('HFC_Options', 'all')) {
                $pluginOptions = HFC_Options::all();
            } else {
                $pluginOptions = get_option('hfc_options', array());
            }
            mset('pluginOptions', is_array($pluginOptions) ? $pluginOptions : array());
            mset('pluginReady', true);
        } else {
            mset('pluginOptions', null);
            mset('pluginReady', false);
        }
    }

    public static function getPluginOptionValue($key, $default = false)
    {
        $pluginOptions = mget('pluginOptions');
        if (!is_array($pluginOptions) || !array_key_exists($key, $pluginOptions)) {
            return $default;
        }
        return $pluginOptions[$key];
    }

    public static function getExpertValue($key, $default = false)
    {
        $expert = mget('expert');
        if (!is_array($expert) || !array_key_exists($key, $expert)) {
            return $default;
        }
        return $expert[$key];
    }

    public static function getCDNAdd($index = 0)
    {
        return explode('|', self::getCdnUrl($index));
    }

    public static function getCDNUrl($index = 0)
    {
        if (HF_CDN_Config::SPECIAL_MODE != 1) {
            $index = 0;
        }
        $cdnAdds = mget('cdnAdds');
        if (!is_array($cdnAdds) || !$cdnAdds) {
            return '';
        }
        if ($index >= count($cdnAdds)) {
            $index = 0;
        }
        return (string) $cdnAdds[$index];
    }

    public static function validAssetUrl($value): bool
    {
        if (!is_string($value)) {
            return false;
        }
        $value = trim($value);
        if ($value === '') {
            return true;
        }
        $url = wp_parse_url($value);
        return is_array($url) && !empty($url['host']) && !empty($url['scheme'])
            && in_array(strtolower($url['scheme']), array('http', 'https'), true)
            && !isset($url['user']) && !isset($url['pass'])
            && !preg_match('/[\x00-\x20\x7f]/', $value);
    }

    private static function validBaseUrl(string $value): bool
    {
        return $value !== '' && self::validAssetUrl($value)
            && wp_parse_url($value, PHP_URL_QUERY) === null
            && wp_parse_url($value, PHP_URL_FRAGMENT) === null;
    }

    public static function validStaticSource($value): bool
    {
        return is_string($value) && (trim($value) === '' || self::validBaseUrl(trim($value)));
    }

    public static function staticAssetBase(): string
    {
        $configured = method_exists('HF_Settings', 'trustedAssetSource') ? trim(HF_Settings::trustedAssetSource()) : '';
        if (!self::validBaseUrl($configured) || (wp_parse_url(home_url(), PHP_URL_SCHEME) === 'https'
            && strtolower((string) wp_parse_url($configured, PHP_URL_SCHEME)) !== 'https')) {
            return HF_THEME_URL . 'assets/';
        }
        $path = rtrim((string) wp_parse_url($configured, PHP_URL_PATH), '/');
        return trailingslashit($configured) . (basename($path) === 'assets' ? '' : 'assets/');
    }

    private static function imageMirrorLines(string $value): array
    {
        $entries = array();
        foreach (preg_split('/\R/u', $value) ?: array() as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $parts = array_map('trim', explode('|', $line, 2));
            $type = strtoupper($parts[1] ?? '');
            if (self::validBaseUrl($parts[0]) && in_array($type, array('', 'QINIU', 'UPYUN', 'ALIOSS', 'QCLOUD'), true)) {
                $entries[] = untrailingslashit($parts[0]) . '|' . $type;
            }
        }
        return $entries;
    }

    public static function validImageMirrors($value): bool
    {
        if (!is_string($value)) {
            return false;
        }
        $lines = array_filter(array_map('trim', preg_split('/\R/u', $value) ?: array()), 'strlen');
        return count($lines) === count(self::imageMirrorLines($value));
    }

    public static function validDnsPrefetch($value): bool
    {
        if (!is_string($value)) {
            return false;
        }
        foreach (preg_split('/\R/u', $value) ?: array() as $line) {
            $line = trim($line);
            if ($line !== '' && !filter_var($line, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)) {
                return false;
            }
        }
        return true;
    }

    public static function validExpertOptions($value): bool
    {
        if (!is_string($value)) {
            return false;
        }
        return trim($value) === '' || json_decode($value) instanceof stdClass;
    }

    public static function json_decode($str, $flag = false)
    {
        $ret = json_decode((string) $str, $flag);
        return ($ret === null) ? array() : $ret;
    }

    /* ==================== 全局常量初始化 ==================== */

    public static function initGlobalDefine($fromPlugin = false)
    {
        // 原主题在此强制覆盖评论相关全局选项，WP 侧同样以运行时覆盖表达
        mset('commentsPageDisplay', 'first');
        mset('commentsMaxNestingLevels', 999);
        mset('commentsAntiSpam', true);
        mset('commentsCheckReferer', false);
        mset('commentsOrder', 'DESC');

        if (self::$isGlobalDefine) {
            return;
        }
        self::$isGlobalDefine = true;
        self::initExpertSetting();
        if (!$fromPlugin) {
            self::initPluginOptions();
        }

        // 约定：所有 URL 常量末尾都带斜杠
        if (!defined('THEME_URL')) {
            define('THEME_URL', HF_THEME_URL);
        }
        if (!defined('BLOG_URL')) {
            define('BLOG_URL', home_url('/'));
            define('BLOG_URL_N', untrailingslashit(home_url('/')));
        }
        if (!defined('THEME_FILE')) {
            define('THEME_FILE', HF_CDN_Config::returnThemePath());
        }
        if (!defined('BLOG_URL_PHP')) {
            // 原 $options->rewrite == 1 → WP 是否设置了固定链接结构
            $rewrite = (bool) get_option('permalink_structure');
            define('BLOG_URL_PHP', $rewrite ? BLOG_URL : BLOG_URL . 'index.php/');
        }

        if (!defined('STATIC_PATH')) {
            define('STATIC_PATH', self::staticAssetBase());
        }

        $featuresetup = self::checkArray(mget('featuresetup'));
        if (!defined('PJAX_ENABLED')) {
            define('PJAX_ENABLED', in_array('isPjax', $featuresetup, true));
        }
        if (!defined('PJAX_COMMENT_ENABLED')) {
            define('PJAX_COMMENT_ENABLED', in_array('ajaxComment', $featuresetup, true));
        }
        if (!defined('IS_TOC')) {
            define('IS_TOC', in_array('tocThree', $featuresetup, true));
        }

        if (!defined('COMMENT_SYSTEM')) {
            switch ((string) mget('commentChoice', '0')) {
                case '1':
                    define('COMMENT_SYSTEM', HF_CDN_Config::COMMENT_SYSTEM_CHANGYAN);
                    break;
                case '2':
                    define('COMMENT_SYSTEM', HF_CDN_Config::COMMENT_SYSTEM_OTHERS);
                    break;
                case '3':
                    define('COMMENT_SYSTEM', HF_CDN_Config::COMMENT_SYSTEM_NONE);
                    break;
                default:
                    define('COMMENT_SYSTEM', HF_CDN_Config::COMMENT_SYSTEM_ROOT);
            }
        }

        // 置顶文章数量：优先插件配置，回落 WP 原生置顶
        $sticky = (string) self::getPluginOptionValue('sticky_cids', '');
        if (trim($sticky) !== '') {
            $stickyNum = count(explode(',', strtr($sticky, ' ', ',')));
        } else {
            $stickyPosts = get_option('sticky_posts');
            $stickyNum = is_array($stickyPosts) ? count($stickyPosts) : 0;
        }
        $pageSize = (int) get_option('posts_per_page', 10);

        if (!defined('INDEX_IMAGE_ARRAY')) {
            define('INDEX_IMAGE_ARRAY', serialize(self::getImageNumRandomArray($pageSize + $stickyNum, self::getSjAllImages('sj'))));
        }
        if (!defined('SIDEBAR_IMAGE_ARRAY')) {
            define('SIDEBAR_IMAGE_ARRAY', serialize(self::getImageNumRandomArray(5, self::getSjAllImages('sj2'))));
        }

        self::initCDN();
    }

    public static $PUBLIC_CDN_ARRAY = null;

    public static function initCDN()
    {
        if (defined('PUBLIC_CDN')) {
            return;
        }

        $prefix = '';
        switch ((string) mget('publicCDNSelcet', '6')) {
            case '0':
                $cdn = HF_CDN_Config::BOOT_CDN;
                break;
            case '1':
                $cdn = HF_CDN_Config::BAIDU_CDN;
                break;
            case '2':
                $cdn = HF_CDN_Config::SINA_CDN;
                break;
            case '3':
                $cdn = HF_CDN_Config::QINIU_CDN;
                break;
            case '4':
                $cdn = HF_CDN_Config::JSDELIVR_CDN;
                break;
            case '5':
                $cdn = HF_CDN_Config::CAT_CDN;
                break;
            case '7':
                $cdn = HF_CDN_Config::BY_CDN;
                break;
            case '6':
            default:
                $cdn = HF_CDN_Config::LOCAL_CDN;
                $prefix = self::staticAssetBase() . 'libs/';
                break;
        }

        define('PUBLIC_CDN', $cdn);
        define('PUBLIC_CDN_PREFIX', $prefix);
        self::$PUBLIC_CDN_ARRAY = json_decode(PUBLIC_CDN, true);
    }

    /** 体积较大且非必须的公共库：本地存在则优先本地资源 */
    public static function getLocalCDN($localPath, $remote, $targetPath = '', $type = 'js')
    {
        if (is_dir(HF_THEME_DIR . 'assets/libs/' . $localPath)) {
            $static = defined('STATIC_PATH') ? STATIC_PATH : HF_THEME_URL . 'assets/';
            return $static . 'libs/' . ($targetPath === '' ? $localPath : $targetPath);
        }
        if (!is_array(self::$PUBLIC_CDN_ARRAY)) {
            self::initCDN();
        }
        return isset(self::$PUBLIC_CDN_ARRAY[$type][$remote]) ? self::$PUBLIC_CDN_ARRAY[$type][$remote] : '';
    }

    public static function getMathjaxOption($postOption = '')
    {
        if ($postOption === null || $postOption === '' || $postOption === 'auto') {
            $ret = in_array('mathJax', self::checkArray(mget('featuresetup')), true);
        } else {
            $ret = ($postOption === 'true');
        }
        return $ret ? '1' : '';
    }

    /* ==================== 字符串与时间 ==================== */

    public static function str_equal($str1, $str2)
    {
        return $str1 == $str2;
    }

    public static function formatDate($obj, $time, $format)
    {
        $time = (int) $time;
        $time += self::timezoneOffset($time);
        if (strtoupper((string) $format) === 'NATURAL') {
            return self::naturalDate($time, 'all');
        }
        // 用 gmdate 显式按「时间戳 + 站点偏移」渲染，不依赖 php.ini 时区
        return gmdate($format, $time);
    }

    public static function unicodeDecode($unicode_str)
    {
        return base64_decode((string) $unicode_str);
    }

    public static function startWith($str, $pattern)
    {
        if ((string) $pattern === '') {
            return true;
        }
        return mb_strpos((string) $str, (string) $pattern) === 0;
    }

    public static function endsWith($haystack, $needle)
    {
        $haystack = (string) $haystack;
        $needle = (string) $needle;
        if ($needle === '') {
            return true;
        }
        return strrpos($haystack, $needle) === (strlen($haystack) - strlen($needle));
    }

    public static function naturalDate($from, $level)
    {
        $from = (int) $from;
        $now = time();
        $between = $now - $from;

        if ($level !== 'short') {
            if ($between > 31536000) {
                return gmdate(HF_I18n::dateFormat(), $from);
            } elseif ($between > 0 && $between < 172800
                && (gmdate('z', $from) + 1 == gmdate('z', $now)
                    || gmdate('z', $from) + 1 == gmdate('L') + 365 + gmdate('z', $now))) {
                return _mt('昨天 %s', gmdate('H:i', $from));
            }
        }

        $f = array(
            '31536000' => '%d 年前',
            '2592000'  => '%d 个月前',
            '604800'   => '%d 星期前',
            '86400'    => '%d 天前',
            '3600'     => '%d 小时前',
            '60'       => '%d 分钟前',
            '1'        => '%d 秒前',
        );
        if ($between === 0) {
            return _mt('刚刚');
        }
        foreach ($f as $k => $v) {
            $c = floor($between / (int) $k);
            if (0 != $c) {
                if ($c == 1) {
                    return _mt(sprintf($v, $c));
                }
                return _mt($v, $c);
            }
        }
        return '';
    }

    /* ==================== 头像 ==================== */

    public static function avatarHtml($obj, $time = false)
    {
        $private = $obj instanceof WP_Comment && HF_CommentContent::isPrivate($obj);
        $author = $private && !HF_CommentContent::canDisplayIdentity($obj) ? '' : self::commentField($obj, 'author');
        $avatorSrc = $private ? self::defaultAvatar() : self::getAvator(self::commentField($obj, 'mail'), 65);
        $class = 'img-40px photo img-square normal-shadow';

        $dims = ' width="65" height="65" loading="lazy" decoding="async"';
        if (self::commentField($obj, 'parent') && $time) {
            return '<img nogallery src="' . esc_url($avatorSrc) . '" class="' . esc_attr($class) . '"' . $dims
                . ' data-placement="bottom" data-toggle="tooltip" title="'
                . esc_attr($author) . '" alt="">';
        }
        return '<img nogallery src="' . esc_url($avatorSrc) . '" class="' . esc_attr($class) . '"' . $dims
            . ' alt="' . esc_attr($author) . '">';
    }

    public static function returnIf($if, $else)
    {
        return ($if) ? $if : $else;
    }

    public static function getAvator($email, $size)
    {
        if (trim((string) $email) === '' || self::isNumericQQEmail($email)) {
            return self::defaultAvatar();
        }
        return self::getGravator($email, HF_Avatar::mirror(), $size);
    }

    public static function defaultAvatar(): string
    {
        return HF_THEME_URL . 'assets/icons/user.svg';
    }

    public static function isNumericQQEmail($email): bool
    {
        return preg_match('/^\d{5,11}@qq\.com$/iD', trim((string) $email)) === 1;
    }

    public static function getGravator($email, $host, $size)
    {
        $default = (string) mget('defaultAvator', '');
        // 原核心选项 commentsAvatarRating → WP 头像分级设置
        $rating = (string) get_option('avatar_rating', 'G');
        $hash = HF_Avatar::emailHash((string) $email);
        $host = rtrim((string) $host, '/');
        if ($host === '') {
            return self::defaultAvatar();
        }
        $avatar = $host . '/' . $hash . '?s=' . (int) $size . '&r=' . $rating . '&d=' . rawurlencode($default);
        return esc_url($avatar);
    }

    /* ==================== 置顶与分享链接 ==================== */

    /**
     * 原实现向归档 Widget 推入一条置顶记录。
     * WordPress 下置顶由原生 sticky_posts 提供，这里把置顶文章前置到查询结果。
     *
     * @param WP_Query|mixed $archive
     */
    public static function sticky($archive)
    {
        if (!($archive instanceof WP_Query) || !empty($archive->get('hf_sticky_done'))) {
            return;
        }
        $stickyIds = get_option('sticky_posts');
        if (!is_array($stickyIds) || !$stickyIds) {
            return;
        }
        $stickyIds = array_map('intval', $stickyIds);
        $existing = array();
        foreach ((array) $archive->posts as $post) {
            $existing[] = is_object($post) ? (int) $post->ID : (int) $post;
        }
        $missing = array_diff($stickyIds, $existing);
        if (!$missing) {
            return;
        }
        $stickyPosts = get_posts(array(
            'post__in'            => $missing,
            'post_type'           => 'post',
            'post_status'         => 'publish',
            'numberposts'         => count($missing),
            'ignore_sticky_posts' => true,
            'orderby'             => 'post__in',
        ));
        if ($stickyPosts) {
            $archive->posts = array_merge($stickyPosts, (array) $archive->posts);
            $archive->post_count = count($archive->posts);
        }
        $archive->set('hf_sticky_done', true);
    }

    /**
     * 针对 pjax 去除不必要的参数，并附加一次性令牌后输出 URL。
     * 原 Helper::security()->getToken($url) → wp_create_nonce($url)。
     *
     * @param string $path
     */
    public static function GetTokenUrl($path)
    {
        $requestURL = self::currentRequestUrl();
        $requestURL = str_replace(
            array('?&_pjax=%23content', '&_pjax=%23content', '?_pjax=%23content', '_pjax=%23content'),
            '',
            $requestURL
        );

        $parts = parse_url((string) $path);
        if (!is_array($parts)) {
            $parts = array();
        }
        $params = array();
        if (!empty($parts['query'])) {
            parse_str($parts['query'], $params);
        }
        $params['_'] = wp_create_nonce($requestURL);
        $parts['query'] = http_build_query($params);

        echo esc_url(self::buildUrl($parts));
    }

    /** 从分享文字中解析出链接 */
    public static function parseMusicUrlText($url)
    {
        $url = trim((string) $url);
        if ($url === '') {
            return array();
        }
        $server = 'netease';
        $id = '';
        $type = '';

        if (strpos($url, '163.com') !== false) {
            $server = 'netease';
            if (preg_match('/playlist\?id=(\d+)/i', $url, $m)) {
                list($id, $type) = array($m[1], 'playlist');
            } elseif (preg_match('/toplist\?id=(\d+)/i', $url, $m)) {
                list($id, $type) = array($m[1], 'playlist');
            } elseif (preg_match('/album\?id=(\d+)/i', $url, $m)) {
                list($id, $type) = array($m[1], 'album');
            } elseif (preg_match('/song\?id=(\d+)/i', $url, $m)) {
                list($id, $type) = array($m[1], 'song');
            } elseif (preg_match('/artist\?id=(\d+)/i', $url, $m)) {
                list($id, $type) = array($m[1], 'artist');
            }
        } elseif (strpos($url, 'qq.com') !== false) {
            $server = 'tencent';
            if (preg_match('/playsquare\/([^\.]*)/i', $url, $m)) {
                list($id, $type) = array($m[1], 'playlist');
            } elseif (preg_match('/playlist\/([^\.]*)/i', $url, $m)) {
                list($id, $type) = array($m[1], 'playlist');
            } elseif (preg_match('/album\/([^\.]*)/i', $url, $m)) {
                list($id, $type) = array($m[1], 'album');
            } elseif (preg_match('/song\/([^\.]*)/i', $url, $m)) {
                list($id, $type) = array($m[1], 'song');
            } elseif (preg_match('/singer\/([^\.]*)/i', $url, $m)) {
                list($id, $type) = array($m[1], 'artist');
            }
        } elseif (strpos($url, 'xiami.com') !== false) {
            $server = 'xiami';
            if (preg_match('/collect\/(\w+)/i', $url, $m)) {
                list($id, $type) = array($m[1], 'playlist');
            } elseif (preg_match('/album\/(\w+)/i', $url, $m)) {
                list($id, $type) = array($m[1], 'album');
            } elseif (preg_match('/[\/.]\w+\/[songdem]+\/(\w+)/i', $url, $m)) {
                list($id, $type) = array($m[1], 'song');
            } elseif (preg_match('/artist\/(\w+)/i', $url, $m)) {
                list($id, $type) = array($m[1], 'artist');
            }
            if ($id !== '' && !preg_match('/^\d*$/i', $id)) {
                $data = self::getDataFromWebUrl($url);
                if ($data !== '' && preg_match('/' . $type . '\/(\d+)/i', $data, $m)) {
                    $id = $m[1];
                }
            }
        } elseif (strpos($url, 'kugou.com') !== false) {
            $server = 'kugou';
            if (preg_match('/special\/single\/(\d+)/i', $url, $m)) {
                list($id, $type) = array($m[1], 'playlist');
            } elseif (preg_match('/#hash\=(\w+)/i', $url, $m)) {
                list($id, $type) = array($m[1], 'song');
            } elseif (preg_match('/album\/[single\/]*(\d+)/i', $url, $m)) {
                list($id, $type) = array($m[1], 'album');
            } elseif (preg_match('/singer\/[home\/]*(\d+)/i', $url, $m)) {
                list($id, $type) = array($m[1], 'artist');
            }
        } elseif (strpos($url, 'baidu.com') !== false) {
            $server = 'baidu';
            if (preg_match('/songlist\/(\d+)/i', $url, $m)) {
                list($id, $type) = array($m[1], 'playlist');
            } elseif (preg_match('/album\/(\d+)/i', $url, $m)) {
                list($id, $type) = array($m[1], 'album');
            } elseif (preg_match('/song\/(\d+)/i', $url, $m)) {
                list($id, $type) = array($m[1], 'song');
            } elseif (preg_match('/artist\/(\d+)/i', $url, $m)) {
                list($id, $type) = array($m[1], 'artist');
            }
        } else {
            return array();
        }

        if (is_array($id)) {
            $id = '';
        }
        return array('server' => $server, 'id' => $id, 'type' => $type);
    }

    /* ==================== 图片与 CDN ==================== */

    public static function getImageNumRandomArray($NeedSize, $images)
    {
        $NeedSize = (int) $NeedSize;
        $images = is_array($images) ? array_values($images) : array();
        $imageNum = count($images);
        if ($NeedSize <= 0 || $imageNum === 0) {
            return array();
        }

        $indexNumberArray = array();
        if ($NeedSize > $imageNum) {
            // 缩略图数量不足，重复不可避免
            while (count($indexNumberArray) < $NeedSize) {
                $indexNumberArray[] = $images[wp_rand(0, $imageNum - 1)];
            }
            return $indexNumberArray;
        }

        $pool = $images;
        shuffle($pool);
        return array_slice($pool, 0, $NeedSize);
    }

    /** 16 进制颜色转 rgb 颜色 */
    public static function hex2rgb($hexColor)
    {
        $color = str_replace('#', '', (string) $hexColor);
        if (strlen($color) > 3) {
            return hexdec(substr($color, 0, 2)) . ',' . hexdec(substr($color, 2, 2)) . ',' . hexdec(substr($color, 4, 2));
        }
        $r = substr($color, 0, 1) . substr($color, 0, 1);
        $g = substr($color, 1, 1) . substr($color, 1, 1);
        $b = substr($color, 2, 1) . substr($color, 2, 1);
        return hexdec($r) . ',' . hexdec($g) . ',' . hexdec($b);
    }

    public static function handle_preg_replace_callback($pattern, $callback, $subject)
    {
        return self::handleHtml($subject, function ($content) use ($callback, $pattern) {
            return preg_replace_callback($pattern, $callback, $content);
        });
    }

    public static function handle_preg_replace($pattern, $replacement, $subject)
    {
        return self::handleHtml($subject, function ($content) use ($replacement, $pattern) {
            return preg_replace($pattern, $replacement, $content);
        });
    }

    /**
     * 处理 HTML 文本，确保不会解析 code / pre / kbd / script / style 中的内容。
     * 算法与原实现一致，仅把 strpos 的真值判断改为 === false（原实现漏判位置 0）。
     *
     * @param string   $content
     * @param callable $callback
     * @return string
     */
    public static function handleHtml($content, $callback)
    {
        $content = (string) $content;
        $contentLength = strlen($content);
        if ($contentLength === 0) {
            return '';
        }

        $tags = array(
            '<code'   => '</code>',
            '<pre'    => '</pre>',
            '<kbd'    => '</kbd>',
            '<script' => '</script>',
            '<style'  => '</style>',
        );

        $segments = array();
        $replaceIndex = 0;
        $searchIndex = 0;

        while ($searchIndex < $contentLength) {
            $nearest = $contentLength;
            $nearestClose = '';
            foreach ($tags as $open => $close) {
                $pos = strpos($content, $open, $searchIndex);
                if ($pos !== false && $pos < $nearest) {
                    $nearest = $pos;
                    $nearestClose = $close;
                }
            }
            if ($nearestClose === '') {
                break;
            }

            $closePos = strpos($content, $nearestClose, $nearest);
            $end = ($closePos === false) ? $contentLength : $closePos + strlen($nearestClose);

            $segments[] = array($replaceIndex, $nearest);
            $replaceIndex = $end;
            $searchIndex = $end;
        }
        $segments[] = array($replaceIndex, $contentLength);

        $output = '';
        $cursor = 0;
        foreach ($segments as $segment) {
            list($start, $end) = $segment;
            if ($start > $cursor) {
                // 受保护区块（代码/脚本/样式）原样保留
                $output .= substr($content, $cursor, $start - $cursor);
            }
            $part = substr($content, $start, $end - $start);
            if (is_array($callback)) {
                $output .= call_user_func($callback[0] . '::' . $callback[1], $part);
            } else {
                $output .= $callback($part);
            }
            $cursor = $end;
        }
        if ($cursor < $contentLength) {
            $output .= substr($content, $cursor);
        }
        return $output;
    }

    public static function useSecondCDNUrl($imageSrc)
    {
        return false;
    }

    public static function returnImageSrcWithSuffix($imageSrc = null, $cdnType = null, $width = 0, $height = 0, $location = 'index', $process = true)
    {
        $mirror = self::getCdnUrl(self::useSecondCDNUrl($imageSrc) ? 1 : 0);
        if (!is_string($imageSrc) || $imageSrc === '' || $mirror === '') {
            return $imageSrc;
        }
        $source = wp_parse_url(html_entity_decode($imageSrc, ENT_QUOTES, 'UTF-8'));
        $home = wp_parse_url(home_url('/'));
        if (!is_array($source) || !is_array($home) || !isset($source['path'], $home['host'])
            || isset($source['user']) || isset($source['pass'])
            || (isset($source['scheme']) && !in_array(strtolower($source['scheme']), array('http', 'https'), true))) {
            return $imageSrc;
        }
        if (isset($source['host']) && (strcasecmp($source['host'], $home['host']) !== 0
            || ($source['port'] ?? null) !== ($home['port'] ?? null))) {
            return $imageSrc;
        }
        $basePath = untrailingslashit($home['path'] ?? '/');
        if (strpos($source['path'], $basePath . '/') !== 0) {
            return $imageSrc;
        }
        list($base, $mirrorType) = explode('|', $mirror, 2);
        $url = $base . substr($source['path'], strlen($basePath));
        // Signed, transformed and private URLs keep their original query intact.
        if (isset($source['query'])) {
            $url .= '?' . $source['query'];
        } elseif ($process) {
            $url .= self::getImageAddOn(mget(), true, $cdnType ?: $mirrorType, $width, $height, $location);
        }
        return isset($source['fragment']) ? $url . '#' . $source['fragment'] : $url;
    }

    /**
     * 云存储图片处理后缀
     *
     * @param mixed  $options  后台选项（mget() 单例或数组）
     * @param bool   $isLocal  是否本地服务器图片
     * @param string $cdnType  云服务商类型
     * @param int    $width
     * @param int    $height
     * @param string $location post 表示文章内图片，index 表示头图等
     * @return string
     */
    public static function getImageAddOn($options, $isLocal = false, $cdnType = null, $width = 0, $height = 0, $location = 'index')
    {
        $addOn = '';
        if (!$isLocal) {
            return $addOn;
        }
        if (self::getCdnUrl(0) === '') {
            return $addOn;
        }

        if ($cdnType === null) {
            $cdnArray = explode('|', self::getCdnUrl(0));
            $cdnType = isset($cdnArray[1]) ? trim($cdnArray[1]) : '';
        }

        $enabled = array_map('strval', self::checkArray(self::optionValue($options, 'cloudOptions')));
        if (!in_array('0', $enabled, true) || !in_array($cdnType, array('QINIU', 'UPYUN', 'ALIOSS', 'QCLOUD'), true)) {
            return $addOn;
        }

        $width = max(0, (int) $width);
        $height = max(0, (int) $height);
        $suffix = $location === 'post' ? trim((string) self::optionValue($options, 'imagePostSuffix', '')) : '';
        if ($suffix !== '' && !preg_match('/[\x00-\x20\x7f"\'<>#]/', $suffix)) {
            if ($cdnType === 'UPYUN') {
                return '!/' . ltrim($suffix, '!/');
            }
            if ($cdnType === 'QCLOUD' && $suffix[0] === '/') {
                return '?imageMogr2' . $suffix;
            }
            return '?' . ltrim($suffix, '?');
        }

        if ($cdnType === 'ALIOSS' && ($width || $height)) {
            return '?x-oss-process=image/resize,m_lfit' . ($width ? ',w_' . $width : '') . ($height ? ',h_' . $height : '');
        }
        if ($cdnType === 'QCLOUD' && ($width || $height)) {
            return '?imageMogr2/scrop/' . ($width ?: '') . 'x' . ($height ?: '');
        }
        if ($cdnType === 'UPYUN') {
            $resize = $width && $height ? '/fwfh/' . $width . 'x' . $height
                : ($width ? '/fw/' . $width : ($height ? '/fh/' . $height : ''));
            return '!' . $resize . '/compress/true';
        }
        if ($cdnType === 'QINIU') {
            $resize = ($width ? '/w/' . $width : '') . ($height ? '/h/' . $height : '');
            return $resize === '' ? '?imageslim' : '?imageView2/2' . $resize . '%7Cimageslim';
        }
        return '';
    }

    public static function returnDivLazyLoadHtml($originalSrc, $width, $height)
    {
        $placeholder = self::choosePlaceholder(mget());
        $originalSrc = self::returnImageSrcWithSuffix($originalSrc, null, $width, $height);

        if (in_array('lazyload', self::checkArray(mget('featuresetup')), true)) {
            $imageSrc = $placeholder;
            $lazyLoadHtml = 'data-original="' . esc_url($originalSrc) . '"';
        } else {
            $imageSrc = $originalSrc;
            $lazyLoadHtml = '';
        }

        return $lazyLoadHtml . ' style="background-image: url(' . esc_url($imageSrc) . ')"';
    }

    public static function checkArray($array)
    {
        return ($array === null || $array === '') ? array() : $array;
    }

    public static function returnImageLazyLoadHtml($base64, $originalSrc, $width, $height)
    {
        $placeholder = self::choosePlaceholder(mget());
        if (!$base64) {
            $originalSrc = self::returnImageSrcWithSuffix($originalSrc, null, $width, $height);
        }

        // 原主题用 data-original + JS 懒加载，该 JS 未移植会导致图片永远停在占位图。
        // 改为浏览器原生 lazy：无需 JS、无需占位图，并补尺寸避免布局位移。
        $attrs = ' src="' . esc_url($originalSrc) . '" decoding="async"';
        if (mget('featuresetup__lazyload')) {
            $attrs .= ' loading="lazy"';
        }
        if ($width > 0) {
            $attrs .= ' width="' . (int) $width . '"';
        }
        if ($height > 0) {
            $attrs .= ' height="' . (int) $height . '"';
        }
        return $attrs;
    }

    public static function choosePlaceholder($options)
    {
        $static = defined('STATIC_PATH') ? STATIC_PATH : HF_THEME_URL . 'assets/';
        return self::getExpertValue('loading_img', $static . 'img/loading.svg');
    }

    /** 获取随机头图目录下的图片文件名 */
    public static function getSjAllImages($dir)
    {
        $dir = (string) preg_replace('/[^A-Za-z0-9_\-]/', '', (string) $dir);
        if ($dir === '') {
            return array();
        }
        if (isset(self::$cache['img:' . $dir])) {
            return self::$cache['img:' . $dir];
        }

        $basedir = HF_THEME_DIR . 'assets/img/' . $dir;
        $ret = array();
        if (is_dir($basedir)) {
            foreach (scandir($basedir) as $item) {
                if ($item === '.' || $item === '..' || $item === '.DS_Store') {
                    continue;
                }
                if (is_file($basedir . '/' . $item)) {
                    $ret[] = $item;
                }
            }
        }
        self::$cache['img:' . $dir] = $ret;
        return $ret;
    }

    /* ==================== 站点统计 ==================== */

    /** 返回运行时间 */
    public static function getOpenDays()
    {
        $oldtime = trim((string) mget('startTime', ''));
        $date = $oldtime !== '' ? DateTimeImmutable::createFromFormat('!Y-m-d', $oldtime, wp_timezone()) : false;
        $catime = $date && $date->format('Y-m-d') === $oldtime ? $date->getTimestamp() : false;
        if ($catime === false) {
            // 未填写开始时间时回落到最早文章发布日期，避免显示 "null"
            $catime = self::earliestPostTime();
        }
        if (!$catime) {
            return sprintf(_mt('%d天'), 0);
        }
        $difference = time() - $catime;
        if ($difference < 0) {
            $difference = 0;
        }
        $year = floor($difference / 31536000);
        if ($year >= 1) {
            $day = floor(($difference - $year * 31536000) / 86400);
            return sprintf(_mt('%d年%d天'), $year, $day);
        }
        return sprintf(_mt('%d天'), floor($difference / 86400));
    }

    /** 最早已发布文章的时间戳，按小时缓存 */
    private static function earliestPostTime()
    {
        $cached = get_transient('hf_earliest_post_time');
        if ($cached !== false) {
            return (int) $cached;
        }
        $posts = get_posts(array(
            'post_type' => 'post',
            'post_status' => 'publish',
            'orderby' => 'date',
            'order' => 'ASC',
            'numberposts' => 1,
            'fields' => 'ids',
            'suppress_filters' => true,
        ));
        $ts = $posts ? (int) get_post_time('U', true, $posts[0]) : 0;
        set_transient('hf_earliest_post_time', $ts, HOUR_IN_SECONDS);
        return $ts;
    }

    /** 返回最后更新时间（友好格式） */
    public static function getLatestTime($obj)
    {
        $timestamp = self::getLatestTimestamp();
        if ($timestamp > 0) {
            return self::naturalDate($timestamp, 'short');
        }
        return '';
    }

    /** 返回最后更新时间戳 */
    public static function getLatestTimestamp()
    {
        if (isset(self::$cache['latestPost'])) {
            return self::$cache['latestPost'];
        }
        $cached = get_transient('hf_latest_post_ts');
        if ($cached !== false) {
            self::$cache['latestPost'] = (int) $cached;
            return (int) $cached;
        }

        global $wpdb;
        $sql = "SELECT MAX(post_modified_gmt) FROM {$wpdb->posts}
                WHERE post_status = %s AND post_type IN (%s, %s)";
        $gmt = $wpdb->get_var($wpdb->prepare($sql, 'publish', 'post', 'page'));
        $ts = $gmt ? strtotime($gmt . ' UTC') : -1;
        if ($ts === false) {
            $ts = -1;
        }

        set_transient('hf_latest_post_ts', $ts, 5 * MINUTE_IN_SECONDS);
        self::$cache['latestPost'] = $ts;
        return $ts;
    }

    public static function getLatestTimeCommentTimestamp()
    {
        if (isset(self::$cache['latestComment'])) {
            return self::$cache['latestComment'];
        }
        $cached = get_transient('hf_latest_comment_ts');
        if ($cached !== false) {
            self::$cache['latestComment'] = (int) $cached;
            return (int) $cached;
        }

        global $wpdb;
        $sql = "SELECT MAX(comment_date_gmt) FROM {$wpdb->comments} WHERE comment_approved = %s";
        $gmt = $wpdb->get_var($wpdb->prepare($sql, '1'));
        $ts = $gmt ? strtotime($gmt . ' UTC') : -1;
        if ($ts === false) {
            $ts = -1;
        }

        set_transient('hf_latest_comment_ts', $ts, 5 * MINUTE_IN_SECONDS);
        self::$cache['latestComment'] = $ts;
        return $ts;
    }

    /** 调试信息输出（受 FP_DEBUG_DISPLAY 控制） */
    public static function hEcho($text)
    {
        if (strtoupper(HF_CDN_Config::FP_DEBUG_DISPLAY) === 'ON') {
            echo wp_kses_post($text);
        }
    }

    public static function returnDefaultIfEmpty($target, $default)
    {
        return (trim((string) $target) === '') ? $default : $target;
    }

    public static function getWordsOfContentPost($content)
    {
        return mb_strlen(trim(wp_strip_all_tags((string) $content)), 'utf8');
    }

    /* ==================== 上传与远程抓取 ==================== */

    /**
     * @param string $blogUrl 站点地址（保留参数以兼容调用形态）
     * @param string $name    文件名（不含扩展名）
     * @param string $pic     图片地址或二进制数据
     * @param string $type    web 表示网络地址，local 表示二进制数据
     * @return string 上传后的地址，失败返回空串
     */
    public static function uploadPic($blogUrl, $name, $pic, $type)
    {
        $upload = wp_upload_dir();
        if (!empty($upload['error'])) {
            return '';
        }
        $dir = trailingslashit($upload['basedir']) . 'time/';
        if (!wp_mkdir_p($dir)) {
            return '';
        }

        $fileName = sanitize_file_name($name) . '.jpg';
        $file = $dir . $fileName;

        $img = ($type === 'web') ? self::getDataFromWebUrl($pic) : $pic;
        if (!is_string($img) || $img === '') {
            return '';
        }
        if (file_put_contents($file, $img) === false) {
            return '';
        }

        // 原主题用 ImgCompress 重编码压缩，这里改用 WP 原生图片编辑器
        $editor = wp_get_image_editor($file);
        if (!is_wp_error($editor)) {
            $editor->set_quality(80);
            $editor->save($file);
        }

        return trailingslashit($upload['baseurl']) . 'time/' . $fileName;
    }

    /** 原主题遗留的空实现，保留以维持调用契约 */
    public function returnBlogUrl()
    {
    }

    /**
     * 处理 $_FILES['file1'] 上传。
     *
     * @param string $blogUrl 站点地址（保留参数）
     * @param string $suffix  中文文件名时使用的扩展名
     * @return string 成功返回地址；失败返回 "-1"；上传错误返回错误码
     */
    public static function uploadFile($blogUrl, $suffix)
    {
        if (!isset($_FILES['file1']) || !is_array($_FILES['file1'])) {
            return '-1';
        }
        $file = $_FILES['file1'];
        $error = isset($file['error']) ? (int) $file['error'] : UPLOAD_ERR_NO_FILE;
        if ($error > 0) {
            return (string) $error;
        }
        if (empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
            return '-1';
        }

        $rawName = isset($file['name']) ? sanitize_file_name(wp_unslash($file['name'])) : '';
        if (preg_match('/[\x{4e00}-\x{9fa5}]/u', $rawName) > 0) {
            $rawName = md5($rawName) . $suffix;
        }

        $check = wp_check_filetype_and_ext($file['tmp_name'], $rawName);
        if (empty($check['ext']) || empty($check['type'])) {
            return '-1';
        }

        $upload = wp_upload_dir();
        if (!empty($upload['error'])) {
            return '-1';
        }
        $dir = trailingslashit($upload['basedir']) . 'files/';
        if (!wp_mkdir_p($dir)) {
            return '-1';
        }

        $destName = wp_unique_filename($dir, $rawName);
        if (!move_uploaded_file($file['tmp_name'], $dir . $destName)) {
            return '-1';
        }
        return trailingslashit($upload['baseurl']) . 'files/' . $destName;
    }

    /**
     * 抓取远程内容。wp_remote_get + 超时 + 体积上限 + 私网拒绝 + transient 缓存。
     *
     * @param string $url
     * @return string 失败返回空串
     */
    public static function getDataFromWebUrl($url)
    {
        $url = esc_url_raw(trim((string) $url));
        if ($url === '' || !self::isSafeRemoteUrl($url)) {
            return '';
        }

        $key = 'hf_url_' . md5($url);
        $cached = get_transient($key);
        if ($cached !== false) {
            return (string) $cached;
        }

        $response = wp_remote_get($url, array(
            'timeout'             => 10,
            'redirection'         => 3,
            'limit_response_size' => 2 * MB_IN_BYTES,
            'user-agent'          => '原主题Fluent/' . HF_Theme::version,
        ));
        if (is_wp_error($response) || (int) wp_remote_retrieve_response_code($response) !== 200) {
            return '';
        }
        $body = (string) wp_remote_retrieve_body($response);
        set_transient($key, $body, 15 * MINUTE_IN_SECONDS);
        return $body;
    }

    public static function isPluginAvailable($className, $dirName)
    {
        if (isset(self::$cache['plugin:' . $dirName])) {
            return self::$cache['plugin:' . $dirName];
        }

        $active = (array) get_option('active_plugins', array());
        if (is_multisite()) {
            $network = (array) get_site_option('active_sitewide_plugins', array());
            $active = array_merge($active, array_keys($network));
        }

        $found = false;
        foreach ($active as $plugin) {
            if (strpos($plugin, $dirName . '/') === 0 || $plugin === $dirName . '.php') {
                $found = true;
                break;
            }
        }
        self::$cache['plugin:' . $dirName] = $found;
        return $found;
    }

    /**
     * 加盐 md5。盐值与原主题完全一致，保证加密分类/文章密码与既有 cookie 兼容。
     *
     * @param string $data
     * @return string
     */
    public static function md5($data)
    {
        return md5('原主题!@#$%^&*()-=+@#$%$' . $data . '原主题!@#$%^&*()-=+@#$%$@#$%^&*');
    }

    /* ==================== 数组与时间线 ==================== */

    /** 二维数组去重 */
    public static function array_unset_tt($arr, $key)
    {
        $res = array();
        foreach ((array) $arr as $value) {
            if (!is_array($value) || !isset($value[$key])) {
                continue;
            }
            if (isset($res[$value[$key]])) {
                unset($value[$key]);
            } else {
                $res[$value[$key]] = $value;
            }
        }
        return $res;
    }

    public static function remove_last_comma($content)
    {
        // 先去掉尾部空白再判尾逗号：配置文本常以逗号加换行结尾，
        // 只比对最后一个字符会漏掉这种情况，导致 JSON 解析失败。
        $content = rtrim((string) $content);
        if (substr($content, -1) === ',') {
            return substr($content, 0, -1);
        }
        return $content;
    }

    public static function getTimelineRandomColor($index)
    {
        $color = array('light', 'info', 'dark', 'success', 'black', 'warning', 'primary', 'danger');
        $index = abs((int) $index) % count($color);
        return $color[$index];
    }

    /** timeline 没有日期的表头 */
    public static function getTimelineHeader($content, $type, $index, $isRandom = true, $color = '')
    {
        if ($isRandom && $color === '') {
            $color = self::getTimelineRandomColor($index);
        }
        $color = sanitize_html_class($color);
        $content = wp_kses_post($content);

        if ($type === 'small') {
            return '<div class="bg-' . $color . ' wrapper-sm m-l-n m-r-n m-b r r-2x">' . $content . '</div>';
        }
        $btn = ($color === 'light') ? 'btn-default' : 'btn-' . $color;
        return '<li class="tl-header"><div class="btn btn-sm ' . $btn . ' btn-rounded m-t-none">' . $content . '</div></li>';
    }

    /** timeline 有日期的 item */
    public static function getTimeLineItem($date, $content, $type, $index, $isRandom = true, $color = 'light')
    {
        if ($isRandom) {
            $color = self::getTimelineRandomColor($index);
        }
        $color = sanitize_html_class($color);
        $date = esc_html($date);
        $content = wp_kses_post($content);

        if ($type === 'small') {
            $border = ($color === 'light') ? '' : $color;
            return '<div class="sl-item b-' . $border . ' b-l"><div class="m-l">'
                . '<div class="text-muted">' . $date . '</div><p>' . $content . '</p>'
                . '</div></div>';
        }

        if ($color === 'light') {
            return '<li class="tl-item"><div class="tl-wrap">'
                . '<span class="tl-date">' . $date . '</span>'
                . '<div class="tl-content panel padder b-a"><span class="arrow left pull-up"></span>'
                . '<div>' . $content . '</div></div></div></li>';
        }

        return '<li class="tl-item"><div class="tl-wrap b-' . $color . '">'
            . '<span class="tl-date">' . $date . '</span>'
            . '<div class="tl-content panel padder h5 l-h bg-' . $color . '">'
            . '<span class="arrow arrow-' . $color . ' left pull-up" aria-hidden="true"></span>'
            . $content . '</div></div></li>';
    }

    /* ==================== 静态资源输出 ==================== */

    public static function getFileName($name)
    {
        if (HF_CDN_Config::DEVELOPER_DEBUG == 1) {
            echo esc_html(str_replace('.min.', '.', $name));
        } else {
            echo esc_html($name);
        }
    }

    public static function getFileList($dirName, $type, $exclude = '')
    {
        $dirName = (string) preg_replace('/[^A-Za-z0-9_\-]/', '', (string) $dirName);
        $type = ($type === 'css') ? 'css' : 'js';
        $basedir = HF_THEME_DIR . 'assets/' . $type . '/' . $dirName;
        if (!is_dir($basedir)) {
            return;
        }
        $static = defined('STATIC_PATH') ? STATIC_PATH : HF_THEME_URL . 'assets/';

        $arr = preg_grep('/^.+?\.' . $type . '$/', scandir($basedir));
        foreach ($arr as $v) {
            if (($exclude === '' || strpos($v, $exclude) === false) && strpos($v, 'min.') === false) {
                $url = $static . $type . '/' . $dirName . '/' . $v;
                if ($type === 'css') {
                    echo '<link rel="stylesheet" href="' . esc_url($url) . '" type="text/css" />' . "\n";
                } else {
                    echo '<script src="' . esc_url($url) . '"></script>' . "\n";
                }
            }
        }
    }

    public static function singleToQuote($str)
    {
        return trim(str_replace('\'', '"', (string) $str));
    }

    /* ==================== Emoji ==================== */

    public static function get_first_emoji($str)
    {
        $str = (string) $str;
        if (mb_strlen($str) < 1) {
            return '';
        }
        $mbSubstr = mb_substr($str, 0, 1, 'utf-8');
        return (strlen($mbSubstr) >= 4) ? $mbSubstr : '';
    }

    public static function has_special_char($str)
    {
        $str = (string) $str;
        $len = mb_strlen($str);
        if ($len < 1) {
            return false;
        }
        for ($i = 0; $i < $len; $i++) {
            if (strlen(mb_substr($str, $i, 1, 'utf-8')) < 4) {
                return false;
            }
        }
        return true;
    }

    /* ==================== 数据对象 ==================== */

    /** WordPress 只有 mysqli 驱动，保留方法以兼容调用方 */
    public static function getAdapterDriver()
    {
        return 'mysql';
    }

    /**
     * 根据 ID 获取单个数据对象。
     *
     * @param string $table contents / comments / metas / users
     * @param int    $pkId
     * @return WP_Post|WP_Comment|WP_Term|WP_User|null
     */
    public static function widgetById($table, $pkId)
    {
        $pkId = (int) $pkId;
        if ($pkId <= 0) {
            return null;
        }
        switch (strtolower((string) $table)) {
            case 'contents':
                return get_post($pkId) ?: null;
            case 'comments':
                return get_comment($pkId) ?: null;
            case 'metas':
                $term = get_term($pkId);
                return ($term && !is_wp_error($term)) ? $term : null;
            case 'users':
                return get_userdata($pkId) ?: null;
        }
        return null;
    }

    /* ==================== 搜索 ==================== */

    /**
     * @param array $item
     * @param bool  $isLogin
     * @return bool
     */
    public static function filterSearchItem($item, $isLogin = null)
    {
        $id = (int) ($item['cid'] ?? 0);
        return $id > 0 && HF_Content_Access::isPublic($id);
    }

    public static function searchGetResult($_thisText, $isLogin, $summaryNam = 20)
    {
        $_thisText = trim((string) $_thisText);
        if ($_thisText === '') {
            return array();
        }

        $cache = self::searchIndex();
        if (!$cache) {
            return array();
        }

        $summaryNam = max(1, (int) $summaryNam);
        $searchArray = preg_split('/\s+/u', $_thisText);
        $searchArray = self::checkArray($searchArray);
        if (count($searchArray) > 1) {
            $searchArray[] = $_thisText;
        }
        $searchArray = array_values(array_unique($searchArray));

        $searchResultArray = array();
        foreach ($cache as $item) {
            if (!self::filterSearchItem($item, $isLogin)) {
                continue;
            }

            $post = get_post((int) $item['cid']);
            $ret = array(
                'path'    => get_permalink($post),
                'title'   => esc_html(wp_strip_all_tags($post->post_title)),
                'content' => '',
            );

            $rawContent = HF_Content_Access::stripRestrictedBlocks($post->post_content);
            $rawContent = trim(wp_strip_all_tags(HF_CommonContent::returnExceptShortCodeContent($rawContent)));

            $isMatch = false;
            $isContentMatch = false;
            foreach ($searchArray as $thisText) {
                if (trim($thisText) === '') {
                    continue;
                }
                $post_content = (!$isContentMatch) ? $rawContent : wp_strip_all_tags($ret['content']);
                $content_ok = mb_stripos($post_content, $thisText);
                $title_ok = mb_stripos(wp_strip_all_tags($ret['title']), $thisText);

                if ($content_ok === false && $title_ok === false) {
                    continue;
                }

                $highlight = '<mark class="text_match">' . esc_html($thisText) . '</mark>';

                if ($title_ok !== false) {
                    $ret['title'] = str_ireplace($thisText, $highlight, $ret['title']);
                    if (!$isContentMatch) {
                        $ret['content'] = mb_substr($post_content, 0, min($summaryNam, mb_strlen($rawContent)), 'utf-8');
                    }
                }

                if ($content_ok !== false) {
                    if (!$isContentMatch) {
                        $start = (int) max(0, $content_ok - $summaryNam / 2);
                        $contentMatch = mb_substr($post_content, $start, min($summaryNam, mb_strlen($post_content) - $start), 'utf-8');
                    } else {
                        $contentMatch = $ret['content'];
                    }
                    $ret['content'] = str_ireplace($thisText, $highlight, $contentMatch);
                    $isContentMatch = true;
                }
                $isMatch = true;
            }

            if ($isMatch) {
                $ret['title'] = wp_kses($ret['title'], array('mark' => array('class' => true)));
                $ret['content'] = wp_kses($ret['content'], array('mark' => array('class' => true)));
                $searchResultArray[] = $ret;
            }
        }

        return self::array_unset_tt($searchResultArray, 'path');
    }

    /* ==================== URL ==================== */

    public static function get_tag_base_url()
    {
        $base_url = !empty($GLOBALS['request_url'])
            ? (string) $GLOBALS['request_url']
            : self::currentRequestUrl();

        $base_url = str_replace(
            array(
                '&_pjax=%23content', '?_pjax=%23content', '_pjax=%23content',
                '&_pjax=%23post-comment-list', '?_pjax=%23post-comment-list', '_pjax=%23post-comment-list',
            ),
            '',
            $base_url
        );
        if (self::endsWith($base_url, '?')) {
            $base_url = rtrim($base_url, '?');
        }
        if (strpos($base_url, 'comment-page-') !== false) {
            $url_array = explode('/', $base_url);
            array_pop($url_array);
            $base_url = implode('/', $url_array);
        }

        $parts = parse_url($base_url);
        if (!is_array($parts) || empty($parts['host'])) {
            return untrailingslashit(home_url('/'));
        }
        $scheme = isset($parts['scheme']) ? $parts['scheme'] : (is_ssl() ? 'https' : 'http');
        $path = isset($parts['path']) ? $parts['path'] : '';
        return $scheme . '://' . $parts['host'] . $path;
    }

    /* ==================== 内部辅助 ==================== */

    /** 从选项单例 / 数组 / 对象中读取一个选项 */
    private static function optionValue($options, $key, $default = null)
    {
        if ($options instanceof HF_Settings) {
            return $options->get($key, $default);
        }
        if (is_array($options)) {
            return array_key_exists($key, $options) ? $options[$key] : $default;
        }
        if (is_object($options) && isset($options->{$key})) {
            return $options->{$key};
        }
        return mget($key, $default);
    }

    /** 站点时区相对 UTC 的偏移秒数（原 $options->timezone - idate('Z')） */
    private static function timezoneOffset($timestamp)
    {
        try {
            $date = new DateTimeImmutable('@' . (int) $timestamp);
            return $date->setTimezone(wp_timezone())->getOffset();
        } catch (Exception $e) {
            return (int) get_option('gmt_offset', 0) * HOUR_IN_SECONDS;
        }
    }

    /** 兼容 WP_Comment 与原主题评论对象/数组的字段读取 */
    private static function commentField($obj, $field)
    {
        $map = array(
            'mail'   => 'comment_author_email',
            'author' => 'comment_author',
            'parent' => 'comment_parent',
        );
        $wpField = isset($map[$field]) ? $map[$field] : $field;

        if (is_array($obj)) {
            if (isset($obj[$field])) {
                return $obj[$field];
            }
            return isset($obj[$wpField]) ? $obj[$wpField] : '';
        }
        if (is_object($obj)) {
            if (isset($obj->{$field})) {
                return $obj->{$field};
            }
            if (isset($obj->{$wpField})) {
                return $obj->{$wpField};
            }
        }
        return '';
    }

    /** 读取 cookie（净化后） */
    private static function cookieGet($key)
    {
        if (!isset($_COOKIE[$key])) {
            return '';
        }
        return sanitize_text_field(wp_unslash($_COOKIE[$key]));
    }

    /** 当前请求的完整 URL */
    private static function currentRequestUrl()
    {
        $host = isset($_SERVER['HTTP_HOST']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_HOST'])) : '';
        $uri = isset($_SERVER['REQUEST_URI']) ? sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'])) : '/';
        if ($host === '') {
            return home_url($uri);
        }
        $scheme = is_ssl() ? 'https' : 'http';
        return esc_url_raw($scheme . '://' . $host . $uri);
    }

    /** 由 parse_url 片段重建 URL（原公共 URL 拼装工具） */
    private static function buildUrl(array $parts)
    {
        $url = '';
        if (!empty($parts['scheme'])) {
            $url .= $parts['scheme'] . '://';
        }
        if (!empty($parts['user'])) {
            $url .= $parts['user'];
            if (!empty($parts['pass'])) {
                $url .= ':' . $parts['pass'];
            }
            $url .= '@';
        }
        if (!empty($parts['host'])) {
            $url .= $parts['host'];
        }
        if (!empty($parts['port'])) {
            $url .= ':' . $parts['port'];
        }
        if (!empty($parts['path'])) {
            $url .= $parts['path'];
        }
        if (!empty($parts['query'])) {
            $url .= '?' . $parts['query'];
        }
        if (!empty($parts['fragment'])) {
            $url .= '#' . $parts['fragment'];
        }
        return $url;
    }

    /**
     * SSRF 防护：只允许 http(s)，拒绝本地/私网/保留地址。
     */
    private static function isSafeRemoteUrl($url)
    {
        $parts = wp_parse_url($url);
        if (!is_array($parts) || empty($parts['host']) || empty($parts['scheme'])) {
            return false;
        }
        if (!in_array(strtolower($parts['scheme']), array('http', 'https'), true)) {
            return false;
        }

        $host = strtolower($parts['host']);
        if ($host === 'localhost' || $host === '0' || substr($host, -6) === '.local') {
            return false;
        }

        $ip = filter_var($host, FILTER_VALIDATE_IP) ? $host : gethostbyname($host);
        if (!filter_var($ip, FILTER_VALIDATE_IP)) {
            return false;
        }
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return false;
        }
        // 拒绝与本站同主机，避免回环抓取
        $siteHost = strtolower((string) wp_parse_url(home_url(), PHP_URL_HOST));
        if ($siteHost !== '' && $host === $siteHost) {
            return false;
        }
        return true;
    }

    /**
     * 搜索索引。结构与配套插件写入的 search 缓存一致：
     * path / title / content / date / cid / info{type,start,end}
     *
     * 读取顺序：插件缓存层 → 同一存储位直读 → 就地构建兜底。
     */
    private static function searchIndex()
    {
        if (isset(self::$cache['searchIndex'])) {
            return self::$cache['searchIndex'];
        }

        $index = null;

        // 1) 配套插件缓存层（分组 search / 键 search，值为 JSON 字符串）
        if (class_exists('HFC_CacheUtil')) {
            $cache = new HFC_CacheUtil('search');
            $index = self::decodeIndex($cache->cacheRead('search'));
        }

        // 2) 插件未加载时直读同一存储位（永久条目落在非 autoload option）
        if ($index === null) {
            $name = 'hfc_c_search_' . md5('search');
            $raw = get_transient($name);
            if ($raw === false) {
                $raw = get_option($name, false);
            }
            $index = self::decodeIndex($raw);
        }

        // 3) 兜底：无插件索引时就地构建并短期缓存，保证搜索始终可用
        if ($index === null) {
            $index = get_transient('hf_search_cache');
            if (!is_array($index)) {
                $index = self::buildSearchIndex();
                set_transient('hf_search_cache', $index, HOUR_IN_SECONDS);
            }
        }

        self::$cache['searchIndex'] = $index;
        return $index;
    }

    private static function decodeIndex($raw)
    {
        if ($raw === false || $raw === null || $raw === '') {
            return null;
        }
        if (is_array($raw)) {
            return $raw;
        }
        $decoded = json_decode((string) $raw, true);
        return is_array($decoded) ? $decoded : null;
    }

    private static function buildSearchIndex()
    {
        $posts = get_posts(array(
            'post_type'      => array('post', 'page'),
            'post_status'    => 'publish',
            'has_password'   => false,
            'numberposts'    => 500,
            'orderby'        => 'modified',
            'order'          => 'DESC',
            'suppress_filters' => true,
        ));

        $index = array();
        foreach ($posts as $post) {
            if (!HF_Content_Access::isPublic($post)) {
                continue;
            }

            $index[] = array(
                'path'    => get_permalink($post),
                'title'   => $post->post_title,
                'content' => HF_Content_Access::stripRestrictedBlocks($post->post_content),
                'date'    => $post->post_date,
                'cid'     => (int) $post->ID,
                'info'    => array('type' => 'normal'),
            );
        }
        return $index;
    }
}
