<?php
/**
 * Template Name: 友情链接
 * 移植自原主题 links.php：4 个 tab（申请友链正文+评论 / 内页链接 / 推荐链接 / 全站链接），
 * 链接列表按 sort 分组（one / good / ten），由 HF_Content::returnLinkList 输出。
 */

if (!defined('ABSPATH')) exit;

get_header();
?>

<!-- aside -->
<?php get_sidebar('left'); ?>
<!-- / aside -->

<a class="off-screen-toggle hide"></a>
<main class="app-content-body <?php HF_Content::returnPageAnimateClass($GLOBALS['wp_query']); ?>">
    <div class="hbox">
        <div class="col center-part" id="post-panel">
            <div class="wrapper-md">
                <h1 class="entry-title"><span class="title-icons"><?php echo hf_icon('link'); ?></span><?php esc_html_e('友情链接', 'fluentpress'); ?></h1>
                <?php
                $hf_links_intro = get_post_meta(get_the_ID(), 'intro', true);
                if (trim((string) $hf_links_intro) !== ''): ?>
                    <div class="entry-meta post-head-icon"><?php echo wp_kses_post($hf_links_intro); ?></div>
                <?php endif; ?>
            </div>
            <div class="wrapper-md">
                <div class="tab-container post_tab">
                    <ul class="nav">
                        <li class="nav-item active"><a class="nav-link" href data-toggle="tab" data-target="#my-info"><?php esc_html_e('申请友链', 'fluentpress'); ?></a></li>
                        <li class="nav-item"><a class="nav-link" href data-toggle="tab" data-target="#tab_2"><?php esc_html_e('内页链接', 'fluentpress'); ?></a></li>
                        <li class="nav-item"><a class="nav-link" href data-toggle="tab" data-target="#tab_3"><?php esc_html_e('推荐链接', 'fluentpress'); ?></a></li>
                        <li class="nav-item"><a class="nav-link" href data-toggle="tab" data-target="#tab_4"><?php esc_html_e('全站链接', 'fluentpress'); ?></a></li>
                    </ul>
                    <div class="tab-content">
                        <!-- list -->
                        <div id="my-info" class="tab-pane active">
                            <div class="wrapper" id="post-content">
                                <?php HF_Content::postContentHtml(get_post(), get_current_user_id()); ?>
                            </div>
                            <!--评论-->
                            <div class="wrapper links-comments">
                                <?php comments_template(); ?>
                            </div>
                        </div>

                        <?php echo HF_Content::returnLinkList('one', 'tab_2'); ?>
                        <?php echo HF_Content::returnLinkList('good', 'tab_3'); ?>
                        <?php echo HF_Content::returnLinkList('ten', 'tab_4'); ?>
                    </div>
                </div>
            </div>
            <?php echo HF_WidgetContent::returnRightTriggerHtml(); ?>
        </div>
        <!--首页右侧栏-->
        <?php get_sidebar(); ?>
    </div>
    <!-- /content -->
</main>
<!-- footer -->
<?php get_footer(); ?>
<!-- / footer -->