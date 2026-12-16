<?php
/**
 * I18n.php —— 移植自 原主题 libs/I18n.php。
 *
 * 架构保持一致：单例 + 惰性加载语言包 + 键值翻译表 + 日期格式表。
 * 语言包仍从主题根目录的 lang/ 与 usr/lang/ 读取（后台界面走 lang/settings/），
 * 未命中翻译时回落到 WordPress 文本域 __($string, 'fluentpress')。
 *
 * 性能：语言包只加载一次；目录扫描结果与文件存在性做请求内静态缓存。
 */

if (!defined('ABSPATH')) exit;

require_once HF_THEME_DIR . 'libs/Lang.php';

class HF_I18n
{
    /** @var HF_I18n|null 一个实例 */
    private static $instance = null;

    private $locale;
    private $loadedLangs = array();
    private $dateFormat = null;
    private $isSettingsPage = false;
    private $loaded = false;
    private $loadSucceed = false;

    private function loadLangIfNotLoad()
    {
        if (!$this->loaded) {
            if (empty($this->locale)) {
                $this->locale = $this->acceptLocale();
            }
            $this->loadedLangs = array();
            $this->loadLang($this->locale);
            $this->loaded = true;
        }
    }

    private function setLocale($locale)
    {
        $this->locale = $locale;
        $this->loaded = false;
    }

    private function setIsSettingPages($is)
    {
        $this->isSettingsPage = (bool) $is;
        $this->loaded = false;
    }

    /** 解析浏览器 Accept-Language，挑选本地存在的语言包 */
    private function acceptLocale()
    {
        $header = isset($_SERVER['HTTP_ACCEPT_LANGUAGE'])
            ? sanitize_text_field(wp_unslash($_SERVER['HTTP_ACCEPT_LANGUAGE']))
            : '';
        if ($header === '') {
            return 'en';
        }

        $accepts = explode(',', $header);
        $acceptLocales = array();
        foreach ($accepts as $lang) {
            $lang = trim($lang);
            $q = '1.0';
            if (preg_match('/^([a-zA-Z0-9\-\_]+);q=([0-9\.]+)$/i', $lang, $matched)) {
                $q = $matched[2];
                $acceptLocales[$q] = $matched[1];
            } elseif (preg_match('/^([a-zA-Z0-9\-\_]+)$/i', $lang, $matched)) {
                $acceptLocales[$q] = $lang;
            } else {
                continue;
            }

            $locale = str_replace('-', '_', $acceptLocales[$q]);
            $parts = explode('_', $locale, 2);
            if (count($parts) === 2) {
                $locale = strtolower($parts[0]) . '_' . strtoupper($parts[1]);
            }
            $acceptLocales[$q] = $locale;
        }

        $resultLocale = '';
        if (count($acceptLocales) > 1) {
            $keys = array_keys($acceptLocales);
            rsort($keys, SORT_NUMERIC);
            $langs = HF_I18n_Options::listLocaleFiles();
            foreach ($keys as $key) {
                $locale = $acceptLocales[$key];
                if (in_array($locale, $langs, true)) {
                    $resultLocale = $locale;
                    break;
                }
                $parts = explode('_', $locale, 2);
                if (in_array($parts[0], $langs, true)) {
                    $resultLocale = $parts[0];
                    break;
                }
            }
        } else {
            $resultLocale = (string) array_shift($acceptLocales);
        }

        return $resultLocale === '' ? 'en' : $resultLocale;
    }

    private function loadLang($locale)
    {
        if ($this->isSettingsPage) {
            $this->doLoadLang($locale, 'lang/settings');
        } else {
            $this->doLoadLang($locale, 'lang');
            $this->doLoadLang($locale, 'usr/lang');
        }
    }

    /**
     * 载入一个语言包文件。类名同时兼容原主题命名与 HF_ 前缀命名
     * （PHP 类名大小写不敏感，lang_zh_CN 可命中 Lang_zh_CN）。
     */
    private function doLoadLang($locale, $path)
    {
        $locale = (string) preg_replace('/[^A-Za-z0-9_\-]/', '', (string) $locale);
        if ($locale === '') {
            return;
        }
        $file = HF_THEME_DIR . $path . '/' . $locale . '.php';
        if (!is_file($file)) {
            return;
        }

        $base = str_replace('/', '_', $path) . '_' . $locale;
        $candidates = array('HF_' . $base, $base);
        $lang = null;
        foreach ($candidates as $className) {
            if (!class_exists($className)) {
                require_once $file;
            }
            if (class_exists($className)) {
                $lang = new $className();
                break;
            }
        }

        if (!($lang instanceof HF_Lang)) {
            return;
        }

        $translated = $lang->translated();
        if (is_array($translated)) {
            $this->loadedLangs = array_merge($this->loadedLangs, $translated);
            $this->loadSucceed = true;
        }

        $format = $lang->dateFormat();
        if (empty($format) && empty($this->dateFormat)) {
            $fallback = self::wpDateFormat();
            $format = array('simple' => $fallback, 'detail' => $fallback);
        }
        if (!empty($format)) {
            $this->dateFormat = $format;
        }
    }

    /** 站点日期格式回落（原主题回落 to mget()->postDateFormat） */
    private static function wpDateFormat()
    {
        $format = mget('postDateFormat', null);
        if (!empty($format)) {
            return $format;
        }
        $format = get_option('date_format');
        return $format ? $format : 'Y-m-d';
    }

    private function doTranslate($string)
    {
        $this->loadLangIfNotLoad();
        if (is_array($this->loadedLangs) && array_key_exists($string, $this->loadedLangs)) {
            return $this->loadedLangs[$string];
        }
        return __($string, 'fluentpress');
    }

    private static function Instance()
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /* begin */

    public static function setLang($locale)
    {
        if ($locale === '') {
            $locale = 'zh_CN';
        }
        if (strtoupper((string) $locale) !== 'AUTO') {
            $instance = self::Instance();
            $instance->setLocale($locale);
        }
    }

    public static function getLang()
    {
        $instance = self::Instance();
        $instance->loadLangIfNotLoad();
        return $instance->locale;
    }

    public static function loadAsSettingsPage($is)
    {
        $instance = self::Instance();
        $instance->setIsSettingPages($is);
    }

    public static function translate($string)
    {
        $instance = self::Instance();
        return $instance->doTranslate($string);
    }

    public static function dateFormat($type = 'simple')
    {
        $instance = self::Instance();
        $instance->loadLangIfNotLoad();
        if (is_array($instance->dateFormat) && isset($instance->dateFormat[$type])) {
            return $instance->dateFormat[$type];
        }
        if (is_array($instance->dateFormat) && isset($instance->dateFormat['simple'])) {
            return $instance->dateFormat['simple'];
        }
        return self::wpDateFormat();
    }
}

/**
 * 国际化语言后台配置类 —— 原 I18n_Options。
 * public 方法名与参数保持 listLangs / listLocaleFiles 不变。
 */
class HF_I18n_Options
{
    /** @var array 请求内缓存：相对目录 => 语言文件名列表 */
    private static $localeFilesCache = array();

    private static function doListLocalFiles($path)
    {
        if (isset(self::$localeFilesCache[$path])) {
            return self::$localeFilesCache[$path];
        }

        $dir = HF_THEME_DIR . $path;
        if (!is_dir($dir)) {
            self::$localeFilesCache[$path] = array();
            return array();
        }

        $langs = array();
        foreach (scandir($dir) as $filename) {
            if ($filename === '.' || $filename === '..') {
                continue;
            }
            if (!is_file($dir . '/' . $filename)) {
                continue;
            }
            if (substr($filename, -4) !== '.php' || $filename[0] === '.') {
                continue;
            }
            $langs[] = substr($filename, 0, -4);
        }

        self::$localeFilesCache[$path] = $langs;
        return $langs;
    }

    /** 获取具体路径下的语言文件，并返回 locale => 语言名 */
    private static function doListLangs($path)
    {
        $dir = HF_THEME_DIR . $path;
        if (!is_dir($dir)) {
            return array();
        }

        $langs = array();
        foreach (self::doListLocalFiles($path) as $filename) {
            $file = $dir . '/' . $filename . '.php';
            if (!is_readable($file)) {
                continue;
            }

            $base = str_replace('/', '_', $path) . '_' . $filename;
            $lang = null;
            foreach (array('HF_' . $base, $base) as $className) {
                if (!class_exists($className)) {
                    require_once $file;
                }
                if (class_exists($className)) {
                    $lang = new $className();
                    break;
                }
            }

            if (!($lang instanceof HF_Lang)) {
                continue;
            }
            $locale = $lang->locale();
            $name = $lang->name();
            if (!empty($locale) && !empty($name)) {
                $langs[$locale] = $name;
            }
        }
        return $langs;
    }

    public static function listLangs($isSettingsPage = false)
    {
        if ($isSettingsPage) {
            return self::doListLangs('lang/settings');
        }
        return array_merge(
            array('auto' => 'Auto'),
            self::doListLangs('lang'),
            self::doListLangs('usr/lang')
        );
    }

    public static function listLocaleFiles($isSettingsPage = false)
    {
        if ($isSettingsPage) {
            $langs = self::doListLocalFiles('lang/settings');
        } else {
            $langs = array_merge(self::doListLocalFiles('lang'), self::doListLocalFiles('usr/lang'));
        }
        return array_values(array_unique($langs));
    }
}

if (!function_exists('_mt')) {
    /** 翻译并按 vsprintf 填参，参数形态与原主题一致 */
    function _mt($string)
    {
        if (func_num_args() <= 1) {
            return HF_I18n::translate($string);
        }
        $args = func_get_args();
        array_shift($args);
        return vsprintf(HF_I18n::translate($string), $args);
    }
}

if (!function_exists('_me')) {
    /** 翻译并输出（按语境做 kses 过滤） */
    function _me()
    {
        $args = func_get_args();
        echo wp_kses_post(call_user_func_array('_mt', $args));
    }
}

if (!function_exists('_mn')) {
    function _mn($single, $plural, $number)
    {
        return $number > 1 ? HF_I18n::translate($plural) : HF_I18n::translate($single);
    }
}