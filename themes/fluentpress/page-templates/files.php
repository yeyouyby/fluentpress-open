<?php
/**
 * Template Name: 文章归档
 * 移植自原主题 files.php：按年/月分组的文章时间轴 + 总数统计（不是媒体库文件表）。
 * 时间轴节点渲染沿用 Utils::getTimelineHeader / Utils::getTimeLineItem。
 */

if (!defined('ABSPATH')) exit;

get_header();

$hf_posts_count = (int) wp_count_posts()->publish;
?>

<!-- aside -->
<?php get_sidebar('left'); ?>
<!-- / aside -->

<a class="off-screen-toggle hide"></a>
<main class="app-content-body <?php HF_Content::returnPageAnimateClass($GLOBALS['wp_query']); ?>">
    <div class="hbox">
        <div class="col center-part gpu-speed" id="post-panel">
            <header class="wrapper-md">
                <h1 class="entry-title"><?php esc_html_e('文章归档', 'fluentpress'); ?></h1>
                <small class="indexWords"><?php printf(esc_html__('好! 目前共计 %d 篇日志。 继续努力。', 'fluentpress'), $hf_posts_count); ?></small>
            </header>
            <div class="wrapper-md">
                <ul class="timeline">
                    <?php
                    $hf_archives = get_posts(array(
                        'numberposts' => -1,
                        'post_type'   => 'post',
                        'post_status' => 'publish',
                        'orderby'     => 'date',
                        'order'       => 'DESC',
                    ));
                    $hf_year   = 0;
                    $hf_mon    = 0;
                    $hf_x      = 0;
                    $hf_output = '';
                    foreach ($hf_archives as $hf_archive_post) {
                        if (!HF_Content_Access::canRead($hf_archive_post)) {
                            continue;
                        }
                        $hf_ts      = (int) get_post_time('U', false, $hf_archive_post);
                        $hf_year_tmp = date('Y', $hf_ts);
                        $hf_mon_tmp  = date('m', $hf_ts);
                        if ($hf_year != $hf_year_tmp || $hf_mon != $hf_mon_tmp) {
                            if ($hf_x != 0) {
                                $hf_output .= '</div>'; //.tl-body
                            }
                            $hf_year = $hf_year_tmp;
                            $hf_mon  = $hf_mon_tmp;
                            $hf_x++;
                            $hf_output .= HF_Utils::getTimelineHeader(date('Y年m月', $hf_ts), 'large', $hf_x); //输出月份
                            $hf_output .= '<div class="tl-body">';
                        }
                        $hf_output .= HF_Utils::getTimeLineItem(
                            date('d日', $hf_ts),
                            '<a href="' . esc_url(get_permalink($hf_archive_post)) . '">' . esc_html(get_the_title($hf_archive_post)) . '</a>',
                            'large',
                            $hf_x
                        ); //输出文章
                    }
                    if ($hf_x != 0) {
                        $hf_output .= '</div>'; //.tl-body
                    }
                    echo $hf_output;
                    ?>
                    <li class="tl-header">
                        <div class="btn btn-sm"><?php esc_html_e('开始', 'fluentpress'); ?></div>
                    </li>
                </ul>
            </div>
            <?php echo HF_WidgetContent::returnRightTriggerHtml(); ?>
        </div>
        <!--首页右侧栏-->
        <?php get_sidebar(); ?>
    </div>
</main>

<!-- footer -->
<?php get_footer(); ?>
<!-- / footer -->