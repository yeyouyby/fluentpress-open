# FluentPress Open

为中文技术博客设计的 WordPress 阅读主题和 Markdown 写作插件。用可视化编辑器整理正文、表格和 LaTeX，随时切换到源码检查，也可以直接在 Gutenberg 文章中插入一个公式区块。

**下载**　打开仓库的 **Releases**，在最新版本的 **Assets** 下下载需要的安装包。主题和插件可以分别使用。GitHub 自动生成的 Source code 压缩包包含整个工程，无法直接上传到 WordPress。

| 安装包 | 后台入口 | 用途 |
| --- | --- | --- |
| `fluentpress-open-1.0.0.zip` | 外观 → 主题 → 添加新主题 → 上传主题 | 阅读、目录和站点外观 |
| `fluentpress-writer-1.0.0.zip` | 插件 → 安装插件 → 上传插件 | 独立写作台与 Markdown 区块 |

需要 WordPress 6.3 及以上、PHP 8.0 及以上，启用 `ctype` 和 `mbstring`。建议使用仍在维护的版本。详细步骤见[安装与迁移指南](docs/INSTALL.md)。

![浅色首页，使用演示内容和主题自带的月夜湖景](docs/home.png)

## 阅读主题

- 首页在图文网格和紧凑列表之间切换。浅色、深色和跟随系统三种模式会记住读者的选择。
- 文章页根据二、三级标题生成目录，顶栏显示阅读进度。窄屏把目录放在正文上方。
- 使用 WordPress 原生导航、搜索、评论、登录入口、特色图片和媒体库。音乐需要读者主动播放。
- 在 **外观 → 自定义 → 阅读与站点信息** 设置封面、音频、ICP 备案号、公安备案号和部署源码链接。空字段不显示。

## 写作插件

进入 **文章 → FluentPress 写作** 新建文章。在 Gutenberg 中可搜索 **Markdown 与 LaTeX**。两个入口共用排版工具，区块模式由 WordPress 负责保存整篇文章。

![可视化写作台中的表格、行内公式和独立公式](docs/writer.png)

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

macOS 可用 `⌘` 代替 `Ctrl`。移动端可横向滚动排版工具栏。独立写作台沿用 WordPress 的发布权限、文章锁和修订机制。如果另一窗口已保存新版本，先导出当前 Markdown，再重新打开并合并内容。

## 适用范围

这是单独维护的公开版。主题模板、样式、默认插画及交互为本版本编写。保留项目独立写作与公式区块，未引入旧版中授权不明确的主题移植代码、外部音乐接口、私有图片或站点配置。公开版没有集成私有评论、内容访问控制、邮箱验证、缓存或 PJAX 路由。使用这些功能的站点请先阅读[迁移注意事项](docs/INSTALL.md)。

浏览器预览使用 markdown-it，发布页面使用 Parsedown。两者在嵌套列表和扩展语法上可能存在差异。可视化编辑会规范化 Markdown 空白和标记。需要逐字保留的内容可使用源码模式并在发布前核对预览。原始 HTML 按文本显示。

## 开发与测试

项目自有的 PHP、CSS 和 JavaScript 可直接阅读和修改，无需构建前端资源。浏览器测试使用 Node.js 22 和 Chromium，Linux x86-64 可直接运行以下命令。

```sh
npm install
npm test
php tests/parser.php
find themes plugins -name '*.php' -exec php -l {} \;
find themes plugins -name '*.js' -exec node --check {} \;
python3 scripts/package.py
(cd dist && sha256sum -c SHA256SUMS.txt)
```

使用本机 Chromium 时可设置环境变量 `CHROMIUM_PATH`。打包工具只读取主题、插件和指定的说明与许可证文件。安装包和校验文件写到 `dist/`。提交改动前请使用演示内容测试，避免在 Issue、截图和示例中附带真实邮箱、令牌、私有链接或数据库。

## 许可证与致谢

项目新增代码采用 [GNU AGPL v3.0 only](LICENSE)。原有开源部分的许可、依赖版本和上游链接见[第三方声明](THIRD_PARTY.md)。发布修改后的联网版本时，请向远程用户显著提供对应版本的完整源码，详见许可证第 13 条。

双模式写作交互参考 [TOAST UI Editor](https://github.com/nhn/tui.editor)，表格行列操作参考 [Tiptap 的表格命令](https://tiptap.dev/docs/editor/extensions/nodes/table)。这两个项目没有作为运行依赖打包。
