<?php

if (!defined('ABSPATH')) exit;

final class HFC_Content_Directory
{
    const SHORTCODE = 'hfc_content_directory';

    public static function register(): void
    {
        add_shortcode(self::SHORTCODE, array(__CLASS__, 'render'));
    }

    /** Only build cards from public results, regardless of the reader's grants. */
    private static function entries(string $type, int $limit, int $current): array
    {
        if (!$limit) {
            return array();
        }
        $candidates = get_posts(array(
            'post_type' => $type,
            'post_status' => 'publish',
            'has_password' => false,
            'numberposts' => $limit * 3,
            'orderby' => $type === 'page' ? array('menu_order' => 'ASC', 'title' => 'ASC', 'ID' => 'ASC')
                : array('date' => 'DESC', 'ID' => 'DESC'),
            'ignore_sticky_posts' => true,
            'no_found_rows' => true,
        ));

        $entries = array();
        foreach ($candidates as $post) {
            if ((int) $post->ID === $current || !HFC_Public_Content::isPublic($post)) {
                continue;
            }
            $url = esc_url(get_permalink($post));
            if ($url === '') {
                continue;
            }
            $title = trim(wp_strip_all_tags(get_the_title($post)));
            $entries[] = array(
                'id' => (int) $post->ID,
                'title' => $title !== '' ? $title : __('未命名', 'fluentpress-core'),
                'url' => $url,
            );
            if (count($entries) === $limit) {
                break;
            }
        }
        return $entries;
    }

    private static function topics(array $posts): array
    {
        $topics = array();
        foreach ($posts as $post) {
            foreach (get_the_category($post['id']) as $category) {
                if (isset($topics[$category->term_id]) || !HFC_Public_Content::isCategoryPublic($category)) {
                    continue;
                }
                $url = get_category_link($category);
                if (is_wp_error($url) || esc_url($url) === '') {
                    continue;
                }
                $topics[$category->term_id] = array('title' => $category->name, 'url' => $url);
                if (count($topics) === 10) {
                    return $topics;
                }
            }
        }
        return $topics;
    }

    public static function render($attributes = array()): string
    {
        $attributes = shortcode_atts(array('posts' => 18, 'pages' => 12), (array) $attributes, self::SHORTCODE);
        $current = is_singular() ? get_queried_object_id() : 0;
        $posts = self::entries('post', min(30, max(0, (int) $attributes['posts'])), $current);
        $pages = self::entries('page', min(20, max(0, (int) $attributes['pages'])), $current);
        $topics = self::topics($posts);
        $groups = array(
            __('近期文章', 'fluentpress-core') => $posts,
            __('页面', 'fluentpress-core') => $pages,
        );
        $id = wp_unique_id('hfc-directory-');

        HFC_Public_Content::enqueueStyles();
        if ($posts || $pages) {
            wp_enqueue_script('hfc-public-directory', HFC_CORE_URL . 'assets/js/public-directory.js', array(), HFC_CORE_VERSION, true);
        }

        ob_start();
        ?>
        <section class="hfc-directory" data-hfc-directory aria-labelledby="<?php echo esc_attr($id . '-title'); ?>">
            <h2 class="hfc-directory__heading" id="<?php echo esc_attr($id . '-title'); ?>"><?php esc_html_e('内容目录', 'fluentpress-core'); ?></h2>
            <?php if ($topics): ?>
                <nav class="hfc-directory__categories" aria-label="<?php esc_attr_e('按分类浏览', 'fluentpress-core'); ?>">
                    <ul class="hfc-directory__list">
                        <?php foreach ($topics as $topic): ?>
                            <li><a href="<?php echo esc_url($topic['url']); ?>"><?php echo esc_html($topic['title']); ?></a></li>
                        <?php endforeach; ?>
                    </ul>
                </nav>
            <?php endif; ?>
            <?php if ($posts || $pages): ?>
                <div class="hfc-directory__filter" data-hfc-directory-filter hidden>
                    <label for="<?php echo esc_attr($id . '-filter'); ?>"><?php esc_html_e('按标题筛选', 'fluentpress-core'); ?></label>
                    <input id="<?php echo esc_attr($id . '-filter'); ?>" type="search" maxlength="80" autocomplete="off"
                        placeholder="<?php esc_attr_e('输入文章或页面标题', 'fluentpress-core'); ?>" data-hfc-directory-query>
                </div>
                <div class="hfc-directory__sections">
                    <?php foreach ($groups as $heading => $entries): ?>
                        <?php if (!$entries) continue; ?>
                        <section class="hfc-directory__group" data-hfc-directory-group>
                            <h3><?php echo esc_html($heading); ?></h3>
                            <ul class="hfc-directory__list">
                                <?php foreach ($entries as $entry): ?>
                                    <li data-hfc-directory-item><a href="<?php echo esc_url($entry['url']); ?>"><?php echo esc_html($entry['title']); ?></a></li>
                                <?php endforeach; ?>
                            </ul>
                        </section>
                    <?php endforeach; ?>
                </div>
                <p class="hfc-directory__empty" data-hfc-directory-empty role="status" hidden><?php esc_html_e('没有匹配的标题。', 'fluentpress-core'); ?></p>
            <?php else: ?>
                <p class="hfc-directory__empty"><?php esc_html_e('暂时没有可浏览的公开内容。', 'fluentpress-core'); ?></p>
            <?php endif; ?>
        </section>
        <?php
        return (string) ob_get_clean();
    }
}
