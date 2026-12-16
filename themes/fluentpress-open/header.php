<?php defined('ABSPATH') || exit; ?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo('charset'); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<a class="skip" href="#content"><?php esc_html_e('跳到正文','fluentpress-open'); ?></a>
<header class="top">
    <div class="shell rail">
        <a class="brand" href="<?php echo esc_url(home_url('/')); ?>">
            <?php if (has_custom_logo()) echo wp_get_attachment_image(get_theme_mod('custom_logo'), 'thumbnail', false, ['alt'=>'']);
            elseif (has_site_icon()) echo '<img alt="" src="'.esc_url(get_site_icon_url(96)).'">';
            else echo '<span class="symbol" aria-hidden="true"></span>'; ?>
            <?php echo esc_html(get_bloginfo('name')); ?>
        </a>
        <nav aria-label="<?php esc_attr_e('顶部导航','fluentpress-open'); ?>">
        <?php wp_nav_menu(['theme_location'=>'primary','depth'=>1,'container'=>false,'fallback_cb'=>false]); ?>
        </nav>
        <details class="finder"><summary><?php esc_html_e('搜索','fluentpress-open'); ?></summary><?php get_search_form(); ?></details>
        <button type="button" id="tone" hidden>跟随系统</button>
        <a class="login" href="<?php echo esc_url(is_user_logged_in()?get_edit_profile_url():wp_login_url(is_singular()?get_permalink():home_url('/'))); ?>">
        <?php echo is_user_logged_in()?esc_html__('个人资料','fluentpress-open'):esc_html__('登录','fluentpress-open'); ?></a>
    </div>
    <div id="progress" aria-hidden="true"></div>
</header>
