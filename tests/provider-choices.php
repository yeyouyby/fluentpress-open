<?php
// Isolated WordPress API stand-ins. These checks never contact a media provider.
if (PHP_SAPI !== 'cli') exit;
define('ABSPATH', __DIR__);
define('HF_THEME_DIR', dirname(__DIR__) . '/themes/fluentpress/');
define('HF_THEME_URL', 'https://example.invalid/theme/');
function wp_get_current_user() { return null; }
function get_option($name, $fallback = false) { return $name === 'hf_options' ? $GLOBALS['stored'] : $fallback; }
function home_url() { return 'https://example.invalid'; }
function current_user_can($cap) { return false; }
function wp_salt($type) { return 'fixture'; }
function get_current_blog_id() { return 3; }
function add_filter(...$args) {}
function add_action(...$args) {}
function wp_parse_url($url, $part = -1) { return parse_url($url, $part); }
function esc_url($url) { return $url; }
function is_email($email) { return filter_var($email, FILTER_VALIDATE_EMAIL); }
function trailingslashit($path) { return untrailingslashit($path) . '/'; }
function untrailingslashit($path) { return rtrim($path, '/'); }
class WP_Comment {
    public $comment_author_email = 'person@example.invalid';
    public $comment_content = '[secret]private[/secret]';
}
function verify($ok, $label) {
    if (!$ok) throw new RuntimeException($label);
}
require HF_THEME_DIR . 'libs/Options.php';
require HF_THEME_DIR . 'libs/Utils.php';
require HF_THEME_DIR . 'libs/Avatar.php';
require HF_THEME_DIR . 'libs/Content.php';
require dirname(__DIR__) . '/plugins/fluentpress-core/action/MetingAction.php';

$stored = HF_Settings::approveAssetSource([
    'LocalResourceSrc' => 'https://one.example.invalid',
    'secondaryResourceSrc' => 'https://two.example.invalid/assets',
]);
verify(HF_Utils::staticAssetBase() === 'https://one.example.invalid/assets/', 'primary by default');
$stored['assetSource'] = 'secondary';
verify(HF_Utils::staticAssetBase() === 'https://two.example.invalid/assets/', 'secondary URL');
$stored['secondaryResourceSrc'] = 'https://changed.example.invalid';
verify(HF_Utils::staticAssetBase() === HF_THEME_URL . 'assets/', 'unsigned URL');
$stored['assetSource'] = 'local';
verify(HF_Utils::staticAssetBase() === HF_THEME_URL . 'assets/', 'local source');
$attempt = HF_Settings::restrictExecutableSettings(['assetSource'=>'primary', 'secondaryResourceSrc'=>'invalid'], $stored);
verify($attempt['assetSource'] === 'local' && $attempt['secondaryResourceSrc'] === $stored['secondaryResourceSrc'], 'restricted administrator');

mset('cdn_add', "https://a.example.invalid|UPYUN\nhttps://b.example.invalid | QCLOUD");
foreach (['auto'=>'https://a.example.invalid|UPYUN', 'QCLOUD'=>'https://b.example.invalid|QCLOUD', 'ALIOSS'=>'', 'local'=>''] as $source=>$expected) {
    mset('imageMirrorSource', $source);
    HF_Utils::initExpertSetting();
    verify(HF_Utils::getCDNUrl() === $expected, 'image CDN ' . $source);
}

$email = 'person@example.invalid';
$local = HF_Utils::defaultAvatar();
verify(HF_Utils::getAvator($email, 40) === $local, 'local theme default');
mset('CDNURL', 'https://mirror.example.invalid/avatar/');
verify(str_contains(HF_Utils::getAvator($email, 40), '/avatar/' . md5($email)), 'custom mirror compatibility');
foreach (['gravatar','cravatar'] as $provider) {
    mset('avatarSource', $provider);
    $url = 'https://' . $provider . '.com/avatar/' . hash('sha256', $email);
    verify(str_starts_with(HF_Utils::getAvator($email, 40), $url), 'theme avatar');
    verify(str_starts_with(HF_Avatar::filterData([], $email)['url'], $url), 'WordPress avatar');
    verify(HF_Avatar::filterData([], new WP_Comment())['url'] === $local, 'private comment');
    verify(HF_Avatar::filterData([], '123456@qq.com')['url'] === $local, 'numeric QQ');
}
mset('avatarSource', 'local');
verify(HF_Avatar::rewrite($url) === $local, 'force local WordPress avatars');

mset('featuresetup', ['musicplayer']);
mset('musicUrl', implode("\n", [
    'https://music.163.com/playlist?id=123',
    'https://y.qq.com/n/ryqq/playlist/456.html',
    '{"url":"https://audio.example.invalid/demo.mp3","title":"Demo"}',
    '{"server":"local","id":42}',
]));
foreach (['auto'=>4, 'netease'=>1, 'tencent'=>1, 'local'=>2] as $mode=>$count) {
    mset('musicSource', $mode);
    verify(count(HF_Content::globalMusicSources()) === $count, 'music source ' . $mode);
    foreach (['netease'=>'123', 'tencent'=>'456', 'local'=>'42'] as $server=>$id) {
        $allowed = HF_ScodeParse::musicSourceAllowed(false, $server, 'playlist', $id, 0);
        verify($allowed === ($mode === 'auto' || $mode === $server), 'global proxy source ' . $server);
    }
}
mset('featuresetup', []);
verify(!HF_Content::globalMusicSources(), 'player disabled');
echo "Provider choices passed\n";
