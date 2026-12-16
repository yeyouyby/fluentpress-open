<?php
/** Shared access checks and styles for the plugin's public content tools. */

if (!defined('ABSPATH')) exit;

final class HFC_Public_Content
{
    public static function isPublic($post): bool
    {
        $post = $post ? get_post($post) : null;
        if (!$post instanceof WP_Post
            || !in_array($post->post_type, array('post', 'page'), true)
            || $post->post_status !== 'publish' || $post->post_password !== ''
            || !is_post_publicly_viewable($post)) {
            return false;
        }

        if (class_exists('HF_Content_Access') && !HF_Content_Access::isPublic($post)) {
            return false;
        }

        // Also honor the legacy category rule when the companion theme is inactive.
        return !HFC_Action::hasRestrictedCategory($post);
    }

    public static function isCategoryPublic(WP_Term $term): bool
    {
        if ($term->taxonomy !== 'category') {
            return false;
        }

        $description = get_term_field('description', $term->term_id, 'category', 'raw');
        $rule = is_string($description) ? json_decode($description, true) : null;
        return !(is_array($rule) && (!empty($rule['lock']) || !empty($rule['password'])))
            && get_term_meta($term->term_id, '_hf_category_password', true) === '';
    }

    public static function register(): void
    {
        add_action('wp_enqueue_scripts', array(__CLASS__, 'enqueueForPage'));
    }

    public static function enqueueForPage(): void
    {
        if (!is_singular()) {
            return;
        }

        $post = get_queried_object();
        if (!self::isPublic($post)) {
            return;
        }

        if (($post->post_type === 'post' && hfc_get_option('related_enabled', 'true') === 'true')
            || has_shortcode($post->post_content, 'hfc_related')
            || has_shortcode($post->post_content, 'hfc_content_directory')) {
            self::enqueueStyles();
        }
    }

    public static function enqueueStyles(): void
    {
        wp_enqueue_style('hfc-public-tools', HFC_CORE_URL . 'assets/css/public-tools.css', array(), HFC_CORE_VERSION);
    }
}
