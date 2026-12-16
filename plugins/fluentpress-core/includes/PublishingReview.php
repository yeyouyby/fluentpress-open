<?php
/** Read-only editorial checks for recent articles and scheduled posts. */

if (!defined('ABSPATH')) exit;

final class HFC_Publishing_Review
{
    const RECENT_LIMIT = 30;
    const SCHEDULE_LIMIT = 10;
    const GRACE_MINUTES = 5;

    public static function register(): void
    {
        add_action('admin_menu', array(__CLASS__, 'addPage'));
        add_action('admin_enqueue_scripts', array(__CLASS__, 'enqueueForPage'));
    }

    public static function addPage(): void
    {
        add_management_page(
            __('FluentPress 发布检查', 'fluentpress-core'),
            __('FluentPress 发布检查', 'fluentpress-core'),
            'manage_options',
            'hfc-publishing',
            array(__CLASS__, 'render')
        );
    }

    public static function enqueueForPage(string $hook): void
    {
        if ($hook === 'tools_page_hfc-publishing') {
            self::enqueueAssets();
        }
    }

    public static function enqueueAssets(): void
    {
        wp_enqueue_style('hfc-admin', HFC_CORE_URL . 'assets/admin.css', array(), HFC_CORE_VERSION);
        wp_enqueue_style('hfc-publishing', HFC_CORE_URL . 'assets/css/publishing-review.css', array('hfc-admin'), HFC_CORE_VERSION);
    }

    public static function render(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('你没有权限查看发布检查。', 'fluentpress-core'), '', array('response' => 403));
        }

        $review = self::recentReview();
        $overdue = self::overduePosts();
        $hasMore = count($overdue) > self::SCHEDULE_LIMIT;
        $overdueCount = $hasMore ? self::SCHEDULE_LIMIT : count($overdue);
        $metrics = array(
            array(__('检查的近期文章', 'fluentpress-core'), $review['total'], false),
            array(__('未写摘要', 'fluentpress-core'), $review['excerpts'], false),
            array(__('未设特色图片', 'fluentpress-core'), $review['covers'], false),
            array(__('逾期定时文章', 'fluentpress-core'), $overdueCount, $hasMore),
        );
        ?>
        <div class="wrap hfc-admin hfc-publishing" style="<?php echo esc_attr(HFC_Plugin::adminPalette()); ?>">
            <div class="hfc-header hfc-publishing__header">
                <div>
                    <h1><?php esc_html_e('发布检查', 'fluentpress-core'); ?></h1>
                    <p><?php esc_html_e('查找需要补充摘要、特色图片或核对定时状态的文章。', 'fluentpress-core'); ?></p>
                </div>
                <div class="hfc-publishing__links">
                    <a class="hfc-btn" href="<?php echo esc_url(admin_url('edit.php')); ?>"><?php echo HFC_Plugin::adminIcon('file', 'admin-post'); ?><?php esc_html_e('文章列表', 'fluentpress-core'); ?></a>
                    <a class="hfc-btn" href="<?php echo esc_url(admin_url('edit-comments.php?comment_status=moderated')); ?>"><?php echo HFC_Plugin::adminIcon('comment', 'admin-comments'); ?><?php esc_html_e('待审核评论', 'fluentpress-core'); ?></a>
                    <a class="hfc-btn" href="<?php echo esc_url(admin_url('options-general.php?page=hfc-settings#hfc-group-maintenance')); ?>"><?php echo HFC_Plugin::adminIcon('settings', 'admin-tools'); ?><?php esc_html_e('插件维护', 'fluentpress-core'); ?></a>
                </div>
            </div>

            <dl class="hfc-publishing__metrics" aria-label="<?php esc_attr_e('检查结果概况', 'fluentpress-core'); ?>">
                <?php foreach ($metrics as [$label, $count, $more]) : ?>
                    <div>
                        <dt><?php echo esc_html($label); ?></dt>
                        <dd><?php echo esc_html(number_format_i18n($count) . ($more ? '+' : '')); ?></dd>
                    </div>
                <?php endforeach; ?>
            </dl>

            <section class="hfc-publishing__section" aria-labelledby="hfc-publishing-review-heading">
                <h2 id="hfc-publishing-review-heading"><?php esc_html_e('摘要与特色图片', 'fluentpress-core'); ?></h2>
                <p><?php printf(esc_html__('检查最近修改的 %d 篇文章。FluentPress 仍可为未设特色图片的文章显示自定义封面或默认头图。', 'fluentpress-core'), self::RECENT_LIMIT); ?></p>
                <?php if ($review['rows']) : ?>
                    <ul class="hfc-publishing__list">
                    <?php foreach ($review['rows'] as $row) : ?>
                        <li>
                            <div><?php self::postLink($row['post']); ?>
                                <span class="hfc-publishing__meta"><?php echo esc_html(self::postStatus($row['post']) . ' · ' . get_the_modified_date('', $row['post'])); ?></span>
                            </div>
                            <div class="hfc-publishing__missing"><?php echo esc_html(implode('、', $row['missing'])); ?></div>
                        </li>
                    <?php endforeach; ?>
                    </ul>
                <?php else : ?>
                    <p class="hfc-publishing__empty"><?php echo esc_html($review['total']
                        ? __('本次检查未发现缺少摘要或特色图片的文章。', 'fluentpress-core')
                        : __('暂无可检查的文章。', 'fluentpress-core')); ?></p>
                <?php endif; ?>
            </section>

            <section class="hfc-publishing__section" aria-labelledby="hfc-publishing-schedule-heading">
                <div class="hfc-publishing__section-head">
                    <div>
                        <h2 id="hfc-publishing-schedule-heading"><?php esc_html_e('定时发布', 'fluentpress-core'); ?></h2>
                        <p><?php printf(esc_html__('显示超过计划时间 %d 分钟仍处于定时状态的文章。', 'fluentpress-core'), self::GRACE_MINUTES); ?></p>
                    </div>
                    <a href="<?php echo esc_url(admin_url('edit.php?post_status=future')); ?>"><?php esc_html_e('查看定时文章', 'fluentpress-core'); ?></a>
                </div>
                <?php if ($overdue) : ?>
                    <ul class="hfc-publishing__list">
                    <?php foreach (array_slice($overdue, 0, self::SCHEDULE_LIMIT) as $post) : ?>
                        <li>
                            <?php self::postLink($post); ?>
                            <span class="hfc-publishing__meta"><?php echo esc_html(get_the_date(get_option('date_format') . ' ' . get_option('time_format'), $post)); ?></span>
                        </li>
                    <?php endforeach; ?>
                    </ul>
                    <?php if ($hasMore) : ?>
                        <p class="hfc-publishing__empty"><?php printf(esc_html__('这里只显示最早的 %d 篇。可在定时文章列表查看其余记录。', 'fluentpress-core'), self::SCHEDULE_LIMIT); ?></p>
                    <?php endif; ?>
                <?php else : ?>
                    <p class="hfc-publishing__empty"><?php esc_html_e('当前没有逾期的定时文章。', 'fluentpress-core'); ?></p>
                <?php endif; ?>
            </section>
        </div>
        <?php
    }

    private static function recentReview(): array
    {
        $posts = self::getArticles(array(
            'post_status' => array('publish', 'draft', 'pending', 'future'),
            'numberposts' => self::RECENT_LIMIT,
            'orderby' => 'modified ID',
            'order' => 'DESC',
        ));
        $review = array('total' => count($posts), 'excerpts' => 0, 'covers' => 0, 'rows' => array());
        foreach ($posts as $post) {
            $missing = array();
            if (trim(wp_strip_all_tags($post->post_excerpt)) === '') {
                ++$review['excerpts'];
                $missing[] = __('摘要', 'fluentpress-core');
            }
            if (!get_post_thumbnail_id($post)) {
                ++$review['covers'];
                $missing[] = __('特色图片', 'fluentpress-core');
            }
            if ($missing) {
                $review['rows'][] = array('post' => $post, 'missing' => $missing);
            }
        }
        return $review;
    }

    private static function overduePosts(): array
    {
        return self::getArticles(array(
            'post_status' => 'future',
            'numberposts' => self::SCHEDULE_LIMIT + 1,
            'orderby' => 'date ID',
            'order' => 'ASC',
            'date_query' => array(array(
                'column' => 'post_date_gmt',
                'after' => '1000-01-01 00:00:00',
                'before' => gmdate('Y-m-d H:i:s', time() - self::GRACE_MINUTES * MINUTE_IN_SECONDS),
                'inclusive' => true,
            )),
        ));
    }

    private static function getArticles(array $args): array
    {
        $posts = get_posts($args + array(
            'post_type' => 'post',
            'suppress_filters' => true,
            'ignore_sticky_posts' => true,
            'update_post_term_cache' => false,
        ));
        return array_values(array_filter($posts, static function ($post) {
            return current_user_can('edit_post', $post->ID);
        }));
    }

    private static function postStatus(WP_Post $post): string
    {
        $status = get_post_status_object($post->post_status);
        return $status ? $status->label : $post->post_status;
    }

    private static function postLink(WP_Post $post): void
    {
        $title = $post->post_title !== '' ? $post->post_title : __('无标题文章', 'fluentpress-core');
        $url = get_edit_post_link($post, 'raw');
        if ($url) {
            printf('<a class="hfc-publishing__post" href="%1$s">%2$s</a>', esc_url($url), esc_html($title));
            return;
        }
        echo esc_html($title);
    }
}
