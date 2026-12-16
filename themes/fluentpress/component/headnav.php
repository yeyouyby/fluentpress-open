<?php
/**
 * 顶部功能区 —— 移植自原主题 component/headnav.php。
 * 品牌 / 统计 / 搜索 / 播放器入口 / 顶部按钮 / 登录管理 / 移动汉堡。
 * 已移除：时光机（闲言碎语）入口及其未读徽标。
 */

if (!defined('ABSPATH')) exit;

$hf_features = HF_Utils::checkArray(mget('featuresetup'));
$hf_day_logo = HF_Content::brandMarkup((string) mget('logo', ''));
$hf_dark_logo = HF_Content::brandMarkup((string) mget('dark_logo', ''));
$hf_brand_name = (string) mget('IndexName', get_bloginfo('name'));
?>
<header id="header" class="app-header navbar fix-padding" role="banner">
    <!-- navbar header（交集处） -->
    <?php echo HF_Content::slectNavbarHeader(); ?>

    <button type="button" class="navbar-toggle search-toggle" data-toggle="modal" data-target="#search_modal" aria-haspopup="dialog" aria-controls="search_modal" aria-keyshortcuts="/" aria-label="<?php esc_attr_e('搜索', 'fluentpress'); ?>">
        <span class="menu-icons"><?php echo hf_icon('search'); ?></span>
    </button>
    <a href="#aside" class="navbar-toggle aside-toggle" aria-controls="aside" aria-label="<?php esc_attr_e('站点导航', 'fluentpress'); ?>">
        <span class="menu-icons"><?php echo hf_icon('menu'); ?></span>
    </a>
    <!-- brand -->
    <a href="<?php echo esc_url(home_url('/')); ?>" class="navbar-brand" aria-label="<?php echo esc_attr($hf_brand_name); ?>">
        <span id="navbar-brand-day" class="hf-brand--day">
            <?php if ($hf_day_logo !== ''): ?>
                <?php echo $hf_day_logo; ?>
            <?php else: ?>
                <?php
                $hf_brand_icon = (string) mget('indexNameIcon', '');
                $hf_brand_icon_html = $hf_brand_icon !== '' ? hf_icon($hf_brand_icon) : '';
                if ($hf_brand_icon_html !== '') {
                    echo $hf_brand_icon_html;
                } elseif (get_site_icon_url(192)) {
                    printf('<img class="hf-site-emblem" alt="" width="28" height="28" src="%s">', esc_url(get_site_icon_url(192)));
                } else {
                    echo hf_icon('globe');
                }
                ?>
                <span class="brand-name"><?php echo esc_html($hf_brand_name); ?></span>
            <?php endif; ?>
        </span>
        <?php if ($hf_dark_logo !== ''): ?>
            <span id="navbar-brand-dark" class="hf-brand--dark"><?php echo $hf_dark_logo; ?></span>
        <?php endif; ?>
    </a>
    <!-- / brand -->
    </div>
    <!-- / navbar header -->

    <!-- navbar collapse（顶部导航栏） -->
    <?php echo HF_Content::selectNavbarCollapse(); ?>

    <!-- statistic info -->
    <?php if (HF_Utils::getExpertValue('show_static', true) !== false): ?>
        <ul class="nav navbar-nav statistic-nav">
            <li class="dropdown pos-stc">
                <a id="statistic_pane" data-status="false" href="#" data-toggle="dropdown" class="dropdown-toggle" aria-expanded="false">
                    <?php echo hf_icon('archive', array('label' => __('统计', 'fluentpress'))); ?>
                    <span class="caret"></span>
                </a>
                <div class="dropdown-menu statistic-menu">
                    <div class="statistic-grid">
                        <div class="statistic-cell statistic-calendar">
                            <div class="statistic-title"><?php esc_html_e('动态日历', 'fluentpress'); ?></div>
                            <div class="statistic-desc"><?php
                                esc_html_e('统计近10个月的博主文章和评论数目', 'fluentpress');
                                $hf_github = HF_Utils::getExpertValue('calendar_github');
                                if ($hf_github) {
                                    printf(' ' . wp_kses(__('以及 <a class="highlightlink" href="https://github.com/%s" target="_blank">GitHub 账户 %s </a> 的提交记录', 'fluentpress'), array('a' => array('class' => array(), 'href' => array(), 'target' => array()))), esc_attr($hf_github), esc_html($hf_github));
                                }
                                ?></div>
                            <div class="statistic-chart">
                                <nav class="loading-echart">
                                    <p class="infinite-scroll-request"><?php echo hf_icon('refresh', array('class' => 'animate-spin')); ?>Loading...</p>
                                </nav>
                                <div id="post-calendar" class="top-echart hide"></div>
                            </div>
                        </div>
                        <div class="statistic-cell statistic-radar">
                            <div class="statistic-title"><?php esc_html_e('分类雷达图', 'fluentpress'); ?></div>
                            <div class="statistic-chart">
                                <nav class="loading-echart">
                                    <p class="infinite-scroll-request"><?php echo hf_icon('refresh', array('class' => 'animate-spin')); ?>Loading...</p>
                                </nav>
                                <div id="category-radar" class="top-echart hide"></div>
                            </div>
                        </div>
                        <div class="statistic-cell">
                            <div class="statistic-title"><?php esc_html_e('发布统计图', 'fluentpress'); ?></div>
                            <div class="statistic-chart">
                                <nav class="loading-echart">
                                    <p class="infinite-scroll-request"><?php echo hf_icon('refresh', array('class' => 'animate-spin')); ?>Loading...</p>
                                </nav>
                                <div id="posts-chart" class="top-echart hide"></div>
                            </div>
                        </div>
                        <div class="statistic-cell">
                            <div class="statistic-title"><?php esc_html_e('分类统计图', 'fluentpress'); ?></div>
                            <div class="statistic-chart">
                                <nav class="loading-echart">
                                    <p class="infinite-scroll-request"><?php echo hf_icon('refresh', array('class' => 'animate-spin')); ?>Loading...</p>
                                </nav>
                                <div id="categories-chart" class="top-echart hide"></div>
                            </div>
                        </div>
                        <div class="statistic-cell">
                            <div class="statistic-title"><?php esc_html_e('标签统计图', 'fluentpress'); ?></div>
                            <div class="statistic-chart">
                                <nav class="loading-echart">
                                    <p class="infinite-scroll-request"><?php echo hf_icon('refresh', array('class' => 'animate-spin')); ?>Loading...</p>
                                </nav>
                                <div id="tags-chart" class="top-echart hide"></div>
                            </div>
                        </div>
                    </div>
                </div>
            </li>
        </ul>
    <?php endif; ?>

    <!-- search form：胶囊外形，放大镜左内嵌兼作提交 -->
    <div class="hf-search-wrap">
        <form id="searchform1" class="searchform hf-search" method="get" action="<?php echo esc_url(home_url('/')); ?>" role="search">
            <button type="submit" id="search_submit" class="hf-search__btn" aria-label="<?php esc_attr_e('搜索', 'fluentpress'); ?>">
                <?php echo hf_icon('search'); ?>
            </button>
            <span class="hf-search__spin" aria-hidden="true"><?php echo hf_icon('spinner'); ?></span>
            <input autocomplete="off" id="search_input" type="search" name="s" class="hf-search__input" aria-keyshortcuts="/" required
                   value="<?php echo esc_attr(get_search_query()); ?>"
                   placeholder="<?php esc_attr_e('搜索', 'fluentpress'); ?>"
                   aria-label="<?php esc_attr_e('搜索站内内容', 'fluentpress'); ?>"
                   aria-controls="search_tips_drop" aria-expanded="false">
        </form>
        <!--搜索提示-->
        <ul id="search_tips_drop" class="search_modal_list hf-flyout hide" role="listbox"></ul>
        <a class="hf-btn hf-btn--icon open_search_modal_mobile" href="#search_modal" data-toggle="modal" aria-haspopup="dialog" aria-controls="search_modal"><?php echo hf_icon('search', array('label' => __('打开搜索面板', 'fluentpress'))); ?></a>
    </div>
    <a href="" class="hide" id="searchUrl"></a>
    <!-- / search form -->

    <?php
    $hf_hide_read_mode_item = false;
    $hf_header_items_output = '';
    $hf_header_items_json   = mget('headerItems');
    if (!empty($hf_header_items_json)) {
        $hf_header_items = HF_Content::parseJson2Array($hf_header_items_json);
        foreach ($hf_header_items as $hf_header_item) {
            $hf_item_name   = isset($hf_header_item->name) ? $hf_header_item->name : '';
            $hf_item_status = isset($hf_header_item->status) ? $hf_header_item->status : '';
            $hf_item_link   = isset($hf_header_item->link) ? $hf_header_item->link : '';
            $hf_item_class  = isset($hf_header_item->class) ? $hf_header_item->class : '';
            $hf_item_target = isset($hf_header_item->target) ? $hf_header_item->target : '';
            $hf_item_feather = isset($hf_header_item->feather) ? $hf_header_item->feather : '';

            /* 时光机入口已整体移除 */
            if ($hf_item_name === 'talk' && strtoupper($hf_item_status) === 'HIDE') {
                continue;
            }
            if ($hf_item_name === 'talk') {
                continue;
            }
            if ($hf_item_name === 'mode' && strtoupper($hf_item_status) === 'HIDE') {
                $hf_hide_read_mode_item = true;
                continue;
            }
            if ($hf_item_name === '' || strtoupper($hf_item_status) === 'HIDE' || esc_url($hf_item_link) === '') {
                continue;
            }

            $hf_link_status = $hf_item_target === '_blank' ? 'target="_blank" rel="noopener"' : 'target="_self"';
            $hf_icon_name   = trim($hf_item_feather) !== '' ? $hf_item_feather : $hf_item_class;
            $hf_header_items_output .= '<li class="dropdown"><a ' . $hf_link_status . ' href="' . esc_url($hf_item_link) . '" class="dropdown-toggle">' . HF_ScodeParse::returnIconHtml($hf_icon_name, true) . '<span class="item-name">' . esc_html__($hf_item_name, 'fluentpress') . '</span></a></li>';
        }
    }
    ?>
    <ul class="nav navbar-nav navbar-right">
        <li class="dropdown hf-appearance-control">
            <button type="button" class="hf-btn hf-btn--icon hf-appearance-trigger" data-toggle="dropdown"
                    aria-expanded="false" aria-controls="hf-reader-appearance" aria-label="<?php esc_attr_e('外观与配色', 'fluentpress'); ?>">
                <?php echo hf_icon('sun'); ?>
            </button>
            <div id="hf-reader-appearance" class="dropdown-menu hf-appearance">
                <div class="hf-appearance__group" role="group" aria-label="<?php esc_attr_e('日夜模式', 'fluentpress'); ?>">
                    <?php $hf_modes = array(
                        'site' => array('settings', __('网站默认', 'fluentpress')),
                        'system' => array('grid', __('系统', 'fluentpress')),
                        'light' => array('sun', __('浅色', 'fluentpress')),
                        'dark' => array('moon', __('深色', 'fluentpress')),
                    ); ?>
                    <?php foreach ($hf_modes as $hf_mode => list($hf_icon, $hf_label)): ?>
                        <button type="button" class="hf-btn hf-appearance__mode" data-hf-theme-set="<?php echo esc_attr($hf_mode); ?>"
                                aria-pressed="<?php echo $hf_mode === 'site' ? 'true' : 'false'; ?>">
                            <?php echo hf_icon($hf_icon); ?>
                            <?php echo esc_html($hf_label); ?>
                        </button>
                    <?php endforeach; ?>
                </div>
                <div class="hf-appearance__palettes" role="group" aria-label="<?php esc_attr_e('主题配色', 'fluentpress'); ?>">
                    <?php foreach (HF_Palette::options() as $hf_palette => $hf_label): ?>
                        <button type="button" class="hf-appearance__swatch" data-hf-palette-select="<?php echo esc_attr($hf_palette); ?>"
                                data-hf-palette="<?php echo esc_attr($hf_palette); ?>" aria-pressed="false"
                                aria-label="<?php echo esc_attr($hf_label); ?>" title="<?php echo esc_attr($hf_label); ?>">
                        </button>
                    <?php endforeach; ?>
                    <button type="button" class="hf-appearance__swatch" data-hf-palette-select="site" aria-pressed="true">
                        <?php esc_html_e('恢复网站配色', 'fluentpress'); ?>
                    </button>
                </div>
                <div class="hf-appearance__motion" role="group" aria-label="<?php esc_attr_e('动效偏好', 'fluentpress'); ?>">
                    <span class="hf-appearance__caption"><?php esc_html_e('动效', 'fluentpress'); ?></span>
                    <?php $hf_motion_choices = array(
                        'site' => __('默认', 'fluentpress'),
                        'full' => __('完整', 'fluentpress'),
                        'subtle' => __('轻量', 'fluentpress'),
                        'off' => __('关闭', 'fluentpress'),
                    ); ?>
                    <?php foreach ($hf_motion_choices as $hf_motion => $hf_motion_label): ?>
                        <button type="button" class="hf-btn hf-appearance__mode" data-hf-motion-select="<?php echo esc_attr($hf_motion); ?>"
                                aria-pressed="<?php echo $hf_motion === 'site' ? 'true' : 'false'; ?>">
                            <?php echo esc_html($hf_motion_label); ?>
                        </button>
                    <?php endforeach; ?>
                </div>
            </div>
        </li>
        <?php HF_Reader::trigger(); ?>
        <?php if (HF_Content::globalMusicSources()): ?>
            <li class="music-box" id="原主题_global_player">
                <?php echo HF_Content::parseGlobalPlayer(); ?>
            </li>
            <li class="dropdown player-toggle-item"><a id="global_player_toggle" class="skPlayer-list-switch dropdown-toggle"><?php echo hf_icon('music', array('label' => __('播放列表', 'fluentpress'))); ?></a></li>
        <?php endif; ?>
        <?php echo $hf_header_items_output; ?>
        <?php if (!in_array('hideLogin', $hf_features, true)) HF_Account::menu(); ?>
    </ul>
    </div>
    <!-- / navbar collapse -->
</header>
<?php echo HF_IndexContent::returnSearchModal(); ?>
