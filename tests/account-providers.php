<?php
// Offline provider tests. No WordPress credentials, network requests, or email.
if (PHP_SAPI !== 'cli') exit;
define('ABSPATH', __DIR__);
define('DAY_IN_SECONDS', 86400);
$includes = dirname(__DIR__) . '/plugins/fluentpress-core/includes/';
foreach (['CloudMail', 'Turnstile', 'AccountProviders', 'RegisterVerify'] as $file) {
    require $includes . $file . '.php';
}

$options = ['default_role' => 'subscriber'];
$smtp = false;
$checks = 0;
function check(bool $ok, string $description): void {
    if (!$ok) throw new RuntimeException($description);
    ++$GLOBALS['checks'];
}
function get_option($key, $fallback = false) { return $GLOBALS['options'][$key] ?? $fallback; }
function has_action($key) { return $key === 'phpmailer_init' && $GLOBALS['smtp']; }
function wp_parse_url($url, $part = -1) { return parse_url($url, $part); }
function home_url() { return 'https://example.invalid/'; }
function site_url() { return home_url(); }
function wp_unslash($value) { return $value; }
function wp_safe_remote_post($url, $args) {
    $GLOBALS['lastRequest'] = [$url, $args];
    return $GLOBALS['response'];
}
function wp_remote_retrieve_response_code($res) { return $res['status']; }
function wp_remote_retrieve_body($res) { return json_encode($res['data']); }
function is_wp_error($value) { return $value instanceof WP_Error; }
function __($str) { return $str; }
function esc_html__($str) { return $str; }
function esc_html($str) { return htmlspecialchars($str, ENT_QUOTES, 'UTF-8'); }
function esc_attr($str) { return esc_html($str); }
class WP_Error {
    public $code;
    public function __construct($code = null) { $this->code = $code; }
    public function get_error_codes() { return $this->code ? [$this->code] : []; }
}

$defaults = HFC_Account_Providers::DEFAULTS;
check(!HFC_Register_Verify::verificationRequested(), 'Native registration on a new site');
check(HFC_Account_Providers::validate($defaults) === '', 'Default options');
check(HFC_Account_Providers::validate(['captcha'=>'other'] + $defaults) === 'invalid-settings', 'Provider allowlist');
check(HFC_Account_Providers::validate(['captcha'=>'hcaptcha'] + $defaults) === 'captcha-missing', 'Missing site key');
check(HFC_Account_Providers::validate(['recovery'=>'cloudmail'] + $defaults) === 'recovery-mail-missing', 'Missing recovery provider');
define('FP_TURNSTILE_SITEKEY', 'offline-turnstile');
check(HFC_Register_Verify::verificationRequested(), 'Partial verification settings preserved');
check(HFC_Register_Verify::gateRegistration(new WP_Error())->code === 'fp_verify_unavailable', 'Partial config stays closed');
define('FP_TURNSTILE_SECRET', 'turnstile-fixture');
check(!HFC_Register_Verify::enabled(), 'Requires mail transport');
$smtp = true;
check(HFC_Register_Verify::enabled(), 'Existing SMTP and Turnstile settings');
check(HFC_Account_Providers::validate(['registration'=>'cloudmail'] + $defaults) === 'registration-mail-missing', 'Missing CloudMail rejected');
$_POST = ['cf-turnstile-response'=>'offline'];
$response = ['status'=>200, 'data'=>['hostname'=>'example.invalid', 'success'=>true, 'action'=>'fp_register']];
check(!HFC_Register_Verify::gateRegistration(new WP_Error())->code, 'Turnstile registration succeeds');
check(!HFC_Turnstile::verify('offline', '', 'fp_resend'), 'Turnstile requires expected action');

define('FP_HCAPTCHA_SITEKEY', 'offline-hcaptcha');
define('FP_HCAPTCHA_SECRET', 'hcaptcha-fixture');
check(HFC_Account_Providers::challenge() === HFC_Turnstile::class, 'Unselected service does not alter legacy verification');
$options[HFC_Account_Providers::OPTION] = ['captcha'=>'hcaptcha'];
check(HFC_Register_Verify::gateRegistration(new WP_Error())->code === 'fp_captcha_failed', 'Wrong provider token');
$_POST = ['h-captcha-response'=>'offline'];
unset($response['data']['action']);
check(!HFC_Register_Verify::gateRegistration(new WP_Error())->code, 'hCaptcha registration succeeds');
check($lastRequest[0] === HFC_HCaptcha::VERIFY_URL && $lastRequest[1]['body']['sitekey'] === FP_HCAPTCHA_SITEKEY
    && $lastRequest[1]['body']['secret'] === FP_HCAPTCHA_SECRET, 'hCaptcha request is sitekey bound');
ob_start();
HFC_Register_Verify::renderWidget();
$widget = ob_get_clean();
check(strpos($widget, 'h-captcha') !== false && strpos($widget, FP_HCAPTCHA_SECRET) === false, 'Only public hCaptcha widget');
$response['data']['hostname'] = 'other.invalid';
check(!HFC_HCaptcha::verify('offline'), 'Mismatched hostname');
$response = new WP_Error('offline');
check(!HFC_HCaptcha::verify('offline'), 'Provider unavailable');

define('FP_CLOUDMAIL_BASE', 'https://mail.example.invalid');
define('FP_CLOUDMAIL_EMAIL', 'mock@example.invalid');
define('FP_CLOUDMAIL_PASSWORD', 'offline-fixture');
define('FP_CLOUDMAIL_ACCOUNT_ID', 1);
check(HFC_Account_Providers::transport(true) === 'wordpress', 'SMTP still wins in automatic mode');
$smtp = false;
check(HFC_Account_Providers::transport(true) === 'cloudmail', 'Legacy CloudMail registration');
check(HFC_Account_Providers::transport(false) === 'wordpress', 'Default recovery remains WordPress');
$options[HFC_Account_Providers::OPTION] = ['registration'=>'wordpress','recovery'=>'cloudmail'];
check(!HFC_Register_Verify::enabled(), 'Explicit unavailable SMTP does not fall back');
$smtp = true;
check(HFC_Account_Providers::transport(true) === 'wordpress' && HFC_Account_Providers::transport(false) === 'cloudmail', 'Independent transport selections');
check(HFC_Register_Verify::mailTransport(null, ['message'=>'unrelated']) === null, 'Unrelated mail is untouched');
echo "Account provider checks passed ($checks)\n";
