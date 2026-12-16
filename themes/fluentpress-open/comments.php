<?php defined('ABSPATH') || exit;
if (post_password_required()) return; ?>
<section id="comments">
<?php if (have_comments()): ?>
    <h2><?php comments_number('评论','1 条评论','% 条评论'); ?></h2>
    <ol><?php wp_list_comments(['style'=>'ol','avatar_size'=>36,'short_ping'=>true]); ?></ol>
    <?php the_comments_pagination(); ?>
<?php endif; if (comments_open()) comment_form(); ?>
</section>
