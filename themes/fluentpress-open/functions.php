<?php
// SPDX-License-Identifier: AGPL-3.0-only
defined('ABSPATH') || exit;

add_action('after_setup_theme', static function () {
    load_theme_textdomain('fluentpress-open');
    foreach (['title-tag','post-thumbnails','automatic-feed-links','responsive-embeds','align-wide'] as $feature) {
        add_theme_support($feature);
    }
    add_theme_support('html5', ['comment-form','comment-list','search-form','gallery','caption','style','script']);
    add_theme_support('custom-logo', ['height'=>80,'width'=>80,'flex-width'=>true,'flex-height'=>true]);
    register_nav_menus(['primary'=>__('顶部导航','fluentpress-open'),'footer'=>__('页脚导航','fluentpress-open')]);
});

add_action('wp_enqueue_scripts', static function () {
    $version = wp_get_theme(get_template())->get('Version');
    wp_enqueue_style('fp-open', get_parent_theme_file_uri('style.css'), [], $version);
    wp_enqueue_script('fp-open', get_parent_theme_file_uri('reader.js'), [], $version, true);
    if (is_singular() && comments_open() && get_option('thread_comments')) wp_enqueue_script('comment-reply');
});

add_action('customize_register', static function ($manager) {
    $manager->add_section('fpo', ['title'=>__('阅读与站点信息','fluentpress-open'),'priority'=>45]);
    $fields = [
        'fpo_icp'=>__('ICP 备案号','fluentpress-open'),
        'fpo_police'=>__('公安备案号','fluentpress-open'),
        'fpo_source'=>__('此部署的完整源代码网址','fluentpress-open'),
    ];
    foreach ($fields as $key => $label) {
        $manager->add_setting($key, ['default'=>'','sanitize_callback'=>$key==='fpo_source'?'esc_url_raw':'sanitize_text_field']);
        $manager->add_control($key, ['label'=>$label,'section'=>'fpo','type'=>$key==='fpo_source'?'url':'text']);
    }
    foreach (['fpo_cover'=>['首页封面','image'],'fpo_audio'=>['背景音乐（手动播放）','audio']] as $key=>$item) {
        $manager->add_setting($key, ['default'=>0,'sanitize_callback'=>'absint']);
        $manager->add_control(new WP_Customize_Media_Control($manager,$key,[
            'label'=>$item[0],'section'=>'fpo','mime_type'=>$item[1],
        ]));
    }
});

function fpo_date(): void {
    printf('<time datetime="%s">%s</time>',esc_attr(get_the_date(DATE_W3C)),esc_html(get_the_date()));
}
