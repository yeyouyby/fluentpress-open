<?php
/**
 * 搜索表单根模板 —— WP get_search_form() 入口。
 * 外形参照 Windows 11 任务栏搜索：胶囊、放大镜左内嵌、无独立按钮。
 */

if (!defined('ABSPATH')) exit;
?>
<form class="searchform hf-search" method="get" action="<?php echo esc_url(home_url('/')); ?>" role="search">
    <button type="submit" class="hf-search__btn" aria-label="<?php esc_attr_e('搜索', 'fluentpress'); ?>">
        <?php echo hf_icon('search'); ?>
    </button>
    <input class="hf-search__input" autocomplete="off" type="search" name="s" required
           value="<?php echo esc_attr(get_search_query()); ?>"
           placeholder="<?php esc_attr_e('搜索', 'fluentpress'); ?>"
           aria-label="<?php esc_attr_e('搜索站内内容', 'fluentpress'); ?>">
</form>