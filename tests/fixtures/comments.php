<?php
// CLI helper for tests/comments.mjs. Operates on a disposable, offline SQLite site only.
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
    || !has_filter('pre_wp_mail') || !HF_CommentContent::usesAjaxComments()) {
    throw new RuntimeException('Expected an isolated local SQLite site with mail intercepted and AJAX comments enabled.');
}

$run = $argv[2] ?? '';
if (!preg_match('/^[a-f0-9]{16}$/D', $run)) exit(2);
$title = 'Comment test ' . $run;
if ($argv[1] === 'seed') {
    $post = wp_insert_post([
        'post_title' => $title, 'post_status' => 'publish', 'comment_status' => 'open',
        'post_content' => 'Test comments', 'post_author' => 1,
    ], true);
    if (is_wp_error($post)) throw new RuntimeException('Could not create comment fixture.');
    // Omitted values represent missing metadata, not a stored zero.
    $ids = [];
    foreach ([[null, null], [7, null], [null, 2], [21, 3], [10, 0]] as $i => [$old, $current]) {
        $id = wp_insert_comment([
            'comment_post_ID' => $post, 'comment_approved' => 1,
            'comment_author' => 'Reader ' . $i,
            'comment_author_email' => "reader-$run-$i@example.invalid",
            'comment_content' => "Public $i",
            'comment_date' => wp_date('Y-m-d H:i:s', time() - HOUR_IN_SECONDS),
            'comment_date_gmt' => gmdate('Y-m-d H:i:s', time() - HOUR_IN_SECONDS),
        ]);
        if (!$id) throw new RuntimeException('Could not create comment.');
        if ($old !== null) add_comment_meta($id, 'stars', $old);
        if ($current !== null) add_comment_meta($id, '_hfc_like_count', $current);
        $ids[] = $id;
    }
    echo wp_json_encode([
        'post' => $post, 'ids' => $ids, 'url' => get_permalink($post),
        'interval' => (int) hfc_get_option('comment_interval', 60),
    ]);
    exit;
}

$post = (int) ($argv[3] ?? 0);
if (!$post || get_post_field('post_title', $post, 'raw') !== $title) exit(2);
if ($argv[1] === 'remove') {
    if (!wp_delete_post($post, true)) exit(1);
} elseif ($argv[1] === 'read') {
    $rows = [];
    foreach (get_comments(['post_id' => $post, 'status' => 'approve']) as $comment) {
        $id = $comment->comment_ID;
        $rows[$id] = [
            metadata_exists('comment', $id, 'stars') ? get_comment_meta($id, 'stars', true) : null,
            get_comment_meta($id, '_hfc_like_count', true),
            (bool) get_comment_meta($id, '_hfc_private_comment', true),
        ];
    }
    echo wp_json_encode($rows);
}
