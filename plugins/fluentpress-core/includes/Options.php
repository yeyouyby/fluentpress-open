<?php
/**
 * 插件选项访问器 —— 移植自原插件 Plugin.php config() 面板的存储层。
 * 原 plugin('原主题') 选项组换为 WordPress 单一 autoload option `hfc_options`，
 * 每请求只读一次库（静态缓存），避免重复解析同一 JSON 选项。
 * 主题侧选项仍通过 mget() 读取（调用前 function_exists 判断，主题未激活时优雅降级）。
 */

if (!defined('ABSPATH')) exit;

class HFC_Options
{
    const OPTION_KEY = 'hfc_options';

    /** @var array|null 每请求静态缓存 */
    private static $cache = null;
    private static $playlists = null;

    /** 默认值 —— 对应原 config() 面板各字段 */
    public static function defaults(): array
    {
        return array(
            'sticky_cids'      => '',
            'CateId'           => '',
            'LockId'           => '',
            'cacheWhen'        => 'true',
            'bitrate'          => 128,
            'local_playlists'  => '',
            'comment_interval' => 60,
            'comment_hourly'   => 20,
            'related_enabled'  => 'true',
            'related_limit'    => 3,
        );
    }

    /** 整组选项（静态缓存，避免每请求重复 get_option / json 解析） */
    public static function all(): array
    {
        if (self::$cache === null) {
            $stored = get_option(self::OPTION_KEY, array());
            $stored = is_array($stored) ? $stored : array();
            self::$cache = self::defaults();
            foreach (self::$cache as $key => $default) {
                if (isset($stored[$key]) && is_scalar($stored[$key])) {
                    self::$cache[$key] = is_int($default) ? (int) $stored[$key] : (string) $stored[$key];
                }
            }
            self::$cache['cacheWhen'] = self::$cache['cacheWhen'] === '0' || self::$cache['cacheWhen'] === 'false'
                ? 'false' : 'true';
            self::$cache['related_enabled'] = in_array(self::$cache['related_enabled'], array('0', 'false'), true)
                ? 'false' : 'true';
            self::$cache['related_limit'] = max(2, min(6, self::$cache['related_limit']));
            if (!in_array(self::$cache['bitrate'], array(128, 192, 320), true)) {
                self::$cache['bitrate'] = self::defaults()['bitrate'];
            }
            foreach (array('comment_interval', 'comment_hourly') as $key) {
                if (self::$cache[$key] < 1) {
                    self::$cache[$key] = self::defaults()[$key];
                }
            }
        }
        return self::$cache;
    }

    public static function get($key, $default = null)
    {
        $all = self::all();
        if (array_key_exists($key, $all) && $all[$key] !== '' && $all[$key] !== null) {
            return $all[$key];
        }
        return $default;
    }

    /** 保存整组（仅设置页调用），并刷新静态缓存 */
    public static function persist(array $values): bool
    {
        $defaults = self::defaults();
        $values = array_replace($defaults, array_intersect_key($values, $defaults));
        if (!update_option(self::OPTION_KEY, $values, true) && get_option(self::OPTION_KEY) !== $values) {
            return false;
        }
        self::$cache = null;
        self::$playlists = null;
        return true;
    }

    /** 兼容半角分隔符及在中文界面常用的全角分隔符。 */
    public static function idList($raw): array
    {
        if (!is_string($raw) || $raw === '') {
            return array();
        }
        $ids = array();
        foreach (preg_split('/[\s,，、]+/u', trim($raw), -1, PREG_SPLIT_NO_EMPTY) ?: array() as $part) {
            $digits = ltrim($part, '0');
            if ($digits === '' || !ctype_digit($digits)) {
                continue;
            }
            $id = (int) $digits;
            if ((string) $id === $digits) {
                $ids[$id] = $id;
            }
        }
        return array_values($ids);
    }

    /** 主题选项读取：主题未激活时返回默认值 */
    public static function theme($key, $default = null)
    {
        if (function_exists('mget')) {
            $value = mget($key, $default);
            return ($value === null || $value === '') ? $default : $value;
        }
        return $default;
    }

    /** 解析本地 JSON 歌单选项（每请求只解析一次） */
    public static function localPlaylists(): array
    {
        if (self::$playlists === null) {
            self::$playlists = self::decodePlaylists((string) self::get('local_playlists', ''))['playlists'];
        }
        return self::$playlists;
    }

    public static function validLocalPlaylists(string $json): bool
    {
        return self::decodePlaylists($json)['valid'];
    }

    /** 使用相同的形状和地址规则校验保存值并读取已有歌单。 */
    private static function decodePlaylists(string $json): array
    {
        $json = trim($json);
        $data = $json === '' ? array() : json_decode($json, true);
        $playlists = array();
        $valid = is_array($data);
        foreach (is_array($data) ? $data : array() as $key => $item) {
            if (!is_array($item)) {
                $valid = false;
                continue;
            }
            // 支持两种形态：[{id,name,songs:[...]}, ...] 或 {id:[songs]}
            $named = array_key_exists('songs', $item);
            $rawId = $named && array_key_exists('id', $item) ? $item['id'] : $key;
            $rawId = is_int($rawId) ? (string) $rawId : $rawId;
            $songs = $named ? $item['songs'] : $item;
            if (!is_string($rawId) || preg_match('/\A[A-Za-z0-9_-]{1,64}\z/D', $rawId) !== 1 || !is_array($songs)) {
                $valid = false;
                continue;
            }
            $id = strtolower($rawId);
            if (isset($playlists[$id])) {
                $valid = false;
                continue;
            }
            $playlists[$id] = array();
            foreach ($songs as $song) {
                if (!is_array($song) || !is_string($song['url'] ?? null) || trim($song['url']) === ''
                    || esc_url_raw($song['url'], array('https', 'http')) === '') {
                    $valid = false;
                    continue;
                }
                foreach (array('name', 'artist', 'cover', 'lrc') as $field) {
                    if (isset($song[$field]) && !is_string($song[$field])) {
                        $valid = false;
                        unset($song[$field]);
                    }
                }
                $playlists[$id][] = $song;
            }
        }
        return array('valid' => $valid, 'playlists' => $playlists);
    }
}

if (!function_exists('hfc_get_option')) {
    function hfc_get_option($key, $default = null)
    {
        return HFC_Options::get($key, $default);
    }
}
