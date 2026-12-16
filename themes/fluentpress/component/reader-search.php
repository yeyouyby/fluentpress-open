<?php
/** Search field shared by the reader landing and results pages. */
if (!defined('ABSPATH')) exit;

$hf_home_field = !empty($args['home']);
$hf_search_id = $hf_home_field ? 'hf-home-search' : 'hf-result-search';
$hf_search_label = $hf_home_field ? __('首页搜索', 'fluentpress') : __('在结果页搜索', 'fluentpress');
$hf_search_value = $hf_home_field ? '' : get_search_query(false);
?>
<form class="hf-home-search" method="get" action="<?php echo esc_url(home_url('/')); ?>" role="search"
      aria-label="<?php echo esc_attr($hf_search_label); ?>">
    <label class="hf-home-search__field" for="<?php echo esc_attr($hf_search_id); ?>">
        <span class="screen-reader-text"><?php esc_html_e('搜索文章', 'fluentpress'); ?></span>
        <?php echo hf_icon('search'); ?>
        <input id="<?php echo esc_attr($hf_search_id); ?>" type="search" name="s" required
               value="<?php echo esc_attr($hf_search_value); ?>"
               placeholder="<?php esc_attr_e('搜索文章', 'fluentpress'); ?>">
    </label>
    <button class="hf-btn hf-btn--accent hf-home-search__submit" type="submit">
        <?php esc_html_e('搜索', 'fluentpress'); ?>
    </button>
</form>
