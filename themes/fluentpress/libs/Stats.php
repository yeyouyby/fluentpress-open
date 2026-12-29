<?php
/**
 * 统计图表数据端点 —— 原主题把 ECharts 数据内联进页面并在加载时渲染 5 张图。
 * 这里改为按需：统计面板首次展开时才取一次数据，前端用原生 SVG/DOM 渲染，
 * 不引入 ECharts（约 300KB + 国内不稳定的第三方 CDN）。
 *
 * 数据仍由 HF_Content::getStatisticContent() 生成，保持原主题口径。
 */

if (!defined('ABSPATH')) exit;

class HF_Stats
{
    const ACTION = 'hf_stats';
    const CACHE_KEY = 'hf_stats_public_v3';
    const TTL = HOUR_IN_SECONDS;

    public static function register(): void
    {
        add_action('wp_ajax_' . self::ACTION, array(__CLASS__, 'serve'));
        add_action('wp_ajax_nopriv_' . self::ACTION, array(__CLASS__, 'serve'));
        add_action('wp_enqueue_scripts', array(__CLASS__, 'enqueue'), 20);
        // 内容变动即失效，避免统计长时间滞后
        add_action('save_post', array(__CLASS__, 'invalidate'));
        add_action('clean_comment_cache', array(__CLASS__, 'invalidate'));
        foreach (array('added_comment_meta', 'updated_comment_meta', 'deleted_comment_meta') as $hook) {
            add_action($hook, static function ($id, $commentId, $key) {
                if ($key === '_hfc_private_comment') self::invalidate();
            }, 10, 3);
        }
        add_action('clean_term_cache', array(__CLASS__, 'invalidate'));
        add_action('set_object_terms', array(__CLASS__, 'invalidate'));
        add_action('deleted_term_relationships', array(__CLASS__, 'invalidate'));
        add_action('deleted_post', array(__CLASS__, 'invalidate'));
    }

    public static function invalidate(): void
    {
        delete_transient(self::CACHE_KEY);
    }

    public static function enqueue(): void
    {
        if (is_admin() || HF_Utils::getExpertValue('show_static', true) === false) {
            return;
        }
        $rel = 'assets/js/stats.js';
        wp_enqueue_script('hf-stats', HF_Utils::staticAssetBase() . 'js/stats.js', array('hf-ui'), HF_Enqueue::ver($rel),
            array('in_footer' => true, 'strategy' => 'defer'));
        wp_localize_script('hf-stats', 'HF_STATS', array(
            'api' => admin_url('admin-ajax.php'),
            'action' => self::ACTION,
            'i18n' => array(
                'empty' => __('暂无数据', 'fluentpress'),
                'failed' => __('统计加载失败', 'fluentpress'),
                'posts' => __('文章', 'fluentpress'),
                'comments' => __('评论', 'fluentpress'),
                'items' => __('篇', 'fluentpress'),
                'activityUnit' => __('条动态', 'fluentpress'),
            ),
        ));
    }

    public static function payload(): array
    {
        $cached = get_transient(self::CACHE_KEY);
        if (is_array($cached) && ($cached['calendar']['range'][1] ?? '') === current_time('Y-m-d')) {
            return $cached;
        }
        $data = array(
            'calendar'   => HF_Content::getStatisticContent('post-calendar', null, 10),
            'radar'      => HF_Content::getStatisticContent('category-radar', null),
            'posts'      => HF_Content::getStatisticContent('posts-chart', null),
            'categories' => HF_Content::getStatisticContent('categories-chart', null),
            'tags'       => HF_Content::getStatisticContent('tags-chart', null),
        );
        set_transient(self::CACHE_KEY, $data, self::TTL);
        return $data;
    }

    public static function serve(): void
    {
        nocache_headers();
        wp_send_json_success(self::payload());
    }
}

HF_Stats::register();
