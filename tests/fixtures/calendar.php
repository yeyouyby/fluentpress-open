<?php
// FP_WP_ROOT=/path/to/wordpress FP_URL=http://127.0.0.1:8888/ php tests/fixtures/calendar.php
// Use a dedicated local site. No other process should publish or edit comments during the test.
if (PHP_SAPI !== 'cli') exit;
$url = getenv('FP_URL');
$root = getenv('FP_WP_ROOT');
if (!$root || !preg_match('#^http://127\.0\.0\.1:\d+/?$#D', (string) $url)) exit(2);
$_SERVER['HTTP_HOST'] = parse_url($url, PHP_URL_HOST) . ':' . parse_url($url, PHP_URL_PORT);
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['SERVER_PROTOCOL'] = 'HTTP/1.1';
require $root . '/wp-load.php';
if (wp_get_environment_type() !== 'local' || untrailingslashit($url) !== home_url()
    || !defined('DB_ENGINE') || DB_ENGINE !== 'sqlite'
    || !defined('WP_HTTP_BLOCK_EXTERNAL') || !WP_HTTP_BLOCK_EXTERNAL
    || !has_filter('pre_wp_mail')) {
    throw new RuntimeException('Expected an isolated local SQLite site with mail intercepted.');
}

function calendar_totals(): array {
    $data = HF_Stats::payload();
    $daily = array_column($data['calendar']['series'], 1, 0);
    $monthly = array_combine($data['posts']['xAxis'], $data['posts']['series']);
    return [array_sum($daily), $daily[current_time('Y-m-d')], array_sum($monthly), $monthly[current_time('Y-m')]];
}

// Force a different local date without writing the site's timezone option.
$tz = (int) gmdate('G') < 12 ? 'Etc/GMT+12' : 'Pacific/Kiritimati';
$zone = static function () use ($tz) { return $tz; };
HF_Stats::invalidate();
$utc = static function () { return 'UTC'; };
add_filter('pre_option_timezone_string', $utc);
$oldEnd = HF_Stats::payload()['calendar']['range'][1];
remove_filter('pre_option_timezone_string', $utc);
add_filter('pre_option_timezone_string', $zone);
$localEnd = HF_Stats::payload()['calendar']['range'][1];
if ($localEnd === $oldEnd || $localEnd !== current_time('Y-m-d')) {
    throw new RuntimeException('The cached calendar did not roll over to the site date.');
}
echo "PASS local day rollover" . PHP_EOL;
$base = calendar_totals();
$termId = 0;
$check = static function (string $stage, int $articles, int $comments) use ($base) {
    // Verify automatic invalidation, then warm the same cache for the next operation.
    if (get_transient(HF_Stats::CACHE_KEY) !== false) {
        throw new RuntimeException("$stage did not expire the cached public calendar");
    }
    $expected = [$base[0] + $articles + $comments, $base[1] + $articles + $comments,
        $base[2] + $articles, $base[3] + $articles];
    $actual = calendar_totals();
    if ($actual !== $expected || !is_array(get_transient(HF_Stats::CACHE_KEY))) {
        throw new RuntimeException("$stage expected " . json_encode($expected) . ', got ' . json_encode($actual));
    }
    echo "PASS $stage " . json_encode($actual) . PHP_EOL;
};

$post = wp_insert_post([
    'post_title' => 'Calendar fixture ' . bin2hex(random_bytes(8)),
    'post_status' => 'publish', 'comment_status' => 'open', 'post_author' => 1,
    'post_date' => current_time('mysql'),
], true);
if (is_wp_error($post)) throw new RuntimeException('Failed to seed calendar fixture.');
$add = static function (string $content, int $approved = 1) use ($post): int {
    $id = wp_insert_comment([
        'comment_post_ID' => $post, 'comment_content' => $content, 'comment_approved' => $approved,
        'comment_date' => current_time('mysql'), 'comment_author' => 'Calendar reader',
    ]);
    if (!$id) throw new RuntimeException('Failed to insert test comment.');
    return $id;
};

try {
    $check('publish article', 1, 0);
    $comment = $add('Pending', 0);
    $check('pending comment', 1, 0);
    wp_set_comment_status($comment, 'approve');
    $check('approved comment', 1, 1);
    $key = '_hfc_private_comment';
    add_comment_meta($comment, $key, '1', true);
    $check('private flag added', 1, 0);
    update_comment_meta($comment, $key, '0');
    $check('flag switched off', 1, 1);
    update_comment_meta($comment, $key, '1');
    $check('flag switched on', 1, 0);
    delete_comment_meta($comment, $key);
    $check('flag removed', 1, 1);
    $add('[secret]Legacy comment[/secret]');
    $check('legacy private comment', 1, 1);
    wp_set_comment_status($comment, 'hold');
    $check('approval withdrawn', 1, 0);
    $public = $add('Public');
    $check('new public comment', 1, 1);
    wp_update_post(['ID' => $post, 'post_status' => 'draft']);
    $check('article unpublished', 0, 0);
    wp_update_post(['ID' => $post, 'post_status' => 'publish']);
    $check('article republished', 1, 1);
    wp_update_post(['ID' => $post, 'post_password' => 'fixture']);
    $check('password protected', 0, 0);
    wp_update_post(['ID' => $post, 'post_password' => '']);
    $check('password removed', 1, 1);
    $term = wp_insert_term('Calendar ' . bin2hex(random_bytes(6)), 'category', [
        'description' => wp_json_encode(['lock' => true]),
    ]);
    if (is_wp_error($term)) throw new RuntimeException('Failed to create test category.');
    $termId = (int) $term['term_id'];
    wp_set_object_terms($post, [$termId], 'category', true);
    $check('restricted category', 0, 0);
    wp_update_term($termId, 'category', ['description' => wp_json_encode([
        'lock' => true, 'start' => gmdate('c', time() + DAY_IN_SECONDS)
    ])]);
    $check('outside restricted date range', 1, 1);
    wp_remove_object_terms($post, [$termId], 'category');
    $check('category removed', 1, 1);
    wp_delete_comment($public, true);
    $check('public comment deleted', 1, 0);
} finally {
    if ($termId) wp_delete_term($termId, 'category');
    if (!wp_delete_post($post, true)) throw new RuntimeException('Failed to remove test article.');
}
$check('article deleted and baseline restored', 0, 0);

remove_filter('pre_option_timezone_string', $zone);
HF_Stats::invalidate();
