<?php
/**
 * 评论渲染 —— 移植自 原主题 9.2.1 libs/content/CommentContent.php。
 *
 * 原主题把「单条评论 HTML」放在 component/comments.php 的 threadedComments()、
 * 把「@父作者引用」放在 functions_mine.php 的 get_comment_at()。移植后这两段渲染逻辑
 * 一并收敛到本渲染器（threadedComments / getCommentAt / commentStarHtml / avatarHtml），
 * 模板层只需把它们交给 HF_Content::returnCommentList()。
 *
 * 保留私密评论 [secret]、@父作者引用、评论点赞和嵌套层级。
 * 已删除：时光机「私密说说」分支。
 */

if (!defined('ABSPATH')) exit;

class HF_CommentContent
{
    public static function usesNativeComments(): bool
    {
        return (string) mget('commentChoice', '0') === '0';
    }

    public static function usesAjaxComments(): bool
    {
        return self::usesNativeComments() && mget('featuresetup__ajaxComment') && class_exists('HFC_Comment_Handler');
    }

    public static function postCommentContent($content, $comment = null, $isPublic = true): string
    {
        $private = self::isPrivate($comment, $content);
        if ($private && !self::secretVisible($comment)) {
            return '<div class="hideContent">' . esc_html__('该评论仅评论双方与站长可见', 'fluentpress') . '</div>';
        }
        if ($private) {
            $content = preg_replace('/\[\/?secret(?:[ \t]+[^\]]*)?\]/i', '', (string) $content);
        }
        $allowed = wp_kses_allowed_html('pre_comment_content');
        $allowed['p'] = array('class' => true);
        $allowed['br'] = array();
        $clean = wp_kses((string) $content, $allowed);
        if ($private && strpos($clean, 'commentReview') === false) {
            $label = $isPublic ? __('私密评论', 'fluentpress') : __('私密评论审核中', 'fluentpress');
            $clean = '<p class="commentReview">' . esc_html($label) . '</p>' . $clean;
        }
        return $clean;
    }

    public static function isPrivate($comment, $content = ''): bool
    {
        $raw = $comment instanceof WP_Comment ? $comment->comment_content : (string) $content;
        return preg_match('/\[secret(?:[ \t]+[^\]]*)?\]/i', $raw) === 1
            || (class_exists('HFC_Comment_Handler') && method_exists('HFC_Comment_Handler', 'isPrivateComment')
                ? HFC_Comment_Handler::isPrivateComment($comment)
                : ($comment instanceof WP_Comment && (bool) get_comment_meta($comment->comment_ID, '_hfc_private_comment', true)));
    }

    public static function canDisplayIdentity(WP_Comment $comment): bool
    {
        return !self::isPrivate($comment) || self::secretVisible($comment);
    }

    public static function authorHtml(WP_Comment $comment, bool $showIdentity): string
    {
        if (!$showIdentity) {
            return esc_html__('私密评论', 'fluentpress');
        }
        $name = esc_html($comment->comment_author);
        if (!$comment->comment_author_url) {
            return $name;
        }
        return '<a href="' . esc_url($comment->comment_author_url) . '" target="_blank" rel="external nofollow noopener" class="no-external-link">'
            . $name . '</a>';
    }

    private static function secretVisible($comment): bool
    {
        if (class_exists('HFC_Comment_Handler')) {
            return HFC_Comment_Handler::secretVisible($comment);
        }
        if (!$comment instanceof WP_Comment || !is_user_logged_in()) {
            return false;
        }
        $uid = get_current_user_id();
        $post = get_post($comment->comment_post_ID);
        return (int) $comment->user_id === $uid || current_user_can('moderate_comments')
            || ($post && (int) $post->post_author === $uid);
    }

    /**
     * @父作者引用 —— 移植自原 functions_mine.php get_comment_at()
     * 输出审核提示与有权查看的 @锚点。
     * @param int $coid
     * @return void
     */
    public static function getCommentAt($coid): void
    {
        $comment = get_comment($coid);
        if (!$comment || !self::canDisplayIdentity($comment)) {
            return;
        }

        $isWaiting = ('1' !== (string) $comment->comment_approved);
        $parent = (int) $comment->comment_parent;
        if ($isWaiting) {
            echo '<p class="commentReview">' . esc_html__('（评论审核中）', 'fluentpress') . '</p>';
        }
        $parentComment = $parent ? get_comment($parent) : null;
        if ($parentComment && '1' === (string) $parentComment->comment_approved
            && (int) $parentComment->comment_post_ID === (int) $comment->comment_post_ID
            && self::canDisplayIdentity($parentComment)) {
            echo '<a href="#comment-' . $parent . '">@' . esc_html($parentComment->comment_author) . '</a>';
        }
    }

    /**
     * 评论头像。
     * @param WP_Comment $comment
     * @return string
     */
    public static function avatarHtml($comment)
    {
        return HF_Utils::avatarHtml($comment);
    }

    /**
     * 评论点赞按钮
     * @param int  $coid
     * @param int  $stars
     * @param bool $off 是否关闭点赞
     * @return string
     */
    public static function commentStarHtml($coid, $stars = 0, $off = false)
    {
        if ($off) {
            return '';
        }
        //cookie 名沿用原点赞接口的约定（评论点赞计数键），与配套插件保持一致
        $liked = self::likedIds('extend_say_stars');
        $class = in_array((int) $coid, $liked, true) ? ' is-liked' : '';

        return '<a data-coid="' . (int) $coid . '" class="post-comment-star text-muted star_talk' . $class . '" href="javascript:;">'
            . hf_icon('heart') . '&nbsp;<span class="star_count">' . ($stars ? (int) $stars : '') . '</span></a>';
    }

    /**
     * 单条评论渲染（wp_list_comments 回调，结构照搬原 component/comments.php）
     * @param WP_Comment $comment
     * @param array      $args
     * @param int        $depth
     * @return void
     */
    public static function threadedComments($comment, $args, $depth)
    {
        $postId = (int) $comment->comment_post_ID;
        $ownerId = (int) get_post_field('post_author', $postId);
        $showIdentity = self::canDisplayIdentity($comment);
        $authorId = $showIdentity ? (int) $comment->user_id : 0;

        $commentClass = '';
        $identity = '';
        if ($authorId) {
            if ($authorId === $ownerId) {
                $commentClass .= ' comment-by-author';
                $identity = '<label class="label comment-author-logo m-l-xs" title="' . esc_attr__('作者', 'fluentpress') . '">'
                    . hf_icon('shield-check') . '</label>';
            } else {
                $commentClass .= ' comment-by-user';
            }
        }

        //层级与奇偶交错（保留原 class 语义）
        if ($depth > 1 && $depth < 3) {
            $levelClass = ' comment-child';
        } elseif ($depth > 2) {
            $levelClass = ' comment-child2';
        } else {
            $levelClass = ' comment-parent';
        }
        $levelClass .= ($depth % 2) ? ' comment-level-odd' : ' comment-level-even';

        $alt = isset($GLOBALS['hf_comment_alt']) ? (int) $GLOBALS['hf_comment_alt'] : 0;
        $GLOBALS['hf_comment_alt'] = $alt + 1;
        $levelClass .= ($alt % 2) ? ' comment-even' : ' comment-odd';

        $author = self::authorHtml($comment, $showIdentity);

        $offStar = hf_post_meta($postId, 'off_star_comment', '') === "true" || HF_Utils::getExpertValue("off_star_comment");
        $stars = self::starCount($comment->comment_ID);
        $timestamp = strtotime($comment->comment_date_gmt . ' UTC');
        $id = 'comment-' . (int) $comment->comment_ID;
        ?>
        <li id="<?php echo esc_attr($id); ?>" class="comment-body<?php echo esc_attr($levelClass . $commentClass); ?>">
        <div id="div-<?php echo esc_attr($id); ?>" class="comment-body">
            <a class="pull-left thumb-sm comment-avatar" rel="nofollow">
                <?php echo self::avatarHtml($comment); ?><?php echo $identity; ?>
            </a>
            <div class="m-b m-l-xxl">
                <div class="comment-meta">
                    <span class="comment-author vcard">
                        <b class="fn"><?php echo $author; ?></b>
                        <?php if ($showIdentity) echo self::commentStarHtml($comment->comment_ID, $stars, $offStar); ?>
                    </span>
                    <?php if ($showIdentity): ?><div class="comment-metadata">
                        <a href="#<?php echo esc_attr($id); ?>">
                            <time class="format_time text-muted text-xs block m-t-xs" datetime="<?php echo esc_attr(get_comment_date('c', $comment)); ?>"><?php
                                echo esc_html(HF_Utils::formatDate($comment, $timestamp, self::dateFormat()));
                            ?></time>
                        </a>
                    </div><?php endif; ?>
                </div>
                <div class="comment-content m-t-sm">
                    <span class="comment-author-at"><b><?php self::getCommentAt($comment->comment_ID); ?></b></span>
                    <div class="comment-content-true"><?php
                        echo self::postCommentContent(
                            apply_filters('comment_text', $comment->comment_content, $comment),
                            $comment,
                            '1' === (string) $comment->comment_approved
                        );
                    ?></div>
                </div>
                <?php if ($showIdentity): ?><div class="comment-reply m-t-sm"><?php
                    comment_reply_link(array(
                        'reply_text' => __('回复', 'fluentpress'),
                        'depth'      => $depth,
                        'max_depth'  => isset($args['max_depth']) ? $args['max_depth'] : 0,
                        'before'     => '',
                        'after'      => '',
                    ), $comment);
                ?></div><?php endif; ?>
            </div>
        </div>
        <?php
    }

    /* ------------------------------------------------------------------ *
     * 内部工具
     * ------------------------------------------------------------------ */

    /** 点赞数：优先配套插件的计数键，回落原主题字段名 */
    private static function starCount($coid)
    {
        $count = (int) get_comment_meta($coid, '_hfc_like_count', true);
        if ($count === 0) {
            $count = (int) get_comment_meta($coid, 'stars', true);
        }
        return $count;
    }

    /** 日期格式：优先沿用 HF_I18n，其次 WordPress 站点设置 */
    private static function dateFormat()
    {
        if (class_exists('HF_I18n') && method_exists('HF_I18n', 'dateFormat')) {
            return HF_I18n::dateFormat();
        }
        return get_option('date_format', 'Y-m-d');
    }

    /** 访客 cookie 中记住的邮箱 */
    private static function rememberEmail()
    {
        $key = 'comment_author_email_' . COOKIEHASH;
        return isset($_COOKIE[$key]) ? sanitize_email(wp_unslash($_COOKIE[$key])) : '';
    }

    /** 已点赞 ID 列表（cookie，与原主题同名） */
    private static function likedIds($cookie)
    {
        if (empty($_COOKIE[$cookie])) {
            return array();
        }
        $raw = wp_unslash($_COOKIE[$cookie]);
        $ids = array();
        foreach (explode(',', (string) $raw) as $id) {
            $id = (int) trim($id);
            if ($id > 0) {
                $ids[] = $id;
            }
        }
        return $ids;
    }
}

/**
 * 嵌套层级容器：把 WordPress 默认的 <ul class="children"> 换回原主题的
 * comment-children 语义结构。核心类未加载时先补齐，避免声明期致命错误。
 */
if (!class_exists('Walker_Comment') && defined('WPINC')
    && file_exists(ABSPATH . WPINC . '/class-walker-comment.php')) {
    require_once ABSPATH . WPINC . '/class-walker-comment.php';
}

if (class_exists('Walker_Comment')) {
    class HF_Comment_Walker extends Walker_Comment
    {
        public function start_lvl(&$output, $depth = 0, $args = array())
        {
            $output .= '<ul class="comment-children list-unstyled m-l-xxl">';
        }

        public function end_lvl(&$output, $depth = 0, $args = array())
        {
            $output .= '</ul>';
        }
    }
}
