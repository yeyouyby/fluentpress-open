FluentPress Core 1.8.0

将本 ZIP 上传至 WordPress 后台「插件 → 安装插件 → 上传插件」，启用后打开「设置 → FluentPress 插件」。
建议搭配 FluentPress 1.11.0。插件包不包含 SMTP 服务、邮件账号、Turnstile 密钥或站点数据。

注册与邮件
没有配置额外验证的新站沿用 WordPress 的公开注册设置。可在「设置 → 常规」决定是否允许注册。
找回密码使用本站的 WordPress 邮件通道。请先检查本站邮件投递。
如需启用 Turnstile 注册验证，请将新用户默认角色设为订阅者，配置挂接 phpmailer_init 的 SMTP 服务，
并在服务器的 wp-config.php 中配置 FP_TURNSTILE_SITEKEY、FP_TURNSTILE_SECRET。
启用验证后，新用户在同一封邮件中验证邮箱并设置首次密码。验证配置不完整时会暂停注册。
已使用或过期的链接不可再次使用。短时间内重复申请不会替换刚发出的链接。

可选的 CloudMail 兼容模式
未设置上述 SMTP 服务时，启用验证的新账号可使用独立 CloudMail API。
仅在自己的服务器设置 FP_CLOUDMAIL_BASE（HTTPS 基址，不含 /api）、FP_CLOUDMAIL_EMAIL、
FP_CLOUDMAIL_PASSWORD 以及 FP_CLOUDMAIL_ACCOUNT_ID 或 FP_MAIL_DOMAIN。
可选项有 FP_MAIL_FROM_NAME 与 FP_CLOUDMAIL_SEND_TYPE。此服务不代替普通的 WordPress 账号邮件通道。
不可将密钥加入本插件、前端脚本、可公开下载的设置或分享包。

第三方资源
数学公式、Markdown 编辑和配套字体使用包内资源。音乐解析和 Turnstile 在使用时访问对应服务。
第三方库与图标的许可信息保留在相应目录或源文件内。

独立写作与 Gutenberg 共用可视化 Markdown 编辑器，可打开命令面板、编辑表格和公式、查找替换并导出 Markdown。
主题可直接读取 assets/music/ 内音频，不需要在插件中设置 JSON 或外部音乐服务。
从单独的 FluentPress Writer 迁移时，先停用它，再启用本插件。旧区块名称和文章标记保持不变。
