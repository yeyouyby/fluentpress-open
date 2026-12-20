<?php
/**
 * 主题后台配置 schema —— 移植自 原主题 9.2.1 functions_mine.php。
 *
 * 架构照搬原主题：themeConfig($form) 按原分组顺序 addItem/addInput，
 * 选项名、可选值、默认值、标题与说明文案一律沿用原名，供 mget('选项名') 读取。
 * 原表单元素 Text/Textarea/Radio/Checkbox/Select/Title/CustomLabel/EndSymbol
 * 对应本主题 libs/admin 下的 HF_ 元素类；原国际化函数换为 __()。
 *
 * 已移除：许可校验相关内容，以及时光机（cross/say）、bilibili 追番、
 * 项目展示、豆瓣四个已取消页面的专属选项（经全树 grep 核实仅被这些页面使用）。
 *
 * 本文件同时承载单篇文章自定义字段（原 themeFields）的 WordPress 原生 meta box。
 */

if (!defined('ABSPATH')) exit;

/**
 * 主题后台配置
 * @param HF_Form $form
 */
function themeConfig($form)
{
    $form->addItem(new HF_CustomLabel('<div class="hf-panel">'));
    $form->addItem(new HF_Title(__('外观设置', 'fluentpress'), __('配色、导航材质、布局和日夜模式。', 'fluentpress')));

    $indexsetup = new HF_Checkbox('indexsetup',
        array(
            'header-fix' => __('固定头部', 'fluentpress'),
            'aside-fix' => __('固定导航', 'fluentpress'),
            'aside-folded' => __('折叠导航', 'fluentpress'),
            'aside-dock' => __('置顶导航', 'fluentpress'),
            'container-box' => __('盒子模型', 'fluentpress'),
            'show-avatar' => __('折叠左侧边栏头像', 'fluentpress'),
            'NoRandomPic-post' => __('文章页面不显示头图', 'fluentpress'),
            'NoRandomPic-index' => __('首页不显示头图', 'fluentpress'),
            'NoSummary-index' => __('首页文章不显示摘要', 'fluentpress'),
            'notShowRightSideThumb' => __('隐藏侧栏文章缩略图和评论头像', 'fluentpress'),
            'opacityMode' => __('显示自定义背景和材质着色', 'fluentpress'),
            'notShowleftBottomMenu' => __('不显示左侧边栏底部菜单', 'fluentpress'),
            'BigAvatar' => __('大头像置于名称上方', 'fluentpress')
        ),
        array('header-fix', 'aside-fix', 'container-box', 'BigAvatar'),
        __('布局与显示', 'fluentpress'),
        __('置顶导航优先于折叠导航。盒子布局或材质着色允许显示自定义背景。', 'fluentpress')
    );

    $form->addInput($indexsetup->multiMode());

    //首页头图样式选择
    $thumbStyle = new HF_Radio('thumbStyle', array(
        '0' => __('小头图模式', 'fluentpress'),
        '1' => __('大头图模式', 'fluentpress'),
        '3' => __('图片样式', 'fluentpress'),
        '2' => __('大头图和小头图样式交错', 'fluentpress'),
        '4' => __('图片样式和小头图样式交错', 'fluentpress'),
    ), "4", __('首页头图样式选择', 'fluentpress'), __('小头图是很小正方形显示在文章介绍的左侧</br>大头图则是默认的样式</br>交错样式，则根据文章的奇偶顺序交错显示。</br><span style="color: red">不管选择哪种，在文章页面还可以针对特定文章修改其样式</span>', 'fluentpress'));
    $form->addInput($thumbStyle);

    $thumbArrangeStyle = new HF_Radio('thumbArrangeStyle', array(
        'normal' => __('杂志式网格', 'fluentpress'),
        'water_fall' => __('首页瀑布流', 'fluentpress'),
    ), "normal", __('首页头图布局选择', 'fluentpress'), __('（beta 功能）', 'fluentpress'));
    $form->addInput($thumbArrangeStyle);

    $form->addInput(new HF_Palette_Radio(
        'accent_palette', HF_Palette::options(), 'blue', __('主题配色', 'fluentpress'),
        __('配色用于导航选中项、链接和按钮。星夜配色使用靛蓝与淡紫。访客可在网站顶部单独切换。', 'fluentpress')
    ));
    $form->addInput(new HF_Radio(
        'navigation_material', HF_Appearance::materials(), 'mica', __('导航材质', 'fluentpress'),
        __('云母让导航背景更稳定，亚克力保留透光和模糊效果，实色适合需要高可读性的场景。', 'fluentpress')
    ));

    $form->addInput(new HF_Radio(
        'motion_setting', HF_Appearance::motions(), 'auto', __('动效强度', 'fluentpress'),
        __('轻量模式缩短过渡并暂停星空动画。系统启用减弱动效时，页面保持静态。', 'fluentpress')
    ));

    //盒子模型中背景样式选择
    $BGtype = new HF_Radio('BGtype',
        array(
            '0' => __('纯色背景 &emsp;', 'fluentpress'),
            '1' => __('图片背景 &emsp;', 'fluentpress'),
            '2' => __('渐变背景 &emsp;', 'fluentpress')
        ),

        //Default choose
        '0', __('盒子模型/透明模式下的背景样式选择', 'fluentpress'), __('<b style="color: red">如果你没有选中“盒子模型”或者没有开启“透明模式“，该项不会生效。</b>选择背景方式,然后 对应填写下方的 \'<b>背景颜色 / 图片</b>\' 或选择 \'<b>渐变样式</b>\', 这里默认使用纯色背景.', 'fluentpress')
    );
    $form->addInput($BGtype);

    //盒子模型种背景颜色/图片填写
    $bgcolor = new HF_Text('bgcolor', null, '', __('桌面背景颜色或图片', 'fluentpress'),
        __('填入 CSS 色值或完整的 HTTPS 图片地址，并选择对应的背景类型。', 'fluentpress'));
    $form->addInput($bgcolor->validatedWith(array('HF_Appearance', 'isBackground')));
    $mobile = new HF_Text('bgcolor_mobile', null, '', __('手机背景颜色或图片', 'fluentpress'),
        __('留空时使用桌面背景。', 'fluentpress'));
    $form->addInput($mobile->validatedWith(array('HF_Appearance', 'isBackground')));

    //盒子模型中渐变样式选择
    $GradientType = new HF_Radio('GradientType',
        array(
            '0' => __('1. Aerinite &emsp;', 'fluentpress'),
            '1' => __('2. Ethereal &emsp;', 'fluentpress'),
            '2' => __('3. Patrichor <br />', 'fluentpress'),
            '3' => __('4. Komorebi &emsp;', 'fluentpress'),
            '4' => __('5. Crepuscular &emsp;', 'fluentpress'),
            '5' => __('6. Autumn <br />', 'fluentpress'),
            '6' => __('7. Shore &emsp;', 'fluentpress'),
            '7' => __('8. Horizon &emsp;', 'fluentpress'),
            '8' => __('9. Green Beach <br />', 'fluentpress'),
            '9' => __('10. Virgin <br />', 'fluentpress'),
        ),

        '3', __('渐变样式', 'fluentpress'), __('<b>如果你没有选中“盒子模型”或者没有开启“透明模式“，请忽略该项。</b><br />如果选择渐变背景, 在这里选择想要的渐变样式.', 'fluentpress')
    );
    $form->addInput($GradientType);

    $tint = new HF_Text('opcityColor', null, '', __('材质着色', 'fluentpress'),
        __('开启材质着色后生效。支持十六进制颜色，或带透明度的 rgba 色值。', 'fluentpress'));
    $form->addInput($tint->validatedWith(array('HF_Appearance', 'isColor')));
    $toolbarColor = new HF_Text('ChromeThemeColor', null, '', __('浏览器地址栏颜色', 'fluentpress'),
        __('可填十六进制颜色。留空时跟随网页的浅色或深色外观。', 'fluentpress'));
    $form->addInput($toolbarColor->validatedWith(static function ($value): bool {
        return $value === '' || sanitize_hex_color($value) !== null;
    }));

    $form->addInput(new HF_Radio('dark_setting', HF_Appearance::modes(), 'auto', __('日夜模式', 'fluentpress'),
        __('这是网站默认值。定时切换使用 WordPress 设置中的站点时区。', 'fluentpress')));
    $validateHour = static function ($value): bool {
        return is_string($value) && preg_match('/^(?:[01]?\d|2[0-3])$/D', $value) === 1;
    };
    $night = new HF_Text('darkTime', null, '18', __('切换深色的小时', 'fluentpress'), __('填写 0 至 23。', 'fluentpress'));
    $day = new HF_Text('dayTime', null, '6', __('切换浅色的小时', 'fluentpress'), __('仅在按时间切换时使用。', 'fluentpress'));
    $form->addInput($night->validatedWith($validateHour));
    $form->addInput($day->validatedWith($validateHour));

    $form->addInput(new HF_Select('dark_codeStyle', HF_Appearance::codeOptions(), 'mac_dark', __('深色模式代码配色', 'fluentpress'),
        __('应用到文章里的代码块。', 'fluentpress')));
    $form->addInput(new HF_Select('codeStyle', HF_Appearance::codeOptions(), 'mac_light', __('浅色模式代码配色', 'fluentpress'),
        __('应用到文章里的代码块。', 'fluentpress')));
    $font = new HF_Text('postFontSize', null, '', __('文章正文字号', 'fluentpress'),
        __('填写 12 至 30，单位为像素。留空时随屏幕尺寸调整。', 'fluentpress'));
    $form->addInput($font->validatedWith(static function ($value): bool {
        return $value === '' || (ctype_digit($value) && (int) $value >= 12 && (int) $value <= 30);
    }));

    //标题2：个人信息

    $form->addItem(new HF_CustomLabel('</div></section>'));
    $form->addItem(new HF_Title(__('初级设置', 'fluentpress'), __('首页名称、首页标题后缀、博主的名称、博主的介绍、首页一行文字介绍、favicon地址、头像图片地址、博客公告消息', 'fluentpress')));

    //首页名称
    // 默认值留空：headnav 用 get_bloginfo('name') 回落，改站点名即跟着变。
    // 原主题此处把标签文本当成了默认值，顶栏会一直显示「博客名称」占位串。
    $IndexName = new HF_Text('IndexName', NULL, NULL, __('首页名称', 'fluentpress'), __('首页显示的名称，不是标题，显示在顶部导航栏的左侧。留空则自动使用站点标题。标题需要在<code>后台设置——基本设置</code>里修改，博客标题会显示在首页的头像的右侧', 'fluentpress'));
    $form->addInput($IndexName);
    $indexNameIcon = new HF_Text('indexNameIcon', NULL, '', __('顶栏品牌图标', 'fluentpress'), __('填写 FluentPress 自带图标名称，例如 home、book 或 globe。留空优先使用 WordPress 站点图标。', 'fluentpress'));
    $form->addInput($indexNameIcon);
    //博客logo
    $logo = new HF_Text('logo', NULL, NULL, __('日间品牌标志', 'fluentpress'), __('可填写图像地址，或简洁的 img、span、内联 SVG。未设置时显示品牌图标与站点名称。', 'fluentpress'));
    $form->addInput($logo->raw());

    $dark_logo = new HF_Text('dark_logo', NULL, NULL, __('深色品牌标志', 'fluentpress'), __('可填写适合深色背景的图像地址或标志 HTML。留空沿用日间标志。', 'fluentpress'));
    $form->addInput($dark_logo->raw());

    //博客标题后缀
    $titleintro = new HF_Text('titleintro', NULL, NULL, __('博客标题后缀', 'fluentpress'), __('你的博客标题栏博客名称后面的副标题，如果为空，则不显示副标题</br></br>', 'fluentpress'));
    $form->addInput($titleintro);
    //博主名称：aside.php中会调用
    $BlogName = new HF_Text('BlogName', NULL, NULL, __('博主的名称', 'fluentpress'), __('输入你的名称，左侧边栏头像下面会输出该名称', 'fluentpress'));
    $form->addInput($BlogName);
    //博主职业
    $BlogJob = new HF_Text('BlogJob', NULL, NULL, __('博主的介绍', 'fluentpress'), __('输入你的简介，在侧边栏的名称下面显示', 'fluentpress'));
    $form->addInput($BlogJob);
    //首页文字：将会在首页博客名称下面和404.php页面调用此字段
    $Indexwords = new HF_Text('Indexwords', NULL, '', __('首页一行文字介绍', 'fluentpress'), __('留空沿用 WordPress 的站点副标题。', 'fluentpress'));
    $form->addInput($Indexwords);
    $form->addInput(new HF_Radio('home_quote_rotation', array(
        'local' => __('本地诗句', 'fluentpress'),
        '1' => __('在线一言 · Hitokoto', 'fluentpress'),
        'poetry' => __('今日诗词 · 随机古诗', 'fluentpress'),
        'mixed' => __('在线一言与随机古诗混合', 'fluentpress'),
        'custom' => __('自定义句库', 'fluentpress'),
        '0' => __('关闭', 'fluentpress'),
    ), 'local', __('首页一言轮换', 'fluentpress'),
        __('在线来源由服务器定时缓存，首次获取前或获取失败时使用已有缓存和本地诗句。切换来源不会混用旧来源缓存。', 'fluentpress')));
    $form->addInput((new HF_Textarea('home_quote_lines', null, '', __('自定义一言', 'fluentpress'),
        __('每行写一条，可用竖线分隔出处，例如“行到水穷处，坐看云起时。| 王维”。自定义模式显示前 8 条不同的句子，不请求外部接口。', 'fluentpress')))->rows(5));
    //favicon图标
    $favicon = new HF_Text('favicon', NULL, NULL, __('浏览器标签图标', 'fluentpress'), __('填写 HTTP(S) 图标地址。留空使用 WordPress 站点图标。', 'fluentpress'));
    $form->addInput($favicon->validatedWith(array('HF_Utils', 'validAssetUrl')));
    //博主头像：在本主题中首页index.php 和左侧边栏中将会调用此头像
    $BlogPic = new HF_Text('BlogPic', NULL, NULL, __('头像图片地址', 'fluentpress'), __('logo头像地址，尺寸在200X200左右即可,会在首页的 <code>左侧边栏中</code> 显示。', 'fluentpress'));
    $form->addInput($BlogPic->validatedWith(array('HF_Utils', 'validAssetUrl')));

    $form->addInput((new HF_Text('loginBackground', null, '', __('登录页背景', 'fluentpress'),
        __('从媒体库选择一张图片，或填写图片附件 ID。留空使用头图目录。', 'fluentpress')))
        ->validatedWith(static function ($value) {
            return HF_IndexContent::validImageIds($value, 1);
        }));
    $form->addInput((new HF_Text('coverDirectory', null, HF_Media_Folders::COVERS,
        __('头图目录', 'fluentpress'), __('填写主题内 assets/ 下的相对目录。读取前 8 张 WebP、JPEG、PNG 或 AVIF，-small 和 -thumb 作为缩略图。优先使用子主题同名目录，更新前请备份。', 'fluentpress')))
        ->validatedWith(array('HF_Media_Folders', 'validPath')));
    $form->addInput(new HF_Radio('coverSource', array(
        'auto' => __('有媒体库选图时优先，否则读目录', 'fluentpress'),
        'folder' => __('只读头图目录', 'fluentpress'),
    ), 'auto', __('首页头图来源', 'fluentpress')));
    $form->addInput((new HF_Text('homeCoverImages', null, '', __('首页轮换头图', 'fluentpress'),
        __('从媒体库选择最多 8 张横图，或按展示顺序输入图片附件 ID，以逗号分隔。留空使用头图目录。', 'fluentpress')))
        ->validatedWith(array('HF_IndexContent', 'validImageIds')));

    //博客公告消息
    $blogNotice = new HF_Textarea('blogNotice', NULL, NULL, __('博客公告消息', 'fluentpress'), __('在首页文章列表上方显示可关闭的公告，可用链接与基础格式。', 'fluentpress'));
    $form->addInput($blogNotice->rows(4)->raw());
    //博客开始时间
    $startTime = new HF_Text('startTime', NULL, NULL, __('博客开始日期', 'fluentpress'), __('填写 YYYY-MM-DD。留空时从最早发布的文章计算，在右栏博客信息显示运行时间。', 'fluentpress'));
    $form->addInput($startTime->validatedWith(static function ($value): bool {
        return $value === '' || (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', (string) $value, $date)
            && checkdate((int) $date[2], (int) $date[3], (int) $date[1]));
    }));
    //点击头像的链接地址
    $clickAvatarLink = new HF_Text('clickAvatarLink', NULL, NULL, __('点击站点头像时打开', 'fluentpress'), __('填写 HTTP(S) 地址，留空返回首页。', 'fluentpress'));
    $form->addInput($clickAvatarLink->validatedWith(array('HF_Utils', 'validAssetUrl')));

    //标题三：高级选项

    $form->addItem(new HF_CustomLabel('</div></section>'));
    $form->addItem(new HF_Title(__('高级设置', 'fluentpress'), __('支付宝二维码、微信二维码、摘要字数配置、左侧边栏导航配置、顶部导航按钮、备案信息和首页轮播图', 'fluentpress')));

    //大图版式头图下自定义摘要
    $numberOfBigPic = new HF_Text('numberOfBigPic', NULL, '80', __('大图版式头图下自定义摘要字数', 'fluentpress'), __('默认80字（推荐）', 'fluentpress'));
    $form->addInput($numberOfBigPic);
    //小图版式头图下自定义摘要
    $numberOfSmallPic = new HF_Text('numberOfSmallPic', NULL, '55', __('小图版式头图下自定义摘要字数', 'fluentpress'), __('默认55字（推荐小于80字）', 'fluentpress'));
    $form->addInput($numberOfSmallPic);
    //无头图下自定义摘要
    $numberOfNonePic = new HF_Text('numberOfNonePic', NULL, '80', __('无头图下自定义摘要字数', 'fluentpress'), __('默认80字（推荐小于200字）', 'fluentpress'));
    $form->addInput($numberOfNonePic);
    //无头图有徽标下自定义摘要
    $numberOfNonePicWithIcon = new HF_Text('numberOfNonePicWithIcon', NULL, '80', __('无头图有徽标样式下自定义摘要字数', 'fluentpress'), __('默认80字（推荐小于200字）', 'fluentpress'));
    $form->addInput($numberOfNonePicWithIcon);
    //支付宝二维码
    $AlipayPic = new HF_Text('AlipayPic', NULL, '', __('支付宝赞赏二维码', 'fluentpress'), __('填写自己的二维码图片地址。留空隐藏该渠道。', 'fluentpress'));
    $form->addInput($AlipayPic->validatedWith(array('HF_Utils', 'validAssetUrl')));
    //微信二维码
    $WechatPic = new HF_Text('WechatPic', NULL, '', __('微信赞赏二维码', 'fluentpress'), __('填写自己的二维码图片地址。留空隐藏该渠道。', 'fluentpress'));
    $form->addInput($WechatPic->validatedWith(array('HF_Utils', 'validAssetUrl')));
    $payTips = new HF_Text("payTips", NULL, __('如果觉得我的文章对你有用，请随意赞赏', 'fluentpress'), __('文章页面打赏/赞赏默认提示文字', 'fluentpress'), __('默认为“如果觉得我的文章对你有用，请随意赞赏”', 'fluentpress'));
    $form->addInput($payTips);
    //左侧边栏导航自定义
    $asideItems = new HF_Textarea('asideItems', NULL, NULL, __('左侧边栏导航', 'fluentpress'), __('使用 JSON 数组，例如 [{"name":"关于","link":"/about/"}]。分配了 WordPress 左侧主菜单时优先使用该菜单。', 'fluentpress'));
    $form->addInput($asideItems->rows(6)->raw()->validatedWith(array('HF_Content', 'validItemList')));
    //顶部导航按钮自定义
    $headerItems = new HF_Textarea('headerItems', NULL, '', __('顶部导航按钮', 'fluentpress'), __('使用 JSON 数组。每项填写 name 和 link，可选 class 与 target。', 'fluentpress'));
    $form->addInput($headerItems->rows(6)->raw()->validatedWith(array('HF_Content', 'validItemList')));
    $bottomItems = new HF_Textarea('bottomItems', NULL, '
  {"name":"comment_rss"},
  {"name":"post_rss"},
  {"name":"admin"}
', __('左侧边栏底部菜单配置', 'fluentpress'), __('<span style="color:red;">如果不明白此项，请清空该项</span>', 'fluentpress'));
    $form->addInput($bottomItems->rows(6)->raw()->validatedWith(array('HF_Content', 'validItemList')));
    $icpNumber = new HF_Text('icpNumber', null, '', __('ICP 备案号', 'fluentpress'), __('填写本站的完整 ICP 备案号。填写后在页脚链接到工信部备案查询系统，留空隐藏。', 'fluentpress'));
    $form->addInput($icpNumber);
    $icpPolice = new HF_Text('icpPolice', null, '', __('公安备案号（可选）', 'fluentpress'), __('填写本站的公安联网备案号。填写后在页脚显示，留空隐藏。', 'fluentpress'));
    $form->addInput($icpPolice);
    //轮播图
    $wheel = new HF_Textarea('wheel', NULL, '', __('首页轮播图', 'fluentpress'), __('使用 JSON 数组，例如 [{"title":"精选","cover":"https://example.com/cover.png","link":"/article/"}]。cover 必填，title、desc 和 link 可选。留空隐藏轮播。', 'fluentpress'));
    $form->addInput($wheel->rows(6)->raw()->validatedWith(array('HF_Content', 'validWheelItems')));

    // 评论与互动
    $form->addItem(new HF_CustomLabel('</div></section>'));
    $form->addItem(new HF_Title(__('评论设置', 'fluentpress'), __('选择评论来源，并调整 WordPress 评论表单。', 'fluentpress')));

    $modes = array(
        '0' => __('WordPress 原生评论', 'fluentpress'),
        '2' => __('第三方评论模板', 'fluentpress'),
        '3' => __('关闭评论', 'fluentpress'),
    );
    if ((string) mget('commentChoice') === '1') {
        $modes['1'] = __('畅言（旧版，评论已关闭）', 'fluentpress');
    }
    $form->addInput(new HF_Radio('commentChoice', $modes, '0', __('评论系统', 'fluentpress'),
        __('第三方模式读取子主题或主题的 component/third_party_comments.php。模板缺失或选用已停用的畅言时，隐藏评论并关闭原生提交。', 'fluentpress')));
    $form->addInput(new HF_Radio('commentPosition', array(
        'top' => __('评论列表上方', 'fluentpress'),
        'bottom' => __('评论列表下方', 'fluentpress'),
    ), 'bottom', __('评论框位置', 'fluentpress')));
    $form->addInput(new HF_Text('commentTips', null, __('浏览器会保存您选择保留的评论信息。', 'fluentpress'),
        __('评论提示文字', 'fluentpress'), __('在评论表单上方显示。', 'fluentpress')));
    $form->addInput(new HF_Text('commentBackground', null, '', __('评论框背景图片', 'fluentpress'),
        __('填写图片 URL。留空使用配色的默认背景。', 'fluentpress')));
    $form->addInput(new HF_Text('defaultAvator', null, '', __('评论默认头像', 'fluentpress'),
        __('在头像服务找不到自定义头像时使用。留空使用 WordPress 的默认头像。', 'fluentpress')));

    // 主题增强
    $form->addItem(new HF_CustomLabel('</div></section>'));
    $form->addItem(new HF_Title(__('主题增强功能', 'fluentpress'), __('配置媒体、文章工具和页面动效。', 'fluentpress')));

    $features = array(
        'musicplayer' => __('显示全局音乐播放器', 'fluentpress'),
        'starfield' => __('显示动态星空背景', 'fluentpress'),
        'payforauthorinpost' => __('文章页面显示打赏', 'fluentpress'),
        'payforauthorinpage' => __('独立页面显示打赏', 'fluentpress'),
        'smoothscroll' => __('平滑返回顶部', 'fluentpress'),
        'ajaxComment' => __('评论提交后就地更新', 'fluentpress'),
        'tocThree' => __('按正文标题生成目录', 'fluentpress'),
        'FixedImageSize' => __('大头图按 8:3 裁切显示', 'fluentpress'),
        'hideLogin' => __('隐藏主题导航中的登录与注册入口', 'fluentpress'),
        'hightlightcode' => __('着色代码中的关键字、字符串、数字与注释', 'fluentpress'),
        'mathJax' => __('渲染数学公式（本地 KaTeX）', 'fluentpress'),
        'showSettingsButton' => __('显示侧边栏外观工具', 'fluentpress'),
        'hitokoto' => __('关闭轮换时，在首页标题下显示单条一言', 'fluentpress'),
        'isPageAnimate' => __('文章与页面入场动效', 'fluentpress'),
        'isOtherAnimate' => __('首页、归档等页面入场动效', 'fluentpress'),
        'lazyload' => __('正文图片启用浏览器延迟加载', 'fluentpress'),
        'openCategory' => __('导航默认展开分类', 'fluentpress'),
        'autoReadMode' => __('打开文章或普通页面时进入阅读模式', 'fluentpress'),
        'no-share' => __('隐藏 QQ 空间与微博分享入口', 'fluentpress'),
    );
    $form->addInput(new HF_Checkbox('featuresetup', $features,
        array('starfield', 'smoothscroll', 'tocThree', 'ajaxComment', 'FixedImageSize', 'hightlightcode'),
        __('增强功能开关', 'fluentpress'), __('原生评论提交始终可用，就地更新和私密评论需要 FluentPress Core。过往 PJAX、截图、礼花和内置英文字体没有运行组件，旧值会保留。', 'fluentpress')));

    $form->addInput(new HF_Checkbox('markdownExtend', array(
        'scode' => __('使用提示框标记', 'fluentpress'),
        'pinyin' => __('解析拼音注音标记', 'fluentpress'),
    ), array('scode', 'pinyin'), __('正文标记扩展', 'fluentpress'),
        __('提示框示例 <code>!&gt; 文字</code>。拼音示例 <code>{{注音 : zhù yīn}}</code>。', 'fluentpress')));

    $form->addInput(new HF_Radio('RandomPicChoice', array(
        '0' => __('仅使用主题随机图池', 'fluentpress'),
        '1' => __('指定头图、特色图片、附件和正文首图', 'fluentpress'),
        '2' => __('优先使用文章图片，缺少图片时使用随机图', 'fluentpress'),
        '3' => __('优先使用指定头图，缺少时使用随机图', 'fluentpress'),
        '4' => __('只使用文章指定的头图', 'fluentpress'),
    ), '2', __('头图来源', 'fluentpress'),
        __('仅在列表或文章允许显示头图时生效。允许使用随机图的模式下，图池为空时使用内置图集。', 'fluentpress')));
    $form->addInput(new HF_Radio('hotPostOrderType', array(
        'commentsNum' => __('按评论数', 'fluentpress'),
        'views' => __('按浏览量', 'fluentpress'),
    ), 'commentsNum', __('热门文章排序', 'fluentpress')));
    $form->addInput(new HF_Checkbox('playerSetting', array(
        'randomPlay' => __('以随机模式开始', 'fluentpress'),
    ), array(), __('全局播放器行为', 'fluentpress'), __('打开页面时播放器会保持暂停，读者点击播放后才开始。', 'fluentpress')));
    $form->addInput((new HF_Text('musicDirectory', null, HF_Media_Folders::MUSIC,
        __('音乐目录', 'fluentpress'), __('启用全局音乐播放器后读取此主题目录中的 MP3、M4A、OGG、Opus、FLAC、WAV，支持同名歌词与封面。文件名可用“歌手 - 曲名”。仅填写 assets/ 下公开目录，更新前请备份。', 'fluentpress')))
        ->validatedWith(array('HF_Media_Folders', 'validPath')));
    $form->addInput(new HF_Radio('musicSource', array(
        'auto' => __('有手填歌单时优先，否则读目录', 'fluentpress'),
        'folder' => __('只读音乐目录', 'fluentpress'),
        'both' => __('目录与手填歌单合并', 'fluentpress'),
        'manual' => __('只读手填歌单', 'fluentpress'),
        'netease' => __('仅网易云音乐', 'fluentpress'),
        'tencent' => __('仅 QQ 音乐', 'fluentpress'),
        'local' => __('仅直链与本地 JSON 歌单', 'fluentpress'),
    ), 'auto', __('全局音乐来源', 'fluentpress'), __('限定平台时仅筛选下方手填歌单，保留其他配置，不影响文章内播放器。直链也可能指向外部网站。', 'fluentpress')));
    $form->addInput((new HF_Textarea('musicUrl', null, '',
        __('全局播放器歌单', 'fluentpress'), __('勾选“显示全局音乐播放器”后，每行填写一个网易云或 QQ 音乐歌单链接，或本地音频 JSON。未找到曲目时隐藏播放器。云解析需要 FluentPress Core。', 'fluentpress')))->rows(6)->raw());
    $form->addItem(new HF_CustomLabel('<p class="hf-field__desc">' . esc_html__('站内文章支持无刷新跳转。站点与后台语言由 WordPress 管理，主题内置文案以简体中文为主。', 'fluentpress') . '</p>'));

    //标题七：速度优化

    $form->addItem(new HF_CustomLabel('</div></section>'));
    $form->addItem(new HF_Title(__('速度优化', 'fluentpress'), __('主题资源镜像、站内图片处理、DNS 预读取和头像镜像', 'fluentpress')));

    $form->addInput(new HF_Select('assetSource', array(
        'primary' => __('主镜像，未配置时使用本站', 'fluentpress'),
        'secondary' => __('备用镜像，未配置时使用本站', 'fluentpress'),
        'local' => __('仅使用本站', 'fluentpress'),
    ), 'primary', __('主题静态资源 CDN', 'fluentpress'), __('切换主题 CSS 和 JavaScript 的资源目录。只有具备未过滤 HTML 权限的管理员可以更改，切换不会清空已存地址。', 'fluentpress')));
    $LocalResourceSrc = new HF_Text('LocalResourceSrc', NULL, NULL, __('主题静态资源镜像', 'fluentpress'),
        __('将完整 assets 目录上传到可信 CDN，填写其目录地址。旧设置需要有权发布未过滤 HTML 的管理员重新保存一次才会启用。留空使用本站资源。', 'fluentpress'));
    $form->addInput($LocalResourceSrc->validatedWith(array('HF_Utils', 'validStaticSource')));

    $form->addInput((new HF_Text('secondaryResourceSrc', null, '', __('备用主题资源镜像', 'fluentpress'),
        __('手动切换至备用镜像时生效，请先同步当前版本的完整 assets 目录。HTTPS 站点请使用 HTTPS 镜像。', 'fluentpress')))
        ->validatedWith(array('HF_Utils', 'validStaticSource')));

    //镜像存储
    $form->addInput(new HF_Select('imageMirrorSource', array(
        'auto' => __('使用首条有效镜像', 'fluentpress'),
        'local' => __('不改写站内图片地址', 'fluentpress'),
        'UPYUN' => __('又拍云', 'fluentpress'),
        'QINIU' => __('七牛云', 'fluentpress'),
        'ALIOSS' => __('阿里云 OSS', 'fluentpress'),
        'QCLOUD' => __('腾讯云', 'fluentpress'),
    ), 'auto', __('站内图片 CDN', 'fluentpress'), __('指定平台后使用下方首条同类型配置，未匹配时使用原图地址。', 'fluentpress')));
    $cdnAddress = new HF_Textarea('cdn_add', NULL, NULL, __('站内图片镜像', 'fluentpress'), __('每行填写一个镜像 HTTP(S) 地址，按需在后面写 | UPYUN、| QINIU、| ALIOSS 或 | QCLOUD。', 'fluentpress'));
    $form->addInput($cdnAddress->rows(3)->validatedWith(array('HF_Utils', 'validImageMirrors')));

    $cloudOptions = new HF_Checkbox("cloudOptions", array(
        0 => __('为博客中的图片自动转换合适的大小和格式，并自动对图片进行无损压缩', 'fluentpress')
    ), array(), __('云存储选项', 'fluentpress'), __('<span style="color: red">使用该项配置前，需要先配置 <code>本地图片云存储(镜像)加速</code> </span></br>*
我们使用的图片大小尺寸很多时候是大于所需要的尺寸（div的尺寸），造成图片加载缓慢，启动第一项配置会自动使用云存储服务商提供的图片处理对图片进行处理，以便加载更小的体积。', 'fluentpress'));
    $form->addInput($cloudOptions);

    //文章图片自定义大小
    $imagePostSuffix = new HF_Text("imagePostSuffix", null, "", __('云存储文章图片处理后缀', 'fluentpress'), __('<p style="color: red">使用该项配置前，需要先配置 <code>本地图片云存储(镜像)加速</code> </p> <strong style="color: red"> 不明白该项是什么，请务必清空！！该项仅对文章中的图片生效</strong> <p>如果你的使用了镜像存储的话，一般服务商都支持对图片进行大小、质量的处理。比如又拍云对图片的宽度缩小的参数是 <code>/fw/width</code>,此时你在该设置框里面填写的就是 <code>/fw/300</code>，其中300是你希望的图片的宽度，支持多个参数组合，如 <code>/fw/300/fh/200</code></p>', 'fluentpress'));
    $form->addInput($imagePostSuffix);

    //dns 预加载
    $dnsPrefetch = new HF_Textarea('dnsPrefetch', NULL, NULL, __('DNS 预读取', 'fluentpress'), __('每行填写一个域名，例如 img.example.com。', 'fluentpress'));
    $form->addInput($dnsPrefetch->rows(3)->validatedWith(array('HF_Utils', 'validDnsPrefetch')));

    //gravatar镜像源
    $form->addInput(new HF_Select('avatarSource', array(
        'auto' => __('沿用头像镜像源地址（默认）', 'fluentpress'),
        'local' => __('仅使用本地图标', 'fluentpress'),
        'gravatar' => __('Gravatar 官方', 'fluentpress'),
        'cravatar' => __('Cravatar 初认', 'fluentpress'),
    ), 'auto', __('Gravatar 头像来源', 'fluentpress'), __('影响主题评论和 WordPress 头像。使用网络服务时会发送邮箱摘要。私密评论及数字 QQ 邮箱保持本地图标。', 'fluentpress')));
    $CDNURL = new HF_Text('CDNURL', null, '', __('头像镜像源地址', 'fluentpress'),
        __('默认模式读取此地址。留空时主题评论使用本地图标，WordPress 头像沿用站点设置。请只填写可信服务的头像目录。', 'fluentpress'));
    $form->addInput($CDNURL->validatedWith(array('HF_Utils', 'validStaticSource')));

    //标题八：开发者设置

    $form->addItem(new HF_CustomLabel('</div></section>'));
    $form->addItem(new HF_Title(__('开发者设置', 'fluentpress'), __('博客底部左侧信息、博客底部右侧信息、自定义css、自定义js、网站统计代码、广告位设置', 'fluentpress')));

    //网站底部左侧信息
    $BottomleftInfo = new HF_Textarea('BottomleftInfo', NULL, NULL, __('博客底部左侧信息', 'fluentpress'), __('这里面填写的是 <code>html代码</code>，位置是博客底部的左边。</br>可以填写<span style="color: red">备案号</span>等一些信息。注意：所有屏幕尺寸下都会显示该内容', 'fluentpress'));
    $form->addInput($BottomleftInfo->rows(6)->raw());
    //网站底部右侧信息
    $BottomInfo = new HF_Textarea('BottomInfo', NULL, NULL, __('博客底部右侧信息', 'fluentpress'), __('这里面填写的是 <code>html代码</code>，位置是博客底部的右边。可以填写备案号等一些信息。</br>注意：屏幕尺寸小于767px，不会显示该内容', 'fluentpress'));
    $form->addInput($BottomInfo->rows(6)->raw());
    //自定义css
    $customCss = new HF_Textarea('customCss', NULL, NULL, __('自定义 CSS', 'fluentpress'), __('这里填写的是css代码，来进行自定义样式，会自动输出到<code>&lt;/head&gt;</code>标签之前', 'fluentpress'));
    $form->addInput($customCss->rows(10)->raw());
    //自定义js
    $customJs = new HF_Textarea('customJs', NULL, NULL, __('自定义 JavaScript', 'fluentpress'), __('这里填写的是JavaScript代码，会自动输出到<code>&lt;/body&gt;</code>标签之前', 'fluentpress'));
    $form->addInput($customJs->rows(10)->raw());
    //自定义HTML
    $analysis = new HF_Textarea('analysis', NULL, NULL, __('自定义输出head 头部的HTML代码', 'fluentpress'), __('这里填写的是html代码，会输入到<code>&lt;/head&gt;</code>之前</br> 你可以填写<span style="color: red">网站统计代码</span>等其他信息。</br> <code>网站统计代码</code>推荐google 统计和百度统计，不推荐cnzz（会导致样式错误，如果你会修改样式的话，请忽略该行）', 'fluentpress'));
    $form->addInput($analysis->rows(10)->raw());

    $bottomHtml = new HF_Textarea('bottomHtml', NULL, NULL, __('自定义输出body 尾部的HTML代码', 'fluentpress'), __('这里填写的是html代码，会输入到<code>&lt;/body&gt;</code>之前</br>', 'fluentpress'));
    $form->addInput($bottomHtml->rows(10)->raw());

    //indexCountDown
    $indexCountDown = new HF_Text("indexCountDown", NULL, "", __('首页列表最前方广告位', 'fluentpress'), __('支持HTML代码', 'fluentpress'));
    $form->addInput($indexCountDown->raw());

    $adContentSidebar = new HF_Textarea('adContentSidebar', NULL, NULL, __('全局右侧边栏广告位', 'fluentpress'), __('此处可以填写HTML代码，广告位的位置在右侧的边栏中。', 'fluentpress'));
    $form->addInput($adContentSidebar->rows(10)->raw());
    $adContentPost = new HF_Textarea('adContentPost', NULL, NULL, __('文章页脚广告位', 'fluentpress'), __('此处可以填写HTML代码', 'fluentpress'));
    $form->addInput($adContentPost->rows(10)->raw());
    $adContentPage = new HF_Textarea('adContentPage', NULL, NULL, __('独立页面页脚广告位', 'fluentpress'), __('此处可以填写HTML代码', 'fluentpress'));
    $form->addInput($adContentPage->rows(10)->raw());

    $expertSetting = new HF_Textarea('expert', NULL, NULL, __('高级 JSON 设置', 'fluentpress'), __('JSON 对象，例如 {"show_static":false}。仅对主题已有的配置项生效。', 'fluentpress'));
    $form->addInput($expertSetting->rows(6)->raw()->validatedWith(array('HF_Utils', 'validExpertOptions')));

    //标题九：页面元素显示设置

    $form->addItem(new HF_CustomLabel('</div></section>'));
    $form->addItem(new HF_Title(__('页面元素显示设置', 'fluentpress'), __('更加自由方便的控制主题的某些模块的显示，如需更多需求，请自行修改代码。', 'fluentpress')));

    //左侧边栏
    $asideSetting = new HF_Checkbox('asideSetting',
        array(
            'component' => __('[组成]不显示', 'fluentpress'),
            'pages' => __('[组成]中的[页面]不显示', 'fluentpress'),
            'links' => __('[组成]中的[友链]不显示', 'fluentpress')
        ), array(), __('左侧边栏元素控制', 'fluentpress'), __('控制显示左侧边栏的一些模块', 'fluentpress'));
    $form->addInput($asideSetting);

    $sidebarSetting = new HF_Checkbox('sidebarSetting',
        array(
            'no-index' => __('[右侧边栏整体]在「非文章/页面」中不显示', 'fluentpress'),
            'no-others' => __('[右侧边栏整体]在「文章/页面」不显示', 'fluentpress'),
            'info' => __('[博客信息]不显示', 'fluentpress'),
            'column' => __('[热门、随机、评论]栏目不显示', 'fluentpress')
        ), array(), __('右侧边栏元素控制', 'fluentpress'), __('控制显示右侧边栏的一些模块', 'fluentpress'));
    $form->addInput($sidebarSetting);

    $form->addItem(new HF_CustomLabel('</div></section>'));
    $form->addItem(new HF_EndSymbol(1));
}


/**
 * 单篇文章自定义字段 schema —— 移植自原 themeFields()。
 * 字段名沿用原名，渲染复用同一套 HF_ 元素类。
 *
 * @return HF_Form
 */
function hf_post_fields_schema()
{
    static $form = null;
    if ($form !== null) {
        return $form;
    }

    $form = new HF_Form();

    $thumbChoice = new HF_Select('thumbChoice', array(
        'default' => __('跟随外观设置', 'fluentpress'),
        'yes' => __('首页文章页面均显示头图', 'fluentpress'),
        'yes_only_index' => __(' 仅首页显示头图', 'fluentpress'),
        'yes_only_post' => __(' 仅文章页面显示头图', 'fluentpress'),
        'no' => __('均不显示头图', 'fluentpress')
    ), 'default', __('当前文章是否显示头图', 'fluentpress'), __('跟随全站设置，或分别控制列表和文章正文的头图。', 'fluentpress'));
    $form->addInput($thumbChoice);

    $thumb = new HF_Text('thumb', NULL, "", __('大头图地址', 'fluentpress'), __('输入图片URL，则优先使用该图片作为头图</br>不填此处则按照后台外观设置中的 <code>主题增强功能-博客头图设置</code>顺序显示头图。</br>大头图的尺寸为8：3', 'fluentpress'));
    $form->addInput($thumb);

    $thumbSmall = new HF_Text('thumbSmall', NULL, "", __('小头图地址', 'fluentpress'), __('因为当首页文章显示小头图的时候，文章页面仍然会显示大头图</br>当前文章如果不是小头图样式，你可以忽略该设置项。</br>如果当前文章是小头图你仍然也可以不填，默认会自动大头图的图片至正方形尺寸显示在首页</br>但是为了最佳体验，你可以填一张小图片（正方形尺寸）', 'fluentpress'));
    $form->addInput($thumbSmall);

    $thumbDesc = new HF_Text('thumbDesc', NULL, "", __('头图版权说明', 'fluentpress'), __('在这里你可以填写头图的来源以申明版权©，该说明信息在文章页面的头图右下角显示（如果你选择不显示头图，当然这个选项是无效的）', 'fluentpress'));
    $form->addInput($thumbDesc);

    $thumbStyle = new HF_Select('thumbStyle', array(
        'default' => __('跟随外观设置', 'fluentpress'),
        'large' => __('大版式', 'fluentpress'),
        'small' => __('小版式', 'fluentpress'),
        "picture" => __('图片版式', 'fluentpress')
    ), 'default', __('文章头图样式选择', 'fluentpress'), __('该选项可以单独为该篇文章配置头图样式，以便达到首页多种头图样式交叉的效果', 'fluentpress'));
    $form->addInput($thumbStyle);

    //选择无头图样式
    $noThumbInfoStyle = new HF_Select('noThumbInfoStyle', array(
        'default' => __('无', 'fluentpress'),
        'book' => __('图书', 'fluentpress'),
        'game' => __('游戏', 'fluentpress'),
        'note' => __('笔记', 'fluentpress'),
        'chat' => __('聊天', 'fluentpress'),
        'code' => __('代码', 'fluentpress'),
        'image' => __('图片', 'fluentpress'),
        'web' => __('网页', 'fluentpress'),
        'link' => __('链接', 'fluentpress'),
        'design' => __('设计', 'fluentpress'),
        'lock' => __('上锁', 'fluentpress')
    ), 'default', __('个性化标徽选择', 'fluentpress'), __('在无图文章卡片中显示对应 Fluent 图标。', 'fluentpress'));
    $form->addInput($noThumbInfoStyle);

    $noThumbInfoEmoji = new HF_Text('noThumbInfoEmoji', null, '', __('文章 Emoji 填写', 'fluentpress'), __('该选项仅在<strong style="color: red">首页当前文章不显示头图并且个性化标徽选择选择为「无」</strong>，样式才会有效', 'fluentpress'));
    $form->addInput($noThumbInfoEmoji);

    $outdatedNotice = new HF_Select('outdatedNotice', array(
        'no' => __('关闭', 'fluentpress'),
        'yes' => __('开启', 'fluentpress')
    ), 'no', __('开启文章过时提醒', 'fluentpress'), __('当该文章的最后更新时间距离游客访问时间超过60天，会在文章顶部显示一条“文章可能过时”的提醒</br>默认关闭，你可以在这里开启，仅对该篇文章有效', 'fluentpress'));
    $form->addInput($outdatedNotice);

    $customSummary = new HF_Text("customSummary", null, "", __('手动指定摘要内容', 'fluentpress'), __('默认根据后台配置的摘要字数自动生成摘要</br><strong style="color: red">你可以在这里手动指定摘要</strong>', 'fluentpress'));
    $form->addInput($customSummary);

    $reprint = new HF_Select("reprint", array(
        "standard" => __('允许规范转载', 'fluentpress'),
        "pay" => __('允许付费转载', 'fluentpress'),
        "forbidden" => __('禁止转载', 'fluentpress'),
        "trans" => __('转载自他站', 'fluentpress'),
        "internet" => __('来自互联网', 'fluentpress')
    ), "standard", __('转载规则设置', 'fluentpress'), __('选择不同的转载规则会在文章末尾显示（手机端不会显示）', 'fluentpress'));
    $form->addInput($reprint);

    $mathjax = new HF_Select("mathjax", array(
        "auto" => __('跟随外观设置', 'fluentpress'),
        "true" => __('开启', 'fluentpress'),
        "false" => __('关闭', 'fluentpress'),
    ), "auto", __('单篇数学公式', 'fluentpress'), __('<strong style="color:red;">该设置仅对该篇文章有效</strong></br>
    默认跟随「外观设置」——「主题增强功能」里面的设置，你可以对单篇文章选择开启和关闭。</br> 如果使用mathjax的文章很少，可以在外观设置中关闭mathjax,只在单篇文章中开启即可。', 'fluentpress'));
    $form->addInput($mathjax);

    $form->addItem(new HF_CustomLabel('<p class="hf-field__desc">' . esc_html__('正文使用 WordPress 渲染。旧 Vditor 选项保留在原文章数据中。', 'fluentpress') . '</p>'));

    return $form;
}

/**
 * 读取单篇文章自定义字段，缺省回落到 schema 默认值。
 *
 * @param int    $post_id
 * @param string $key 原字段名，如 thumbStyle
 * @param mixed  $default
 * @return mixed
 */
function hf_post_meta($post_id, $key, $default = null)
{
    $post_id = (int) $post_id;
    if ($post_id <= 0) {
        return $default;
    }

    $value = get_post_meta($post_id, $key, true);
    if ($value !== '' && $value !== null) {
        return $value;
    }

    $defaults = hf_post_fields_schema()->defaults();
    if (array_key_exists($key, $defaults) && $defaults[$key] !== null && $defaults[$key] !== '') {
        return $defaults[$key];
    }

    return $default;
}

/** 注册 meta box 到文章与独立页面 */
function hf_post_fields_add_meta_boxes()
{
    foreach (array('post', 'page') as $screen) {
        add_meta_box(
            'hf-post-fields',
            __('FluentPress 文章选项', 'fluentpress'),
            'hf_post_fields_render',
            $screen,
            'normal',
            'high'
        );
    }
}
add_action('add_meta_boxes', 'hf_post_fields_add_meta_boxes');

/** meta box 渲染：复用 HF_ 元素类 */
function hf_post_fields_render($post)
{
    $form = hf_post_fields_schema();
    $current = array();
    foreach ($form->elements() as $element) {
        $value = get_post_meta($post->ID, $element->name, true);
        if (is_scalar($value) && ($value !== '' || metadata_exists('post', $post->ID, $element->name))) {
            $current[$element->name] = $value;
        }
    }

    wp_nonce_field('hf_post_fields', 'hf_post_fields_nonce');
    echo '<div class="hf-settings hf-post-fields">';
    $form->render($current);
    echo '</div>';
}

/** 保存：nonce + 权限 + 排除 autosave/revision */
function hf_post_fields_save($post_id, $post)
{
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
        return;
    }
    if (wp_is_post_revision($post_id) || wp_is_post_autosave($post_id)) {
        return;
    }
    if (!isset($_POST['hf_post_fields_nonce']) || !is_string($_POST['hf_post_fields_nonce'])) {
        return;
    }
    $nonce = sanitize_text_field(wp_unslash($_POST['hf_post_fields_nonce']));
    if (!wp_verify_nonce($nonce, 'hf_post_fields')) {
        return;
    }
    if (!current_user_can('edit_post', $post_id)) {
        return;
    }
    if (!in_array($post->post_type, array('post', 'page'), true)) {
        return;
    }

    $form = hf_post_fields_schema();
    $submitted = isset($_POST['hf']) && is_array($_POST['hf']) ? wp_unslash($_POST['hf']) : array();
    $invalid = array();
    foreach ($form->sanitizeSubmitted($submitted, $invalid, $form->defaults()) as $key => $value) {
        update_post_meta($post_id, $key, $value);
    }
}
add_action('save_post', 'hf_post_fields_save', 10, 2);

/** 文章编辑页复用外观设置的表单样式 */
function hf_post_fields_enqueue($hook)
{
    if (!in_array($hook, array('post.php', 'post-new.php'), true)) {
        return;
    }
    $base = HF_THEME_URL . 'assets/';
    $dir = HF_THEME_DIR . 'assets/';
    wp_enqueue_style('hf-admin', $base . 'css/admin.css', array(), (string) @filemtime($dir . 'css/admin.css'));
}
add_action('admin_enqueue_scripts', 'hf_post_fields_enqueue');
