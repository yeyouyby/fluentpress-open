<?php
/**
 * 页脚局部模板 —— 移植自原主题 component/footer.php。
 * 关闭 #content → 右侧外观设置面板 / 返回顶部 / 移动端目录 → 底部声明区 →
 * 关闭 .app → wp_footer()（原 $this->footer()）→ 自定义 js / body 尾部 HTML。
 * 外观设置和页脚在前台导航之间保留。
 */

if (!defined('ABSPATH')) exit;

$hf_features     = HF_Utils::checkArray(mget('featuresetup'));
$hf_dark_setting = mget('dark_setting', 'light');
if (trim((string) $hf_dark_setting) === '') {
    $hf_dark_setting = 'light';
} elseif (in_array($hf_dark_setting, array('auto', 'time', 'compatible'), true)) {
    $hf_dark_setting = 'auto';
}

$hf_show_settings = in_array('showSettingsButton', $hf_features, true) || $hf_dark_setting === 'auto';
?>
</div><!-- /content -->

<!--right panel-->
<?php if ($hf_show_settings): ?>
    <div class="settings panel setting_body_panel right_panel" aria-hidden="true">
        <button class="rightSettingBtn btn pos-abt"
                data-toggle="tooltip" data-placement="left"
                data-original-title="<?php (!in_array('showSettingsButton', $hf_features, true) && mget('dark_setting') === 'auto') ? esc_attr_e('夜/日间模式', 'fluentpress') : esc_attr_e('外观设置', 'fluentpress'); ?>"
                data-toggle-class=".settings=active, .settings-icon=animate-spin-span,.tocify-mobile-panel=false">
            <span class="settings-icon"><?php echo hf_icon('settings', array('label' => __('外观设置', 'fluentpress'))); ?></span>
        </button>
        <div class="panel-heading">
            <button class="mode-set btn btn-xs" name="reset" data-toggle="tooltip" data-placement="left" data-original-title="<?php esc_attr_e('恢复默认值', 'fluentpress'); ?>"><?php esc_html_e('重置', 'fluentpress'); ?></button>
            <?php (!in_array('showSettingsButton', $hf_features, true) && mget('dark_setting') === 'auto') ? esc_html_e('夜/日间模式', 'fluentpress') : esc_html_e('设置', 'fluentpress'); ?>
        </div>
        <div class="setting_body">
            <div class="panel-body">
                <?php
                /* 布局开关（原 underscore 模板按 data.sections.settings 循环，此处静态展开同名选项） */
                $hf_layout_switches = array(
                    'header-fix'    => __('固定头部', 'fluentpress'),
                    'aside-fix'     => __('固定导航', 'fluentpress'),
                    'aside-folded'  => __('折叠导航', 'fluentpress'),
                    'aside-dock'    => __('置顶导航', 'fluentpress'),
                    'container-box' => __('盒子模型', 'fluentpress'),
                );
                foreach ($hf_layout_switches as $hf_switch_key => $hf_switch_label):
                    ?>
                    <div class="setting-switch">
                        <label class="i-switch">
                            <input type="checkbox" name="<?php echo esc_attr($hf_switch_key); ?>" value="1" <?php checked(mget('indexsetup__' . $hf_switch_key)); ?> />
                            <i></i>
                        </label>
                        <span><?php echo esc_html($hf_switch_label); ?></span>
                    </div>
                <?php endforeach; ?>
                <div id="mode_set" class="mode_set setting-switch">
                    <label class="i-switch">
                        <input type="checkbox" name="dark-mode" value="1" <?php checked($hf_dark_setting === 'auto' ? mget('dark_setting') === 'dark' : $hf_dark_setting === 'dark'); ?> />
                        <i></i>
                    </label>
                    <span><?php $hf_dark_setting === 'auto' ? esc_html_e('深色模式（自动）', 'fluentpress') : esc_html_e('深色模式（固定）', 'fluentpress'); ?></span>
                    <small id="auto_info" data-toggle="tooltip" data-placement="bottom"
                           data-original-title="<?php
                           if (mget('dark_setting') === 'auto') {
                               esc_attr_e('网站深色模式自动依据您的设备关于深色模式的设置进行切换', 'fluentpress');
                           } elseif (mget('dark_setting') === 'time') {
                               printf(esc_attr__('网站深色模式依据时间自动切换，%s 时至 %s 时为夜间', 'fluentpress'), esc_attr(mget('darkTime', '18')), esc_attr(mget('dayTime', '6')));
                           } elseif (mget('dark_setting') === 'compatible') {
                               printf(esc_attr__('如果您的设备为深色，网站模式为深色，如果您的设备为亮色，则自动根据时间自动切换，%s 时至 %s 时为夜间', 'fluentpress'), esc_attr(mget('dayTime', '6')), esc_attr(mget('darkTime', '18')));
                           }
                           ?>"><?php echo hf_icon('info'); ?></small>
                </div>
            </div>
        </div>
        <div class="wrapper color-options">
            <div class="color-grid">
                <?php
                /* 主题色调预设（原 data.sections.colors） */
                $hf_color_presets = HF_Content::getThemePresetColorArray();
                $hf_current_color = (trim((string) mget('themetypeEdit')) !== '') ? 14 : (int) mget('themetype', '7');
                foreach ($hf_color_presets as $hf_color_index => $hf_color):
                    ?>
                    <label class="i-checks block">
                        <input type="radio" name="color" value="<?php echo (int) $hf_color_index; ?>" <?php checked($hf_current_color === $hf_color_index); ?> />
                        <span class="block color-swatch">
                            <span class="active"><?php echo hf_icon('check'); ?></span>
                            <b class="<?php echo esc_attr($hf_color[0]); ?> header"></b>
                            <b class="<?php echo esc_attr($hf_color[1]); ?> header"></b>
                            <b class="<?php echo esc_attr($hf_color[2]); ?>"></b>
                        </span>
                    </label>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
<?php endif; ?>

<div class="topButton panel">
    <button id="goToTop" class="btn rightSettingBtn pos-abt hide"
            data-toggle="tooltip" data-placement="left" data-original-title="<?php esc_attr_e('返回顶部', 'fluentpress'); ?>">
        <span class="settings-icon2"><?php echo hf_icon('top', array('label' => __('返回顶部', 'fluentpress'))); ?></span>
    </button>
</div>

<?php if (in_array('tocThree', $hf_features, true)): ?>
    <div class="tag_toc_body hide">
        <div class="tocify-mobile-panel panel setting_body_panel right_panel" aria-hidden="true">
            <button class="rightSettingBtn btn pos-abt"
                    data-toggle="tooltip" data-placement="left" data-original-title="<?php esc_attr_e('目录', 'fluentpress'); ?>"
                    data-toggle-class=".tocify-mobile-panel=active, .settings=false">
                <span class="settings-icon2"><?php echo hf_icon('toc', array('label' => __('文章目录', 'fluentpress'))); ?></span>
            </button>
            <div class="panel-heading"><?php esc_html_e('文章目录', 'fluentpress'); ?></div>
            <div class="setting_body toc-mobile-body">
                <div class="panel-body">
                    <div id="tocTree" class="tocTree"></div>
                </div>
            </div>
        </div>
    </div>
<?php endif; ?>

<footer id="footer" class="app-footer" role="contentinfo">
    <div class="footer_wrapper">
        <?php
        /* 页脚导航（WP 菜单 hf_footer，对应原底部声明区的扩展位） */
        if (has_nav_menu('hf_footer')) {
            wp_nav_menu(array(
                'theme_location' => 'hf_footer',
                'container'      => 'nav',
                'container_class' => 'footer-nav',
                'depth'          => 1,
                'fallback_cb'    => false,
            ));
        }
        ?>
        <div class="footer-right text-ellipsis">
            <?php echo wp_kses_post((string) mget('BottomInfo', '')); ?>
            <a href="<?php echo esc_url(__('https://wordpress.org/', 'fluentpress')); ?>" target="_blank" rel="noopener">
                <?php echo hf_icon('globe', array('label' => 'WordPress')); ?>
            </a>
            <a class="highlightlink" href="<?php echo esc_url(home_url('/')); ?>" target="_blank">
                <span>Theme by FluentPress</span>
            </a>
        </div>
        <span class="footer-left text-ellipsis">&copy;&nbsp;<?php echo esc_html(date('Y')); ?> All rights reserved.
            <?php echo wp_kses_post((string) mget('BottomleftInfo', '')); ?>
            <?php
            // 国内主机备案公示：备案号须可点击跳转工信部查询系统
            $hf_icp = trim((string) mget('icpNumber', ''));
            if ($hf_icp !== ''):
                ?>
                <a class="hf-beian" href="https://beian.miit.gov.cn/" target="_blank" rel="noopener nofollow"><?php echo esc_html($hf_icp); ?></a>
            <?php endif; ?>
            <?php
            $hf_police = trim((string) mget('icpPolice', ''));
            if ($hf_police !== ''):
                ?>
                <a class="hf-beian" href="https://beian.mps.gov.cn/" target="_blank" rel="noopener nofollow"><?php echo esc_html($hf_police); ?></a>
            <?php endif; ?>
        </span>
    </div>
</footer>

</div><!--end of .app app-header-fixed-->

<?php wp_footer(); ?>

<?php if ($hf_dark_setting !== 'auto'): ?>
    <style>
        #mode_set { display: none; }
    </style>
<?php endif; ?>

<?php if (HF_Utils::getExpertValue('setting_only_day_mode') === true || (!in_array('showSettingsButton', $hf_features, true) && $hf_dark_setting === 'auto')): ?>
    <style>
        .setting_body .panel-body .setting-switch { display: none; }
        .setting_body .panel-body ~ .wrapper { display: none; }
    </style>
<?php endif; ?>

<?php echo HF_Enqueue::developerCode('bottomHtml'); ?>

</body>
</html><!--html end-->
