<?php
/** Password screen for protected articles and categories. */

if (!defined('ABSPATH')) exit;

final class HF_Lock
{
    private static $error = '';

    public static function setError(string $error): void
    {
        self::$error = $error;
    }

    public static function render($locked): void
    {
        if (!$locked instanceof WP_Post && !$locked instanceof WP_Term) {
            return;
        }
        $category = $locked instanceof WP_Term;
        $title = $category ? $locked->name : get_the_title($locked);
        $image = (string) mget('BlogPic', '');
        ?>
<!DOCTYPE html>
<html <?php language_attributes(); ?> class="hf-lock-root"<?php echo HF_Appearance::rootAttributes(); ?>>
<head>
    <meta charset="<?php bloginfo('charset'); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <?php wp_head(); ?>
</head>
<body <?php body_class('hf-lock'); ?>>
<?php wp_body_open(); ?>
<main class="hf-lock__overlay">
    <section class="hf-lock__card hf-card hf-acrylic" aria-labelledby="hf-lock-title">
        <?php if ($image !== ''): ?>
            <div class="hf-lock__avatar">
                <img src="<?php echo esc_url($image); ?>" alt="" width="88" height="88">
            </div>
        <?php endif; ?>
        <h1 class="hf-lock__title" id="hf-lock-title">
            <?php echo hf_icon('lock', array('class' => 'hf-lock__icon')); ?>
            <span><?php echo esc_html($title ?: get_bloginfo('name')); ?></span>
        </h1>
        <?php if ($category): ?>
            <p class="hf-lock__desc"><?php esc_html_e('此分类受保护。请输入访问密码。', 'fluentpress'); ?></p>
            <form method="post" class="hf-lock__form">
                <?php wp_nonce_field('hf_category_access_' . $locked->term_id, '_hf_category_nonce', false); ?>
                <label class="screen-reader-text" for="hf-lock-password"><?php esc_html_e('访问密码', 'fluentpress'); ?></label>
                <input id="hf-lock-password" name="hf_category_password" type="password" autocomplete="current-password"
                       class="hf-input" required maxlength="4096">
                <button type="submit" class="hf-btn hf-btn--accent"><?php esc_html_e('解锁', 'fluentpress'); ?></button>
            </form>
            <?php if (self::$error !== ''): ?>
                <p class="hf-lock__message" data-state="error" role="alert"><?php echo esc_html(self::$error); ?></p>
            <?php endif; ?>
        <?php else: ?>
            <?php echo get_the_password_form($locked); ?>
        <?php endif; ?>
    </section>
</main>
<?php wp_footer(); ?>
</body>
</html>
        <?php
    }
}
