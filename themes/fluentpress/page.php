<?php
/** Default template for a standalone page. */

if (!defined('ABSPATH')) exit;

wp_enqueue_style(
    'hf-night-page',
    HF_Utils::staticAssetBase() . 'css/night-page.css',
    array('fluentpress'),
    HF_Enqueue::ver('assets/css/night-page.css')
);

$hf_page = get_queried_object();
$hf_subpages = array();
if ($hf_page instanceof WP_Post && HF_Content_Access::canRead($hf_page)) {
    $hf_children = get_pages(array(
        'parent' => $hf_page->ID,
        'hierarchical' => false,
        'sort_column' => 'menu_order,post_title',
        'post_status' => 'publish',
    ));
    $hf_subpages = array_filter($hf_children, array('HF_Content_Access', 'isPublic'));
}

get_header();
get_sidebar('left');
?>
<a class="off-screen-toggle hide"></a>
<main class="app-content-body hf-night-page <?php HF_Content::returnPageAnimateClass($GLOBALS['wp_query']); ?>">
    <div class="hbox">
        <div class="col center-part gpu-speed" id="post-panel">
            <div class="hf-story-opener hf-night-page__head">
                <?php echo HF_Content::exportPostPageHeader($hf_page, is_user_logged_in()); ?>
            </div>
            <div class="wrapper-md hf-night-page__body">
                <nav class="hf-night-page__trail" aria-label="<?php esc_attr_e('页面路径', 'fluentpress'); ?>">
                    <?php HF_Content::BreadcrumbNavigation($GLOBALS['wp_query'], home_url('/')); ?>
                </nav>
                <div id="postpage" class="blog-post">
                    <article <?php post_class('single-post panel'); ?>>
                        <?php echo HF_Content::exportHeaderImg($hf_page); ?>
                        <div id="post-content" class="wrapper-lg">
                            <?php $hf_content = HF_Content::postContentHtml($hf_page, get_current_user_id()); ?>
                            <?php HF_Content::pageFooter(mget(), $hf_page); ?>
                        </div>
                    </article>
                </div>
                <?php if ($hf_subpages): ?>
                    <nav class="hf-night-page__subpages" aria-labelledby="hf-page-subpages-heading">
                        <h2 id="hf-page-subpages-heading"><?php echo hf_icon('folder'); ?> <?php esc_html_e('子页面', 'fluentpress'); ?></h2>
                        <ul>
                            <?php foreach ($hf_subpages as $hf_child): ?>
                                <li>
                                    <a href="<?php echo esc_url(get_permalink($hf_child)); ?>">
                                        <?php echo hf_icon('file'); ?>
                                        <span><?php echo esc_html(get_the_title($hf_child) ?: __('未命名页面', 'fluentpress')); ?></span>
                                        <?php echo hf_icon('chevron-right'); ?>
                                    </a>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </nav>
                <?php endif; ?>
                <?php comments_template(); ?>
            </div>
            <?php echo HF_WidgetContent::returnRightTriggerHtml(); ?>
        </div>
        <?php get_sidebar(); ?>
    </div>
</main>
<?php echo HF_Content::returnReadModeContent($hf_page, get_current_user_id(), $hf_content); ?>
<?php get_footer(); ?>
