<?php
/** Category links for search and archive views. */
if (!defined('ABSPATH')) exit;
if (empty($args['topics'])) return;
?>
<nav class="hf-discovery__topics" aria-labelledby="hf-discovery-topics-title">
    <h2 id="hf-discovery-topics-title"><?php echo hf_icon('folder'); ?><?php echo esc_html($args['label']); ?></h2>
    <ul>
        <?php foreach ($args['topics'] as $hf_topic): ?>
            <?php $hf_topic_url = get_term_link($hf_topic); ?>
            <?php if (!is_wp_error($hf_topic_url)): ?>
                <li><a href="<?php echo esc_url($hf_topic_url); ?>"><span><?php echo esc_html($hf_topic->name); ?></span><?php echo hf_icon('chevron-right'); ?></a></li>
            <?php endif; ?>
        <?php endforeach; ?>
    </ul>
</nav>
