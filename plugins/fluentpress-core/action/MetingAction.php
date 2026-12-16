<?php
/**
 * 公开音乐代理。只解析站长已发布的歌单和歌单内的媒体。
 */

if (!defined('ABSPATH')) exit;

class HFC_Meting_Action
{
    const FAIL_SENTINEL = '{"hfc_fail":1}';
    const MAX_TRACKS = 350;
    const PLAYLIST_TYPES = array('song', 'album', 'artist', 'playlist');
    const MEDIA_FIELDS = array('url' => 'url_id', 'pic' => 'pic_id', 'lrc' => 'lyric_id');
    private $cache;

    public function execute()
    {
    }

    public function action()
    {
        nocache_headers();
        if (self::requestString('do') === 'parse') {
            check_ajax_referer('hfc_meting_shortcode', 'nonce');
            if (!current_user_can('edit_posts')) {
                $this->jsonOut(array('code' => 403, 'msg' => 'permission denied'), 403);
            }
            $this->shortcode();
            return;
        }
        $this->api();
    }

    private static function requestString($key)
    {
        return isset($_REQUEST[$key]) && is_string($_REQUEST[$key]) ? wp_unslash($_REQUEST[$key]) : '';
    }

    public static function playlistType($server, $type, $id): bool
    {
        return (self::provider($server) && in_array($type, self::PLAYLIST_TYPES, true)
                || $server === 'local' && $type === 'playlist')
            && self::validId($id);
    }

    private static function provider($server): bool
    {
        return in_array($server, array('netease', 'tencent'), true);
    }

    private static function validId($id): bool
    {
        return is_string($id) && preg_match('/\A[A-Za-z0-9_-]{1,64}\z/D', $id) === 1;
    }

    private static function sourceAllowed($server, $type, $id, $context): bool
    {
        return self::playlistType($server, $type, $id)
            && (bool) apply_filters('hfc_meting_source_allowed', false, $server, $type, $id, $context);
    }

    private function api()
    {
        $server = self::requestString('server');
        $type = self::requestString('type');
        $id = self::requestString('id');
        $context = self::requestString('context');
        $this->cache = new HFC_CacheUtil('music');

        if ($context !== '' && (!preg_match('/\A(?:0|[1-9][0-9]{0,18})\z/D', $context)
            || (string) (int) $context !== $context)) {
            $this->deny();
        }
        $postId = (int) $context;
        if (self::sourceAllowed($server, $type, $id, $postId)) {
            if ($server === 'local') {
                $this->jsonOut($this->localPlaylist($id));
            }
            $this->jsonOut($this->playlistResponse($server, $type, $id, $postId));
        }

        $parentType = self::requestString('parent_type');
        $parentId = self::requestString('parent_id');
        if (!self::provider($server) || !isset(self::MEDIA_FIELDS[$type]) || !self::validId($id)
            || !self::sourceAllowed($server, $parentType, $parentId, $postId)) {
            $this->deny();
        }

        $field = self::MEDIA_FIELDS[$type];
        foreach ($this->cloudPlaylist($server, $parentType, $parentId) as $track) {
            if (isset($track[$field]) && $track[$field] === $id) {
                $this->media($server, $type, $id);
            }
        }
        $this->deny();
    }

    private function deny()
    {
        $this->jsonOut(array('code' => 403, 'msg' => 'source not available'), 403);
    }

    /**
     * 单站外呼预算。用数据库比较并更新，避免并发读写跨过上限。
     * 固定使用一个非自动加载记录，不按传入参数生成限流记录。
     */
    private function consumeUpstreamBudget(): bool
    {
        global $wpdb;
        $key = 'hfc_meting_upstream_budget';
        $window = intdiv(time(), 60);
        for ($attempt = 0; $attempt < 4; $attempt++) {
            $old = $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $key));
            if ($old === null) {
                $written = $wpdb->query($wpdb->prepare(
                    "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')",
                    $key,
                    $window . ':1'
                ));
            } else {
                list($slot, $count) = array_pad(explode(':', (string) $old, 2), 2, 0);
                $count = (int) $slot === $window ? (int) $count : 0;
                if ($count >= 90) {
                    break;
                }
                $written = $wpdb->query($wpdb->prepare(
                    "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s",
                    $window . ':' . ($count + 1),
                    $key,
                    $old
                ));
            }
            if ($written === 1) {
                return true;
            }
        }
        return false;
    }

    private function fetch($server, $type, $id)
    {
        if ($type !== 'pic' && !$this->consumeUpstreamBudget()) {
            header('Retry-After: 60');
            $this->jsonOut(array('code' => 429, 'msg' => 'music temporarily busy'), 429);
        }
        // Public playlists use the providers' anonymous endpoints only.
        $api = new HFC_Meting($server);
        $api->format(true);
        switch ($type) {
            case 'url':
                $rate = max(64, min(320, (int) hfc_get_option('bitrate', 128)));
                $value = $api->url($id, $rate);
                break;
            case 'pic':
                $value = $api->pic($id, 90);
                break;
            case 'lrc':
                $value = $api->lyric($id);
                break;
            default:
                $value = $api->$type($id);
                break;
        }
        return $api->error || !is_string($value) ? null : json_decode($value, true);
    }

    private static function key($server, $type, $id)
    {
        // 旧缓存可能含会员会话解析结果，独立命名自动隔离。
        $epoch = (string) get_option('hfc_music_cache_epoch', '');
        $rate = $type === 'url' ? ':' . hfc_get_option('bitrate', 128) : '';
        return 'public-v3:' . $epoch . ':' . $server . ':' . $type . ':' . $id . $rate;
    }

    private static function text($value, $length): string
    {
        return is_string($value) && strlen($value) <= $length ? sanitize_text_field($value) : '';
    }

    private function cloudPlaylist($server, $type, $id): array
    {
        $key = self::key($server, $type, $id);
        $cached = $this->cache->cacheRead($key);
        if ($cached !== false) {
            return $cached === self::FAIL_SENTINEL ? array() : (array) json_decode($cached, true);
        }
        $raw = $this->fetch($server, $type, $id);
        $tracks = array();
        foreach (array_slice(is_array($raw) ? $raw : array(), 0, self::MAX_TRACKS) as $track) {
            if (!is_array($track) || !isset($track['source']) || $track['source'] !== $server) {
                continue;
            }
            $ids = array();
            foreach (self::MEDIA_FIELDS as $field) {
                $value = $track[$field] ?? '';
                $value = is_int($value) ? (string) $value : $value;
                $ids[$field] = self::validId($value) ? $value : '';
            }
            if ($ids['url_id'] === '') {
                continue;
            }
            $artists = array();
            foreach (array_slice((array) ($track['artist'] ?? array()), 0, 12) as $name) {
                $artists[] = self::text($name, 256);
            }
            $tracks[] = $ids + array(
                'name' => self::text($track['name'] ?? '', 512),
                'artist' => implode(' / ', array_filter($artists)),
            );
        }
        $this->cache->cacheWrite($key, $tracks ? wp_json_encode($tracks) : self::FAIL_SENTINEL, $tracks ? 7200 : 600);
        return $tracks;
    }

    private function playlistResponse($server, $type, $id, $postId): array
    {
        $out = array();
        foreach ($this->cloudPlaylist($server, $type, $id) as $track) {
            $trackOut = array('name' => $track['name'], 'artist' => $track['artist']);
            foreach (array('url' => 'url', 'cover' => 'pic', 'lrc' => 'lrc') as $key => $mediaType) {
                $mediaId = $track[self::MEDIA_FIELDS[$mediaType]];
                $trackOut[$key] = $mediaId === '' ? '' : add_query_arg(
                    array(
                        'action'      => 'hfc_meting_api',
                        'server'      => $server,
                        'type'        => $mediaType,
                        'id'          => $mediaId,
                        'context'     => $postId,
                        'parent_type' => $type,
                        'parent_id'   => $id,
                    ),
                    admin_url('admin-ajax.php')
                );
            }
            $out[] = $trackOut;
        }
        return $out;
    }

    private function media($server, $type, $id)
    {
        $key = self::key($server, $type, $id);
        $cached = $this->cache->cacheRead($key);
        if ($cached === false) {
            $result = $this->fetch($server, $type, $id);
            $ttl = $type === 'url' ? 1200 : 86400;
            $hasMedia = is_array($result) && ($type === 'lrc' ? !empty($result['lyric']) : !empty($result['url']));
            $cached = $hasMedia ? wp_json_encode($result) : self::FAIL_SENTINEL;
            $this->cache->cacheWrite($key, $cached, $hasMedia ? $ttl : 300);
        }
        $result = json_decode($cached, true);
        if ($type === 'lrc') {
            header('Content-Type: text/plain; charset=utf-8');
            header('X-Content-Type-Options: nosniff');
            $lyric = is_string($result['lyric'] ?? null) ? substr($result['lyric'], 0, 65536) : '';
            $translation = is_string($result['tlyric'] ?? null) ? substr($result['tlyric'], 0, 65536) : '';
            echo $translation !== '' ? $this->lrctran($lyric, $translation) : $lyric;
            exit;
        }

        $url = is_string($result['url'] ?? null) ? $result['url'] : '';
        if ($type === 'url') {
            $url = str_replace(array('://m7c.', '://m8c.', 'http://'), array('://m7.', '://m8.', 'https://'), $url);
            $url = str_ireplace('ws.stream.qqmusic.qq.com', 'dl.stream.qqmusic.qq.com', $url);
        }
        $destination = HFC_Http::safeRedirectUrl($url);
        if ($destination === '') {
            if ($type === 'url') {
                $this->jsonOut(array('url' => '', 'size' => 0, 'br' => -1), 404);
            }
            $destination = HFC_CORE_URL . 'assets/image/link.svg';
        }
        wp_redirect($destination, 302);
        exit;
    }

    private function localPlaylist($id): array
    {
        $playlists = HFC_Options::localPlaylists();
        $tracks = array();
        foreach (array_slice((array) ($playlists[strtolower($id)] ?? array()), 0, self::MAX_TRACKS) as $song) {
            if (!is_array($song) || !is_string($song['url'] ?? null)) {
                continue;
            }
            $url = esc_url_raw($song['url'], array('https', 'http'));
            if ($url === '') {
                continue;
            }
            $tracks[] = array(
                'name' => self::text($song['name'] ?? '', 512),
                'artist' => self::text($song['artist'] ?? '', 512),
                'url' => $url,
                'cover' => esc_url_raw((string) ($song['cover'] ?? ''), array('https', 'http')),
                'lrc' => esc_url_raw((string) ($song['lrc'] ?? ''), array('https', 'http')),
            );
        }
        return $tracks;
    }

    /**
     * 音乐链接 → 短代码（原 do=parse）。
     * 支持网易云/QQ 音乐 单曲/歌单/专辑/歌手链接；JSON 数组输入输出本地 [Music] 短代码组。
     */
    private function shortcode()
    {
        $url = trim(self::requestString('data'));
        if ($url === '' || strlen($url) > 32768) {
            header('Content-Type: text/plain; charset=utf-8');
            echo '';
            exit;
        }

        // 本地 JSON 歌单输入
        if (strpos($url, '[') === 0) {
            $songs = json_decode($url, true);
            if (is_array($songs)) {
                $out = "[hplayer]\n";
                $count = 0;
                foreach ($songs as $song) {
                    if (!is_array($song) || empty($song['url']) || $count >= 100) {
                        continue;
                    }
                    $out .= sprintf(
                        "[Music title=\"%s\" author=\"%s\" url=\"%s\" pic=\"%s\" lrc=\"%s\"/]\n",
                        esc_attr(isset($song['name']) ? $song['name'] : ''),
                        esc_attr(isset($song['artist']) ? $song['artist'] : ''),
                        esc_url(isset($song['url']) ? $song['url'] : ''),
                        esc_url(isset($song['cover']) ? $song['cover'] : ''),
                        esc_url(isset($song['lrc']) ? $song['lrc'] : '')
                    );
                    $count++;
                }
                $out .= "[/hplayer]\n";
                header('Content-Type: text/plain; charset=utf-8');
                echo $out;
                exit;
            }
        }

        $server = 'netease';
        $id = '';
        $type = '';
        if (strpos($url, '163.com') !== false) {
            $server = 'netease';
            if (preg_match('/playlist\/?(\?id=)?(\d+)/i', $url, $m)) {
                list($id, $type) = array($m[2], 'playlist');
            } elseif (preg_match('/toplist\/?(\?id=)?(\d+)/i', $url, $m)) {
                list($id, $type) = array($m[2], 'playlist');
            } elseif (preg_match('/album\/?(\?id=)?(\d+)/i', $url, $m)) {
                list($id, $type) = array($m[2], 'album');
            } elseif (preg_match('/song\/?(\?id=)?(\d+)/i', $url, $m)) {
                list($id, $type) = array($m[2], 'song');
            } elseif (preg_match('/artist\/?(\?id=)?(\d+)/i', $url, $m)) {
                list($id, $type) = array($m[2], 'artist');
            }
        } elseif (strpos($url, 'qq.com') !== false) {
            $server = 'tencent';
            if (preg_match('/playsquare\/([^\.\/\?]+)/i', $url, $m)) {
                list($id, $type) = array($m[1], 'playlist');
            } elseif (preg_match('/playlist\/([^\.\/\?]+)/i', $url, $m)) {
                list($id, $type) = array($m[1], 'playlist');
            } elseif (preg_match('/album\/([^\.\/\?]+)/i', $url, $m)) {
                list($id, $type) = array($m[1], 'album');
            } elseif (preg_match('/songDetail\/([^\.\/\?]+)/i', $url, $m)) {
                list($id, $type) = array($m[1], 'song');
            } elseif (preg_match('/song\/([^\.\/\?]+)/i', $url, $m)) {
                list($id, $type) = array($m[1], 'song');
            } elseif (preg_match('/singer\/([^\.\/\?]+)/i', $url, $m)) {
                list($id, $type) = array($m[1], 'artist');
            }
        } else {
            // 未知链接：输出自定义单曲短代码模板（与原实现一致）
            header('Content-Type: text/plain; charset=utf-8');
            echo "[hplayer]\n[Music title=\"歌曲名\" author=\"歌手\" url=\"" . esc_url($url) . "\" pic=\"图片文件URL\" lrc=\"歌词文件URL\"/]\n[/hplayer]\n";
            exit;
        }

        header('Content-Type: text/plain; charset=utf-8');
        if ($id === '' || $type === '') {
            echo '';
            exit;
        }
        echo "[hplayer]\n[Music server=\"{$server}\" id=\"" . esc_attr($id) . "\" type=\"{$type}\"/]\n[/hplayer]\n";
        exit;
    }

    private function jsonOut($data, $code = 200)
    {
        status_header($code);
        header('Content-Type: application/json; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        echo wp_json_encode($data);
        exit;
    }

    private function lrctrim($lyrics)
    {
        $lyrics = explode("\n", (string) $lyrics);
        $data = array();
        foreach ($lyrics as $key => $lyric) {
            preg_match('/\[(\d{2}):(\d{2}[\.:]?\d*)]/', $lyric, $lrcTimes);
            $lrcText = preg_replace('/\[(\d{2}):(\d{2}[\.:]?\d*)]/', '', $lyric);
            if (empty($lrcTimes)) {
                continue;
            }
            $lrcTimes = intval($lrcTimes[1]) * 60000 + intval(floatval($lrcTimes[2]) * 1000);
            $lrcText = preg_replace('/\s\s+/', ' ', $lrcText);
            $lrcText = trim($lrcText);
            $data[] = array($lrcTimes, $key, $lrcText);
        }
        sort($data);
        return $data;
    }

    private function lrctran($lyric, $tlyric)
    {
        $lyric = $this->lrctrim($lyric);
        $tlyric = $this->lrctrim($tlyric);
        $len1 = count($lyric);
        $len2 = count($tlyric);
        $result = '';
        for ($i = 0, $j = 0; $i < $len1 && $j < $len2; $i++) {
            while ($lyric[$i][0] > $tlyric[$j][0] && $j + 1 < $len2) {
                $j++;
            }
            if ($lyric[$i][0] == $tlyric[$j][0]) {
                $tlyric[$j][2] = str_replace('/', '', $tlyric[$j][2]);
                if (!empty($tlyric[$j][2])) {
                    $lyric[$i][2] .= " ({$tlyric[$j][2]})";
                }
                $j++;
            }
        }
        for ($i = 0; $i < $len1; $i++) {
            $t = $lyric[$i][0];
            $result .= sprintf("[%02d:%02d.%03d]%s\n", $t / 60000, $t % 60000 / 1000, $t % 1000, $lyric[$i][2]);
        }
        return $result;
    }
}
