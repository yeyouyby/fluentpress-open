<?php
/** Public article search results. */

if (!defined('ABSPATH')) exit;

wp_enqueue_style('hf-home', HF_Utils::staticAssetBase() . 'css/home.css', array('fluentpress'), HF_Enqueue::ver('assets/css/home.css'));
wp_enqueue_style('hf-night-discovery', HF_Utils::staticAssetBase() . 'css/night-discovery.css', array('hf-home'), HF_Enqueue::ver('assets/css/night-discovery.css'));

$hf_query = get_search_query(false);
$hf_results = HF_Utils::searchGetResult($hf_query, is_user_logged_in(), 120);
$hf_count = count($hf_results);
$hf_per_page = 12;
$hf_pages = max(1, (int) ceil($hf_count / $hf_per_page));
$hf_requested = isset($_GET['hf_result_page']) && is_string($_GET['hf_result_page']) ? wp_unslash($_GET['hf_result_page']) : '';
$hf_page = min($hf_pages, max(1, (int) $hf_requested));
$hf_result_slice = array_slice($hf_results, ($hf_page - 1) * $hf_per_page, $hf_per_page);
$hf_page_link = static function (int $page) use ($hf_query): string {
    return add_query_arg(array('s' => rawurlencode($hf_query), 'hf_result_page' => $page === 1 ? false : $page), home_url('/'));
};
$hf_highlight = array('mark' => array('class' => true));
$hf_topics = get_categories(array('number' => 6, 'orderby' => 'count', 'order' => 'DESC'));

get_header();
get_sidebar('left');
?>
<main class="app-content-body hf-home hf-search-page hf-discovery hf-discovery--search">
    <div class="hbox">
        <div class="col center-part" id="post-panel">
            <div class="hf-discovery__masthead<?php echo $hf_topics ? ' hf-discovery__masthead--split' : ''; ?>">
                <header class="hf-home-intro hf-home-intro--search hf-discovery__hero">
                    <div class="hf-home-intro__body">
                        <nav class="hf-discovery__crumbs" aria-label="<?php esc_attr_e('当前位置', 'fluentpress'); ?>">
                            <ol>
                                <li><a href="<?php echo esc_url(home_url('/')); ?>"><?php echo hf_icon('home'); ?><?php esc_html_e('首页', 'fluentpress'); ?></a></li>
                                <li><?php echo hf_icon('chevron-right'); ?><span aria-current="page"><?php esc_html_e('搜索', 'fluentpress'); ?></span></li>
                            </ol>
                        </nav>
                        <h1 class="hf-home-title"><?php esc_html_e('搜索结果', 'fluentpress'); ?></h1>
                        <?php get_template_part('component/reader-search'); ?>
                    </div>
                </header>
                <?php get_template_part('component/discovery-topics', null, array('topics' => $hf_topics, 'label' => __('浏览分类', 'fluentpress'))); ?>
            </div>

            <section class="hf-discovery__results" aria-labelledby="hf-search-heading">
                <header class="hf-home-stream__head">
                    <h2 id="hf-search-heading" class="hf-home-stream__title">
                        <span class="hf-home-stream__icon"><?php echo hf_icon('search'); ?></span>
                        <span><?php esc_html_e('匹配文章', 'fluentpress'); ?></span>
                    </h2>
                    <p class="hf-discovery__count"><?php printf(esc_html__('%s 篇', 'fluentpress'), esc_html(number_format_i18n($hf_count))); ?></p>
                </header>
                <?php if ($hf_result_slice): ?>
                    <ul class="hf-reader-results">
                        <?php foreach ($hf_result_slice as $hf_result): ?>
                            <li class="hf-reader-result">
                                <h3 class="hf-reader-result__heading">
                                    <a class="hf-reader-result__link search-result-title" href="<?php echo esc_url($hf_result['path']); ?>">
                                        <span><?php echo wp_kses($hf_result['title'], $hf_highlight); ?></span>
                                        <?php echo hf_icon('chevron-right'); ?>
                                    </a>
                                </h3>
                                <?php if ($hf_result['content'] !== ''): ?>
                                    <p class="hf-reader-result__summary"><?php echo wp_kses($hf_result['content'], $hf_highlight); ?></p>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                    <?php if ($hf_pages > 1): ?>
                        <nav class="hf-discovery__paging hf-discovery__paging--search" aria-label="<?php esc_attr_e('搜索分页', 'fluentpress'); ?>">
                            <?php if ($hf_page > 1): ?>
                                <a class="prev page-numbers" rel="prev" href="<?php echo esc_url($hf_page_link($hf_page - 1)); ?>"><?php echo hf_icon('chevron-left'); ?><?php esc_html_e('上一页', 'fluentpress'); ?></a>
                            <?php endif; ?>
                            <span class="hf-discovery__page-position"><?php printf(esc_html__('第 %1$s / %2$s 页', 'fluentpress'), esc_html(number_format_i18n($hf_page)), esc_html(number_format_i18n($hf_pages))); ?></span>
                            <?php if ($hf_page < $hf_pages): ?>
                                <a class="next page-numbers" rel="next" href="<?php echo esc_url($hf_page_link($hf_page + 1)); ?>"><?php esc_html_e('下一页', 'fluentpress'); ?><?php echo hf_icon('chevron-right'); ?></a>
                            <?php endif; ?>
                        </nav>
                    <?php endif; ?>
                <?php else: ?>
                    <div class="hf-home-empty hf-discovery__empty">
                        <?php echo hf_icon('search'); ?>
                        <p><?php esc_html_e('没有找到文章。试试更短或不同的关键词。', 'fluentpress'); ?></p>
                        <a href="<?php echo esc_url(home_url('/')); ?>"><?php esc_html_e('返回首页', 'fluentpress'); ?></a>
                    </div>
                <?php endif; ?>
            </section>

            <?php echo HF_WidgetContent::returnRightTriggerHtml(); ?>
        </div>
        <?php get_sidebar(); ?>
    </div>
</main>
<?php get_footer(); ?>
