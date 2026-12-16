<?php
/**
 * 左侧边栏 —— 移植自原主题 component/aside.php。
 * 输出全站布局开标签（selectLayout）→ 顶部功能区（headnav）→ 站长卡 →
 * 竖直多级导航（主导航菜单 / asideItems）→ 分类树 / 页面 / 友链 → 底部菜单，
 * 随后关闭 aside 并打开 #content 内容区（含左栏拖拽调宽触发器）。
 * 已移除：PJAX 动画占位。
 */

if (!defined('ABSPATH')) exit;

$hf_indexsetup = HF_Utils::checkArray(mget('indexsetup'));
$hf_features   = HF_Utils::checkArray(mget('featuresetup'));
$hf_aside_setting = HF_Utils::checkArray(mget('asideSetting'));

require_once __DIR__ . '/aside-navigation.php';

/* 底部菜单 walker：复刻 Content::returnBottomItem 的 a.aside-item 图标按钮结构 */
if (!class_exists('HF_Bottom_Nav_Walker')) {
    class HF_Bottom_Nav_Walker extends Walker_Nav_Menu
    {
        public function start_lvl(&$output, $depth = 0, $args = null)
        {
        }

        public function end_lvl(&$output, $depth = 0, $args = null)
        {
        }

        public function start_el(&$output, $item, $depth = 0, $args = null, $id = 0)
        {
            if ($depth > 0) {
                return;
            }
            $title  = apply_filters('the_title', $item->title, $item->ID);
            $href   = !empty($item->url) ? $item->url : '#';
            $target = !empty($item->target) ? ' target="' . esc_attr($item->target) . '"' : ' target="_self"';
            $output .= '<a data-container="body" data-toggle="tooltip" data-placement="top" data-original-title="' . esc_attr($title) . '"' . $target . ' href="' . esc_url($href) . '" class="aside-item btn btn-sm btn-icon"><span class="left-bottom-icons">' . hf_icon('link', array('label' => $title)) . '</span></a>';
        }

        public function end_el(&$output, $item, $depth = 0, $args = null)
        {
        }
    }
}
?>

<?php echo HF_Content::selectLayout(mget('indexsetup')); ?>
<!-- headnav -->
<?php get_template_part('component/headnav'); ?>
<!-- / headnav -->

<!--选择侧边栏的颜色-->
<?php echo HF_Content::selectAsideStyle(); ?>
<?php
$hf_profile_image = trim((string) mget('BlogPic', '')) ?: get_site_icon_url(192);
$hf_profile_name = (string) mget('BlogName', get_bloginfo('name'));
$hf_avatar_class = array('', '', '');
if (!mget('indexsetup__BigAvatar')) {
    $hf_avatar_class = array('vertical-wrapper', 'vertical-avatar', 'vertical-flex');
}
?>
<div class="aside-wrap">
    <a href="#header" class="hf-aside-close" data-hf-aside-dismiss aria-label="<?php esc_attr_e('关闭导航', 'fluentpress'); ?>">
        <?php echo hf_icon('close'); ?>
    </a>
    <div class="navi-wrap scroll-y scroll-hide">
        <!-- user -->
        <div class="aside-user text-center hide<?php if (!empty($hf_indexsetup) && !mget('indexsetup__show-avatar')) echo ' show'; ?>" id="aside-user">
            <div class="dropdown wrapper <?php echo esc_attr($hf_avatar_class[0]); ?>">
                <div ui-nav>
                    <a href="<?php echo esc_url(HF_Utils::returnDefaultIfEmpty(mget('clickAvatarLink'), home_url('/'))); ?>" aria-label="<?php echo esc_attr($hf_profile_name); ?>">
                        <span class="thumb-lg avatar <?php echo esc_attr($hf_avatar_class[1]); ?>" data-hf-avatar>
                            <?php if ($hf_profile_image !== ''): ?>
                                <img src="<?php echo esc_url($hf_profile_image); ?>" class="img-full img-circle" width="200" height="200" decoding="async" alt="">
                            <?php endif; ?>
                            <span class="hf-avatar-fallback"<?php echo $hf_profile_image !== '' ? ' hidden' : ''; ?> aria-hidden="true">
                                <?php echo hf_icon('user'); ?>
                            </span>
                            <span class="status-dot hide" id="auto_status" data-toggle="tooltip" data-placement="left" title=""></span>
                        </span>
                    </a>
                </div>
                <a href="#" data-toggle="dropdown" class="dropdown-toggle <?php echo esc_attr($hf_avatar_class[2]); ?>">
                    <span class="clear">
                        <span class="block">
                            <strong class="font-bold"><?php echo esc_html(mget('BlogName', get_bloginfo('name'))); ?></strong>
                            <b class="caret"></b>
                        </span>
                        <span class="text-xs block blog-job"><?php echo esc_html(mget('BlogJob', '')); ?></span>
                    </span>
                </a>
                <!-- dropdown -->
                <ul class="dropdown-menu greeting-menu">
                    <li class="wrapper greeting-item">
                        <div>
                            <?php $hf_hour = (int) current_time('G'); ?>
                            <?php if ($hf_hour >= 6 && $hf_hour <= 11): ?>
                                <p><?php esc_html_e('早上好，永远年轻，永远热泪盈眶', 'fluentpress'); ?></p>
                            <?php elseif ($hf_hour >= 12 && $hf_hour <= 17): ?>
                                <p><?php esc_html_e('下午好，是时候打个盹了', 'fluentpress'); ?></p>
                            <?php else: ?>
                                <p><?php esc_html_e('晚上好，注意早点休息', 'fluentpress'); ?></p>
                            <?php endif; ?>
                        </div>
                        <?php $hf_percent = sprintf('%01.2f', $hf_hour / 24 * 100) . '%'; ?>
                        <div class="progress">
                            <div class="progress-bar" data-toggle="tooltip" data-original-title="<?php echo esc_attr__('时间已经度过', 'fluentpress') . $hf_percent; ?>" data-width="<?php echo esc_attr($hf_percent); ?>" style="width: <?php echo esc_attr($hf_percent); ?>"></div>
                        </div>
                    </li>
                </ul>
                <!-- / dropdown -->
            </div>
        </div>
        <!-- / user -->

        <nav class="navi clearfix" aria-label="<?php esc_attr_e('站点导航', 'fluentpress'); ?>">
            <ul class="nav">
                <?php
                if (has_nav_menu('hf_primary')) {
                    wp_nav_menu(array(
                        'theme_location' => 'hf_primary',
                        'container'      => false,
                        'items_wrap'     => '%3$s',
                        'walker'         => new HF_Aside_Nav_Walker(),
                        'fallback_cb'    => false,
                    ));
                } else {
                    $hf_items = HF_Content::parseJson2Array((string) mget('asideItems', '')) ?? array();
                    $hf_hide_home = false;
                    foreach ($hf_items as $hf_item) {
                        if (($hf_item->name ?? '') === 'home' && strtoupper($hf_item->status ?? '') === 'HIDE') {
                            $hf_hide_home = true;
                            break;
                        }
                    }
                    if (!$hf_hide_home) {
                        echo HF_Aside_Navigation::itemStart(is_front_page(), false)
                            . HF_Aside_Navigation::link(__('首页', 'fluentpress'), home_url('/'), hf_icon('home'), is_front_page())
                            . '</li>';
                    }
                    echo HF_Aside_Navigation::customItems($hf_items);
                }

                if (!in_array('component', $hf_aside_setting, true)) {
                    echo '<li class="line" role="presentation"></li>';
                    $hf_category = is_category() ? get_queried_object_id() : 0;
                    echo HF_Aside_Navigation::group(
                        __('分类', 'fluentpress'), hf_icon('grid'), HF_Aside_Navigation::categories($hf_category),
                        __('暂无分类', 'fluentpress'), $hf_category || in_array('openCategory', $hf_features, true)
                    );

                    if (!in_array('pages', $hf_aside_setting, true)) {
                        $hf_page = is_page() ? get_queried_object_id() : (is_home() ? (int) get_option('page_for_posts') : 0);
                        echo HF_Aside_Navigation::group(
                            __('页面', 'fluentpress'), hf_icon('file'), HF_Aside_Navigation::pages($hf_page),
                            __('暂无公开页面', 'fluentpress'), $hf_page > 0
                        );
                    }

                    if (!in_array('links', $hf_aside_setting, true)) {
                        $hf_links_pattern = '<li><a rel="noopener" href="{url}" target="_blank"><span>{name}</span></a></li>';
                        $hf_links = (string) apply_filters('hf_links_output_str', null, $hf_links_pattern, 0, 'ten');
                        echo HF_Aside_Navigation::group(
                            __('友链', 'fluentpress'), hf_icon('friends'), $hf_links, __('暂无友链', 'fluentpress')
                        );
                    }
                }
                ?>
            </ul>
        </nav>

        <!--left_footer-->
        <?php if (!mget('indexsetup__notShowleftBottomMenu') && mget('indexsetup__aside-fix')): ?>
            <div id="left_footer" class="social_icon aside-items">
                <?php
                if (has_nav_menu('hf_bottom')) {
                    wp_nav_menu(array(
                        'theme_location' => 'hf_bottom',
                        'container'      => false,
                        'items_wrap'     => '%3$s',
                        'depth'          => 1,
                        'walker'         => new HF_Bottom_Nav_Walker(),
                        'fallback_cb'    => false,
                    ));
                } else {
                    $hf_bottom_items_json = mget('bottomItems');
                    if (empty($hf_bottom_items_json)) {
                        $hf_bottom_items_json = '{"name":"comment_rss"},{"name":"post_rss"},{"name":"admin"}';
                    }
                    $hf_bottom_items = HF_Content::parseJson2Array($hf_bottom_items_json);
                    $hf_bottom_items_output = '';
                    foreach ($hf_bottom_items as $hf_bottom_item) {
                        $hf_bottom_items_output .= HF_Content::returnBottomItem($hf_bottom_item);
                    }
                    echo $hf_bottom_items_output;
                }
                ?>
            </div>
        <?php endif; ?>
    </div>
    <!--end of .navi-wrap-->
</div><!--.aside-wrap-->
</aside>
<a href="#header" class="hf-aside-backdrop" data-hf-aside-dismiss aria-hidden="true" tabindex="-1"></a>
<!-- content -->

<div id="content" class="app-content">
    <div class="resize-pane">
        <div id="trigger_left_content" class="trigger_content"><div class="trigger_drag_content"></div></div>
        <div id="trigger_left_button" data-placement="right" data-toggle="tooltip" data-original-title="<?php esc_attr_e('点击展开左侧边栏', 'fluentpress'); ?>" class="normal-widget resize-pane-trigger"><?php echo hf_icon('maximize', array('label' => __('展开左侧边栏', 'fluentpress'))); ?></div>
    </div>
