<?php defined('ABSPATH') || exit; get_header(); ?>
<main id="content" class="shell">
<?php if (is_singular() && have_posts()): the_post(); ?>
<div class="reading">
    <article <?php post_class('sheet'); ?>>
        <header><?php fpo_date();the_title('<h1>','</h1>'); ?></header>
        <?php if (!post_password_required() && has_post_thumbnail()) the_post_thumbnail('large'); ?>
        <div class="prose"><?php the_content(); wp_link_pages(); ?></div>
        <?php the_tags('<p class="tags">',' · ','</p>'); ?>
        <?php if (is_single()) the_post_navigation(); ?>
        <?php if (!post_password_required() && (comments_open() || get_comments_number())) comments_template(); ?>
    </article>
    <aside class="outline" hidden><h2>本页目录</h2><nav aria-label="本页目录"></nav></aside>
</div>
<?php else: ?>
    <?php if (is_home() && !is_paged()): ?>
    <section class="intro">
        <?php $cover = absint(get_theme_mod('fpo_cover'));
        if ($cover && wp_attachment_is_image($cover)) {
            echo wp_get_attachment_image($cover,'full',false,['alt'=>'','fetchpriority'=>'high']);
        } ?>
        <div><h1><?php echo esc_html(get_bloginfo('name')); ?></h1>
        <p><?php echo esc_html(get_bloginfo('description')); ?></p>
        <?php $audio=absint(get_theme_mod('fpo_audio'));
        if ($audio && wp_attachment_is('audio',$audio)): ?>
        <audio controls preload="none" src="<?php echo esc_url(wp_get_attachment_url($audio)); ?>"></audio>
        <?php endif; ?></div>
    </section>
    <?php endif; ?>
    <div class="heading">
        <?php if (is_archive()) the_archive_title('<h1>','</h1>');
        elseif (is_search()) echo '<h1>搜索结果 · '.esc_html(get_search_query(false)).'</h1>';
        elseif (!is_404()) echo '<h2>近期文章</h2>'; ?>
        <button type="button" id="layout" hidden>紧凑列表</button>
    </div>
    <?php if (have_posts()): ?>
    <div class="feed"><?php while (have_posts()): the_post(); ?>
        <article <?php post_class('card'); ?>>
            <?php if (!post_password_required() && has_post_thumbnail()) the_post_thumbnail('medium_large',['alt'=>'']); ?>
            <div><?php fpo_date(); ?>
                <h2><a href="<?php the_permalink(); ?>"><?php echo esc_html(get_the_title() ?: __('无标题','fluentpress-open')); ?></a></h2>
                <?php if (!post_password_required()) echo '<p>'.esc_html(wp_trim_words(wp_strip_all_tags(get_the_excerpt()),72,'…')).'</p>'; ?>
            </div>
        </article>
    <?php endwhile; ?></div>
    <?php the_posts_pagination(['prev_text'=>'上一页','next_text'=>'下一页']); ?>
    <?php else: ?><section class="sheet"><h1><?php echo is_404()?'找不到页面':'没有匹配的文章'; ?></h1><?php get_search_form(); ?></section><?php endif; ?>
<?php endif; ?>
</main>
<?php get_footer(); ?>
