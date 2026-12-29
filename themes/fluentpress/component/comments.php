<?php
/**
 * 评论局部模板 —— 移植自原主题 component/comments.php。
 * 原主题自绘评论列表：保留 threadedComments 的 HTML 结构，
 * 数据源由原主题 Widget 换为 WP 评论 API（get_comments / wp_list_comments）。
 * 评论表单保留原结构，提交端点换为 wp-comments-post.php。
 */

if (!defined('ABSPATH')) exit;

$hf_post = get_post();
$hf_post_id = get_the_ID();

if (!HF_CommentContent::usesNativeComments()) {
    if ((string) mget('commentChoice') === '2') {
        $template = locate_template('component/third_party_comments.php');
        if ($template) {
            include $template;
        } elseif (current_user_can('manage_options')) {
            echo '<p class="commentClose panel">' . esc_html__('第三方评论模板未安装。', 'fluentpress') . '</p>';
        }
    }
    return;
}

/* ---------------- 原生评论 ---------------- */

if (strlen((string) mget('commentBackground')) > 0): ?>
    <style>
        textarea#comment {
            background-image: url('<?php echo esc_url(mget('commentBackground')); ?>');
            transition: all 0.25s ease-in-out 0s;
        }
        textarea#comment:focus {
            background-position-y: 105px;
            transition: all 0.25s ease-in-out 0s;
        }
    </style>
<?php endif;

$GLOBALS['isLogin']           = is_user_logged_in();
$hf_commenter                 = wp_get_current_commenter();
$GLOBALS['rememberEmail']     = isset($hf_commenter['comment_author_email']) ? $hf_commenter['comment_author_email'] : '';
$GLOBALS['off_star_comment']  = get_post_meta($hf_post_id, 'off_star_comment', true);

/* 单条评论结构 —— 移植自原 threadedComments() 回调 */
if (!function_exists('hf_comment_body')) {
    function hf_comment_body($comment, $args, $depth)
    {
        static $hf_alt = 0;
        $hf_alt++;

        $post         = get_post($comment->comment_post_ID);
        $comment_class = '';
        $identity     = '';
        $show_identity = HF_CommentContent::canDisplayIdentity($comment);
        if ($show_identity && $comment->user_id) {
            if ($post && (int) $comment->user_id === (int) $post->post_author) {
                $comment_class .= ' comment-by-author';
                $identity = '<label data-toggle="tooltip" data-placement="right" title="' . esc_attr__('作者', 'fluentpress') . '" class="label comment-author-logo">' . hf_icon('shield-check') . '</label>';
            } else {
                $comment_class .= ' comment-by-user';
            }
        }

        $level_class = $depth > 1 ? ' comment-child' : ' comment-parent';
        if ($depth > 1 && $depth < 3) {
            $level_class = ' comment-child ' . ($depth % 2 ? 'comment-level-odd' : 'comment-level-even');
        } elseif ($depth > 2) {
            $level_class = ' comment-child2 ' . ($depth % 2 ? 'comment-level-odd' : 'comment-level-even');
        }
        $alt_class = $hf_alt % 2 ? ' comment-odd' : ' comment-even';

        $author = HF_CommentContent::authorHtml($comment, $show_identity);

        $hf_stars_cookie = isset($_COOKIE['extend_say_stars']) ? explode(',', sanitize_text_field(wp_unslash($_COOKIE['extend_say_stars']))) : array();
        $hf_starred      = in_array((string) $comment->comment_ID, $hf_stars_cookie, true);
        $hf_star_count   = HF_CommentContent::starCount($comment->comment_ID);
        ?>
        <li id="comment-<?php echo (int) $comment->comment_ID; ?>" class="comment-body<?php echo esc_attr($level_class . $alt_class . $comment_class); ?>">
            <div id="div-comment-<?php echo (int) $comment->comment_ID; ?>" class="comment-body">
                <a class="thumb-sm comment-avatar avatar" rel="nofollow">
                    <?php echo HF_Utils::avatarHtml($comment); ?>
                    <?php echo $identity; ?>
                </a>
                <div class="comment-main">
                    <div class="comment-meta">
                        <span class="comment-author vcard">
                            <b class="fn"><?php echo $author; ?></b>
                            <?php if ($show_identity && !($GLOBALS['off_star_comment'] === 'true' || HF_Utils::getExpertValue('off_star_comment'))): ?>
                                <a data-coid="<?php echo (int) $comment->comment_ID; ?>" class="post-comment-star star_talk"><?php echo hf_icon('heart', array('class' => $hf_starred ? 'starred' : '')); ?>&nbsp;<span class="star_count"><?php echo $hf_star_count ? esc_html($hf_star_count) : ''; ?></span></a>
                            <?php endif; ?>
                        </span>
                        <?php if ($show_identity): ?><div class="comment-metadata">
                            <a href="#comment-<?php echo (int) $comment->comment_ID; ?>"><time class="format_time" pubdate="pubdate" datetime="<?php echo esc_attr(get_comment_time('c', true, true, $comment)); ?>"><?php echo esc_html(HF_Utils::formatDate($comment, (int) get_comment_time('U', true, false, $comment), mget('commentDateFormat', get_option('date_format')))); ?></time></a>
                        </div><?php endif; ?>
                    </div>
                    <!--回复内容-->
                    <div class="comment-content">
                        <span class="comment-author-at"><b><?php HF_CommentContent::getCommentAt($comment->comment_ID); ?></b></span>
                        <div class="comment-content-true">
                            <?php
                            echo HF_CommentContent::postCommentContent(
                                apply_filters('comment_text', $comment->comment_content, $comment),
                                $comment,
                                $comment->comment_approved === '1'
                            );
                            ?>
                        </div>
                    </div>
                    <!--回复按钮-->
                    <?php if ($show_identity): ?><div class="comment-reply">
                        <?php
                        echo get_comment_reply_link(array(
                            'reply_text' => __('回复', 'fluentpress'),
                            'depth'      => $depth,
                            'max_depth'  => (int) get_option('thread_comments_depth'),
                        ), $comment, $post);
                        ?>
                    </div><?php endif; ?>
                </div>
            </div>
            <!-- 嵌套评论由 HF_Comment_Walker 输出 div.comment-children -->
        <?php
    }
}

if (!function_exists('hf_comment_end')) {
    function hf_comment_end($comment, $args, $depth)
    {
        echo '</li>';
    }
}

/* 评论列表容器 —— 移植自原 Content::returnCommentList 的结构 */
if (!function_exists('hf_render_comment_list')) {
    function hf_render_comment_list($post_id)
    {
        echo '<div id="post-comment-list" class="skt-loading">';

        $hf_comments = get_comments(array(
            'post_id' => $post_id,
            'status'  => 'approve',
            'type'    => 'comment',
            'orderby' => 'comment_date_gmt',
            'order'   => 'ASC',
        ));

        if (!empty($hf_comments)) {
            echo '<h4 class="comments-title">';
            comments_number(__('暂无评论', 'fluentpress'), __('1 条评论', 'fluentpress'), __('%d 条评论', 'fluentpress'));
            echo '</h4>';
            echo '<nav class="loading-nav hide"><p class="infinite-scroll-request">' . hf_icon('refresh', array('class' => 'animate-spin')) . 'Loading...</p></nav>';

            $hf_cpage = (int) get_query_var('cpage');
            if ($hf_cpage < 1) {
                $hf_cpage = 1;
            }

            echo '<ol class="comment-list">';
            wp_list_comments(array(
                'style'             => 'ol',
                'callback'          => 'hf_comment_body',
                'end-callback'      => 'hf_comment_end',
                'walker'            => new HF_Comment_Walker(),
                'avatar_size'       => 65,
                'page'              => $hf_cpage,
                'per_page'          => (int) get_option('comments_per_page'),
                'max_depth'         => (int) get_option('thread_comments_depth'),
                'reverse_top_level' => get_option('comment_order') === 'desc',
                'short_ping'        => true,
            ), $hf_comments);
            echo '</ol>';

            echo '<nav id="comment-navigation" role="navigation">';
            paginate_comments_links(array(
                'prev_text' => hf_icon('chevron-left', array('label' => __('上一页', 'fluentpress'))),
                'next_text' => hf_icon('chevron-right', array('label' => __('下一页', 'fluentpress'))),
            ));
            echo '</nav>';
        }

        echo '</div>';
    }
}

if (comments_open() && get_option('thread_comments')) {
    wp_enqueue_script('comment-reply');
}

$hf_allow_comment = comments_open() && !post_password_required($hf_post);
?>

<div id="comments">

    <?php if (mget('commentPosition', 'bottom') === 'bottom'): ?>
        <!--评论列表-->
        <?php hf_render_comment_list($hf_post_id); ?>
    <?php endif; ?>

    <!--如果允许评论，会出现评论框和个人信息的填写-->
    <?php if ($hf_allow_comment): ?>
        <?php if (HF_Utils::getExpertValue('only_login_comment') && !is_user_logged_in()): ?>
            <p class="commentClose panel"><?php
                printf(
                    wp_kses__('仅登录用户可评论，点击<a href="%s" class="comment-login-link"> 登录 </a>', 'fluentpress', array('a' => array('href' => array(), 'class' => array()))),
                    esc_url(wp_login_url(get_permalink($hf_post)))
                );
                ?></p>
        <?php else: ?>
            <div id="respond" class="respond comment-respond">
                <h4 id="reply-title" class="comment-reply-title"><?php esc_html_e('发表评论', 'fluentpress'); ?>
                    <small class="cancel-comment-reply"><?php cancel_comment_reply_link(__('取消回复', 'fluentpress')); ?></small>
                    <div class="comment-tips">
                        <?php echo hf_icon('alert'); ?>
                        <?php
                        $hf_tip = get_post_meta($hf_post_id, 'commentTips', true);
                        if (!$hf_tip) {
                            $hf_tip = mget('commentTips');
                            if (trim((string) $hf_tip) === '') {
                                $hf_tip = __('使用cookie技术保留您的个人信息以便您下次快速评论，继续评论表示您已同意该条款', 'fluentpress');
                            }
                        }
                        echo wp_kses_post($hf_tip);
                        ?>
                    </div>
                </h4>
                <form id="comment_form" method="post" action="<?php echo esc_url(site_url('/wp-comments-post.php')); ?>" class="comment-form" role="form">
                    <input type="hidden" name="receiveMail" id="receiveMail" value="yes"/>
                    <?php if (HF_CommentContent::usesAjaxComments()) wp_nonce_field('hfc_comment', 'hfc_comment_nonce', false); ?>
                    <div class="comment-form-comment form-group">
                        <label for="comment"><?php esc_html_e('评论', 'fluentpress'); ?> <span class="required">*</span></label>
                        <textarea id="comment" class="textarea form-control OwO-textarea" name="comment" rows="5" placeholder="<?php esc_attr_e('说点什么吧……', 'fluentpress'); ?>" onkeydown="if(event.ctrlKey&&event.keyCode==13){document.getElementById('submit').click();return false};"></textarea>
                        <div class="OwO"></div>
                        <?php if (HF_CommentContent::usesAjaxComments()): ?>
                            <div class="secret_comment" id="secret_comment" data-toggle="tooltip" data-original-title="<?php esc_attr_e('开启该功能，您的评论仅作者和评论双方可见', 'fluentpress'); ?>">
                                <label class="secret_comment_label control-label" for="secret_comment_checkbox"><?php esc_html_e('私密评论', 'fluentpress'); ?></label>
                                <div class="secret_comment_check">
                                    <label class="i-switch i-switch-sm">
                                        <input type="checkbox" name="hfc_secret_comment" value="1" id="secret_comment_checkbox">
                                        <i></i>
                                    </label>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                    <!--判断是否登录-->
                    <?php if (is_user_logged_in()): ?>
                        <?php $hf_current_user = wp_get_current_user(); ?>
                        <p id="welcomeInfo"><?php esc_html_e('欢迎', 'fluentpress'); ?>&nbsp;<a target="_blank" href="<?php echo esc_url(admin_url('profile.php')); ?>"><?php echo esc_html($hf_current_user->display_name); ?></a>&nbsp;<?php esc_html_e('归来', 'fluentpress'); ?>！&nbsp;<a href="<?php echo esc_url(wp_logout_url(get_permalink($hf_post))); ?>" id="logoutIn" title="Logout"><?php esc_html_e('退出', 'fluentpress'); ?>&raquo;</a></p>
                    <?php else: ?>
                        <?php
                        $hf_remember_author = isset($hf_commenter['comment_author']) ? $hf_commenter['comment_author'] : '';
                        $hf_remember_mail   = $GLOBALS['rememberEmail'];
                        $hf_remember_url    = isset($hf_commenter['comment_author_url']) ? $hf_commenter['comment_author_url'] : '';
                        ?>
                        <?php if ($hf_remember_author !== '' && $hf_remember_mail !== ''): ?>
                            <p><?php esc_html_e('欢迎', 'fluentpress'); ?>&nbsp;<a class="show_hide_div" data-toggle="tooltip" title="<?php esc_attr_e('点击修改信息', 'fluentpress'); ?>"><?php echo esc_html($hf_remember_author); ?></a>&nbsp;<?php esc_html_e('归来', 'fluentpress'); ?>！</p>
                            <div id="author_info" class="hide">
                        <?php else: ?>
                            <div id="author_info" class="author-info-grid">
                        <?php endif; ?>
                            <div class="comment-form-author form-group">
                                <label for="author"><?php esc_html_e('名称', 'fluentpress'); ?> <span class="required">*</span></label>
                                <div>
                                    <img class="author-avatar" src="<?php echo esc_url(HF_Utils::getAvator($hf_remember_mail, 65)); ?>" alt="" nogallery/>
                                    <input id="author" class="form-control" name="author" type="text" value="<?php echo esc_attr($hf_remember_author); ?>" maxlength="245" placeholder="<?php esc_attr_e('姓名或昵称', 'fluentpress'); ?>">
                                    <?php if (HF_Utils::getExpertValue('comment_random_name', true)): ?>
                                        <div class="random_user_name">🎲</div>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <div class="comment-form-email form-group">
                                <label for="mail"><?php esc_html_e('邮箱', 'fluentpress'); ?>
                                    <?php if (get_option('require_name_email')): ?><span class="required">*</span><?php endif; ?>
                                </label>
                                <input type="text" name="email" id="mail" class="form-control" placeholder="<?php get_option('require_name_email') ? esc_attr_e('邮箱 (必填,将保密)', 'fluentpress') : esc_attr_e('邮箱（选填,将保密）', 'fluentpress'); ?>" value="<?php echo esc_attr($hf_remember_mail); ?>"/>
                            </div>

                            <div class="comment-form-url form-group">
                                <label for="url"><?php esc_html_e('地址', 'fluentpress'); ?></label>
                                <input id="url" class="form-control" name="url" type="url" value="<?php echo esc_attr($hf_remember_url); ?>" maxlength="200" placeholder="<?php esc_attr_e('网站或博客', 'fluentpress'); ?>">
                            </div>
                        </div>
                    <?php endif; ?>
                    <!--提交按钮-->
                    <div class="form-group">
                        <button type="submit" name="submit" id="submit" class="submit btn">
                            <span><?php esc_html_e('发表评论', 'fluentpress'); ?></span>
                            <span class="text-active"><?php esc_html_e('提交中', 'fluentpress'); ?>...</span>
                        </button>
                        <?php echo hf_icon('spinner', array('class' => 'animate-spin hide')); ?>
                        <input type="hidden" name="comment_post_ID" id="comment_post_ID" value="<?php echo (int) $hf_post_id; ?>">
                        <input type="hidden" name="comment_parent" id="comment_parent" value="0">
                    </div>
                </form>
            </div>
        <?php endif; ?>
    <?php else: ?>
        <p class="commentClose panel"><?php esc_html_e('此处评论已关闭', 'fluentpress'); ?></p>
    <?php endif; ?>

    <?php if (mget('commentPosition', 'bottom') === 'top'): ?>
        <!--评论列表-->
        <?php hf_render_comment_list($hf_post_id); ?>
    <?php endif; ?>
</div>
