# 代码来源与许可

FluentPress Open 的新主题、默认 SVG、阅读交互、插件入口、Gutenberg 适配器、新写作工具、测试和打包脚本使用 [AGPL-3.0-only](LICENSE)。本版本的开发者署名为 FluentPress Contributors。

## 原有开源部分

FluentPress Writer 从本项目 FluentPress Core 1.7.0 中独立的写作、公式解析和区块渲染模块发展而来。原模块署名 FluentPress Contributors，原许可 GPL-2.0-or-later。在本组合中按 [GPL 第 3 版](LICENSES/GPL-3.0.txt) 使用，原有代码继续适用其许可。2026-12-16 的改动包括拆分插件、改写区块编辑入口、调整资源注册、Markdown 转换、表格操作、文档导航、查找替换、导出和公式重绘。两份许可证的第 13 条描述了组合和网络交互的条件。

WordPress 由站点另行安装，详见 [WordPress 许可说明](https://wordpress.org/about/license/)。本仓库没有打包 WordPress、站点数据库或旧版主题。开发测试依赖见 package.json，不随安装包发布。

## 插件内的运行依赖

下表路径相对于插件的 `assets/vendor/`。原版权和许可文本随相应文件提供。主题安装包不包含这些库。

| 项目 | 版本 | 本地路径与用途 | 许可 |
| --- | --- | --- | --- |
| [KaTeX](https://github.com/KaTeX/KaTeX/tree/v0.19.1) | 0.19.1 | `katex/`，JS、样式和随附字体 | MIT，另见下方字形说明 |
| [markdown-it](https://github.com/markdown-it/markdown-it/tree/15.1.0) | 15.1.0 | `markdown/markdown-it.min.js`，上游浏览器 UMD 文件 | MIT |
| [Turndown](https://www.npmjs.com/package/turndown/v/7.2.5) | 7.2.5 | `markdown/turndown.js`，可视化内容转 Markdown | MIT |
| [Turndown GFM](https://www.npmjs.com/package/turndown-plugin-gfm/v/1.0.2) | 1.0.2 | `markdown/turndown-plugin-gfm.js`，扩展表格等语法 | MIT |
| [Parsedown](https://github.com/erusev/parsedown/tree/1.8.0) | 1.8.0 | `parsedown/Parsedown.php`，服务端渲染，增加 `HFC\Vendor` 命名空间以避免类冲突 | MIT |

markdown-it 浏览器包还包含 entities、linkify-it、mdurl、punycode.js、uc.micro 的代码。各自的 BSD 或 MIT 授权文本见 `markdown/*-LICENSE.txt`。

[KaTeX 字体项目](https://github.com/KaTeX/katex-fonts) 的许可见 `katex/FONTS-MIT.txt`。上游对从字体改编的数学 SVG 字形另有 [SIL Open Font License 1.1](https://openfontlicense.org/) 声明，详见 `katex/OFL.txt` 和 KaTeX 源码中的 `src/stretchy.ts`。仅随插件提供上游原始发行文件。

交互设计参考 TOAST UI Editor 的双模式编辑和 Tiptap 的表格命令。未复制这两个项目的实现、图标或样式。
