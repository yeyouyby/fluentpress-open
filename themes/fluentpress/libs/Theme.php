<?php
/**
 * 主题常量与版本 —— 移植自 原主题 libs/原主题.php。
 * 去掉原破解版的授权/更新回连逻辑，仅保留版本与配套插件状态判定。
 */

if (!defined('ABSPATH')) exit;

class HF_Theme
{
    const version = '1.12.1';
    public static $versionTag = '20261216001';

    const SLUG = 'fluentpress';
    const PLUGIN_SLUG = 'fluentpress-core';

    public static function versionPrefix(): string
    {
        return self::version . self::$versionTag;
    }

    public static function isPluginActive(): bool
    {
        if (!function_exists('is_plugin_active')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
        return is_plugin_active(self::PLUGIN_SLUG . '/' . self::PLUGIN_SLUG . '.php');
    }

    /** 随机背景色对（原 getBackgroundColor，供无头图卡片占位） */
    public static function getBackgroundColor(): array
    {
        static $colors = array(
            array('#0078D4', '#005FB8'),
            array('#0F7B0F', '#0B6A0B'),
            array('#038387', '#026B6F'),
            array('#5C2E91', '#4A2478'),
        );
        return $colors[array_rand($colors)];
    }
}
