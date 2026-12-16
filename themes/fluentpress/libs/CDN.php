<?php
/**
 * CDN.php —— 移植自 原主题 libs/CDN.php。
 *
 * 只保留「资源 CDN 配置」与「占位图」两类能力：
 *   - 公共库 CDN 预设（BOOT / BAIDU / SINA / QINIU / JSDELIVR / CAT / BY / LOCAL）
 *   - 评论系统枚举、调试开关、懒加载占位图
 *   - 主题目录定位
 *
 * 已彻底移除原文件中的授权/许可/联网校验常量（隐藏的 auth 端点、授权哈希、
 * 授权提示文案、时间校验码等），本文件不再包含任何回连或完整性校验逻辑。
 */

if (!defined('ABSPATH')) exit;

class HF_CDN_Config
{
    /** 评论系统枚举，语义与原主题一致 */
    const COMMENT_SYSTEM_ROOT = 0;
    const COMMENT_SYSTEM_CHANGYAN = 1;
    const COMMENT_SYSTEM_OTHERS = 2;
    const COMMENT_SYSTEM_NONE = 3;

    /** 0 = 普通模式（加载 .min. 资源）；1 = 开发模式（加载未压缩资源） */
    const DEVELOPER_DEBUG = 0;

    /** 0 = 只使用第一条镜像存储配置；1 = 允许按索引取用多条配置 */
    const SPECIAL_MODE = 0;

    /** on 开启主题调试信息输出，off 关闭 */
    const FP_DEBUG_DISPLAY = 'off';

    /** 运行环境缺失 mbstring 时的提示文案（非授权相关） */
    const not_support = 'php 缺少 mbstring 模块支持，请安装 mbstring 扩展后重试';

    /** 1x1 不透明占位图 */
    const NORMAL_PLACEHOLDER = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAABS2lUWHRYTUw6Y29tLmFkb2JlLnhtcAAAAAAAPD94cGFja2V0IGJlZ2luPSLvu78iIGlkPSJXNU0wTXBDZWhpSHpyZVN6TlRjemtjOWQiPz4KPHg6eG1wbWV0YSB4bWxuczp4PSJhZG9iZTpuczptZXRhLyIgeDp4bXB0az0iQWRvYmUgWE1QIENvcmUgNS42LWMxMzggNzkuMTU5ODI0LCAyMDE2LzA5LzE0LTAxOjA5OjAxICAgICAgICAiPgogPHJkZjpSREYgeG1sbnM6cmRmPSJodHRwOi8vd3d3LnczLm9yZy8xOTk5LzAyLzIyLXJkZi1zeW50YXgtbnMjIj4KICA8cmRmOkRlc2NyaXB0aW9uIHJkZjphYm91dD0iIi8+CiA8L3JkZjpSREY+CjwveDp4bXBtZXRhPgo8P3hwYWNrZXQgZW5kPSJyIj8+IEmuOgAAAA1JREFUCJljePfx038ACXMD0ZVlJAYAAAAASUVORK5CYII=';

    /** 1x1 全透明占位图 */
    const OPACITY_PLACEHOLDER = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAABS2lUWHRYTUw6Y29tLmFkb2JlLnhtcAAAAAAAPD94cGFja2V0IGJlZ2luPSLvu78iIGlkPSJXNU0wTXBDZWhpSHpyZVN6TlRjemtjOWQiPz4KPHg6eG1wbWV0YSB4bWxuczp4PSJhZG9iZTpuczptZXRhLyIgeDp4bXB0az0iQWRvYmUgWE1QIENvcmUgNS42LWMxMzggNzkuMTU5ODI0LCAyMDE2LzA5LzE0LTAxOjA5OjAxICAgICAgICAiPgogPHJkZjpSREYgeG1sbnM6cmRmPSJodHRwOi8vd3d3LnczLm9yZy8xOTk5LzAyLzIyLXJkZi1zeW50YXgtbnMjIj4KICA8cmRmOkRlc2NyaXB0aW9uIHJkZjphYm91dD0iIi8+CiA8L3JkZjpSREY+CjwveDp4bXBtZXRhPgo8P3hwYWNrZXQgZW5kPSJyIj8+IEmuOgAAAA1JREFUCJljOHz4cAMAB2ACypfyMOEAAAAASUVORK5CYII=';

    const BOOT_CDN = '
{
  "css": {
    "bootstrap": "https://cdn.bootcss.com/bootstrap/3.3.4/css/bootstrap.min.css",
    "mdui": "https://cdn.bootcss.com/mdui/0.4.0/css/mdui.min.css"
  },
  "js": {
    "bootstrap": "https://cdn.bootcss.com/bootstrap/3.3.4/js/bootstrap.min.js",
    "jquery": "https://cdn.bootcss.com/jquery/2.1.4/jquery.min.js",
    "mdui": "https://cdn.bootcss.com/mdui/0.4.0/js/mdui.min.js",
    "mathjax_svg": "https://cdn.bootcdn.net/ajax/libs/mathjax/3.1.2/es5/tex-mml-chtml.min.js",
    "vditor": "https://cdn.jsdelivr.net/npm/vditor@3.9.4",
    "echart": "https://cdn.bootcdn.net/ajax/libs/echarts/4.5.0",
    "highlight": "https://lf3-cdn-tos.bytecdntp.com/cdn/expire-1-M/highlight.js/10.7.3"
  }
}
    ';

    const BAIDU_CDN = '
{
  "css": {
    "bootstrap": "https://apps.bdimg.com/libs/bootstrap/3.3.4/css/bootstrap.min.css",
    "mdui": "https://cdn.jsdelivr.net/npm/mdui@0.4.3/dist/css/mdui.min.css"
  },
  "js": {
    "bootstrap": "https://apps.bdimg.com/libs/bootstrap/3.3.4/js/bootstrap.min.js",
    "jquery": "https://apps.bdimg.com/libs/jquery/2.1.4/jquery.min.js",
    "mdui": "https://cdn.jsdelivr.net/npm/mdui@0.4.3/dist/js/mdui.min.js",
    "mathjax_svg": "https://cdn.staticfile.org/mathjax/3.1.2/es5/tex-mml-chtml.min.js",
    "vditor": "https://cdn.jsdelivr.net/npm/vditor@3.9.4",
    "echart": "https://lf6-cdn-tos.bytecdntp.com/cdn/expire-5-y/echarts/4.5.0",
    "highlight": "https://lf3-cdn-tos.bytecdntp.com/cdn/expire-1-M/highlight.js/10.7.3"
  }
}
';

    const SINA_CDN = '
{
  "css": {
    "bootstrap": "https://lib.sinaapp.com/js/bootstrap/latest/css/bootstrap.min.css",
    "mdui": "https://cdn.jsdelivr.net/npm/mdui@0.4.3/dist/css/mdui.min.css"
  },
  "js": {
    "bootstrap": "https://lib.sinaapp.com/js/bootstrap/latest/js/bootstrap.min.js",
    "jquery": "https://lib.sinaapp.com/js/jquery/2.2.4/jquery-2.2.4.min.js",
    "mdui": "https://cdn.jsdelivr.net/npm/mdui@0.4.3/dist/js/mdui.min.js",
    "mathjax_svg": "https://cdn.staticfile.org/mathjax/3.1.2/es5/tex-mml-chtml.min.js",
    "vditor": "https://cdn.jsdelivr.net/npm/vditor@3.9.4",
    "echart": "https://lf6-cdn-tos.bytecdntp.com/cdn/expire-5-y/echarts/4.5.0",
    "highlight": "https://lf3-cdn-tos.bytecdntp.com/cdn/expire-1-M/highlight.js/10.7.3"
  }
}
';

    const QINIU_CDN = '
{
  "css": {
    "bootstrap": "https://cdn.staticfile.org/twitter-bootstrap/3.3.7/css/bootstrap.min.css",
    "mdui": "https://cdn.jsdelivr.net/npm/mdui@0.4.3/dist/css/mdui.min.css"
  },
  "js": {
    "bootstrap": "https://cdn.staticfile.org/twitter-bootstrap/3.3.7/js/bootstrap.min.js",
    "jquery": "https://cdn.staticfile.org/jquery/2.2.4/jquery.min.js",
    "mdui": "https://cdn.jsdelivr.net/npm/mdui@0.4.3/dist/js/mdui.min.js",
    "mathjax_svg": "https://cdn.staticfile.org/mathjax/3.1.2/es5/tex-mml-chtml.min.js",
    "vditor": "https://cdn.jsdelivr.net/npm/vditor@3.9.4",
    "echart": "https://lf6-cdn-tos.bytecdntp.com/cdn/expire-5-y/echarts/4.5.0",
    "highlight": "https://lf3-cdn-tos.bytecdntp.com/cdn/expire-1-M/highlight.js/10.7.3"
  }
}
';

    const JSDELIVR_CDN = '
{
  "css": {
    "bootstrap": "https://cdn.jsdelivr.net/npm/bootstrap@3.3.7/dist/css/bootstrap.min.css",
    "mdui": "https://cdn.jsdelivr.net/npm/mdui@0.4.3/dist/css/mdui.min.css"
  },
  "js": {
    "bootstrap": "https://cdn.jsdelivr.net/npm/bootstrap@3.3.4/dist/js/bootstrap.min.js",
    "jquery": "https://cdn.jsdelivr.net/npm/jquery@2.2.4/dist/jquery.min.js",
    "mdui": "https://cdn.jsdelivr.net/npm/mdui@0.4.3/dist/js/mdui.min.js",
    "mathjax_svg": "https://cdn.jsdelivr.net/npm/mathjax@3/es5/tex-mml-chtml.min.js",
    "vditor": "https://cdn.jsdelivr.net/npm/vditor@3.9.4",
    "echart": "https://lf6-cdn-tos.bytecdntp.com/cdn/expire-5-y/echarts/4.5.0",
    "highlight": "https://lf3-cdn-tos.bytecdntp.com/cdn/expire-1-M/highlight.js/10.7.3"
  }
}
';

    const CAT_CDN = '
{
  "css": {
    "bootstrap": "https://cdnjs.loli.net/ajax/libs/twitter-bootstrap/3.3.4/css/bootstrap.min.css",
    "mdui": "https://cdnjs.loli.net/ajax/libs/mdui/0.4.0/css/mdui.min.css"
  },
  "js": {
    "bootstrap": "https://cdnjs.loli.net/ajax/libs/twitter-bootstrap/3.3.4/js/bootstrap.min.js",
    "jquery": "https://cdnjs.loli.net/ajax/libs/jquery/2.2.4/jquery.min.js",
    "mdui": "https://cdn.jsdelivr.net/npm/mdui@0.4.3/dist/js/mdui.min.js",
    "mathjax_svg": "https://cdnjs.loli.net/ajax/libs/mathjax/3.1.2/es5/tex-mml-chtml.min.js",
    "vditor": "https://cdn.jsdelivr.net/npm/vditor@3.9.4",
    "echart": "https://lf6-cdn-tos.bytecdntp.com/cdn/expire-5-y/echarts/4.5.0",
    "highlight": "https://lf3-cdn-tos.bytecdntp.com/cdn/expire-1-M/highlight.js/10.7.3"
  }
}
';

    const BY_CDN = '
{
  "css": {
    "bootstrap": "https://lf3-cdn-tos.bytecdntp.com/cdn/expire-1-M/twitter-bootstrap/3.3.4/css/bootstrap.min.css",
    "mdui": "https://lf3-cdn-tos.bytecdntp.com/cdn/expire-1-M/mdui/0.4.0/css/mdui.min.css"
  },
  "js": {
    "bootstrap": "https://lf6-cdn-tos.bytecdntp.com/cdn/expire-1-M/twitter-bootstrap/3.3.4/js/bootstrap.min.js",
    "jquery": "https://lf26-cdn-tos.bytecdntp.com/cdn/expire-1-M/jquery/2.2.4/jquery.min.js",
    "mdui": "https://lf3-cdn-tos.bytecdntp.com/cdn/expire-1-M/mdui/0.4.3/js/mdui.min.js",
    "mathjax_svg": "https://cdnjs.loli.net/ajax/libs/mathjax/3.1.2/es5/tex-mml-chtml.min.js",
    "vditor": "https://cdn.jsdelivr.net/npm/vditor@3.9.4",
    "echart": "https://lf6-cdn-tos.bytecdntp.com/cdn/expire-5-y/echarts/4.5.0",
    "highlight": "https://lf3-cdn-tos.bytecdntp.com/cdn/expire-1-M/highlight.js/10.7.3"
  }
}
 ';

    const LOCAL_CDN = '
{
  "relative": true,
  "css": {
    "bootstrap": "bootstrap/css/bootstrap.min.css",
    "mdui": "mdui/mdui.min.css"
  },
  "js": {
    "bootstrap": "bootstrap/js/bootstrap.min.js",
    "jquery": "jquery/jquery.min.js",
    "mdui": "mdui/mdui.min.js",
    "mathjax_svg": "https://cdn.jsdelivr.net/npm/mathjax@3/es5/tex-mml-chtml.min.js",
    "vditor": "https://cdn.jsdelivr.net/npm/vditor@3.9.4",
    "echart": "https://lf6-cdn-tos.bytecdntp.com/cdn/expire-5-y/echarts/4.5.0",
    "highlight": "https://lf3-cdn-tos.bytecdntp.com/cdn/expire-1-M/highlight.js/10.7.3"
  }
}
';

    /**
     * 主题目录绝对路径。原实现拼接 usr/themes/原主题，
     * WordPress 下直接返回主题根目录（末尾带斜杠，与原语义一致）。
     */
    public static function returnThemePath()
    {
        return HF_THEME_DIR;
    }
}