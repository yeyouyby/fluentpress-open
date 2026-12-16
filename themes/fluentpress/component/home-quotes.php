<?php
/** Homepage quote collection. The first quote remains readable without JavaScript. */

if (!defined('ABSPATH')) exit;
if (!HF_IndexContent::quotesEnabled()) return;

$hf_quotes = HF_IndexContent::quotes();
?>
<section class="hf-home-quotes" data-hf-quotes aria-labelledby="hf-home-quotes-title"
    data-pause-label="<?php esc_attr_e('暂停轮换', 'fluentpress'); ?>"
    data-play-label="<?php esc_attr_e('开始轮换', 'fluentpress'); ?>"
    data-copy-success="<?php esc_attr_e('已复制这句一言。', 'fluentpress'); ?>"
    data-copy-error="<?php esc_attr_e('复制失败，请选中文字后复制。', 'fluentpress'); ?>">
    <h2 class="hf-home-quotes__title" id="hf-home-quotes-title">
        <?php echo hf_icon('night-sky'); ?>
        <?php esc_html_e('一言', 'fluentpress'); ?>
    </h2>
    <div class="hf-home-quotes__deck">
        <?php foreach ($hf_quotes as $hf_index => $hf_quote): ?>
            <figure class="hf-home-quotes__quote" data-hf-quote<?php echo $hf_index > 0 ? ' hidden' : ''; ?>>
                <blockquote><p data-hf-quote-text><?php echo esc_html($hf_quote['text']); ?></p></blockquote>
                <?php if ($hf_quote['credit'] !== ''): ?>
                    <figcaption data-hf-quote-credit><?php echo esc_html($hf_quote['credit']); ?></figcaption>
                <?php endif; ?>
            </figure>
        <?php endforeach; ?>
    </div>
    <div class="hf-home-quotes__controls" data-hf-quote-controls role="group"
        aria-label="<?php esc_attr_e('一言控制', 'fluentpress'); ?>" hidden>
        <button class="hf-btn hf-btn--subtle hf-btn--icon" type="button" data-hf-quote-prev
            aria-label="<?php esc_attr_e('上一条一言', 'fluentpress'); ?>"><?php echo hf_icon('chevron-left'); ?></button>
        <button class="hf-btn hf-btn--subtle hf-btn--icon" type="button" data-hf-quote-next
            aria-label="<?php esc_attr_e('下一条一言', 'fluentpress'); ?>"><?php echo hf_icon('chevron-right'); ?></button>
        <button class="hf-btn hf-btn--subtle hf-btn--icon" type="button" data-hf-quote-toggle
            aria-label="<?php esc_attr_e('暂停轮换', 'fluentpress'); ?>">
            <span data-hf-quote-play hidden><?php echo hf_icon('play'); ?></span>
            <span data-hf-quote-pause><?php echo hf_icon('pause'); ?></span>
        </button>
        <button class="hf-btn hf-btn--subtle hf-btn--icon" type="button" data-hf-quote-copy
            aria-label="<?php esc_attr_e('复制一言', 'fluentpress'); ?>" hidden><?php echo hf_icon('copy'); ?></button>
    </div>
    <p class="screen-reader-text" role="status" data-hf-quote-status></p>
    <span class="hf-quote-feedback" data-hf-quote-feedback aria-hidden="true" hidden></span>
</section>
