<?php
/**
 * 侧栏小工具渲染 —— 移植自 原主题 9.2.1 libs/content/WidgetContent.php。
 *
 * 原主题只有 returnRightTriggerHtml()，其余小工具（博客信息 / 标签云 / 广告位 /
 * 最新评论）内联在 component/sidebar.php。移植后把这些渲染片段收敛到本渲染器，
 * 模板层只负责外壳与 Tab 结构，热门/随机文章仍由 HF_Content::returnHotPosts /
 * returnRandomPosts 提供（保持原方法归属不变）。
 *
 * 原 CMS → WordPress：
 *   Widget_Stat            → wp_count_posts() / wp_count_comments()
 *   Widget_Metas_Tag_Cloud → get_terms()
 *   Widget_Comments_Recent → get_comments()
 */

if (!defined('ABSPATH')) exit;

class HF_WidgetContent
{
    /**
     * 右侧边栏展开触发器
     * @return string
     */
    public static function returnRightTriggerHtml()
    {
        $text = __('点击展开右侧边栏', 'fluentpress');
        return '<div class="resize-pane">'
            . '<div id="trigger_right_content" class="trigger_content"><div class="trigger_drag_content"></div></div>'
            . '<div id="trigger_right_button" data-placement="left" title="' . esc_attr($text)
            . '" class="normal-widget resize-pane-trigger box-shadow-wrap-lg" role="button" tabindex="0" aria-label="' . esc_attr($text) . '">'
            . hf_icon('grid') . '</div></div>';
    }

    /**
     * 博客信息：文章数目 / 评论数目 / 运行天数 / 最后活动
     * @param mixed $obj 归档对象（用于取最后活动时间）
     * @return string
     */
    public static function returnBlogInfo($obj = null)
    {
        $counts = wp_count_posts('post');
        $postNum = isset($counts->publish) ? (int) $counts->publish : 0;
        $commentCounts = wp_count_comments();
        $commentNum = isset($commentCounts->approved) ? (int) $commentCounts->approved : 0;
        $nativeComment = mget('commentChoice', '0') == '0';

        $rows = array(
            array('file', $postNum, __('文章数目', 'fluentpress')),
        );
        if ($nativeComment) {
            $rows[] = array('comments', $commentNum, __('评论数目', 'fluentpress'));
        }
        $rows[] = array('calendar', HF_Utils::getOpenDays(), __('运行天数', 'fluentpress'));
        $rows[] = array('history', HF_Utils::getLatestTime($obj), __('最后活动', 'fluentpress'));

        $html = '<ul class="list-group box-shadow-wrap-normal">';
        foreach ($rows as $row) {
            $html .= '<li class="list-group-item text-second"><span class="blog-info-icons">' . hf_icon($row[0]) . '</span>'
                . '<span class="badge pull-right">' . esc_html((string) $row[1]) . '</span>' . esc_html($row[2]) . '</li>';
        }
        $html .= '</ul>';
        return $html;
    }

    /**
     * 标签云：非文章页显示全站标签，文章页显示当前文章标签
     * @param mixed $obj 文章对象；为空则取全站标签
     * @return string
     */
    public static function returnTagCloud($obj = null)
    {
        $postId = HF_CommonContent::postId($obj);
        $isPost = $postId && 'post' === get_post_type($postId);

        if ($isPost) {
            $tags = get_the_tags($postId);
            $title = __('文章标签', 'fluentpress');
            $id = 'tag_cloud-post';
        } else {
            $tags = get_terms(array(
                'taxonomy'   => 'post_tag',
                'hide_empty' => true,
                'number'     => 30,
                'orderby'    => 'count',
                'order'      => 'DESC',
            ));
            $title = __('标签云', 'fluentpress');
            $id = 'tag_cloud';
        }

        $html = '<section id="' . esc_attr($id) . '" class="widget widget_tag_cloud wrapper-md padder-v-none clear">'
            . '<h5 class="widget-title m-t-none">' . esc_html($title) . '</h5>'
            . '<div class="tags l-h-2x panel wrapper-sm padder-v-ssm">';

        if (empty($tags) || is_wp_error($tags)) {
            $html .= '<span class="text-muted">' . esc_html__('暂无标签', 'fluentpress') . '</span>';
        } else {
            foreach ($tags as $tag) {
                $link = get_term_link($tag);
                if (is_wp_error($link)) {
                    continue;
                }
                $html .= '<a href="' . esc_url($link) . '" class="label badge">' . esc_html($tag->name) . '</a>';
            }
        }
        $html .= '</div></section>';
        return $html;
    }

    /**
     * 广告位（后台自定义 HTML，与原主题一致按可信管理员输入原样输出）
     * @param string $location sidebar|post|page
     * @return string
     */
    public static function returnAdContent($location = 'sidebar')
    {
        $keys = array(
            'sidebar' => 'adContentSidebar',
            'post'    => 'adContentPost',
            'page'    => 'adContentPage',
        );
        if (!isset($keys[$location])) {
            return '';
        }
        $content = (string) mget($keys[$location], '');
        if (trim($content) === '') {
            return '';
        }
        if ($location !== 'sidebar') {
            return $content;
        }
        return '<section id="a_d_sidebar" class="widget widget_categories wrapper-md clear">'
            . '<h5 class="widget-title m-t-none">' . esc_html__('广告', 'fluentpress') . '</h5>'
            . $content . '</section>';
    }

    /**
     * 最新评论（侧栏三 Tab 之一）
     * @param int $limit
     * @return string
     */
    public static function returnRecentComments($limit = 5)
    {
        $comments = get_comments(array(
            'status'        => 'approve',
            'number'        => (int) $limit,
            'parent'        => 0,
            'type'          => 'comment',
            'post_status'   => 'publish',
            'no_found_rows' => true,
        ));

        $showThumb = !in_array('notShowRightSideThumb', HF_Utils::checkArray(mget('indexsetup')));
        $isLogin = is_user_logged_in();

        $html = '<ul class="list-group no-borders pull-in auto m-b-none no-bg">';
        foreach ($comments as $comment) {
            //跳过受密码保护文章的评论
            if (!HF_Content_Access::isPublic($comment->comment_post_ID) || HF_CommentContent::isPrivate($comment)) {
                continue;
            }
            $permalink = get_comment_link($comment);
            $author = $comment->comment_author;

            $content = HF_CommentContent::postCommentContent(
                apply_filters('comment_text', $comment->comment_content, $comment),
                $comment
            );
            $value = trim(wp_strip_all_tags($content));
            $value = ($value === '') ? __('空白占位符', 'fluentpress') : wp_html_excerpt($value, 34, '...');

            $html .= '<li class="list-group-item">';
            if ($showThumb) {
                $html .= '<a href="' . esc_url($permalink) . '" class="pull-left thumb-sm avatar m-r">'
                    . HF_CommentContent::avatarHtml($comment) . '</a>';
            }
            $html .= '<div class="clear"><div class="text-ellipsis">'
                . '<a href="' . esc_url($permalink) . '" title="' . esc_attr($author) . '">' . esc_html($author) . '</a>'
                . '</div><small class="text-muted"><span>' . esc_html($value) . '</span></small></div></li>';
        }
        $html .= '</ul>';
        return $html;
    }
}