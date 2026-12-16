<?php
/**
 * 右侧边栏 —— 移植自原主题 component/sidebar.php。
 * 热门/最新评论/随机三 Tab + 博客信息 + 广告位 + 标签云（文章页为文章标签）+ 目录树。
 * 原主题 Widget 数据源换为 WP API；可插拔区域 hf-sidebar-right 追加在末尾。
 */

if (!defined('ABSPATH')) exit;

$hf_sidebar_setting = HF_Utils::checkArray(mget('sidebarSetting'));
$hf_is_singular     = is_single() || is_page();
$hf_comment_system  = mget('commentChoice', '0');

$hf_show_sidebar = (!in_array('no-index', $hf_sidebar_setting, true) && !$hf_is_singular)
    || (!in_array('no-others', $hf_sidebar_setting, true) && $hf_is_singular);

if ($hf_show_sidebar): ?>
    <aside id="rightAside" class="asideBar col" role="complementary">
        <div id="sidebar">
            <?php if (!in_array('column', $hf_sidebar_setting, true)): ?>
                <section id="right_first_section" class="widget widget_tabs clear">
                    <div class="nav-tabs-alt">
                        <ul class="nav nav-tabs tablist new-nav-tab" role="tablist">
                            <li data-index="0" class="active" role="presentation">
                                <a data-target="#widget-tabs-4-hots" role="tab" aria-controls="widget-tabs-4-hots" aria-expanded="true" data-toggle="tab">
                                    <div class="sidebar-icon" data-toggle="tooltip" title="<?php esc_attr_e('热门文章', 'fluentpress'); ?>" data-container="body"><?php echo hf_icon('fire'); ?><span class="sr-only"><?php esc_html_e('热门文章', 'fluentpress'); ?></span></div>
                                </a>
                            </li>
                            <?php if ($hf_comment_system == '0'): ?>
                                <li role="presentation" data-index="1">
                                    <a data-target="#widget-tabs-4-comments" role="tab" aria-controls="widget-tabs-4-comments" aria-expanded="false" data-toggle="tab">
                                        <div data-toggle="tooltip" title="<?php esc_attr_e('最新评论', 'fluentpress'); ?>" data-container="body" class="sidebar-icon"><?php echo hf_icon('comments'); ?><span class="sr-only"><?php esc_html_e('最新评论', 'fluentpress'); ?></span></div>
                                    </a>
                                </li>
                            <?php endif; ?>
                            <li data-index="<?php echo ($hf_comment_system != '0') ? 1 : 2; ?>" role="presentation">
                                <a data-target="#widget-tabs-4-random" role="tab" aria-controls="widget-tabs-4-random" aria-expanded="false" data-toggle="tab">
                                    <div data-toggle="tooltip" title="<?php esc_attr_e('随机文章', 'fluentpress'); ?>" data-container="body" class="sidebar-icon"><?php echo hf_icon('gift'); ?><span class="sr-only"><?php esc_html_e('随机文章', 'fluentpress'); ?></span></div>
                                </a>
                            </li>
                            <span class="navs-slider-bar"></span>
                        </ul>
                    </div>
                    <div class="tab-content new-nav-tab-content">
                        <!--热门文章-->
                        <div id="widget-tabs-4-hots" class="tab-pane wrapper-md active" role="tabpanel">
                            <ul class="list-group">
                                <?php HF_Content::returnHotPosts($GLOBALS['wp_query']); ?>
                            </ul>
                        </div>
                        <?php if ($hf_comment_system == '0'): ?>
                            <!--最新评论-->
                            <div id="widget-tabs-4-comments" class="tab-pane wrapper-md" role="tabpanel">
                                <ul class="list-group">
                                    <?php
                                    $hf_recent_comments = get_comments(array(
                                        'number'      => 5,
                                        'status'      => 'approve',
                                        'type'        => 'comment',
                                        'parent'      => 0,
                                        'post_status' => 'publish',
                                    ));
                                    foreach ($hf_recent_comments as $hf_comment):
                                        if (!HF_Content_Access::isPublic($hf_comment->comment_post_ID)
                                            || HF_CommentContent::isPrivate($hf_comment)) {
                                            continue;
                                        }
                                        $hf_comment_permalink = get_comment_link($hf_comment);
                                        ?>
                                        <li class="list-group-item">
                                            <?php if (!mget('indexsetup__notShowRightSideThumb')): ?>
                                                <a href="<?php echo esc_url($hf_comment_permalink); ?>" class="thumb-sm avatar" tabindex="-1" aria-hidden="true">
                                                    <?php echo HF_Utils::avatarHtml($hf_comment); ?>
                                                </a>
                                            <?php endif; ?>
                                            <div class="clear">
                                                <div class="text-ellipsis">
                                                    <a href="<?php echo esc_url($hf_comment_permalink); ?>" title="<?php echo esc_attr($hf_comment->comment_author); ?>"><?php echo esc_html($hf_comment->comment_author); ?></a>
                                                </div>
                                                <small class="comment-excerpt">
                                                    <span>
                                                        <?php
                                                        $hf_comment_value = HF_CommentContent::postCommentContent(apply_filters('comment_text', $hf_comment->comment_content, $hf_comment), $hf_comment);
                                                        $hf_comment_value = trim(wp_strip_all_tags($hf_comment_value));
                                                        if ($hf_comment_value === '') {
                                                            esc_html_e('空白占位符', 'fluentpress');
                                                        } else {
                                                            echo esc_html(mb_substr($hf_comment_value, 0, 34, 'UTF-8') . (mb_strlen($hf_comment_value, 'UTF-8') > 34 ? '...' : ''));
                                                        }
                                                        ?>
                                                    </span>
                                                </small>
                                            </div>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        <?php endif; ?>
                        <!--随机文章-->
                        <div id="widget-tabs-4-random" class="tab-pane wrapper-md" role="tabpanel">
                            <ul class="list-group">
                                <?php HF_Content::returnRandomPosts($GLOBALS['wp_query']); ?>
                            </ul>
                        </div>
                    </div>
                </section>
            <?php endif; ?>

            <!--博客信息-->
            <?php if (!in_array('info', $hf_sidebar_setting, true)): ?>
                <section id="blog_info" class="widget widget_categories wrapper-md clear">
                    <h5 class="widget-title"><?php esc_html_e('博客信息', 'fluentpress'); ?></h5>
                    <ul class="list-group">
                        <li class="list-group-item"><span class="blog-info-icons"><?php echo hf_icon('star'); ?></span> <span class="badge"><?php echo (int) wp_count_posts()->publish; ?></span><?php esc_html_e('文章数目', 'fluentpress'); ?></li>
                        <?php if ($hf_comment_system == '0'): ?>
                            <li class="list-group-item"><span class="blog-info-icons"><?php echo hf_icon('comments'); ?></span> <span class="badge"><?php echo (int) wp_count_comments()->approved; ?></span><?php esc_html_e('评论数目', 'fluentpress'); ?></li>
                        <?php endif; ?>
                        <li class="list-group-item"><span class="blog-info-icons"><?php echo hf_icon('calendar'); ?></span> <span class="badge"><?php echo esc_html(HF_Utils::getOpenDays()); ?></span><?php esc_html_e('运行天数', 'fluentpress'); ?></li>
                        <li class="list-group-item"><span class="blog-info-icons"><?php echo hf_icon('history'); ?></span> <span class="badge"><?php echo esc_html(HF_Utils::getLatestTime($GLOBALS['wp_query'])); ?></span><?php esc_html_e('最后活动', 'fluentpress'); ?></li>
                    </ul>
                </section>
            <?php endif; ?>

            <?php if (mget('adContentSidebar') != ''): ?>
                <!--广告位置-->
                <section id="a_d_sidebar" class="widget widget_categories wrapper-md clear">
                    <h5 class="widget-title"><?php esc_html_e('广告', 'fluentpress'); ?></h5>
                    <?php echo wp_kses_post((string) mget('adContentSidebar', '')); ?>
                </section>
            <?php endif; ?>

            <!--非文章页面-->
            <?php if (!is_single()): ?>
                <?php $hf_tags = get_tags(array('number' => 30, 'hide_empty' => true, 'orderby' => 'count', 'order' => 'DESC')); ?>
                <?php if (!empty($hf_tags) && !is_wp_error($hf_tags)): ?>
                <section id="tag_cloud" class="widget widget_tag_cloud wrapper-md clear">
                    <h5 class="widget-title"><?php esc_html_e('标签云', 'fluentpress'); ?></h5>
                    <div class="tags panel wrapper-sm">
                        <?php
                        foreach ($hf_tags as $hf_tag) {
                            echo '<a href="' . esc_url(get_tag_link($hf_tag)) . '" class="label badge">' . esc_html($hf_tag->name) . '</a>';
                        }
                        ?>
                    </div>
                </section>
                <?php endif; ?>
                <?php echo HF_PostContent::returnTOC(is_page(), false); ?>
            <?php else: ?>
                <!--文章页面-->
                <?php $hf_post_tags = get_the_tags(); ?>
                <?php if (!empty($hf_post_tags) && !is_wp_error($hf_post_tags)): ?>
                <section id="tag_cloud-post" class="widget widget_tag_cloud wrapper-md clear">
                    <h5 class="widget-title"><?php esc_html_e('文章标签', 'fluentpress'); ?></h5>
                    <div class="tags panel wrapper-sm">
                        <?php
                        foreach ($hf_post_tags as $hf_tag) {
                            echo '<a href="' . esc_url(get_tag_link($hf_tag)) . '" class="label badge">' . esc_html($hf_tag->name) . '</a>';
                        }
                        ?>
                    </div>
                </section>
                <?php endif; ?>
                <?php echo HF_PostContent::returnTOC(false, true); ?>
            <?php endif; ?>

            <?php
            /* WP 可插拔小工具区（对应原右侧边栏的扩展位） */
            if (is_active_sidebar('hf-sidebar-right')) {
                dynamic_sidebar('hf-sidebar-right');
            }
            ?>
        </div>
    </aside>
<?php endif; ?>
