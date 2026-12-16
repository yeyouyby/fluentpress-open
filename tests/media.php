<?php
// Offline tests for the theme's directory reader. No site configuration is used.
if (PHP_SAPI !== 'cli') exit;
define('ABSPATH', __DIR__);
function get_template_directory() { return dirname(__DIR__) . '/themes/fluentpress'; }
function get_stylesheet_directory() { return $GLOBALS['child']; }
function get_template_directory_uri() { return 'https://example.invalid/theme'; }
function get_stylesheet_directory_uri() { return 'https://example.invalid/child'; }
function trailingslashit($s) { return rtrim($s, '/') . '/'; }
function __($s, $domain) { return $s; }
function wp_getimagesize($path) { return @getimagesize($path); }
function mget($key, $fallback = null) { return $GLOBALS['options'][$key] ?? $fallback; }
function verify($result, string $label) {
    if (!$result) throw new RuntimeException($label);
}
require get_template_directory() . '/libs/MediaFolders.php';
$child = sys_get_temp_dir() . '/fp-media-' . bin2hex(random_bytes(8));
$options = [];
$dir = $child . '/assets/公开 素材';
mkdir($dir, 0700, true);
try {
    $covers = HF_Media_Folders::covers();
    verify(count($covers) === 4 && str_contains($covers[0]['src'], 'riverside.webp'), 'bundled sequence');
    verify(!empty($covers[0]['thumb']) && str_contains($covers[0]['srcset'], '720w'), 'responsive covers');
    verify(!HF_Media_Folders::tracks(), 'no sample music');
    foreach (['assets/../outside', '/outside', 'https://example.invalid', 'assets/.hidden', 'assets/link/../../file'] as $bad) {
        verify(!HF_Media_Folders::validPath($bad), 'invalid folder');
    }
    $options = ['coverDirectory' => 'assets/公开 素材', 'musicDirectory' => 'assets/公开 素材/'];
    $song = '曲目 2 - 星光 & 海';
    foreach (['.wav', '.lrc'] as $ext) file_put_contents($dir . '/' . $song . $ext, 'fixture');
    foreach (['曲目 10.mp3', '.ignore.m4a', 'other.txt', 'bad.png'] as $name) file_put_contents($dir . '/' . $name, 'fixture');
    foreach (['', '-thumb', '-small'] as $suffix) {
        copy(get_template_directory() . '/assets/images/covers/coast' . $suffix . '.webp', $dir . '/' . $song . $suffix . '.webp');
    }
    if (function_exists('symlink')) symlink($dir . '/曲目 10.mp3', $dir . '/linked.mp3');
    $tracks = HF_Media_Folders::tracks();
    verify(count($tracks) === 2 && $tracks[0]['artist'] === '曲目 2' && $tracks[0]['title'] === '星光 & 海', 'track order and names');
    verify(str_contains($tracks[0]['url'], '%26') && str_contains($tracks[0]['cover'], '.webp?') && str_contains($tracks[0]['lrc'], '.lrc?'), 'track extras');
    $covers = HF_Media_Folders::covers();
    verify(count($covers) === 1 && !empty($covers[0]['thumb']), 'custom image folder');
    echo "Media folder checks passed\n";
} finally {
    foreach (scandir($dir) as $name) if ($name !== '.' && $name !== '..') unlink($dir . '/' . $name);
    rmdir($dir);
    rmdir(dirname($dir));
    rmdir($child);
}
