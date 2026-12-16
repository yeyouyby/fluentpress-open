<?php
/**
 * Lang.php —— 移植自 原主题 libs/Lang.php。
 * 语言包基类，契约（locale / name / dateFormat / translated）保持不变。
 */

if (!defined('ABSPATH')) exit;

abstract class HF_Lang
{
    /**
     * 获取类的名称，只保留 locale code。
     * 兼容 Lang_zh_CN / HF_Lang_zh_CN / Usr_lang_zh_CN / Lang_settings_zh_CN 等命名。
     */
    public function locale()
    {
        $c = get_called_class();
        return (string) preg_replace('/^(HF_)?(Usr_|Lang_)?(Settings_|settings_)?/i', '', $c);
    }

    /**
     * @return string 返回语言名称
     */
    abstract public function name();

    /**
     * @return array 返回日期的格式化字符串
     */
    abstract public function dateFormat();

    /**
     * @return array 返回包含翻译文本的数组
     */
    abstract public function translated();
}