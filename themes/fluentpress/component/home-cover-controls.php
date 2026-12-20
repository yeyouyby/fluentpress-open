<?php
/** Progressive controls for the decorative homepage covers. */

if (!defined('ABSPATH')) exit;

$covers = $args['covers'] ?? array();
?>
<script type="application/json" data-hf-cover-items><?php
    echo wp_json_encode($covers, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
?></script>
<div class="hf-home-cover-controls" role="group" aria-label="<?php esc_attr_e('首页头图控制', 'fluentpress'); ?>"
     data-hf-cover-controls hidden>
    <span data-hf-scene-label aria-hidden="true"><?php echo esc_html($covers[0]['label'] ?? ''); ?></span>
    <div class="hf-cover-choices">
        <?php foreach ($covers as $index => $cover): ?>
            <button type="button" data-hf-cover-choice="<?php echo (int) $index; ?>"
                    aria-label="<?php echo esc_attr($cover['label']); ?>"
                    title="<?php echo esc_attr($cover['label']); ?>"
                    aria-current="<?php echo $index === 0 ? 'true' : 'false'; ?>">
                <span></span>
            </button>
        <?php endforeach; ?>
    </div>
    <button type="button" data-hf-cover-prev aria-label="<?php esc_attr_e('上一张头图', 'fluentpress'); ?>">
        <?php echo hf_icon('chevron-left'); ?>
    </button>
    <button type="button" data-hf-cover-toggle aria-label="<?php esc_attr_e('暂停头图轮换', 'fluentpress'); ?>">
        <span data-hf-cover-play-icon hidden><?php echo hf_icon('play'); ?></span>
        <span data-hf-cover-pause-icon><?php echo hf_icon('pause'); ?></span>
    </button>
    <button type="button" data-hf-cover-next aria-label="<?php esc_attr_e('下一张头图', 'fluentpress'); ?>">
        <?php echo hf_icon('chevron-right'); ?>
    </button>
</div>
<p class="screen-reader-text" role="status" data-hf-cover-status></p>
