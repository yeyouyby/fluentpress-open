<?php
/** Provider choices for account messages only. Credentials stay in wp-config.php. */
if (!defined('ABSPATH')) exit;

final class HFC_Account_Providers
{
    const OPTION = 'hfc_account_providers';
    const ACTION = 'hfc_save_account_providers';
    const DEFAULTS = array('captcha' => 'auto', 'registration' => 'auto', 'recovery' => 'wordpress');

    public static function settings(): array
    {
        $saved = get_option(self::OPTION, array());
        return array_replace(self::DEFAULTS, is_array($saved) ? array_intersect_key($saved, self::DEFAULTS) : array());
    }

    /** Legacy installations always use Turnstile. hCaptcha requires an explicit selection. */
    public static function challenge(): string
    {
        return self::settings()['captcha'] === 'hcaptcha' ? HFC_HCaptcha::class : HFC_Turnstile::class;
    }

    public static function transport(bool $pending, ?array $settings = null): string
    {
        $settings = $settings ?? self::settings();
        if (!$pending) return $settings['recovery'];
        if ($settings['registration'] !== 'auto') return $settings['registration'];
        return (has_action('phpmailer_init') || !HFC_CloudMail::configured()) ? 'wordpress' : 'cloudmail';
    }

    public static function mailReady(?array $settings = null): bool
    {
        return self::transport(true, $settings) === 'cloudmail' ? HFC_CloudMail::configured() : has_action('phpmailer_init');
    }

    public static function validate(array $values): string
    {
        if (!in_array($values['captcha'] ?? null, array('auto', 'turnstile', 'hcaptcha'), true)
            || !in_array($values['registration'] ?? null, array('auto', 'wordpress', 'cloudmail'), true)
            || !in_array($values['recovery'] ?? null, array('wordpress', 'cloudmail'), true)) {
            return 'invalid-settings';
        }
        $required = $values['captcha'] !== 'auto' || HFC_Register_Verify::verificationRequested()
            || $values['registration'] !== 'auto';
        if ($required) {
            $captcha = $values['captcha'] === 'hcaptcha' ? HFC_HCaptcha::class : HFC_Turnstile::class;
            if (!$captcha::enabled()) return 'captcha-missing';
            if (!self::mailReady($values)) return 'registration-mail-missing';
        }
        if ($values['recovery'] === 'cloudmail' && !HFC_CloudMail::configured()) return 'recovery-mail-missing';
        return '';
    }

    public static function save(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !current_user_can('manage_options')) {
            wp_die(esc_html__('权限不足。', 'fluentpress-core'), '', array('response' => 403));
        }
        check_admin_referer(self::ACTION);
        $values = isset($_POST['providers']) && is_array($_POST['providers'])
            ? array_intersect_key(wp_unslash($_POST['providers']), self::DEFAULTS) : array();
        $notice = self::validate($values);
        if (!$notice) {
            $saved = update_option(self::OPTION, $values) || get_option(self::OPTION) === $values;
            $notice = $saved ? 'saved' : 'save-failed';
        }
        wp_safe_redirect(add_query_arg('hfc-notice', $notice, admin_url(HFC_Config_Action::PAGE)));
        exit;
    }

    public static function fields(): void
    {
        $settings = self::settings();
        $mail = array('wordpress' => __('WordPress 邮件通道', 'fluentpress-core'), 'cloudmail' => 'CloudMail');
        $fields = array(
            'captcha' => array(__('注册与重发的人机验证', 'fluentpress-core'), array(
                'auto' => __('沿用原设置（已启用验证时使用 Turnstile）', 'fluentpress-core'),
                'turnstile' => 'Cloudflare Turnstile', 'hcaptcha' => 'hCaptcha',
            )),
            'registration' => array(__('注册验证与重发邮件', 'fluentpress-core'), array(
                'auto' => __('自动（优先站点 SMTP，其次 CloudMail）', 'fluentpress-core'),
            ) + $mail),
            'recovery' => array(__('已验证账号的密码重置邮件', 'fluentpress-core'), $mail),
        );
        ?>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <input type="hidden" name="action" value="<?php echo esc_attr(self::ACTION); ?>">
            <?php wp_nonce_field(self::ACTION); ?>
            <?php foreach ($fields as $key => [$label, $choices]): ?>
                <div class="hfc-field">
                    <label for="hfc-provider-<?php echo esc_attr($key); ?>"><?php echo esc_html($label); ?></label>
                    <select id="hfc-provider-<?php echo esc_attr($key); ?>" name="providers[<?php echo esc_attr($key); ?>]">
                        <?php foreach ($choices as $value => $title): ?>
                            <option value="<?php echo esc_attr($value); ?>" <?php selected($settings[$key], $value); ?>><?php echo esc_html($title); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endforeach; ?>
            <p><?php esc_html_e('请将默认角色设为订阅者，在 wp-config.php 配置 FP_TURNSTILE_SITEKEY 和 FP_TURNSTILE_SECRET，或 FP_HCAPTCHA_SITEKEY 和 FP_HCAPTCHA_SECRET。启用 hCaptcha 需手动选择。', 'fluentpress-core'); ?></p>
            <p><?php esc_html_e('注册验证使用 WordPress 通道时需要站点 SMTP。CloudMail 的 HTTPS 基址与凭据在服务器配置。只切换账号邮件，其他邮件沿用站点设置。', 'fluentpress-core'); ?></p>
            <button type="submit" class="hfc-btn"><?php esc_html_e('保存注册与邮件设置', 'fluentpress-core'); ?></button>
        </form>
        <?php
    }
}
