# 第三方代码、素材和服务清单

适用于 FluentPress 1.12.1 和 FluentPress Core 1.10.0。主题路径从 `themes/fluentpress/` 起算，插件路径从 `plugins/fluentpress-core/` 起算。版本及来源按随包文件、原注释和上游发行文件核对。未标明版本的资源不推测具体版本。

## 随安装包分发的代码和素材

| 组件 | 用途和位置 | 许可及说明 |
| --- | --- | --- |
| [Microsoft Fluent UI System Icons](https://github.com/microsoft/fluentui-system-icons) | 主题 `assets/icons/`、`assets/js/player.js` 内的图标路径，插件 `assets/image/link.svg` | MIT，见各图标目录的 LICENSE |
| [Microsoft WinUI](https://github.com/microsoft/microsoft-ui-xaml) | `assets/css/controls.css` 及 `bundle.css` 的控件尺寸、状态和参数参考 XAML 资源 | MIT，见 `assets/css/WinUI-LICENSE.txt`。不包含 WinUI 运行库 |
| [PHP QR Code](https://github.com/t0k4rt/phpqrcode) 1.1.4 | 主题 `libs/component/phpqrcode.php`，本地二维码生成，含原作者和 libqrencode 相关署名 | LGPL-3.0-or-later，见源文件及同目录 phpqrcode-LICENSE.txt |
| [Meting](https://github.com/metowolf/Meting/tree/v1.5.7) 1.5.7 | 插件 `libs/Meting.php`，保留网易云、QQ 音乐，调整类名与 HTTP 请求实现 | MIT，见 `libs/Meting-LICENSE.txt`。音乐内容及服务使用条件另计 |
| [KaTeX](https://www.npmjs.com/package/katex/v/0.19.1) 0.19.1 | 主题和插件 `assets/vendor/katex/`，主题另含 auto-render | MIT，见 katex/LICENSE。字体和部分字形另见下文 |
| [markdown-it](https://www.npmjs.com/package/markdown-it/v/15.1.0) 15.1.0 | 插件 `assets/vendor/markdown/markdown-it.min.js`，浏览器 UMD 发行文件，处理实时预览 | MIT，见 markdown-it-LICENSE.txt |
| [Turndown](https://www.npmjs.com/package/turndown/v/7.2.5) 7.2.5 | 插件 `assets/vendor/markdown/turndown.js`，将可视化内容转回 Markdown | MIT，见 turndown-LICENSE.txt |
| [Turndown GFM](https://www.npmjs.com/package/turndown-plugin-gfm/v/1.0.2) 1.0.2 | 插件 `assets/vendor/markdown/turndown-plugin-gfm.js`，表格等扩展语法 | MIT，见 turndown-plugin-gfm-LICENSE.txt |
| [Parsedown](https://github.com/erusev/parsedown/tree/1.8.0) 1.8.0 | 插件 `assets/vendor/parsedown/Parsedown.php`，服务端渲染，增加 `HFC\Vendor` 命名空间 | MIT，见 parsedown/LICENSE.txt |

- [KaTeX 字体项目](https://github.com/KaTeX/katex-fonts) 的许可随两包中的 `katex/FONTS-MIT.txt` 提供。上游 `src/stretchy.ts` 对从数学字体改编的部分 SVG 字形标注了 SIL Open Font License 1.1，见 `katex/OFL.txt`。
- markdown-it 的浏览器发行包内含 entities、linkify-it、mdurl、punycode.js、uc.micro。各自的 BSD 或 MIT 许可文件位于插件 `assets/vendor/markdown/*-LICENSE.txt`。
- [WordPress](https://wordpress.org/about/license/) 由管理员另行安装。Gutenberg、媒体库、REST API、评论和账号接口使用站点的 WordPress 运行环境。开发测试依赖 Playwright Core 与 @sparticuz/chromium，未打进安装包。

## 可能产生外部请求的功能

| 功能 | 服务与触发条件 |
| --- | --- |
| 在线一言 | 默认使用本地诗句。启用在线来源后，服务器定时请求 [Hitokoto](https://developer.hitokoto.cn/) 或 [今日诗词旧版随机接口](https://www.jinrishici.com/doc/)，也可混合使用。自定义句库只在本站读取 |
| 云歌单与媒体 | 配置相应来源后请求网易云音乐或 QQ 音乐及其媒体域名。只用主题音乐目录时不需要云解析。自填 JSON、内容中的远程封面、歌词和音频会引用对应站点 |
| 注册验证 | 配置后使用 [Cloudflare Turnstile](https://developers.cloudflare.com/turnstile/) 或 [hCaptcha](https://docs.hcaptcha.com/) 客户端和服务端验证，邮件由站点邮件通道或配置的 CloudMail 兼容 API 处理 |
| 头像与镜像 | WordPress 头像设置可能涉及 [Gravatar](https://docs.gravatar.com/api/avatars/hash/) 或 [Cravatar](https://cravatar.com/)。主题可配置头像镜像、主题资源镜像和图片 CDN，支持又拍云、七牛云、阿里云 OSS、腾讯云等地址规则 |
| 分享和站外入口 | QQ 空间与微博分享、备案网站、GitHub 账号和友链等通常由访客点击访问。统计脚本、外部图片、第三方评论模板和文章嵌入由站点管理者自行配置 |

## 源码中出现过的其他名称

- `libs/CDN.php` 保留旧版资源表，其中列有 Bootstrap、MDUI、jQuery、MathJax、Vditor、ECharts、highlight.js 及 jsDelivr、BootCDN、字节、百度、新浪、Staticfile、cdnjs.loli 等地址。资源表中的 URL 不能直接作为实际加载证据。主题前端的统计图使用自有 SVG 实现，公式使用随包 KaTeX。WordPress 或其他插件也可能单独加载 jQuery。
- 播放器兼容旧版 APlayer / skPlayer 命名，评论兼容 OwO 表情数据格式。未发现这三个项目的独立运行库随包分发。本版写作台使用项目内绘制的 SVG 图标，未加载外部图标库。写作交互参考 [TOAST UI Editor](https://github.com/nhn/tui.editor) 和 [Tiptap](https://tiptap.dev/docs/editor/extensions/nodes/table)，没有打包它们的运行库。
- 主题内四张夜景和各自的缩略图来自本项目提供的原版发布包，校验值见 scripts/artwork.json。发布包不含歌曲、商业曲库、站点专属头像和登录背景。站点自行添加的图片、歌词和音乐需另行确认使用权限。

## 项目许可与历史来源说明

本次按项目提供方的原创声明和授权，以 [GNU AGPL-3.0-only](LICENSE) 发布项目自有代码。旧版本使用 GPL-2.0-or-later 声明。既有许可和第三方权利保留，涉及 GPL 第 3 版与 AGPL 第 3 版的组合条款可参阅两份许可证的第 13 条。GPL 第 3 版文本见 LICENSES/GPL-3.0.txt。

据项目维护者说明，历史代码由以下模型生成。模型名称按维护者提供的原文记录。

- `glm-5.3`
- `qwen4max`
- `deepseekv4.1flash1017`
- `gpt-6.2sol`
- `gpt-6.3astra`

这是一份维护者提供的开发沿革说明，未对每个文件的生成记录进行独立验证。旧注释中出现过 Typecho、9.2.1 及移植相关描述。此处区分历史注释、生成工具与实际打包的第三方组件，原有版权和许可信息均保留。
