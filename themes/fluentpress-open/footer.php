<?php defined('ABSPATH') || exit; ?>
<footer class="shell foot">
    <span>© <?php echo esc_html(wp_date('Y').' '.get_bloginfo('name')); ?></span>
    <?php foreach (['fpo_icp'=>'https://beian.miit.gov.cn/','fpo_police'=>'https://beian.mps.gov.cn/'] as $key=>$url):
        $label=trim((string)get_theme_mod($key,''));
        if ($label!=='') printf('<a href="%s" rel="noreferrer">%s</a>',esc_url($url),esc_html($label));
    endforeach;
    wp_nav_menu(['theme_location'=>'footer','depth'=>1,'container'=>false,'fallback_cb'=>false]);
    if ($repo=esc_url(get_theme_mod('fpo_source',''))) printf('<a href="%s" rel="noreferrer">源代码 · AGPLv3</a>',$repo);
    ?>
</footer>
<?php wp_footer(); ?>
</body></html>
