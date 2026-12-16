<?php
/**
 * Template Name: 留言板
 * 移植自原主题 guestbook.php：读者墙（本周评论排行榜 / 总评论排行榜 / 刚刚来过）+ 正文 + 评论。
 * 排行榜数据源由原主题 Db 换为 $wpdb 评论表；本周榜为 7 天窗口、排除作者、前 3 名徽章。
 */

if (!defined('ABSPATH')) exit;

/* 读者墙 —— 移植自原 getFriendWall() */
if (!function_exists('hf_friend_wall')) {
    function hf_friend_wall()
    {
        global $wpdb;

        $post      = get_post();
        $num       = (int) HF_Utils::getExpertValue('rank_num', 51);
        $period    = gmdate('Y-m-d H:i:s', time() - 604800); // 7 天窗口
        $author_id = $post ? (int) $post->post_author : 0;

        if ($num < 1) {
            return;
        }
        $post_ids = array_map('absint', $wpdb->get_col($wpdb->prepare("SELECT DISTINCT c.comment_post_ID
            FROM {$wpdb->comments} c INNER JOIN {$wpdb->posts} p ON p.ID = c.comment_post_ID
            WHERE c.comment_approved = '1' AND c.comment_type = 'comment' AND c.user_id != %d
                AND p.post_status = 'publish' AND p.post_password = ''", $author_id)));
        _prime_post_caches($post_ids, true, false);
        $public_posts = implode(',', array_filter($post_ids, array('HF_Content_Access', 'isPublic')));
        if ($public_posts === '') {
            return;
        }

        $base_sql = $wpdb->prepare("SELECT COUNT(c.comment_author) AS cnt, c.comment_author AS author,
                MAX(c.comment_author_url) AS url, MAX(c.comment_author_email) AS mail
            FROM {$wpdb->comments} c
            WHERE c.comment_approved = '1' AND c.comment_type = 'comment' AND c.user_id != %d
                AND c.comment_post_ID IN ({$public_posts})
                AND LOWER(c.comment_content) NOT LIKE %s
                AND NOT EXISTS (
                    SELECT 1 FROM {$wpdb->commentmeta} cm
                    WHERE cm.comment_id = c.comment_ID AND cm.meta_key = %s
                )", $author_id, '%' . $wpdb->esc_like('[secret') . '%', '_hfc_private_comment');

        /* 本周评论排行榜 */
        $result_7days = $wpdb->get_results($base_sql . $wpdb->prepare(" AND c.comment_date_gmt > %s GROUP BY c.comment_author ORDER BY cnt DESC LIMIT %d", $period, $num));

        if (!empty($result_7days)) {
            echo '<h2>' . esc_html__('本周评论排行榜', 'fluentpress') . '</h2>';
            echo '<div class="friend-wall">';
            $echo_count = 0;
            foreach ($result_7days as $value) {
                $rank_attr = $echo_count < 3 ? ' data-rank="' . ($echo_count + 1) . '"' : '';
                $avatar    = HF_Utils::getAvator($value->mail, 65);
                $guest_des = trim((string) $value->url) === '' ? __('一位热心的网友路过', 'fluentpress') : $value->url;
                $href      = trim((string) $value->url) === '' ? '#' : $value->url;
                echo '<div class="panel block-panel"><div class="panel-body">'
                    . '<a target="_blank" rel="nofollow noopener" href="' . esc_url($href) . '">'
                    . '<span class="thumb-sm avatar"><img class="img-square" src="' . esc_url($avatar) . '" alt="' . esc_attr($value->author) . '"/></span>'
                    . '<span class="badge"' . $rank_attr . '>' . (int) $value->cnt . '</span>'
                    . '<span class="clear text-ellipsis"><span>' . esc_html($value->author) . '</span> <small class="text-ellipsis">' . esc_html($guest_des) . '</small></span>'
                    . '</a></div></div>';
                $echo_count++;
            }
            echo '</div>';
        }

        /* 总评论排行榜 */
        $result = $wpdb->get_results($base_sql . $wpdb->prepare(" GROUP BY c.comment_author ORDER BY cnt DESC LIMIT %d", $num));

        if (!empty($result)) {
            echo '<h2>' . esc_html__('总评论排行榜', 'fluentpress') . '</h2>';
            echo '<div class="friend-wall">';
            $echo_count = 0;
            foreach ($result as $value) {
                $rank_attr = $echo_count < 3 ? ' data-rank="' . ($echo_count + 1) . '"' : '';
                $avatar    = HF_Utils::getAvator($value->mail, 65);
                $guest_des = trim((string) $value->url) === '' ? __('一位热心的网友路过', 'fluentpress') : $value->url;
                $href      = trim((string) $value->url) === '' ? '#' : $value->url;
                echo '<div class="panel block-panel"><div class="panel-body">'
                    . '<a target="_blank" rel="nofollow noopener" href="' . esc_url($href) . '">'
                    . '<span class="thumb-sm avatar"><img class="img-square" src="' . esc_url($avatar) . '" alt="' . esc_attr($value->author) . '"/></span>'
                    . '<span class="badge"' . $rank_attr . '>' . (int) $value->cnt . '</span>'
                    . '<span class="clear text-ellipsis"><span>' . esc_html($value->author) . '</span> <small class="text-ellipsis">' . esc_html($guest_des) . '</small></span>'
                    . '</a></div></div>';
                $echo_count++;
            }
            echo '</div>';
        }

        /* 刚刚来过 */
        $result_just = $result_7days;

        if (!empty($result_just)) {
            echo '<div class="just-visited-title">' . esc_html__('这些人刚刚排队过来看过我', 'fluentpress') . '</div>';
            $status_colors = array('on', 'busy', 'away', 'off');
            $just_comment  = '<div class="just-visited">';
            $echo_count    = 0;
            foreach ($result_just as $value) {
                if ($echo_count > 50) {
                    break;
                }
                $avatar = HF_Utils::getAvator($value->mail, 65);
                $href   = trim((string) $value->url) === '' ? '#' : $value->url;
                $just_comment .= '<a href="' . esc_url($href) . '" rel="nofollow" class="avatar thumb-xs">'
                    . '<img class="img-square" src="' . esc_url($avatar) . '" alt="' . esc_attr($value->author) . '">'
                    . '<span class="status-dot ' . esc_attr($status_colors[$echo_count % 4]) . '"></span>'
                    . '</a>';
                $echo_count++;
            }
            $just_comment .= '</div>';
            echo $just_comment;
        }
    }
}

get_header();
?>

<!-- aside -->
<?php get_sidebar('left'); ?>
<!-- / aside -->

<a class="off-screen-toggle hide"></a>
<main class="app-content-body <?php HF_Content::returnPageAnimateClass($GLOBALS['wp_query']); ?>">
    <div class="hbox">
        <!--文章-->
        <div class="col center-part gpu-speed" id="post-panel">
            <!--标题下的一排功能信息图标-->
            <?php echo HF_Content::exportPostPageHeader(get_post(), is_user_logged_in(), true); ?>
            <div class="wrapper-md">
                <?php HF_Content::BreadcrumbNavigation($GLOBALS['wp_query'], home_url('/')); ?>
                <!--博客文章样式 begin with .blog-post-->
                <div id="postpage" class="blog-post">
                    <article <?php post_class('single-post panel'); ?>>
                        <!--文章页面的头图-->
                        <?php echo HF_Content::exportHeaderImg(get_post()); ?>
                        <!--文章内容-->
                        <div class="wrapper-lg" id="post-content">
                            <?php hf_friend_wall(); ?>
                            <?php HF_Content::postContentHtml(get_post(), get_current_user_id()); ?>
                            <?php HF_Content::pageFooter(mget(), get_post()); ?>
                        </div>
                    </article>
                </div>
                <!--评论-->
                <?php comments_template(); ?>
            </div>
            <?php echo HF_WidgetContent::returnRightTriggerHtml(); ?>
        </div>
        <!--文章右侧边栏开始-->
        <?php get_sidebar(); ?>
        <!--文章右侧边栏结束-->
    </div>
</main>

<!-- footer -->
<?php get_footer(); ?>
<!-- / footer -->
