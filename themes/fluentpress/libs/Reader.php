<?php
/** Public article metadata and accessible controls for the local reading library. */

if (!defined('ABSPATH')) exit;

final class HF_Reader
{
    public static function register(): void
    {
        add_action('wp_enqueue_scripts', array(__CLASS__, 'enqueue'));
        add_action('wp_footer', array(__CLASS__, 'library'), 20);
        add_action('hf_reader_shelf', array(__CLASS__, 'shelf'));
    }

    public static function enqueue(): void
    {
        $asset = HF_Utils::staticAssetBase();
        $css = 'css/reader.css';
        $script = 'js/reader.js';
        wp_enqueue_style('hf-reader', $asset . $css, array('fluentpress'), HF_Enqueue::ver('assets/' . $css));
        wp_enqueue_script('hf-reader', $asset . $script, array('hf-ui'), HF_Enqueue::ver('assets/' . $script),
            array('in_footer' => true, 'strategy' => 'defer'));
        wp_localize_script('hf-reader', 'HF_READER_LABELS', array(
            'save' => __('收藏', 'fluentpress'),
            'saved' => __('已收藏', 'fluentpress'),
            'resume' => __('继续阅读', 'fluentpress'),
            'remove' => __('取消收藏', 'fluentpress'),
            'cleared' => __('本机阅读记录已清空。', 'fluentpress'),
            'unavailable' => __('此浏览器未允许保存阅读记录，仅在当前页面有效。', 'fluentpress'),
            'count' => __('已收藏 %s 篇', 'fluentpress'),
            'full' => __('收藏夹已满。移除一篇文章后即可添加。', 'fluentpress'),
            'progress' => __('已读 %s%%', 'fluentpress'),
        ));
    }

    public static function trigger(): void
    {
        ?>
        <li class="hf-reader-nav" hidden>
            <button type="button" class="hf-btn hf-btn--icon hf-reader-trigger" data-hf-reader-open
                    aria-label="<?php esc_attr_e('阅读收藏', 'fluentpress'); ?>"
                    aria-haspopup="dialog" aria-controls="hf-reader-library">
                <?php echo hf_icon('bookmark'); ?>
            </button>
        </li>
        <?php
    }

    public static function toolbar($post): void
    {
        $post = get_post($post);
        if (!$post || !is_singular('post') || !HF_Content_Access::isPublic($post) || is_preview()) {
            return;
        }
        $link = get_permalink($post);
        if (!is_string($link) || $link === '') {
            return;
        }
        $home = wp_parse_url(home_url('/'));
        $url = wp_parse_url($link);
        if (!$url || (isset($url['host']) && (strtolower($url['host']) !== strtolower($home['host'] ?? '')
            || ($url['port'] ?? null) !== ($home['port'] ?? null)))) {
            return;
        }
        $title = wp_html_excerpt(wp_strip_all_tags(get_the_title($post)), 200, '');
        ?>
        <div class="hf-reader-tools" data-hf-reader-post="<?php echo esc_attr($post->ID); ?>"
             data-hf-reader-path="<?php echo esc_attr(wp_make_link_relative($link)); ?>"
             data-hf-reader-title="<?php echo esc_attr($title); ?>" hidden>
            <div class="hf-reader-tools__meter">
                <span><?php echo hf_icon('read'); ?><?php esc_html_e('阅读进度', 'fluentpress'); ?></span>
                <progress value="0" max="100" aria-label="<?php esc_attr_e('阅读进度', 'fluentpress'); ?>"></progress>
                <span class="hf-reader-tools__value" aria-hidden="true">0%</span>
            </div>
            <div class="hf-reader-tools__actions">
                <button type="button" class="hf-btn hf-reader-resume" data-hf-reader-resume hidden>
                    <?php echo hf_icon('play'); ?><span><?php esc_html_e('继续阅读', 'fluentpress'); ?></span>
                </button>
                <button type="button" class="hf-btn hf-reader-save" data-hf-reader-save aria-pressed="false">
                    <?php echo hf_icon('bookmark'); ?><span><?php esc_html_e('收藏', 'fluentpress'); ?></span>
                </button>
            </div>
            <p class="hf-reader-tools__notice" data-hf-reader-toolbar-status role="status" hidden></p>
        </div>
        <?php
    }

    public static function shelf(): void
    {
        ?>
        <section class="hf-reader-shelf" aria-label="<?php esc_attr_e('最近阅读', 'fluentpress'); ?>" hidden>
            <a class="hf-reader-shelf__resume" data-hf-reader-shelf-resume hidden>
                <span class="hf-reader-shelf__icon"><?php echo hf_icon('history'); ?></span>
                <span class="hf-reader-shelf__detail">
                    <span class="hf-reader-shelf__label"><?php esc_html_e('继续阅读', 'fluentpress'); ?></span>
                    <strong data-hf-reader-shelf-title></strong>
                    <progress value="0" max="100" aria-label="<?php esc_attr_e('已读进度', 'fluentpress'); ?>"></progress>
                </span>
                <?php echo hf_icon('chevron-right'); ?>
            </a>
            <button type="button" class="hf-btn hf-reader-shelf__library" data-hf-reader-open
                    aria-haspopup="dialog" aria-controls="hf-reader-library">
                <?php echo hf_icon('bookmark'); ?><span data-hf-reader-count><?php esc_html_e('阅读收藏', 'fluentpress'); ?></span>
            </button>
        </section>
        <?php
    }

    public static function library(): void
    {
        $unavailable = is_404() || (is_singular('post') && !is_preview() && !HF_Content_Access::isPublic(get_queried_object()));
        $base = wp_parse_url(home_url('/'), PHP_URL_PATH) ?: '/';
        ?>
        <div class="hf-reader-progressline" aria-hidden="true" hidden><span></span></div>
        <dialog class="hf-reader-library" id="hf-reader-library" aria-labelledby="hf-reader-library-title"
                data-hf-reader-base="<?php echo esc_attr($base); ?>"<?php echo $unavailable ? ' data-hf-reader-unavailable' : ''; ?>>
            <div class="hf-reader-library__body">
                <header class="hf-reader-library__header">
                    <span class="hf-reader-library__icon" aria-hidden="true"><?php echo hf_icon('bookmark'); ?></span>
                    <h2 id="hf-reader-library-title"><?php esc_html_e('阅读收藏', 'fluentpress'); ?></h2>
                    <button type="button" class="hf-btn hf-btn--icon hf-reader-library__close" data-hf-reader-close
                            aria-label="<?php esc_attr_e('关闭阅读收藏', 'fluentpress'); ?>">
                        <?php echo hf_icon('close'); ?>
                    </button>
                </header>
                <div class="hf-reader-library__content">
                    <section data-hf-reader-recent hidden>
                        <h3><?php esc_html_e('继续阅读', 'fluentpress'); ?></h3>
                        <a class="hf-reader-library__recent" data-hf-reader-recent-link>
                            <?php echo hf_icon('history'); ?>
                            <span data-hf-reader-recent-title></span>
                            <span class="hf-reader-library__progress" data-hf-reader-recent-progress></span>
                            <?php echo hf_icon('chevron-right'); ?>
                        </a>
                    </section>
                    <section aria-labelledby="hf-reader-saved-title">
                        <h3 id="hf-reader-saved-title"><?php esc_html_e('已收藏', 'fluentpress'); ?></h3>
                        <p class="hf-reader-library__empty" data-hf-reader-empty><?php esc_html_e('暂无收藏。在文章页选择「收藏」即可添加。', 'fluentpress'); ?></p>
                        <ul class="hf-reader-library__list" data-hf-reader-list></ul>
                        <template data-hf-reader-item>
                            <li class="hf-reader-library__item">
                                <a class="hf-reader-library__link">
                                    <?php echo hf_icon('bookmark'); ?>
                                    <span></span>
                                    <small class="hf-reader-library__progress"></small>
                                </a>
                                <button type="button" class="hf-btn hf-btn--icon hf-reader-library__remove" data-hf-reader-remove
                                        aria-label="<?php esc_attr_e('取消收藏', 'fluentpress'); ?>">
                                    <?php echo hf_icon('delete'); ?>
                                </button>
                            </li>
                        </template>
                    </section>
                </div>
                <footer class="hf-reader-library__footer">
                    <p data-hf-reader-storage-status><?php esc_html_e('记录仅保存在此浏览器。', 'fluentpress'); ?></p>
                    <button type="button" class="hf-btn hf-reader-clear" data-hf-reader-clear hidden><?php esc_html_e('清空记录', 'fluentpress'); ?></button>
                    <div class="hf-reader-library__confirm" data-hf-reader-confirm role="group"
                         aria-label="<?php esc_attr_e('确认清空阅读收藏和进度', 'fluentpress'); ?>" hidden>
                        <p><?php esc_html_e('清空收藏和阅读进度？', 'fluentpress'); ?></p>
                        <button type="button" class="hf-btn" data-hf-reader-cancel><?php esc_html_e('取消', 'fluentpress'); ?></button>
                        <button type="button" class="hf-btn hf-reader-clear" data-hf-reader-confirm-clear><?php esc_html_e('清空', 'fluentpress'); ?></button>
                    </div>
                    <p class="hf-screen-reader-text" role="status" data-hf-reader-live></p>
                </footer>
            </div>
        </dialog>
        <?php
    }
}

HF_Reader::register();
