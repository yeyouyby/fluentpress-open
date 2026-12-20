# FluentPress

原版 WordPress 主题 **FluentPress 1.12.1** 与配套插件 **FluentPress Core 1.10.0**。基于原版 1.10.0 和 Core 1.7.0，保留其界面、配置键、模板和功能模块，增加可配置的本地媒体目录，整合增强版 Markdown 写作台。

在仓库的 **Releases → 最新版本 → Assets** 下载以下两个安装包。GitHub 自动生成的 Source code 包含整个工程。旧的 1.0.0 为独立简化版，当前主分支和发行包使用原版目录。

| 安装包 | WordPress 后台入口 |
| --- | --- |
| `fluentpress-1.12.1.zip` | 外观 → 主题 → 添加新主题 → 上传主题 |
| `fluentpress-core-1.10.0.zip` | 插件 → 安装插件 → 上传插件 |

[安装、升级与回退](docs/INSTALL.md) · [第三方组件与外部服务](THIRD_PARTY.md) · [手机截图](docs/mobile.png)

![原版 FluentPress 首页，使用演示文章和测试音轨](docs/home.png)

## 第三方服务切换

新版默认沿用已有的媒体、验证和邮件配置。无需在主题代码内填写账号或密钥。

| 后台入口 | 可选服务 |
| --- | --- |
| 外观 → 主题设置 → 主题静态资源 CDN | 本站、主镜像、备用镜像 |
| 外观 → 主题设置 → 站内图片 CDN | 自动、本站原图、又拍云、七牛、阿里云 OSS、腾讯云 |
| 外观 → 主题设置 → 首页一言轮换 | 本地诗句、Hitokoto、今日诗词、混合、自定义句库、关闭 |
| 外观 → 主题设置 → Gravatar 头像来源 | 沿用已有设置和镜像、本地图标、Gravatar、Cravatar |
| 外观 → 主题设置 → 全局音乐来源 | 自动、目录、手填、合并、网易云、QQ 音乐、直链和本地 JSON |
| 设置 → FluentPress 插件 → 注册与邮件 | 注册人机验证可选 Turnstile 或 hCaptcha。注册、重发与普通密码重置可分别选择 WordPress 邮件通道或 CloudMail |

[设置、隐私及切换说明](docs/INSTALL.md) · [历史生成信息与第三方许可](THIRD_PARTY.md)

## 使用主题内的头图和音乐

在 **外观 → 主题设置** 搜索“头图目录”和“音乐目录”。下列路径从主题根目录起算，支持改成 `assets/` 下的其他相对目录。

| 默认路径 | 用法 |
| --- | --- |
| `assets/images/covers/` | 随包提供四张夜景。自动识别最多 8 张主图，`-small` 和 `-thumb` 作为可选的小图和缩略图 |
| `assets/music/` | 放置有权公开播放的音频，勾选“显示全局音乐播放器”。可配同名歌词和封面。访客点击后才播放 |

自动模式优先保留原来选择的首页图片或手填歌单。要完全使用目录，可将“首页头图来源”和“全局音乐来源”分别设为只读目录。支持手填歌单与本地曲目合并。

**更新前请备份主题内自己添加的媒体。** WordPress 更新主题可能替换整个目录。可在子主题中使用相同路径。截图中的测试音轨仅用于演示。

## 原版功能

- 首页头图轮换和触摸滑动、一言、星空效果、交错文章网格、紧凑列表、多级导航、配色与动效偏好。
- PJAX 站内跳转、数学重绘、搜索、收藏、阅读进度与续读、目录、相关文章、阅读统计和音乐播放器。
- 文章时间轴、相册、留言板、友链页面模板，保留主题选项、后台设置备份与恢复、站点图标及备案信息。
- 原生及 AJAX 评论、私密评论、内容访问控制、注册与找回密码页面、邮件验证、可选 Turnstile、搜索索引和发布检查。邮件、CDN、站点缓存与外部服务需按部署环境配置。

## 写作插件

进入 **文章 → FluentPress 写作** 新建文章。在 Gutenberg 中可搜索 **Markdown 与 LaTeX**。两个入口共用排版工具，区块模式由 WordPress 负责保存整篇文章。

![浅色专注模式中的表格和公式](docs/writer.png)

[深色模式](docs/writer-dark.png) · [手机写作台](docs/writer-mobile.png)

- **可视化、源码与预览** 可随时切换。预览直接排版当前内容，无需先保存。宽屏源码视图会随滚动同步右侧预览，窄屏使用顶部的预览按钮。
- 独立写作台右上角的外观按钮可依次切换跟随系统、浅色、深色。浏览器只记住外观偏好。专注模式会收起后台菜单，按 `Esc` 或点击退出按钮恢复。如果打开了公式等面板，先按一次 `Esc` 关闭面板。
- 工具栏按编辑操作分组。鼠标悬停可查看名称，窄屏可左右滑动。底部统计 Markdown 非空白字符，按每分钟 400 个字符估计阅读时间。源码模式显示当前行列。

| 操作 | 用法 |
| --- | --- |
| 命令面板 | 在可视化正文中按 `Ctrl + /`，输入关键词，方向键选择，回车执行 |
| 查找替换 | `Ctrl + Shift + H` 切到源码，按字面值查找、逐项或全部替换。代码和公式也在查找范围内 |
| 排版 | `Ctrl + B` 加粗，`Ctrl + I` 斜体，可视化模式按 `Ctrl + K` 插入链接 |
| 表格 | 在表格外点击“表格”指定尺寸。把光标放进单元格后再次点击，可增删行列。末格按 `Tab` 续行 |
| 图片 | 有上传权限且 WordPress 媒体组件可用时，选择“媒体库”插入图片和替代文字 |
| 大纲 | 在两种编辑模式中定位标题，跳过代码围栏内的标题文本 |
| 数学 | 输入 `$E=mc^2$` 或以单独一行的 `$$` 包围多行公式。点击可视化公式即可修改和预览 |
| 版本与导出 | `Ctrl + Z` 撤销，`Ctrl + Shift + Z` 重做。独立写作台按 `Ctrl + S` 保存。“导出 .md”下载当前正文或当前区块 |

macOS 可用 `⌘` 代替 `Ctrl`。独立写作台沿用 WordPress 的发布权限、文章锁和修订机制。如果另一窗口已保存新版本，先导出当前 Markdown，再重新打开并合并内容。

## 迁移与数据

原版升级沿用 `fluentpress`、`fluentpress-core` 两个目录及原有选项和区块名。使用上一版独立 Writer 的站点请先参阅[迁移说明](docs/INSTALL.md)。安装包不包含生产站点的数据库、媒体库、邮箱、密钥与备案号码。

浏览器预览使用 markdown-it，发布页面使用 Parsedown。两者在嵌套列表和扩展语法上可能存在差异。可视化编辑会规范化 Markdown 空白和标记。需要逐字保留的内容可使用源码模式并在发布前核对预览。原始 HTML 按文本显示。

## 开发与测试

项目自有的 PHP、CSS 和 JavaScript 可直接阅读和修改，无需构建前端资源。浏览器测试使用 Node.js 22 和 Chromium，Linux x86-64 可直接运行以下命令。

```sh
npm install
npm test
php tests/parser.php
php tests/media.php
php tests/quotes.php
php tests/provider-choices.php
php tests/account-providers.php
find themes plugins -name '*.php' -exec php -l {} \;
find themes plugins -name '*.js' -exec node --check {} \;
python3 scripts/package.py
(cd dist && sha256sum -c SHA256SUMS.txt)
```

使用本机 Chromium 时可设置环境变量 `CHROMIUM_PATH`。打包工具只读取主题、插件和指定的说明与许可证文件。安装包和校验文件写到 `dist/`。提交改动前请使用演示内容测试，避免在 Issue、截图和示例中附带真实邮箱、令牌、私有链接或数据库。

## 许可证与致谢

项目自有代码采用 [GNU AGPL v3.0 only](LICENSE)。原有开源部分的许可、依赖版本和上游链接见[第三方声明](THIRD_PARTY.md)。发布修改后的联网版本时，请向远程用户显著提供对应版本的完整源码，详见许可证第 13 条。

双模式写作交互参考 [TOAST UI Editor](https://github.com/nhn/tui.editor)，表格行列操作参考 [Tiptap 的表格命令](https://tiptap.dev/docs/editor/extensions/nodes/table)。这两个项目没有作为运行依赖打包。
