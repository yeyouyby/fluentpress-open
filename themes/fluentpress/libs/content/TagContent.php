<?php
/**
 * 标签名渲染 —— 移植自 原主题 9.2.1 libs/content/TagContent.php。
 * 保留「emoji 前缀优先，否则显示标签图标」的原有语义；
 * 图标由 feather hash 换为 Fluent 官方 tag 图标。
 *
 * 原 CMS → WordPress：标签元数据由 get_term() 提供（WP 自带对象缓存，无 N+1）。
 */

if (!defined('ABSPATH')) exit;

class HF_TagContent
{
    /**
     * @param int    $tid 必填
     * @param string $fallback_tag_name fallback的值
     * @param bool   $is_origin 使用 # 还是标签图标
     * @return string
     */
    public static function getTagName($tid, $fallback_tag_name = "", $is_origin = false)
    {
        $tid = (int) $tid;
        if (!$tid) {
            return "";
        }

        // 优先使用请求携带的 map（与原主题一致，兼容前端批量传名）
        $tag_name = '';
        if (isset($_GET['tag_map']) && is_array($_GET['tag_map'])) {
            $key = 'i_' . $tid;
            if (isset($_GET['tag_map'][$key])) {
                $tag_name = sanitize_text_field(wp_unslash($_GET['tag_map'][$key]));
            }
        }

        // 使用fallback
        if ($tag_name === '') {
            $tag_name = (string) $fallback_tag_name;
        }

        // fallback 为空时回落到 taxonomy
        if ($tag_name === '') {
            $term = get_term($tid, 'post_tag');
            if ($term && !is_wp_error($term)) {
                $tag_name = $term->name;
            }
        }

        if ($tag_name === '') {
            return " ";
        }

        $emoji = HF_Utils::get_first_emoji($tag_name);
        if ($is_origin) {
            return "#" . esc_html($tag_name);
        }
        if ($emoji) {
            return esc_html($emoji . ' ' . mb_substr($tag_name, 1));
        }
        return hf_icon('tag') . esc_html($tag_name);
    }
}