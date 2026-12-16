<?php
/**
 * 404 模板 —— 移植自原主题 404.php。
 * 原主题为独立极简页面（不含侧边栏），保留该结构；登录/注册入口换为 WP 端点。
 */

if (!defined('ABSPATH')) exit;

$hf_features = HF_Utils::checkArray(mget('featuresetup'));

/* 样式由 HF_Enqueue 统一输出 bundle.css（含 tokens/controls/theme），此处不再重复 enqueue */
?>
<!DOCTYPE HTML>
<html <?php language_attributes(); ?>>
<head>
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1"/>
    <meta charset="<?php bloginfo('charset'); ?>">
    <meta name="renderer" content="webkit">
    <?php wp_head(); ?>
</head>

<body <?php body_class(); ?>>
<div class="app app-header-fixed">

    <div class="container">
        <div class="not-found-head">
            <h1>404</h1>
        </div>
        <div class="list-group not-found-links">
            <a href="<?php echo esc_url(home_url('/')); ?>" class="list-group-item">
                <?php echo hf_icon('chevron-right'); ?>
                <?php echo hf_icon('home'); ?>&nbsp;<?php esc_html_e('首页', 'fluentpress'); ?>
            </a>
            <?php if (!in_array('hideLogin', $hf_features, true)): ?>
                <a href="<?php echo esc_url(wp_login_url()); ?>" class="list-group-item">
                    <?php echo hf_icon('chevron-right'); ?>
                    <?php echo hf_icon('login'); ?>&nbsp;<?php esc_html_e('登录', 'fluentpress'); ?>
                </a>
                <?php if (get_option('users_can_register')): ?>
                    <a href="<?php echo esc_url(wp_registration_url()); ?>" class="list-group-item">
                        <?php echo hf_icon('chevron-right'); ?>
                        <?php echo hf_icon('register'); ?>&nbsp;<?php esc_html_e('注册', 'fluentpress'); ?>
                    </a>
                <?php endif; ?>
            <?php endif; ?>
        </div>
        <div class="not-found-words">
            <p>
                <small class="indexWords"><?php echo esc_html(mget('Indexwords', '')); ?><br>&copy; <?php echo esc_html(date('Y')); ?></small>
            </p>
        </div>
    </div>

</div>

<?php wp_footer(); ?>
</body>
</html>