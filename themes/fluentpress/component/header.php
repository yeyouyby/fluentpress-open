<?php
/**
 * 页头局部模板 —— 移植自原主题 component/header.php。
 * 输出 doctype / head / body 开标签；原主题 $this->header() 换为 wp_head()。
 * 输出初始页面设置，供普通访问与 PJAX 导航共用。
 */

if (!defined('ABSPATH')) exit;

$hf_options    = mget();
$hf_features   = HF_Utils::checkArray(mget('featuresetup'));
$hf_indexsetup = HF_Utils::checkArray(mget('indexsetup'));

/* 深色模式取值归一化（与原主题一致：light / dark / auto） */
$hf_dark_setting = mget('dark_setting', 'light');
if (trim((string) $hf_dark_setting) === '') {
    $hf_dark_setting = 'light';
} elseif (in_array($hf_dark_setting, array('auto', 'time', 'compatible'), true)) {
    $hf_dark_setting = 'auto';
}

/* 标题逻辑移植自 Content::echoTitle：首页追加标题后缀，分页前缀由 WP 核心处理 */
add_filter('document_title_parts', function ($parts) {
    $titleintro = mget('titleintro');
    if ((is_front_page() || is_home()) && trim((string) $titleintro) !== '') {
        $parts['tagline'] = $titleintro;
    }
    return $parts;
});

/* 静态资源：原 CDN bootstrap/原主题.min.css 换为 Fluent 样式表，经 wp_head 输出 */
/* 样式由 HF_Enqueue 统一输出 bundle.css（含 tokens/controls/theme），此处不再重复 enqueue */

/* 前端全局常量（原 window['LocalConst']，键名沿用，值换为 WP 等价） */
$hf_local_const = array(
    // base
    'BASE_SCRIPT_URL'   => HF_THEME_URL,
    'BLOG_URL'          => home_url('/'),
    'BLOG_URL_N'        => untrailingslashit(home_url()),
    'STATIC_PATH'       => HF_THEME_URL . 'assets/',
    'CORE_ASSETS_URL'   => defined('HFC_CORE_URL') ? HFC_CORE_URL . 'assets/' : '',
    'THEME_VERSION'     => HF_Theme::versionPrefix(),
    'THEME_VERSION_PRO' => HF_Theme::version,
    'DEBUG_MODE'        => defined('WP_DEBUG') && WP_DEBUG ? '1' : '0',

    // comment
    'COMMENT_NAME_INFO'             => __('必须填写昵称或姓名', 'fluentpress'),
    'COMMENT_EMAIL_INFO'            => __('必须填写电子邮箱地址', 'fluentpress'),
    'COMMENT_URL_INFO'              => __('必须填写网站或者博客地址', 'fluentpress'),
    'COMMENT_EMAIL_LEGAL_INFO'      => __('邮箱地址不合法', 'fluentpress'),
    'COMMENT_URL_LEGAL_INFO'        => __('网站或者博客地址不合法', 'fluentpress'),
    'COMMENT_CONTENT_INFO'          => __('必须填写评论内容', 'fluentpress'),
    'COMMENT_SUBMIT_ERROR'          => __('提交失败，请重试！', 'fluentpress'),
    'COMMENT_CONTENT_LEGAL_INFO'    => __('无法获取当前评论(评论已复制到剪切板)，可能原因如下：', 'fluentpress'),
    'COMMENT_NOT_IN_FIRST_PAGE'     => __('尝试请前往评论第一页查看', 'fluentpress'),
    'COMMENT_NOT_BELONG_CURRENT_TAG' => __('当前评论不属于该标签，请关闭标签筛选后查看', 'fluentpress'),
    'COMMENT_NO_EMAIL'              => __('如果没有填写邮箱则进入审核队列', 'fluentpress'),
    'COMMENT_PAGE_CACHED'           => __('页面如果被缓存无法显示最新评论', 'fluentpress'),
    'COMMENT_BLOCKED'               => __('评论可能被拦截且无反馈信息', 'fluentpress'),
    'COMMENT_AJAX_ERROR'            => __('评论请求失败', 'fluentpress'),
    'COMMENT_TITLE'                 => __('评论通知', 'fluentpress'),
    'STAR_SUCCESS'                  => __('点赞成功', 'fluentpress'),
    'STAR_REPEAT'                   => __('您已点赞', 'fluentpress'),
    'STAR_ERROR_NETWORK'            => __('点赞请求失败', 'fluentpress'),
    'STAR_ERROR_CODE'               => __('点赞返回未知错误码', 'fluentpress'),
    'COOKIE_PREFIX'                 => defined('COOKIEHASH') ? COOKIEHASH : '',
    'COOKIE_PATH'                   => defined('COOKIEPATH') ? COOKIEPATH : '/',

    // login
    'LOGIN_TITLE'             => __('登录通知', 'fluentpress'),
    'REGISTER_TITLE'          => __('注册通知', 'fluentpress'),
    'LOGIN_USERNAME_INFO'     => __('必须填写用户名', 'fluentpress'),
    'LOGIN_PASSWORD_INFO'     => __('请填写密码', 'fluentpress'),
    'REGISTER_MAIL_INFO'      => __('请填写邮箱地址', 'fluentpress'),
    'LOGIN_SUBMIT_ERROR'      => __('登录失败，请重新登录', 'fluentpress'),
    'REGISTER_SUBMIT_ERROR'   => (HF_Utils::getExpertValue('demo_register') && !get_option('users_can_register')) ? __('本站未开启注册，当前为演示注册流程', 'fluentpress') : __('注册失败，请稍后重试', 'fluentpress'),
    'LOGIN_SUBMIT_INFO'       => __('用户名或者密码错误，请重试', 'fluentpress'),
    'LOGIN_SUBMIT_SUCCESS'    => __('登录成功', 'fluentpress'),
    'REGISTER_SUBMIT_SUCCESS' => __('注册成功，您的密码是：', 'fluentpress'),
    'CLICK_TO_REFRESH'        => __('点击以刷新页面', 'fluentpress'),
    'PASSWORD_CHANGE_TIP'     => __('初始密码仅显示一次，可在管理后台修改密码', 'fluentpress'),
    'LOGOUT_SUCCESS_REFRESH'  => __('退出成功，正在刷新当前页面', 'fluentpress'),
    'LOGOUT_ERROR'            => __('退出失败，请重试', 'fluentpress'),
    'LOGOUT_SUCCESS'          => __('退出成功', 'fluentpress'),
    'SUBMIT_PASSWORD_INFO'    => __('密码错误，请重试', 'fluentpress'),

    // comment system
    'COMMENT_SYSTEM'             => mget('commentChoice', '0'),
    'EMOJI'                      => __('表情', 'fluentpress'),
    'COMMENT_NEED_EMAIL'         => get_option('require_name_email') ? '1' : '',
    'COMMENT_NEED_URL'           => '',
    'COMMENT_REJECT_PLACEHOLDER' => __('居然什么也不说，哼', 'fluentpress'),
    'COMMENT_PLACEHOLDER'        => __('说点什么吧……', 'fluentpress'),

    // ui
    'OPERATION_NOTICE'     => __('操作通知', 'fluentpress'),
    'SCREENSHOT_BEGIN'     => __('正在生成当前页面截图……', 'fluentpress'),
    'SCREENSHOT_NOTICE'    => __('点击顶部下载按钮保存当前卡片', 'fluentpress'),
    'SCREENSHORT_ERROR'    => __('由于图片跨域原因导致截图失败', 'fluentpress'),
    'SCREENSHORT_SUCCESS'  => __('截图成功', 'fluentpress'),

    // music
    'MUSIC_NOTICE'           => __('播放通知', 'fluentpress'),
    'MUSIC_FAILE'            => __('当前音乐地址无效，自动为您播放下一首', 'fluentpress'),
    'MUSIC_FAILE_END'        => __('当前音乐地址无效', 'fluentpress'),
    'MUSIC_LIST_SUCCESS'     => __('歌单歌曲加载成功', 'fluentpress'),
    'MUSIC_AUTO_PLAY_NOTICE' => __('即将自动播放，点击<a class="stopMusic">停止播放</a>', 'fluentpress'),
    'MUSIC_API'              => apply_filters('hf_music_api_url', admin_url('admin-ajax.php?action=fp-meting-api&server=:server&type=:type&id=:id&auth=:auth&r=:r')),
    'MUSIC_API_PARSE'        => apply_filters('hf_music_api_parse_url', admin_url('admin-ajax.php?action=fp-meting-api&do=parse')),

    // tag
    'EDIT'               => __('编辑', 'fluentpress'),
    'DELETE'             => __('删除', 'fluentpress'),
    'OPERATION_CONFIRMED' => __('确认', 'fluentpress'),
    'OPERATION_CANCELED'  => __('取消', 'fluentpress'),
    'TAG_EDIT_TITLE'     => __('编辑提示', 'fluentpress'),
    'TAG_EDIT_DESC'      => __('请输入修改后的标签名称（如果输入标签名称已存在，则会合并这两个标签）：', 'fluentpress'),
    'TAG_DELETE_TITLE'   => __('删除提示', 'fluentpress'),
    'TAG_DELETE_DESC'    => __('确认要删除该标签吗，删除该标签的同时会删除与该标签绑定的评论列表', 'fluentpress'),

    // option
    'TOC_TITLE'                   => __('文章目录', 'fluentpress'),
    'HEADER_FIX'                  => __('固定头部', 'fluentpress'),
    'ASIDE_FIX'                   => __('固定导航', 'fluentpress'),
    'ASIDE_FOLDED'                => __('折叠导航', 'fluentpress'),
    'ASIDE_DOCK'                  => __('置顶导航', 'fluentpress'),
    'CONTAINER_BOX'               => __('盒子模型', 'fluentpress'),
    'DARK_MODE'                   => __('深色模式', 'fluentpress'),
    'DARK_MODE_AUTO'              => __('深色模式（自动）', 'fluentpress'),
    'DARK_MODE_FIXED'             => __('深色模式（固定）', 'fluentpress'),
    'EDITOR_CHOICE'               => HF_PostContent::getPostParseWay(),
    'NO_LINK_ICO'                 => HF_Utils::getExpertValue('no_link_ico', false),
    'NO_SHOW_RIGHT_SIDE_IN_POST'  => in_array('no-others', HF_Utils::checkArray(mget('sidebarSetting')), true),
    'LAZY_LOAD'                   => in_array('lazyload', $hf_features, true),
    'PAGE_ANIMATE'                => in_array('isPageAnimate', $hf_features, true),
    'THEME_COLOR'                 => (trim((string) mget('themetypeEdit')) !== '') ? 14 : mget('themetype', '7'),
    'THEME_COLOR_EDIT'            => mget('themetypeEdit', ''),
    'THEME_HEADER_FIX'            => mget('indexsetup__header-fix'),
    'THEME_ASIDE_FIX'             => mget('indexsetup__aside-fix'),
    'THEME_ASIDE_FOLDED'          => mget('indexsetup__aside-folded'),
    'THEME_ASIDE_DOCK'            => mget('indexsetup__aside-dock'),
    'THEME_CONTAINER_BOX'         => mget('indexsetup__container-box'),
    'THEME_HIGHLIGHT_CODE'        => in_array('hightlightcode', $hf_features, true),
    'THEME_TOC'                   => in_array('tocThree', $hf_features, true),
    'THEME_DARK_MODE'             => $hf_dark_setting,
    'THEME_DARK_MODE_VALUE'       => mget('dark_setting', 'light'),
    'SHOW_SETTING_BUTTON'         => in_array('showSettingsButton', $hf_features, true) || $hf_dark_setting === 'auto',
    'THEME_DARK_HOUR'             => mget('darkTime', '18'),
    'THEME_LIGHT_HOUR'            => mget('dayTime', '6'),
    'THUMB_STYLE'                 => mget('thumbArrangeStyle', 'normal'),
    'AUTO_READ_MODE'              => in_array('autoReadMode', $hf_features, true),
    'SMOOTH_SCROLL'               => in_array('smoothscroll', $hf_features, true),
    'SHOW_LYRIC'                  => HF_Utils::getExpertValue('global_player_lyric', false),
    'AUTO_SHOW_LYRIC'             => HF_Utils::getExpertValue('auto_global_player_lyric', true),
    'CODE_STYLE_LIGHT'            => HF_Utils::getExpertValue('light_codeStyle', mget('codeStyle', 'mac_light')),
    'CODE_STYLE_DARK'             => HF_Utils::getExpertValue('dark_codeStyle', mget('dark_codeStyle', 'mac_dark')),
    'OFF_SCROLL_HEIGHT'           => (!mget('indexsetup__header-fix') ? 0 : ((mget('indexsetup__aside-dock') && mget('indexsetup__aside-fix')) ? 115 : 55)),
    'SHOW_IMAGE_ALT'              => HF_Utils::getExpertValue('alt_show', true),
    'USER_LOGIN'                  => is_user_logged_in(),
    'POST_SPEECH'                 => HF_Utils::getExpertValue('post_speech', true),
    'POST_MATHJAX'                => HF_Utils::getMathjaxOption(''),
    'IS_TRANSPARENT'              => mget('indexsetup__opacityMode'),
    'LOADING_IMG'                 => in_array('lazyload', $hf_features, true) ? HF_Utils::getExpertValue('loading_img', HF_THEME_URL . 'assets/img/loading.svg') : '',
    'PLUGIN_READY'                => HF_Theme::isPluginActive(),
    'FIRST_SCREEN_ANIMATE'        => HF_Utils::getExpertValue('first_screen_animate'),
    'RENDER_LANG'                 => get_locale(),
    'CLOSE_LEFT_RESIZE'           => HF_Utils::getExpertValue('close_left_resize'),
    'CLOSE_RIGHT_RESIZE'          => HF_Utils::getExpertValue('close_right_resize'),
    'CALENDAR_GITHUB'             => HF_Utils::getExpertValue('calendar_github'),
    'LATEST_POST_TIME'            => HF_Utils::getLatestTimestamp(),
    'LATEST_TIME_COMMENT_TIME'    => HF_Utils::getLatestTimeCommentTimestamp(),
    'LEFT_LOCATION'               => HF_Utils::getExpertValue('left_location', true),
    'TO_TOP_SPEED'                => mget('toTopSpeed', '100'),
    'VDITOR_COMPLETED'            => array('data' => HF_Utils::getPluginOptionValue('vditorCompleted', '')),
    'INPUT_NEW_TAG'               => __('输入结束后加空格创建新标签', 'fluentpress'),
);
?>
<!DOCTYPE HTML>
<?php echo HF_Content::exportHtmlTag(mget('indexsetup')); ?> <?php language_attributes(); ?>>
<head>
    <meta name="viewport" content="width=device-width, initial-scale=1"/>
    <meta charset="<?php bloginfo('charset'); ?>">
    <meta http-equiv="X-UA-Compatible" content="IE=edge, chrome=1">
    <!--默认使用极速内核：针对国内浏览器产商-->
    <meta name="renderer" content="webkit">
    <?php echo HF_Content::exportDNSPrefetch(); ?>
    <script id="hf-local-const-js" type="text/javascript">
        window['LocalConst'] = <?php echo wp_json_encode($hf_local_const); ?>;
    </script>

    <?php wp_head(); ?>

    <style type="text/css">
        <?php echo HF_Content::exportCss($GLOBALS['wp_query']); ?>
    </style>

    <!--网站统计代码-->
    <?php echo HF_Enqueue::developerCode('analysis'); ?>
</head>

<body id="body" <?php body_class('fix-padding skt-loading'); ?>>
