<?php
/** Browse category, tag, author and date archives. */

if (!defined('ABSPATH')) exit;

wp_enqueue_style('hf-home', HF_Utils::staticAssetBase() . 'css/home.css', array('fluentpress'), HF_Enqueue::ver('assets/css/home.css'));
wp_enqueue_style('hf-night-discovery', HF_Utils::staticAssetBase() . 'css/night-discovery.css', array('hf-home'), HF_Enqueue::ver('assets/css/night-discovery.css'));

$hf_object = get_queried_object();
$hf_name = wp_strip_all_tags(get_the_archive_title());
$hf_kind = __('归档', 'fluentpress');
$hf_icon = 'archive';
$hf_parents = array();
$hf_topics = array();
$hf_topics_label = __('浏览分类', 'fluentpress');
if ($hf_object instanceof WP_Term) {
    $hf_name = $hf_object->name;
    if (is_category()) {
        $hf_kind = __('文章分类', 'fluentpress');
        $hf_icon = 'folder';
        foreach (array_reverse(get_ancestors($hf_object->term_id, 'category', 'taxonomy')) as $hf_parent_id) {
            $hf_parent = get_term($hf_parent_id, 'category');
            if ($hf_parent instanceof WP_Term) {
                $hf_parents[] = $hf_parent;
            }
        }
        $hf_topics = get_categories(array('parent' => $hf_object->term_id, 'number' => 6));
        if ($hf_topics) {
            $hf_topics_label = __('子分类', 'fluentpress');
        } else {
            $hf_topics = get_categories(array('parent' => $hf_object->parent, 'exclude' => $hf_object->term_id, 'number' => 6));
            $hf_topics_label = __('同级分类', 'fluentpress');
        }
    } elseif (is_tag()) {
        $hf_kind = __('文章标签', 'fluentpress');
        $hf_icon = 'tag';
    }
} elseif ($hf_object instanceof WP_User) {
    $hf_name = $hf_object->display_name;
    $hf_kind = __('作者归档', 'fluentpress');
    $hf_icon = 'user';
} elseif (is_date()) {
    $hf_kind = __('时间归档', 'fluentpress');
    $hf_icon = 'calendar';
}

if (!$hf_topics && !is_category()) {
    $hf_topics = get_categories(array('number' => 6, 'orderby' => 'count', 'order' => 'DESC'));
}
$hf_desc = trim(wp_strip_all_tags((string) HF_Utils::getCateDesc(get_the_archive_description())));
$hf_category_url = is_category() ? get_term_link($hf_object) : home_url('/');

get_header();
get_sidebar('left');
?>
<a class="off-screen-toggle hide"></a>
<div class="hide" id="post_category"><a href="<?php echo esc_url(is_wp_error($hf_category_url) ? home_url('/') : $hf_category_url); ?>"></a></div>
<main class="app-content-body hf-home hf-discovery hf-discovery--archive <?php HF_Content::returnPageAnimateClass($GLOBALS['wp_query']); ?>">
    <div class="hbox">
        <div class="col center-part gpu-speed" id="post-panel">
            <div class="hf-discovery__masthead<?php echo $hf_topics ? ' hf-discovery__masthead--split' : ''; ?>">
                <header class="hf-home-intro hf-discovery__hero">
                    <div class="hf-home-intro__body">
                        <nav class="hf-discovery__crumbs" aria-label="<?php esc_attr_e('当前位置', 'fluentpress'); ?>">
                            <ol>
                                <li><a href="<?php echo esc_url(home_url('/')); ?>"><?php echo hf_icon('home'); ?><?php esc_html_e('首页', 'fluentpress'); ?></a></li>
                                <?php foreach ($hf_parents as $hf_parent): ?>
                                    <?php $hf_parent_url = get_term_link($hf_parent); ?>
                                    <?php if (!is_wp_error($hf_parent_url)): ?>
                                        <li><?php echo hf_icon('chevron-right'); ?><a href="<?php echo esc_url($hf_parent_url); ?>"><?php echo esc_html($hf_parent->name); ?></a></li>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                                <li><?php echo hf_icon('chevron-right'); ?><span aria-current="page"><?php echo esc_html($hf_name); ?></span></li>
                            </ol>
                        </nav>
                        <p class="hf-discovery__kind"><?php echo hf_icon($hf_icon); ?><?php echo esc_html($hf_kind); ?></p>
                        <h1 class="hf-home-title"><?php echo esc_html($hf_name); ?></h1>
                        <?php if ($hf_desc !== ''): ?>
                            <p class="hf-home-description"><?php echo esc_html($hf_desc); ?></p>
                        <?php endif; ?>
                    </div>
                </header>
                <?php get_template_part('component/discovery-topics', null, array('topics' => $hf_topics, 'label' => $hf_topics_label)); ?>
            </div>

            <section class="hf-home-stream hf-discovery__results" aria-labelledby="hf-archive-heading">
                <header class="hf-home-stream__head">
                    <h2 id="hf-archive-heading" class="hf-home-stream__title">
                        <span class="hf-home-stream__icon"><?php echo hf_icon('read'); ?></span>
                        <?php esc_html_e('归档文章', 'fluentpress'); ?>
                    </h2>
                </header>
                <?php if (have_posts()): ?>
                    <?php HF_Content::echoPostList($GLOBALS['wp_query']); ?>
                <?php else: ?>
                    <div class="hf-home-empty hf-discovery__empty">
                        <?php echo hf_icon('folder'); ?>
                        <p><?php esc_html_e('这里暂时没有文章。', 'fluentpress'); ?></p>
                        <a href="<?php echo esc_url(home_url('/')); ?>"><?php esc_html_e('返回首页', 'fluentpress'); ?></a>
                    </div>
                <?php endif; ?>
                <?php the_posts_pagination(array(
                    'class' => 'hf-discovery__paging',
                    'screen_reader_text' => __('归档分页', 'fluentpress'),
                    'aria_label' => __('归档分页', 'fluentpress'),
                    'mid_size' => 1,
                    'prev_text' => hf_icon('chevron-left') . esc_html__('上一页', 'fluentpress'),
                    'next_text' => esc_html__('下一页', 'fluentpress') . hf_icon('chevron-right'),
                )); ?>
            </section>
            <?php echo HF_WidgetContent::returnRightTriggerHtml(); ?>
        </div>
        <?php get_sidebar(); ?>
    </div>
</main>
<?php get_footer(); ?>
