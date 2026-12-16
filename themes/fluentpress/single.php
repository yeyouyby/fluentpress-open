<?php
/** 单篇文章的阅读版式。 */

if (!defined('ABSPATH')) exit;

wp_enqueue_style(
    'hf-night-article',
    HF_Utils::staticAssetBase() . 'css/night-article.css',
    array('hf-reader'),
    HF_Enqueue::ver('assets/css/night-article.css')
);

$hf_story = get_post();
$hf_story_id = (int) $hf_story->ID;
$hf_story_public = HF_Content_Access::isPublic($hf_story);
$hf_story_gallery = HF_PostContent::isImageCategory($hf_story);
$hf_story_categories = get_the_category_list(' ', '', $hf_story_id);
$hf_story_excerpt = '';
$hf_story_minutes = 0;
$hf_story_chapters = false;

if ($hf_story_public && !$hf_story_gallery) {
    $hf_story_excerpt = trim(wp_strip_all_tags(strip_shortcodes(HF_Content_Access::stripRestrictedBlocks($hf_story->post_excerpt))));
    $hf_story_excerpt = wp_html_excerpt($hf_story_excerpt, 180, '…');
    $hf_public_content = HF_Content_Access::stripRestrictedBlocks($hf_story->post_content);
    $hf_story_words = HF_Utils::getWordsOfContentPost(strip_shortcodes($hf_public_content));
    $hf_story_minutes = (int) ceil($hf_story_words / 340);
    $hf_story_chapters = $hf_public_content === $hf_story->post_content && !is_preview()
        && in_array('tocThree', HF_Utils::checkArray(mget('featuresetup')), true);
}

get_header();
get_sidebar('left');
?>
<a class="off-screen-toggle hide"></a>
<main class="app-content-body hf-reader-article hf-night-story <?php HF_Content::returnPageAnimateClass($GLOBALS['wp_query']); ?>">
    <div class="hbox">
        <div class="col center-part gpu-speed" id="post-panel">
            <div class="wrapper-md hf-story-page">
                <nav class="hf-story-trail" aria-label="<?php esc_attr_e('面包屑导航', 'fluentpress'); ?>">
                    <?php HF_Content::BreadcrumbNavigation($GLOBALS['wp_query'], home_url('/')); ?>
                </nav>

                <div class="hf-story-opener">
                    <?php echo HF_Content::exportPostPageHeader($hf_story, is_user_logged_in()); ?>
                        <?php if ($hf_story_gallery): ?>
                            <small class="indexWords hide"><?php echo esc_html(get_post_meta($hf_story_id, 'album', true)); ?></small>
                        <?php else: ?>
                            <?php if ($hf_story_excerpt !== ''): ?>
                                <p class="hf-story-deck"><?php echo esc_html($hf_story_excerpt); ?></p>
                            <?php endif; ?>
                            <ul class="entry-meta list-inline post-head-icon">
                                <li class="meta-author">
                                    <?php echo hf_icon('user'); ?>
                                    <span class="sr-only"><?php esc_html_e('作者', 'fluentpress'); ?></span>
                                    <a class="meta-value" href="<?php echo esc_url(get_author_posts_url((int) $hf_story->post_author)); ?>" rel="author"><?php echo esc_html(get_the_author_meta('display_name', (int) $hf_story->post_author)); ?></a>
                                </li>
                                <li class="meta-date" title="<?php echo esc_attr(get_the_date('Y-m-d H:i', $hf_story)); ?>">
                                    <?php echo hf_icon('calendar'); ?>
                                    <span class="sr-only"><?php esc_html_e('发布日期', 'fluentpress'); ?></span>
                                    <time class="meta-value" datetime="<?php echo esc_attr(get_the_date(DATE_W3C, $hf_story)); ?>"><?php echo esc_html(get_the_date('', $hf_story)); ?></time>
                                </li>
                                <?php if ($hf_story_minutes): ?>
                                    <li class="meta-word">
                                        <?php echo hf_icon('clock'); ?>
                                        <span class="meta-value"><?php printf(esc_html__('约 %d 分钟阅读', 'fluentpress'), $hf_story_minutes); ?></span>
                                    </li>
                                <?php endif; ?>
                                <li class="meta-views">
                                    <?php echo hf_icon('eye'); ?>
                                    <span class="meta-value"><?php echo esc_html(number_format_i18n(function_exists('get_post_view') ? (int) get_post_view($hf_story) : (int) get_post_meta($hf_story_id, 'views', true))); ?>&nbsp;<?php esc_html_e('次浏览', 'fluentpress'); ?></span>
                                </li>
                                <?php if (mget('commentChoice', '0') == '0' && (comments_open() || get_comments_number())): ?>
                                    <li class="meta-comments">
                                        <?php echo hf_icon('comment'); ?>
                                        <a class="meta-value" href="#comments"><?php comments_number(__('暂无评论', 'fluentpress'), __('1 条评论', 'fluentpress'), __('%d 条评论', 'fluentpress')); ?></a>
                                    </li>
                                <?php endif; ?>
                                <?php if ($hf_story_categories): ?>
                                    <li class="meta-categories">
                                        <?php echo hf_icon('folder'); ?>
                                        <span class="sr-only"><?php esc_html_e('分类', 'fluentpress'); ?></span>
                                        <span class="meta-value" id="post_category"><?php echo wp_kses_post($hf_story_categories); ?></span>
                                    </li>
                                <?php endif; ?>
                            </ul>
                        <?php endif; ?>
                    </header>
                    <?php HF_Reader::toolbar($hf_story); ?>
                </div>

                <?php if ($hf_story_chapters): ?>
                    <details class="hf-chapters" data-hf-chapters hidden>
                        <summary>
                            <?php echo hf_icon('toc'); ?>
                            <span><?php esc_html_e('文章目录', 'fluentpress'); ?></span>
                            <span class="hf-chapters__current" data-hf-chapters-current hidden></span>
                            <?php echo hf_icon('chevron-down'); ?>
                        </summary>
                        <div class="hf-chapters__body">
                            <nav aria-label="<?php esc_attr_e('文章章节', 'fluentpress'); ?>" data-hf-chapters-list></nav>
                            <div class="hf-chapters__actions" data-hf-chapters-actions hidden>
                                <button type="button" class="hf-btn hf-btn--subtle" data-hf-chapters-copy
                                        data-success="<?php esc_attr_e('章节链接已复制。', 'fluentpress'); ?>"
                                        data-error="<?php esc_attr_e('未能复制，请打开章节后复制地址栏链接。', 'fluentpress'); ?>">
                                    <?php echo hf_icon('copy'); ?>
                                    <span><?php esc_html_e('复制章节链接', 'fluentpress'); ?></span>
                                </button>
                                <span role="status" data-hf-chapters-status></span>
                            </div>
                        </div>
                    </details>
                <?php endif; ?>

                <div id="postpage" class="blog-post hf-story-paper">
                    <article <?php post_class('single-post panel', $hf_story_id); ?>>
                        <?php if (!$hf_story_gallery) echo HF_Content::exportHeaderImg($hf_story); ?>
                        <div id="post-content" class="wrapper-lg">
                            <?php $hf_content = HF_Content::postContentHtml($hf_story, get_current_user_id()); ?>

                            <?php if (mget('adContentPost') != ''): ?>
                                <?php echo wp_kses_post((string) mget('adContentPost', '')); ?>
                            <?php endif; ?>
                            <?php echo HF_PostContent::exportPostFooter((int) get_post_modified_time('U', false, $hf_story), 0, $hf_story); ?>
                            <?php
                            $hf_if_hide_star = get_post_meta($hf_story_id, 'off_star', true) === 'true' || HF_Utils::getExpertValue('off_star_post');
                            $hf_if_hide_reward = !in_array('payforauthorinpost', HF_Utils::checkArray(mget('featuresetup')), true);
                            echo HF_PostContent::exportPayForAuthors($hf_story_id, $hf_if_hide_star, $hf_if_hide_reward);
                            ?>
                        </div>
                    </article>
                </div>

                <?php
                $hf_neighbors = array(
                    'previous' => array(get_next_post(), __('上一篇', 'fluentpress'), 'arrow-left'),
                    'next' => array(get_previous_post(), __('下一篇', 'fluentpress'), 'arrow-right'),
                );
                $hf_neighbors = array_filter($hf_neighbors, static function (array $item): bool {
                    return $item[0] instanceof WP_Post && HF_Content_Access::isPublic($item[0]);
                });
                ?>
                <?php if ($hf_neighbors): ?>
                    <nav class="hf-reader-neighbors" aria-label="<?php esc_attr_e('相邻文章', 'fluentpress'); ?>">
                        <?php foreach ($hf_neighbors as $hf_direction => list($hf_neighbor, $hf_label, $hf_arrow)): ?>
                            <a class="hf-reader-neighbor hf-reader-neighbor--<?php echo esc_attr($hf_direction); ?>"
                               href="<?php echo esc_url(get_permalink($hf_neighbor)); ?>">
                                <span class="hf-reader-neighbor__icon"><?php echo hf_icon($hf_arrow); ?></span>
                                <span class="hf-reader-neighbor__text">
                                    <span><?php echo esc_html($hf_label); ?></span>
                                    <strong><?php echo esc_html(get_the_title($hf_neighbor)); ?></strong>
                                    <time datetime="<?php echo esc_attr(get_the_date(DATE_W3C, $hf_neighbor)); ?>"><?php echo esc_html(get_the_date('', $hf_neighbor)); ?></time>
                                </span>
                            </a>
                        <?php endforeach; ?>
                    </nav>
                <?php endif; ?>

                <?php comments_template(); ?>
            </div>
            <?php echo HF_WidgetContent::returnRightTriggerHtml(); ?>
        </div>
        <?php get_sidebar(); ?>
    </div>
</main>

<?php echo HF_Content::returnReadModeContent($hf_story, get_current_user_id(), $hf_content); ?>
<?php get_footer(); ?>
