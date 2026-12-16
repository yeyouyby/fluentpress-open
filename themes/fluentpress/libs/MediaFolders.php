<?php
/** Public media from a selected directory inside the theme's assets tree. */
if (!defined('ABSPATH')) exit;

final class HF_Media_Folders
{
    const COVERS = 'assets/images/covers/';
    const MUSIC = 'assets/music/';
    private const IMAGES = array('jpg', 'jpeg', 'webp', 'png', 'avif');
    private const AUDIO = array('mp3', 'm4a', 'ogg', 'opus', 'wav', 'flac');
    private static $cache = array();

    public static function validPath($value): bool
    {
        if (!is_string($value) || strlen($value) > 220) return false;
        return $value === '' || (bool) preg_match('~^assets(?:/[\pL\pN_-][\pL\pN _.()-]*)+/?$~uD', $value);
    }

    /** Return the first existing theme directory. An empty child directory is deliberate. */
    private static function files(string $key, string $default): array
    {
        $path = mget($key, $default);
        if (!self::validPath($path)) return array();
        $path = $path === '' ? rtrim($default, '/') : rtrim($path, '/');
        $roots = array(get_stylesheet_directory() => get_stylesheet_directory_uri(),
                       get_template_directory() => get_template_directory_uri());
        foreach ($roots as $dir => $uri) {
            $root = realpath($dir);
            if (!$root) continue;
            $dir = $root;
            foreach (explode('/', $path) as $part) {
                $dir .= DIRECTORY_SEPARATOR . $part;
                if (is_link($dir)) return array();
                if (!is_dir($dir)) continue 2;
            }
            if (!is_readable($dir)) return array();
            $base = trailingslashit($uri) . implode('/', array_map('rawurlencode', explode('/', $path))) . '/';
            $allowed = $key === 'musicDirectory' ? array_merge(self::AUDIO, self::IMAGES, array('lrc')) : self::IMAGES;
            $files = array();
            foreach (scandir($dir, SCANDIR_SORT_NONE) ?: array() as $name) {
                if ($name[0] === '.' || !preg_match('/^[^\x00-\x1f\x7f]+$/uD', $name)) continue;
                $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
                if (!in_array($ext, $allowed, true)) continue;
                $file = $dir . DIRECTORY_SEPARATOR . $name;
                if (is_link($file) || !is_file($file) || !is_readable($file) || !filesize($file)) continue;
                $files[$name] = array(
                    'path' => $file, 'ext' => $ext, 'stem' => substr($name, 0, -strlen($ext) - 1),
                    'src' => $base . rawurlencode($name) . '?ver=' . filemtime($file),
                );
            }
            uksort($files, 'strnatcasecmp');
            return $files;
        }
        return array();
    }

    private static function size(array $file): ?array
    {
        $info = wp_getimagesize($file['path']);
        if (!$info || !in_array($info['mime'] ?? '', array('image/jpeg','image/webp','image/png','image/avif'), true)) return null;
        return array((int) $info[0], (int) $info[1]);
    }

    public static function covers(): array
    {
        $key = 'cover:' . get_stylesheet_directory() . ':' . (string) mget('coverDirectory', self::COVERS);
        if (isset(self::$cache[$key])) return self::$cache[$key];
        $files = self::files('coverDirectory', self::COVERS);
        $labels = array('riverside' => __('江畔', 'fluentpress'), 'reading-desk' => __('书桌', 'fluentpress'),
                        'railway' => __('车站', 'fluentpress'), 'coast' => __('海岸', 'fluentpress'));
        $images = array_filter($files, static function ($file) {
            return !preg_match('/-(small|thumb)$/iD', $file['stem']);
        });
        // Keep the original carousel sequence when the bundled four covers are used.
        $order = array_fill_keys(array_map(static fn($name) => $name . '.webp', array_keys($labels)), null);
        if (!array_diff_key($images, $order)) $images = array_replace($order, $images);
        $covers = array();
        foreach ($images as $file) {
            if (!$file || !($size = self::size($file))) continue;
            $stem = $file['stem'];
            $suffix = substr($file['path'], -strlen($file['ext']) - 1);
            $small = $files[$stem . '-small' . $suffix] ?? null;
            $thumb = $files[$stem . '-thumb' . $suffix] ?? null;
            $set = '';
            if ($small && ($sm = self::size($small)) && $sm[0] < $size[0]) {
                $set = $small['src'] . ' ' . $sm[0] . 'w, ' . $file['src'] . ' ' . $size[0] . 'w';
            }
            $thumbSize = $thumb ? self::size($thumb) : null;
            $covers[] = array(
                'src' => $file['src'], 'srcset' => $set, 'width' => $size[0], 'height' => $size[1],
                'label' => $labels[$stem] ?? $stem, 'night_art' => true,
                'thumb' => $thumbSize ? array($thumb['src'], $thumbSize[0], $thumbSize[1]) : null,
            );
            if (count($covers) === 8) break;
        }
        return self::$cache[$key] = $covers;
    }

    public static function tracks(): array
    {
        $key = 'music:' . get_stylesheet_directory() . ':' . (string) mget('musicDirectory', self::MUSIC);
        if (isset(self::$cache[$key])) return self::$cache[$key];
        $files = self::files('musicDirectory', self::MUSIC);
        $extras = $tracks = array();
        foreach ($files as $file) {
            $extras[$file['stem']][$file['ext']] = $file;
        }
        foreach ($files as $file) {
            if (!in_array($file['ext'], self::AUDIO, true)) continue;
            $stem = $file['stem'];
            $parts = explode(' - ', $stem, 2);
            $track = array('title' => $parts[1] ?? $stem, 'artist' => isset($parts[1]) ? $parts[0] : '',
                           'url' => $file['src'], 'lrc' => $extras[$stem]['lrc']['src'] ?? '');
            foreach (self::IMAGES as $ext) {
                $art = $extras[$stem][$ext] ?? null;
                if ($art && self::size($art)) {
                    $track['cover'] = $art['src'];
                    break;
                }
            }
            $tracks[] = $track;
            if (count($tracks) === 100) break;
        }
        return self::$cache[$key] = $tracks;
    }
}
