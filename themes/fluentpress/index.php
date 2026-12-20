<?php
/** Front-page reading view. */

if (!defined('ABSPATH')) exit;

wp_enqueue_style(
    'hf-home',
    HF_Utils::staticAssetBase() . 'css/home.css',
    array('fluentpress'),
    HF_Enqueue::ver('assets/css/home.css')
);
wp_enqueue_style(
    'hf-night-home',
    HF_Utils::staticAssetBase() . 'css/night-home.css',
    array('hf-home'),
    HF_Enqueue::ver('assets/css/night-home.css')
);

wp_enqueue_style(
    'hf-home-nav',
    HF_Utils::staticAssetBase() . 'css/home-nav.css',
    array('hf-night-home'),
    HF_Enqueue::ver('assets/css/home-nav.css')
);

$hf_posts = $GLOBALS['wp_query'];
$hf_front_page = !is_paged();
$hf_show_title = $hf_front_page && HF_Utils::getExpertValue('index-title-show', true);
$hf_show_description = $hf_front_page && HF_Utils::getExpertValue('index-desc-show', true);
$hf_description = $hf_show_description ? HF_IndexContent::returnIndexWords() : '';
$hf_wheel = trim((string) mget('wheel', ''));
$hf_categories = array();
$hf_feature = null;
$hf_show_intro = $hf_show_title || $hf_description !== '';
$hf_covers = $hf_show_intro ? HF_IndexContent::homeCovers() : array();
$hf_cover = $hf_covers[0] ?? null;
$hf_rotate_covers = count($hf_covers) > 1;
$hf_recent_covers = $hf_cover ? array($hf_cover['src']) : array();
$hf_show_quotes = $hf_front_page && HF_IndexContent::quotesEnabled();

if ($hf_front_page) {
    foreach ($hf_posts->posts as $hf_candidate) {
        if (!HF_Content_Access::isPublic($hf_candidate)) {
            continue;
        }
        if (!$hf_feature && $hf_show_intro && $hf_wheel === '' && count($hf_posts->posts) > 1
            && trim(get_the_title($hf_candidate)) !== '') {
            $hf_feature = $hf_candidate;
        }
        foreach (get_the_category($hf_candidate->ID) as $hf_category) {
            $hf_categories[$hf_category->term_id] = $hf_category;
            if (count($hf_categories) >= 6) {
                break 2;
            }
        }
    }
}

$hf_stream_posts = $hf_posts->posts;
if ($hf_feature) {
    $hf_stream_posts = array_values(array_filter($hf_stream_posts, static function (WP_Post $candidate) use ($hf_feature): bool {
        return $candidate->ID !== $hf_feature->ID;
    }));
}

if ($hf_show_quotes) {
    HF_IndexContent::enqueueQuoteAssets();
}
if ($hf_rotate_covers) {
    wp_enqueue_script(
        'hf-home-covers',
        HF_Utils::staticAssetBase() . 'js/home-covers.js',
        array(),
        HF_Enqueue::ver('assets/js/home-covers.js'),
        array('in_footer' => true, 'strategy' => 'defer')
    );
}
wp_enqueue_script(
    'hf-home-layout',
    HF_Utils::staticAssetBase() . 'js/home-layout.js',
    array('hf-design-system'),
    HF_Enqueue::ver('assets/js/home-layout.js'),
    array('in_footer' => true, 'strategy' => 'defer')
);
get_header();
get_sidebar('left');
?>

<a class="off-screen-toggle hide"></a>
<div class="hide" id="post_category"><a href="<?php echo esc_url(home_url('/')); ?>"></a></div>
<main class="app-content-body hf-home hf-home--editorial hf-home--night <?php HF_Content::returnPageAnimateClass($hf_posts); ?>">
    <div class="hbox">
        <div class="col center-part gpu-speed" id="post-panel">
            <?php if ($hf_show_intro): ?>
                <header class="hf-home-intro<?php
                    echo $hf_cover ? ' hf-home-intro--cover' : '';
                    echo !empty($hf_cover['night_art']) ? ' hf-home-intro--night-art' : '';
                ?>"<?php if ($hf_rotate_covers): ?> data-hf-home-covers
                    data-cover-play-label="<?php esc_attr_e('开始头图轮换', 'fluentpress'); ?>"
                    data-cover-pause-label="<?php esc_attr_e('暂停头图轮换', 'fluentpress'); ?>"
                <?php endif; ?>>
                    <?php if ($hf_cover): ?>
                        <img class="hf-home-intro__cover" data-hf-cover-active
                             src="<?php echo esc_url($hf_cover['src']); ?>" alt=""
                             <?php if ($hf_cover['srcset'] !== ''): ?>
                                 srcset="<?php echo esc_attr($hf_cover['srcset']); ?>"
                             <?php endif; ?>
                             sizes="100vw"
                             width="<?php echo (int) $hf_cover['width']; ?>" height="<?php echo (int) $hf_cover['height']; ?>"
                             decoding="async" fetchpriority="high">
                    <?php endif; ?>
                    <div class="hf-home-intro__body">
                        <?php if ($hf_show_title): ?>
                            <h1 class="hf-home-title"><?php echo esc_html(get_bloginfo('name')); ?></h1>
                        <?php endif; ?>
                        <?php if ($hf_description !== ''): ?>
                            <p class="hf-home-description"><?php echo $hf_description; ?></p>
                        <?php endif; ?>
                        <noscript><?php get_template_part('component/reader-search', null, array('home' => true)); ?></noscript>
                    </div>
                    <div class="hf-home-intro__footer">
                        <a class="hf-home-intro__browse" href="#hf-home-posts">
                            <?php esc_html_e('开始阅读', 'fluentpress'); ?>
                            <?php echo hf_icon('chevron-down'); ?>
                        </a>
                        <?php if ($hf_rotate_covers) get_template_part('component/home-cover-controls', null, array('covers' => $hf_covers)); ?>
                    </div>
                </header>
            <?php endif; ?>

            <?php if ($hf_feature || $hf_show_quotes): ?>
                <div class="hf-home-highlights<?php echo $hf_feature && $hf_show_quotes ? ' hf-home-highlights--paired' : ''; ?>">
                    <?php if ($hf_feature): ?>
                        <?php
                        $hf_feature_image = HF_Content::returnHeaderImgSrc($hf_feature, 'index', 0, false, false, $hf_recent_covers);
                        if ($hf_feature_image !== '') $hf_recent_covers[] = $hf_feature_image;
                        $hf_feature_excerpt = '';
                        if (!in_array('NoSummary-index', HF_Utils::checkArray(mget('indexsetup')), true)) {
                            $hf_excerpt = trim((string) hf_post_meta($hf_feature->ID, 'customSummary', ''));
                            $hf_feature_excerpt = wp_html_excerpt(wp_strip_all_tags(
                                HF_Content_Access::stripRestrictedBlocks($hf_excerpt !== '' ? $hf_excerpt : get_the_excerpt($hf_feature))
                            ), 88, '…');
                        }
                        ?>
                        <article class="hf-home-feature<?php echo $hf_feature_image !== '' ? ' hf-home-feature--image' : ''; ?>">
                            <a class="hf-home-feature__link" href="<?php echo esc_url(get_permalink($hf_feature)); ?>">
                                <?php if ($hf_feature_image !== ''): ?>
                                    <div class="hf-home-feature__media">
                                        <img class="hf-home-feature__image" <?php echo HF_Content::coverImageAttributes($hf_feature_image, 'feature'); ?> alt="">
                                    </div>
                                <?php endif; ?>
                                <div class="hf-home-feature__body">
                                    <div class="hf-home-feature__meta">
                                        <?php echo hf_icon('star'); ?>
                                        <span><?php esc_html_e('精选文章', 'fluentpress'); ?></span>
                                    </div>
                                    <?php $hf_feature_tag = $hf_show_title ? 'h2' : 'div'; ?>
                                    <<?php echo $hf_feature_tag; ?> class="hf-home-feature__title">
                                        <?php echo esc_html(get_the_title($hf_feature)); ?>
                                    </<?php echo $hf_feature_tag; ?>>
                                    <?php if ($hf_feature_excerpt !== ''): ?>
                                        <p class="hf-home-feature__excerpt"><?php echo esc_html($hf_feature_excerpt); ?></p>
                                    <?php endif; ?>
                                    <div class="hf-home-feature__footer">
                                        <time datetime="<?php echo esc_attr(get_the_date(DATE_W3C, $hf_feature)); ?>">
                                            <?php echo esc_html(get_the_date('', $hf_feature)); ?>
                                        </time>
                                        <span class="hf-home-feature__arrow"><?php echo hf_icon('arrow-right'); ?></span>
                                    </div>
                                </div>
                            </a>
                        </article>
                    <?php endif; ?>
                    <?php if ($hf_show_quotes) get_template_part('component/home-quotes'); ?>
                </div>
            <?php endif; ?>

            <?php do_action('hf_reader_shelf'); ?>

            <?php HF_Content::getNoticeContent(); ?>
            <?php
            if ($hf_front_page && $hf_wheel !== '') {
                echo HF_Content::returnWheelHtml($hf_wheel);
            }
            $hf_intro_html = trim((string) mget('indexCountDown', ''));
            if ($hf_front_page && $hf_intro_html !== '') {
                echo wp_kses_post(HF_ScodeContent::parseContentPublic($hf_intro_html));
            }
            ?>

            <section class="hf-home-stream" aria-labelledby="hf-home-posts">
                <header class="hf-home-stream__head">
                    <?php $hf_heading_tag = $hf_show_title ? 'h2' : 'h1'; ?>
                    <<?php echo $hf_heading_tag; ?> id="hf-home-posts" tabindex="-1" class="hf-home-stream__title">
                        <?php esc_html_e('近期文章', 'fluentpress'); ?>
                    </<?php echo $hf_heading_tag; ?>>
                    <?php if ($hf_categories): ?>
                        <nav class="hf-home-topics" aria-label="<?php esc_attr_e('按主题浏览', 'fluentpress'); ?>">
                            <div id="hf-topic-links">
                                <?php foreach ($hf_categories as $hf_topic): ?>
                                    <?php $hf_topic_url = get_category_link($hf_topic); ?>
                                    <?php if (is_wp_error($hf_topic_url)) continue; ?>
                                    <a class="hf-home-topic" href="<?php echo esc_url($hf_topic_url); ?>">
                                        <span><?php echo esc_html($hf_topic->name); ?></span>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                            <button type="button" class="hf-btn hf-topic-toggle" hidden aria-expanded="false" aria-controls="hf-topic-links"
                                    aria-label="<?php esc_attr_e('展开全部分类', 'fluentpress'); ?>"
                                    data-expand="<?php esc_attr_e('展开全部分类', 'fluentpress'); ?>"
                                    data-collapse="<?php esc_attr_e('收起分类', 'fluentpress'); ?>">
                                <?php echo hf_icon('chevron-down'); ?>
                            </button>
                        </nav>
                    <?php endif; ?>
                    <div class="hf-home-stream__actions">
                        <?php if ($hf_stream_posts): ?>
                            <div class="hf-stream-views" role="group" aria-label="<?php esc_attr_e('文章视图', 'fluentpress'); ?>" hidden>
                                <?php foreach (array('cards' => __('图文视图', 'fluentpress'), 'list' => __('紧凑列表', 'fluentpress')) as $hf_view => $hf_label): ?>
                                    <button type="button" data-hf-view="<?php echo esc_attr($hf_view); ?>"
                                            aria-pressed="<?php echo $hf_view === 'cards' ? 'true' : 'false'; ?>"
                                            aria-label="<?php echo esc_attr($hf_label); ?>" title="<?php echo esc_attr($hf_label); ?>">
                                        <?php echo hf_icon($hf_view === 'cards' ? 'grid' : 'toc'); ?>
                                    </button>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                        <?php if ($hf_posts->posts): ?>
                            <a class="hf-btn hf-home-stream__feed" href="<?php echo esc_url(get_feed_link()); ?>"
                               aria-label="<?php esc_attr_e('订阅 RSS', 'fluentpress'); ?>" title="<?php esc_attr_e('订阅 RSS', 'fluentpress'); ?>">
                                <?php echo hf_icon('rss'); ?>
                                <span><?php esc_html_e('订阅', 'fluentpress'); ?></span>
                            </a>
                        <?php endif; ?>
                    </div>
                </header>

                <?php if ($hf_stream_posts): ?>
                    <?php HF_Content::echoPostList($hf_stream_posts, $hf_recent_covers); ?>
                <?php elseif (!$hf_feature): ?>
                    <p class="hf-home-empty"><?php esc_html_e('暂无文章。', 'fluentpress'); ?></p>
                <?php endif; ?>
                <?php the_posts_pagination(array(
                    'class' => 'hf-home-paging',
                    'screen_reader_text' => __('文章分页', 'fluentpress'),
                    'aria_label' => __('文章分页', 'fluentpress'),
                    'mid_size' => 1,
                    'prev_text' => hf_icon('chevron-left', array('label' => __('上一页', 'fluentpress'))),
                    'next_text' => hf_icon('chevron-right', array('label' => __('下一页', 'fluentpress'))),
                )); ?>
            </section>
        </div>
        <?php get_sidebar(); ?>
    </div>
</main>
<?php get_footer(); ?>
