<?php
/**
 * 选项访问器 —— 移植自 原主题 libs/Options.php 的 HF_Settings 单例。
 * 保留 mget()/mset() 调用形态与 `key__member` 复选成员判定语义；
 * 存储层由 Typecho theme options 换为 WordPress 单一 autoload option。
 */

if (!defined('ABSPATH')) exit;

class HF_Settings
{
    const OPTION_KEY = 'hf_options';
    const BACKUP_KEY = 'hf_options_backup';

    private static $instance = null;

    /** @var array 持久化选项 */
    private $options = array();

    /** @var array 运行时覆盖（mset），不写库 */
    private $localStorage = array();

    /** @var array schema 注册的默认值 */
    private $defaults = array();

    /** @var WP_User|null */
    public $currentUser = null;

    private function __construct()
    {
        $stored = get_option(self::OPTION_KEY, array());
        $this->options = is_array($stored) ? $stored : array();
        $this->currentUser = wp_get_current_user();
    }

    public static function instance(): HF_Settings
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /** schema 注册默认值，供未保存时回落 */
    public static function registerDefaults(array $defaults): void
    {
        $self = self::instance();
        $self->defaults = array_merge($self->defaults, $defaults);
    }

    public function defaults(): array
    {
        return $this->defaults;
    }

    public function all(): array
    {
        return array_merge($this->defaults, $this->options);
    }

    public function __get($key)
    {
        return $this->get($key);
    }

    public function __set($key, $value)
    {
        $this->set($key, $value);
    }

    public function __call($name, $args)
    {
        echo wp_kses_post($this->get($name, $args[0] ?? null));
    }

    /**
     * 取值优先级：运行时覆盖 → 持久化 → schema 默认 → 调用方默认。
     * `option__member` 形式返回该成员是否被勾选（布尔）。
     */
    public function get($key, $default = null)
    {
        if (array_key_exists($key, $this->localStorage)) {
            $value = $this->localStorage[$key];
        } elseif (array_key_exists($key, $this->options)) {
            $value = $this->options[$key];
        } elseif (array_key_exists($key, $this->defaults)) {
            $value = $this->defaults[$key];
        } else {
            $value = $this->environment($key);
        }

        if ($value !== null && $value !== '') {
            return $value;
        }

        if (strpos($key, '__') > 0) {
            list($option, $member) = preg_split('/__/', $key, 2);
            $haystack = $this->get($option);
            if (is_array($haystack) && $member !== '') {
                return in_array($member, array_map('strval', array_filter($haystack, 'is_scalar')), true);
            }
            return false;
        }

        return $default;
    }

    /** Typecho 侧由 Widget_Options 提供的环境量，在 WP 侧等价映射 */
    private function environment($key)
    {
        switch ($key) {
            case 'siteUrl':
            case 'rootUrl':
                return home_url('/');
            case 'themeUrl':
                return get_template_directory_uri() . '/';
            case 'themeDir':
                return get_template_directory() . '/';
            case 'adminUrl':
                return admin_url();
            case 'siteName':
                return get_bloginfo('name');
            case 'description':
                return get_bloginfo('description');
            case 'lang':
                return get_bloginfo('language');
            case 'charset':
                return get_bloginfo('charset');
        }
        return null;
    }

    public function set()
    {
        $args = func_get_args();
        if (!$args) {
            return;
        }
        $key = array_shift($args);
        if (empty($args)) {
            unset($this->localStorage[$key]);
        } elseif (count($args) === 1) {
            if ($args[0] === null) {
                unset($this->localStorage[$key]);
            } else {
                $this->localStorage[$key] = $args[0];
            }
        } else {
            $this->localStorage[$key] = $args;
        }
    }

    public static function stored(): array
    {
        $values = get_option(self::OPTION_KEY, array());
        return is_array($values) ? $values : array();
    }

    public static function persist(array $values): bool
    {
        if (self::stored() !== $values && !update_option(self::OPTION_KEY, $values, true)
            && self::stored() !== $values) {
            return false;
        }
        $self = self::instance();
        $self->options = $values;
        $self->localStorage = array();
        return true;
    }

    public static function backup(): bool
    {
        $values = self::stored();
        return get_option(self::BACKUP_KEY, null) === $values
            || update_option(self::BACKUP_KEY, $values, false);
    }

    public static function restrictExecutableSettings(array $values, array $current): array
    {
        if (current_user_can('unfiltered_html')) {
            return $values;
        }
        foreach (array('customCss', 'customJs', 'analysis', 'bottomHtml', 'assetSource',
            'LocalResourceSrc', '_hf_asset_mirror_signature', 'secondaryResourceSrc', '_hf_secondary_mirror_signature') as $key) {
            unset($values[$key]);
            if (array_key_exists($key, $current)) {
                $values[$key] = $current[$key];
            }
        }
        return $values;
    }

    public static function approveAssetSource(array $values): array
    {
        foreach (array(
            'LocalResourceSrc' => '_hf_asset_mirror_signature',
            'secondaryResourceSrc' => '_hf_secondary_mirror_signature',
        ) as $field => $signature) {
            $url = $values[$field] ?? '';
            if (!is_string($url) || $url === '') {
                unset($values[$signature]);
            } else {
                $values[$signature] = self::assetSignature($url);
            }
        }
        return $values;
    }

    public static function trustedAssetSource(): string
    {
        if (defined('DISALLOW_UNFILTERED_HTML') && DISALLOW_UNFILTERED_HTML) {
            return '';
        }
        $values = self::stored();
        $mode = $values['assetSource'] ?? 'primary';
        if (!in_array($mode, array('primary', 'secondary'), true)) return '';
        $url = $values[$mode === 'secondary' ? 'secondaryResourceSrc' : 'LocalResourceSrc'] ?? '';
        $signature = $values[$mode === 'secondary' ? '_hf_secondary_mirror_signature' : '_hf_asset_mirror_signature'] ?? '';
        return is_string($url) && $url !== '' && is_string($signature)
            && hash_equals(self::assetSignature($url), $signature) ? $url : '';
    }

    private static function assetSignature(string $url): string
    {
        return hash_hmac('sha256', 'fluentpress-asset-mirror|' . get_current_blog_id() . '|' . $url, wp_salt('auth'));
    }

    public static function hasBackup(): bool
    {
        return is_array(get_option(self::BACKUP_KEY, null));
    }

    public static function restore(): bool
    {
        $backup = get_option(self::BACKUP_KEY, null);
        if (!is_array($backup)) {
            return false;
        }
        return self::persist(self::restrictExecutableSettings($backup, self::stored()));
    }

    public static function deleteBackup(): bool
    {
        return !self::hasBackup() || delete_option(self::BACKUP_KEY);
    }
}

if (!function_exists('mget')) {
    /** mget() 取单例；mget('key', $default) 取值 */
    function mget()
    {
        $args = func_get_args();
        if (!$args) {
            return HF_Settings::instance();
        }
        return HF_Settings::instance()->get($args[0], $args[1] ?? null);
    }
}

if (!function_exists('mset')) {
    function mset()
    {
        $args = func_get_args();
        if ($args) {
            $key = array_shift($args);
            HF_Settings::instance()->set($key, count($args) === 1 ? $args[0] : $args);
        }
        return HF_Settings::instance();
    }
}

if (!function_exists('redText')) {
    function redText()
    {
        $args = func_get_args();
        if (!$args) {
            return '';
        }
        return "<span class='hf-desc-danger'>" . esc_html($args[0]) . '</span>';
    }
}