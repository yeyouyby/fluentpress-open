<?php
/**
 * Device.php —— 移植自 原主题 libs/component/Device.php。
 * 设备/浏览器能力探测，public 方法名与判定语义保持一致。
 *
 * 变更点：
 *   - UA 与判定结果做请求内静态缓存，避免重复 strtolower / preg_match。
 *   - strpos 判定统一改为 !== false（原实现用真值判断，位置 0 会误判）。
 *   - HTTP_ACCEPT / HTTP_USER_AGENT 读取经过净化。
 */

if (!defined('ABSPATH')) exit;

class HF_Device
{
    private static $_userAgent = null;

    /** @var array 请求内缓存：探测表达式 => 结果 */
    private static $checkCache = array();

    private static function getUserAgent()
    {
        if (self::$_userAgent === null) {
            $raw = isset($_SERVER['HTTP_USER_AGENT'])
                ? sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT']))
                : '';
            self::$_userAgent = strtolower($raw);
        }
        return self::$_userAgent;
    }

    public static function isMobile()
    {
        return self::is('Mobile');
    }

    public static function isPhone()
    {
        if (self::isTablet()) {
            return false;
        }
        return self::is(array('Android', 'iPhone', 'iPod', 'Phone'));
    }

    public static function isTablet()
    {
        return self::is(array('iPad', 'Tablet'));
    }

    public static function isWindowsAboveVista()
    {
        return self::isWindows() && self::getWindowsNTVersion() >= 6;
    }

    public static function isWindowsBlowXp()
    {
        return self::isWindows() && self::getWindowsNTVersion() < 6;
    }

    public static function isWindowsBlowWin8()
    {
        return self::isWindows() && self::getWindowsNTVersion() <= 6.1;
    }

    public static function isWindows()
    {
        return self::is('Windows');
    }

    public static function isMacOSX()
    {
        return self::is('Macintosh');
    }

    public static function isSpider()
    {
        return self::is(array(
            'Spider', 'YodaoBot', 'Googlebot', 'Bingbot', 'Slurp', 'MSNBot',
            'DuckDuckBot', 'YandexBot', 'yahoo-blogs', 'psbot', 'ia_archiver',
        ));
    }

    public static function isELCapitanOrAbove()
    {
        $version = self::getMacOSXVersion();
        return ($version && $version >= 11);
    }

    public static function isSierraOrAbove()
    {
        $version = self::getMacOSXVersion();
        return ($version && $version >= 12);
    }

    public static function getMacOSXVersion()
    {
        // Mac OS X 10_11_4
        if (preg_match('/^.+Mac\s+OS\s+X\s+\d+[^a-zA-Z0-9]+(\d+).*$/i', self::getUserAgent(), $matches)) {
            return intval($matches[1]);
        }
        return false;
    }

    public static function getWindowsNTVersion()
    {
        // Windows NT 6.1
        if (preg_match('/^.*Windows\s+NT\s+([0-9\.]+).*$/i', self::getUserAgent(), $matches)) {
            return doubleval($matches[1]);
        }
        return false;
    }

    public static function isIE()
    {
        return self::check(array('Trident', 'Windows'), true);
    }

    public static function isSafari()
    {
        return self::check(array('Safari', 'Version/'), true)
            && !self::check(array('Chrome', 'Opera', 'OPR', 'QQ'), false);
    }

    public static function is($is, $not = array(), $needAllMatch = false)
    {
        if (empty($not)) {
            return self::check($is, $needAllMatch);
        }
        return self::check($is, $needAllMatch) && !self::check($not, $needAllMatch);
    }

    /** 是否适合启用毛玻璃（Fluent Acrylic）背景滤镜 */
    public static function shouldEnableBlurFilter()
    {
        if (self::check(array('Firefox')) || self::is(array('Chrome'), array('Edge'))) {
            return false;
        }
        if (self::isMobile() && self::check(array('Android'))) {
            return false;
        }
        return true;
    }

    public static function canEnableWebP()
    {
        $accept = isset($_SERVER['HTTP_ACCEPT'])
            ? sanitize_text_field(wp_unslash($_SERVER['HTTP_ACCEPT']))
            : '';
        return strpos($accept, 'image/webp') !== false;
    }

    private static function check($items, $needAllMatch = false)
    {
        $ua = self::getUserAgent();
        if ($ua === '') {
            return false;
        }

        $key = (is_array($items) ? implode('|', $items) : (string) $items) . '#' . ($needAllMatch ? '1' : '0');
        if (isset(self::$checkCache[$key])) {
            return self::$checkCache[$key];
        }

        if (is_array($items)) {
            if ($needAllMatch) {
                $res = true;
                foreach ($items as $item) {
                    if (strpos($ua, strtolower($item)) === false) {
                        $res = false;
                        break;
                    }
                }
            } else {
                $res = false;
                foreach ($items as $item) {
                    if (strpos($ua, strtolower($item)) !== false) {
                        $res = true;
                        break;
                    }
                }
            }
        } else {
            $res = strpos($ua, strtolower($items)) !== false;
        }

        self::$checkCache[$key] = $res;
        return $res;
    }
}