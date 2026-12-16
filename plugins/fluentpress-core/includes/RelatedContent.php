<?php
/** Related public articles on a post or in the [hfc_related] shortcode. */

if (!defined('ABSPATH')) exit;

final class HFC_Related_Content
{
    public static function register(): void
    {
        add_action('init', array(__CLASS__, 'registerShortcode'));
        add_filter('the_content', array(__CLASS__, 'append'), 30);
    }

    public static function registerShortcode(): void
    {
        add_shortcode('hfc_related', array(__CLASS__, 'shortcode'));
    }

    public static function append(string $content): string
    {
        $post = get_post();
        if (!is_singular('post') || !is_main_query() || is_feed() || is_preview()
            || (defined('REST_REQUEST') && REST_REQUEST) || doing_filter('get_the_excerpt') || doing_filter('wp_trim_excerpt')
            || !$post || $post->ID !== get_queried_object_id() || !self::automatic($post)
            || !HFC_Public_Content::isPublic($post) || strpos($content, 'data-hfc-related') !== false) {
            return $content;
        }

        // FluentPress renders its main article directly before entering the Loop.
        if (!in_the_loop() && !(get_template() === 'fluentpress' && did_action('get_header'))) {
            return $content;
        }

        return $content . self::render($post, self::limit(hfc_get_option('related_limit', 3)));
    }

    public static function shortcode($atts): string
    {
        $post = get_post();
        if (!is_singular() || is_feed() || (defined('REST_REQUEST') && REST_REQUEST)
            || !$post || $post->ID !== get_queried_object_id() || !HFC_Public_Content::isPublic($post)) {
            return '';
        }

        $options = shortcode_atts(array('limit' => hfc_get_option('related_limit', 3)), $atts, 'hfc_related');
        return self::render($post, self::limit($options['limit']));
    }

    private static function automatic(WP_Post $post): bool
    {
        return $post->post_type === 'post' && hfc_get_option('related_enabled', 'true') === 'true';
    }

    private static function limit($value): int
    {
        return max(1, min(6, (int) $value));
    }

    private static function termIds(int $postId, string $taxonomy): array
    {
        $terms = get_the_terms($postId, $taxonomy);
        return is_array($terms) ? array_map('intval', wp_list_pluck($terms, 'term_id')) : array();
    }

    /** Read bounded candidates, including fallback results, without writing an index. */
    private static function collect(WP_Post $post, int $limit): array
    {
        $default = (int) get_option('default_category');
        $categoryIds = array_values(array_diff(self::termIds($post->ID, 'category'), array($default)));
        $tagIds = self::termIds($post->ID, 'post_tag');
        $base = array(
            'post_type' => 'post',
            'post_status' => 'publish',
            'has_password' => false,
            'numberposts' => 30,
            'orderby' => array('date' => 'DESC', 'ID' => 'DESC'),
            'post__not_in' => array($post->ID),
            'update_post_meta_cache' => false,
            'ignore_sticky_posts' => true,
        );

        $tax = array('relation' => 'OR');
        if ($categoryIds) {
            $tax[] = array('taxonomy' => 'category', 'terms' => $categoryIds, 'include_children' => false);
        }
        if ($tagIds) {
            $tax[] = array('taxonomy' => 'post_tag', 'terms' => $tagIds);
        }

        $related = array();
        if (count($tax) > 1) {
            $candidates = get_posts($base + array('tax_query' => $tax));
            $ranked = array();
            foreach ($candidates as $position => $candidate) {
                if (HFC_Public_Content::isPublic($candidate)) {
                    $points = 2 * count(array_intersect($categoryIds, self::termIds($candidate->ID, 'category')));
                    $points += 3 * count(array_intersect($tagIds, self::termIds($candidate->ID, 'post_tag')));
                    $ranked[] = array('post' => $candidate, 'points' => $points, 'position' => $position);
                }
            }
            usort($ranked, static function (array $left, array $right): int {
                return ($right['points'] <=> $left['points']) ?: ($left['position'] <=> $right['position']);
            });
            $related = array_slice(array_column($ranked, 'post'), 0, $limit);
        }

        if (count($related) < $limit) {
            $base['post__not_in'] = array_merge($base['post__not_in'], array_column($related, 'ID'));
            foreach (get_posts($base) as $candidate) {
                if (HFC_Public_Content::isPublic($candidate)) {
                    $related[] = $candidate;
                    if (count($related) === $limit) break;
                }
            }
        }

        return $related;
    }

    private static function render(WP_Post $post, int $limit): string
    {
        $related = self::collect($post, $limit);
        if (!$related) return '';

        HFC_Public_Content::enqueueStyles();
        $headingId = wp_unique_id('hfc-related-heading-');
        $html = '<section class="hfc-related" data-hfc-related aria-labelledby="' . esc_attr($headingId) . '">'
            . '<div class="hfc-related__heading" id="' . esc_attr($headingId) . '" role="heading" aria-level="2">'
            . esc_html__('相关阅读', 'fluentpress-core') . '</div><ul class="hfc-related__items">';
        foreach ($related as $item) {
            $title = get_the_title($item);
            $html .= '<li><a class="hfc-related__link" href="' . esc_url(get_permalink($item)) . '">'
                . '<span class="hfc-related__title">' . esc_html($title !== '' ? $title : __('未命名文章', 'fluentpress-core')) . '</span>'
                . '<time class="hfc-related__date" datetime="' . esc_attr(get_the_date(DATE_W3C, $item)) . '">'
                . esc_html(get_the_date('', $item)) . '</time></a></li>';
        }

        return $html . '</ul></section>';
    }
}
