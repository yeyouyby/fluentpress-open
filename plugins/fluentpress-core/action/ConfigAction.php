<?php
/**
 * 设置页操作 —— 对应原插件 action/ConfigAction.php 与 Plugin.php config() 中的
 * $_GET[action] 分支（clearMusicCache / buildSearchIndex）。
 * WP 化：admin-post 端点 + nonce + manage_options（原 GET 触发无校验，此处收紧）。
 * 时光机标签刷新 / 豆瓣缓存清理 / 离线缓存搬运等分支已按要求移除。
 */

if (!defined('ABSPATH')) exit;

class HFC_Config_Action
{
    const PAGE = 'options-general.php?page=hfc-settings';

    public static function register()
    {
        add_action('admin_post_hfc_clear_music_cache', array(__CLASS__, 'clearMusicCache'));
        add_action('admin_post_hfc_build_search_index', array(__CLASS__, 'buildSearchIndex'));
        add_action('admin_post_hfc_save_config', array(__CLASS__, 'saveConfig'));
    }

    private static function guard(string $action)
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            wp_die(esc_html__('请提交设置页上的表单。', 'fluentpress-core'), '', array('response' => 405));
        }
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('权限不足。', 'fluentpress-core'), 403);
        }
        check_admin_referer($action);
    }

    public static function clearMusicCache()
    {
        self::guard('hfc_config_action');
        self::back(HFC_Plugin::clearMusicCache() ? 'music-cleared' : 'maintenance-failed');
    }

    public static function buildSearchIndex()
    {
        self::guard('hfc_config_action');
        self::back(HFC_Plugin::buildSearchIndex() ? 'index-built' : 'maintenance-failed');
    }

    /** 保存插件设置（单一 option，避免多 key 读写） */
    public static function saveConfig()
    {
        self::guard('hfc_save_config');
        $in = isset($_POST['hfc']) && is_array($_POST['hfc']) ? wp_unslash($_POST['hfc']) : array();
        if (!$in) {
            self::back('invalid-settings');
        }
        $before = HFC_Options::all();
        $values = $before;
        foreach (array_intersect_key($in, $before) as $key => $value) {
            if (!is_string($value)) {
                self::back('invalid-settings');
            }
            $values[$key] = trim($value);
        }
        foreach (array('sticky_cids', 'CateId', 'LockId') as $key) {
            $values[$key] = implode(', ', HFC_Options::idList($values[$key]));
        }
        foreach (array('bitrate', 'comment_interval', 'comment_hourly') as $key) {
            $values[$key] = filter_var($values[$key], FILTER_VALIDATE_INT, array('options' => array('min_range' => 1)));
            if ($values[$key] === false) {
                self::back('invalid-settings');
            }
        }
        $values['related_limit'] = filter_var($values['related_limit'], FILTER_VALIDATE_INT,
            array('options' => array('min_range' => 2, 'max_range' => 6)));
        if (!in_array($values['bitrate'], array(128, 192, 320), true)
            || !in_array($values['cacheWhen'], array('true', 'false'), true)
            || !in_array($values['related_enabled'], array('true', 'false'), true)
            || $values['related_limit'] === false) {
            self::back('invalid-settings');
        }
        $playlistChanged = $values['local_playlists'] !== trim($before['local_playlists']);
        if ($playlistChanged && !HFC_Options::validLocalPlaylists($values['local_playlists'])) {
            self::back('invalid-playlist');
        }
        if (!HFC_Options::persist($values)) {
            self::back('save-failed');
        }
        if (($values['bitrate'] !== $before['bitrate'] || $playlistChanged) && !HFC_Plugin::clearMusicCache()) {
            self::back('saved-cache-failed');
        }
        self::back('saved');
    }

    private static function back($notice)
    {
        wp_safe_redirect(add_query_arg('hfc-notice', $notice, admin_url(self::PAGE)));
        exit;
    }
}
