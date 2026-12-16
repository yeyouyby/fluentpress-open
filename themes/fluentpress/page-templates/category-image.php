<?php
/**
 * Template Name: 相册网格
 * 移植自原主题 category/image.php：相册网格 + 加载更多 / 无限滚动。
 * 归档上下文使用主循环；独立页面上下文回落到最新文章查询。
 * 原 infinite-scroll 组件逻辑换为等价的 fetch 追加实现（保留按钮 / 状态 / 隐藏分页结构）。
 */

if (!defined('ABSPATH')) exit;

get_header();

$hf_paged = max(1, (int) get_query_var('paged'), (int) get_query_var('page'));
if (is_archive() || is_home()) {
    $hf_album_query = $GLOBALS['wp_query'];
} else {
    $hf_album_query = new WP_Query(array(
        'post_type'      => 'post',
        'post_status'    => 'publish',
        'posts_per_page' => (int) get_option('posts_per_page'),
        'paged'          => $hf_paged,
    ));
}

/* 加密文章占位封面（原 base64 锁图） */
$hf_lock_cover = 'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHZpZXdCb3g9IjAgMCAyNDAgMjQwIj48ZyBvcGFjaXR5PSIuOCIgZmlsbD0iI0ZGRiI+PHBhdGggZD0iTTEyMSAwQzUzLjktLjYtLjYgNTMuOSAwIDEyMWMuNiA2NS4yIDUzLjggMTE4LjQgMTE5IDExOSA2Ny4xLjYgMTIxLjYtNTMuOSAxMjEtMTIxQzIzOS40IDUzLjggMTg2LjIuNiAxMjEgMHpNOTAuNSA1OWMuMy0uOSAxLTEuNSAyLjItMS4yIDIuMi41IDE5LjkgNC4zIDE5LjkgNC4zczM2LjgtNS42IDM4LjEtNS45YzEuMS0uMiAxLjkuNCAyLjEgMS40LjEuNCA2LjMgMjEuMyAxMS43IDM5LjVINzguM0M4My45IDc5LjYgOTAuMSA2MCA5MC41IDU5em04NS45IDEwMy4zYy0uOCAxMi4yLTEwLjcgMjIuMS0yMi45IDIyLjktMTQuMy45LTI2LjEtMTAuNC0yNi4xLTI0LjUgMC0uNyAwLTEuNC4xLTIuMS0yLS43LTQuMi0xLTYuNC0xLTIuMyAwLTQuNS40LTYuNyAxLjEuMS43LjEgMS4zLjEgMiAwIDE0LjEtMTEuOCAyNS40LTI2LjEgMjQuNS0xMi4yLS44LTIyLjEtMTAuNy0yMi45LTIyLjktLjgtMTQuMiAxMC41LTI2LjEgMjQuNS0yNi4xIDEwLjIgMCAxOSA2LjMgMjIuNyAxNS4yIDIuNy0uOCA1LjUtMS4zIDguNC0xLjMgMi44IDAgNS41LjQgOC4xIDEuMiAzLjctOC45IDEyLjQtMTUuMSAyMi43LTE1LjEgMTQuMSAwIDI1LjQgMTEuOSAyNC41IDI2LjF6bTIzLjQtMzQuM0g0Mi40Yy0uMiAwLS4zLS4zLS4xLS40IDUuMi0yLjcgMzUuNC0xNy42IDc5LTE3LjYgNDMuNyAwIDczLjUgMTQuOCA3OC42IDE3LjYuMi4xLjEuNC0uMS40eiIvPjxjaXJjbGUgY3g9IjE1MS45IiBjeT0iMTYwLjgiIHI9IjE3LjQiLz48Y2lyY2xlIGN4PSI5MC4xIiBjeT0iMTYwLjgiIHI9IjE3LjQiLz48L2c+PC9zdmc+';
?>

<!-- aside -->
<?php get_sidebar('left'); ?>
<!-- / aside -->

<a class="off-screen-toggle hide"></a>
<main class="app-content-body <?php HF_Content::returnPageAnimateClass($GLOBALS['wp_query']); ?>">
    <div class="hbox">
        <div class="col center-part gpu-speed" id="post-panel">
            <header class="wrapper-md">
                <h1 class="entry-title"><?php
                    if (is_category()) {
                        echo esc_html(single_cat_title('', false));
                    } elseif (is_archive()) {
                        echo esc_html(get_the_archive_title());
                    } else {
                        echo esc_html(get_the_title());
                    }
                    ?></h1>
                <small class="indexWords"><?php echo esc_html(HF_Utils::getCateDesc(is_archive() ? get_the_archive_description() : '')); ?></small>
            </header>
            <div class="wrapper-md">
                <!--首页输出相册-->
                <div class="layout">
                    <div class="albums">
                        <?php
                        $hf_index = 0;
                        while ($hf_album_query->have_posts()) {
                            $hf_album_query->the_post();
                            $hf_post    = get_post();
                            $hf_is_lock = !HF_Content_Access::canRead($hf_post);
                            $hf_cover   = $hf_is_lock ? $hf_lock_cover : HF_Content::returnHeaderImgSrc($hf_post, 'index', $hf_index, true);
                            $hf_title   = get_the_title();
                            $hf_url     = get_permalink();
                            $hf_img_html = $hf_is_lock ? 'src="' . esc_attr($hf_lock_cover) . '" width="300" height="300" decoding="async" loading="lazy"'
                                : ($hf_cover !== '' ? HF_Content::coverImageAttributes($hf_cover, 'album') : '');
                            ?>
                            <figure class="album-thumb" itemprop="associatedMedia" itemscope itemtype="http://schema.org/ImageObject">
                                <?php if ($hf_img_html !== '') : ?>
                                    <a href="<?php echo esc_url($hf_url); ?>" class="img-wrap<?php echo $hf_is_lock ? ' image-lock' : ''; ?>">
                                        <img class="lazy" alt="<?php echo esc_attr($hf_title); ?>" <?php echo $hf_img_html; ?> itemprop="thumbnail">
                                    </a>
                                    <figcaption itemprop="caption description"><?php echo esc_html($hf_title); ?></figcaption>
                                <?php else : ?>
                                    <figcaption itemprop="caption description"><a href="<?php echo esc_url($hf_url); ?>"><?php echo esc_html($hf_title); ?></a></figcaption>
                                <?php endif; ?>
                            </figure>
                            <?php
                            $hf_index++;
                        }
                        wp_reset_postdata();
                        ?>
                    </div>
                </div>
                <!--分页（隐藏，供加载更多读取下一页地址）-->
                <nav class="image_nav hide" role="navigation">
                    <?php
                    echo paginate_links(array(
                        'total'     => (int) $hf_album_query->max_num_pages,
                        'current'   => $hf_paged,
                        'mid_size'  => 1,
                        'prev_text' => hf_icon('chevron-left', array('label' => __('上一页', 'fluentpress'))),
                        'next_text' => hf_icon('chevron-right', array('label' => __('下一页', 'fluentpress'))),
                    ));
                    ?>
                </nav>
                <nav class="load-more-nav">
                    <button class="btn btn-sm view-more-button"><?php esc_html_e('加载更多', 'fluentpress'); ?></button>
                </nav>
                <nav class="page-load-status">
                    <p class="infinite-scroll-request hide"><?php echo hf_icon('refresh', array('class' => 'animate-spin')); ?>Loading...</p>
                    <p class="infinite-scroll-last hide"><?php esc_html_e('已经到底了', 'fluentpress'); ?></p>
                    <p class="infinite-scroll-error hide"><?php esc_html_e('加载错误，请稍后重试', 'fluentpress'); ?></p>
                </nav>
            </div>
            <?php echo HF_WidgetContent::returnRightTriggerHtml(); ?>
        </div>
        <!--首页右侧栏-->
        <?php get_sidebar(); ?>
    </div>
</main>

<script>
    /* 加载更多 / 无限滚动 —— 移植自原 infinite-scroll 配置（path/append/button/status/hideNav） */
    (function () {
        var container = document.querySelector('.albums');
        var nav = document.querySelector('.image_nav');
        var button = document.querySelector('.view-more-button');
        var statusBox = document.querySelector('.page-load-status');
        if (!container || !nav) { return; }

        function nextLink() { return nav.querySelector('a.next'); }
        function showStatus(name) {
            if (!statusBox) { return; }
            ['request', 'last', 'error'].forEach(function (key) {
                var el = statusBox.querySelector('.infinite-scroll-' + key);
                if (el) { el.classList.toggle('hide', key !== name); }
            });
        }
        if (!nextLink()) {
            if (button) { button.classList.add('hide'); }
            return;
        }

        var loading = false;
        var autoLoad = true;
        function loadNext() {
            var link = nextLink();
            if (!link || loading) { return; }
            loading = true;
            showStatus('request');
            fetch(link.href).then(function (r) { return r.text(); }).then(function (html) {
                var doc = new DOMParser().parseFromString(html, 'text/html');
                var items = doc.querySelectorAll('.album-thumb');
                for (var i = 0; i < items.length; i++) {
                    container.appendChild(document.importNode(items[i], true));
                }
                var newNext = doc.querySelector('.image_nav a.next');
                if (newNext) {
                    link.href = newNext.href;
                } else {
                    link.parentNode.removeChild(link);
                    if (button) { button.classList.add('hide'); }
                    showStatus('last');
                }
                loading = false;
            }).catch(function () {
                loading = false;
                showStatus('error');
            });
        }

        if (button) {
            button.addEventListener('click', function () {
                autoLoad = false;
                loadNext();
            });
        }
        if ('IntersectionObserver' in window && statusBox) {
            var observer = new IntersectionObserver(function (entries) {
                if (entries[0].isIntersecting && autoLoad) { loadNext(); }
            });
            observer.observe(statusBox);
        }
    })();
</script>

<!-- footer -->
<?php get_footer(); ?>
<!-- / footer -->
