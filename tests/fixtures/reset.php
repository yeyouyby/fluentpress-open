<?php
// CLI helper for tests/reset.mjs. Use a disposable SQLite site with mail intercepted.
if (PHP_SAPI !== 'cli') exit;
$url = getenv('FP_URL');
$root = getenv('FP_WP_ROOT');
$run = $argv[2] ?? '';
if (!$root || !preg_match('#^http://127\.0\.0\.1:\d+/?$#D', (string) $url)
    || !preg_match('/^[a-f0-9]{16}$/D', $run)) exit(2);

$_SERVER['HTTP_HOST'] = parse_url($url, PHP_URL_HOST) . ':' . parse_url($url, PHP_URL_PORT);
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['SERVER_PROTOCOL'] = 'HTTP/1.1';
require $root . '/wp-load.php';
if (wp_get_environment_type() !== 'local' || untrailingslashit($url) !== home_url()
    || site_url() !== home_url() || !defined('DB_ENGINE') || DB_ENGINE !== 'sqlite'
    || !defined('WP_HTTP_BLOCK_EXTERNAL') || !WP_HTTP_BLOCK_EXTERNAL
    || !has_filter('pre_wp_mail')) exit(3);

$name = 'fpreset' . $run;
$email = $name . '@example.invalid';
$op = $argv[1];
if ($op === 'create') {
    $id = wp_insert_user([
        'user_login' => $name,
        'user_email' => $email,
        'user_pass' => wp_generate_password(30),
        'role' => 'subscriber',
    ]);
    if (is_wp_error($id)) exit(4);
}
$user = get_user_by('login', $name);
if (!$user || $user->user_email !== $email || $user->roles !== ['subscriber']) exit(5);
if ($op === 'key') {
    $key = get_password_reset_key($user);
    if (is_wp_error($key)) exit(6);
    echo $key;
} elseif ($op === 'delete') {
    require_once ABSPATH . 'wp-admin/includes/user.php';
    if (!wp_delete_user($user->ID)) exit(7);
}
