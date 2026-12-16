<?php
/**
 * Meting 音乐解析库 —— 移植自原插件 libs/Meting.php（Metowolf\Meting 1.5.7，MIT）。
 * WP 化改动：
 *  - 类名 Metowolf\Meting → HFC_Meting（插件命名契约 HFC_）；
 *  - 仅保留网易云 / QQ 音乐两家音源（虾米/酷狗/百度已停止服务，移除）；
 *  - 原 curl 直连（关证书校验、3 次重试、无响应上限、可配代理）→ HFC_Http 守卫的直连抓取：
 *    host 白名单 + 拒绝私网 + timeout + limit_response_size + 不跟随重定向 + 强制证书校验；
 *  - 移除 mcrypt 回退与 utf8_encode（PHP 8.2 兼容），openssl 必需；
 *  - 公开方法名 site/cookie/format/search/song/album/artist/playlist/url/lyric/pic 与原库一致。
 */

if (!defined('ABSPATH')) exit;

class HFC_Meting
{
    const VERSION = '1.5.7-hfc';

    public $raw = '';
    public $data;
    public $info = array();
    public $error = 0;
    public $status = '';

    public $server;
    public $format = false;
    public $header = array();

    /** @var array url() 码率暂存（原动态属性 $temp，PHP8.2 需显式声明） */
    private $temp = array();

    public function __construct($value = 'netease')
    {
        $this->site($value);
    }

    public function site($value)
    {
        $suppose = array('netease', 'tencent');
        $this->server = in_array($value, $suppose, true) ? $value : 'netease';
        $this->header = $this->curlset();

        return $this;
    }

    public function cookie($value)
    {
        $this->header['Cookie'] = $value;

        return $this;
    }

    public function format($value = true)
    {
        $this->format = $value;

        return $this;
    }

    private function exec($api)
    {
        if (isset($api['encode'])) {
            $api = call_user_func_array(array($this, $api['encode']), array($api));
        }
        if ($api['method'] === 'GET') {
            if (isset($api['body'])) {
                $api['url'] .= '?' . http_build_query($api['body']);
                $api['body'] = null;
            }
        }

        $this->curl($api['url'], $api['body']);

        if (!$this->format) {
            return $this->raw;
        }

        $this->data = $this->raw;

        if (isset($api['decode'])) {
            $this->data = call_user_func_array(array($this, $api['decode']), array($this->data));
        }
        if (isset($api['format'])) {
            $this->data = $this->clean($this->data, $api['format']);
        }

        return $this->data;
    }

    /** 单次请求，失败由上层缓存兜底。 */
    private function curl($url, $payload = null)
    {
        $args = array(
            'headers' => $this->header,
        );
        if ($payload !== null) {
            $args['method'] = 'POST';
            $args['body'] = is_array($payload) ? http_build_query($payload) : $payload;
        } else {
            $args['method'] = 'GET';
        }

        $response = HFC_Http::request($url, $args, HFC_Http::METING_HOSTS);
        if (is_wp_error($response)) {
            $this->raw = '';
            $this->error = 1;
            $this->status = $response->get_error_message();
            $this->info = array();
        } else {
            $this->raw = HFC_Http::body($response);
            $this->error = $this->raw === '' ? 1 : 0;
            $this->status = '';
            $this->info = array('http_code' => (int) wp_remote_retrieve_response_code($response));
        }

        return $this;
    }

    private function pickup($array, $rule)
    {
        $t = explode('.', $rule);
        foreach ($t as $vo) {
            if (!is_array($array) || !isset($array[$vo])) {
                return array();
            }
            $array = $array[$vo];
        }

        return $array;
    }

    private function clean($raw, $rule)
    {
        $raw = json_decode((string) $raw, true);
        if (!is_array($raw)) {
            return json_encode(array());
        }
        if (!empty($rule)) {
            $raw = $this->pickup($raw, $rule);
        }
        if (!is_array($raw)) {
            return json_encode(array());
        }
        if (!isset($raw[0]) && count($raw)) {
            $raw = array($raw);
        }
        $result = array_map(array($this, 'format_' . $this->server), $raw);
        $result = array_values(array_filter($result, function ($vo) {
            return $vo !== null;
        }));

        return json_encode($result);
    }

    public function search($keyword, $option = null)
    {
        switch ($this->server) {
            case 'netease':
                $api = array(
                    'method' => 'POST',
                    'url'    => 'https://music.163.com/api/cloudsearch/pc',
                    'body'   => array(
                        's'      => $keyword,
                        'type'   => isset($option['type']) ? $option['type'] : 1,
                        'limit'  => isset($option['limit']) ? $option['limit'] : 30,
                        'total'  => 'true',
                        'offset' => isset($option['page'], $option['limit']) ? ($option['page'] - 1) * $option['limit'] : 0,
                    ),
                    'encode' => 'netease_AESCBC',
                    'format' => 'result.songs',
                );
                break;
            case 'tencent':
                $api = array(
                    'method' => 'GET',
                    'url'    => 'https://c.y.qq.com/soso/fcgi-bin/client_search_cp',
                    'body'   => array(
                        'format'   => 'json',
                        'p'        => isset($option['page']) ? $option['page'] : 1,
                        'n'        => isset($option['limit']) ? $option['limit'] : 30,
                        'w'        => $keyword,
                        'aggr'     => 1,
                        'lossless' => 1,
                        'cr'       => 1,
                        'new_json' => 1,
                    ),
                    'format' => 'data.song.list',
                );
                break;
            default:
                return json_encode(array());
        }

        return $this->exec($api);
    }

    public function song($id)
    {
        switch ($this->server) {
            case 'netease':
                $api = array(
                    'method' => 'POST',
                    'url'    => 'https://music.163.com/api/v3/song/detail/',
                    'body'   => array(
                        'c' => '[{"id":' . intval($id) . ',"v":0}]',
                    ),
                    'encode' => 'netease_AESCBC',
                    'format' => 'songs',
                );
                break;
            case 'tencent':
                $api = array(
                    'method' => 'GET',
                    'url'    => 'https://c.y.qq.com/v8/fcg-bin/fcg_play_single_song.fcg',
                    'body'   => array(
                        'songmid'  => $id,
                        'platform' => 'yqq',
                        'format'   => 'json',
                    ),
                    'format' => 'data',
                );
                break;
            default:
                return json_encode(array());
        }

        return $this->exec($api);
    }

    public function album($id)
    {
        switch ($this->server) {
            case 'netease':
                $api = array(
                    'method' => 'POST',
                    'url'    => 'https://music.163.com/api/v1/album/' . intval($id),
                    'body'   => array(
                        'total'         => 'true',
                        'offset'        => '0',
                        'id'            => $id,
                        'limit'         => '1000',
                        'ext'           => 'true',
                        'private_cloud' => 'true',
                    ),
                    'encode' => 'netease_AESCBC',
                    'format' => 'songs',
                );
                break;
            case 'tencent':
                $api = array(
                    'method' => 'GET',
                    'url'    => 'https://c.y.qq.com/v8/fcg-bin/fcg_v8_album_detail_cp.fcg',
                    'body'   => array(
                        'albummid' => $id,
                        'platform' => 'mac',
                        'format'   => 'json',
                        'newsong'  => 1,
                    ),
                    'format' => 'data.getSongInfo',
                );
                break;
            default:
                return json_encode(array());
        }

        return $this->exec($api);
    }

    public function artist($id, $limit = 50)
    {
        switch ($this->server) {
            case 'netease':
                $api = array(
                    'method' => 'POST',
                    'url'    => 'https://music.163.com/api/v1/artist/' . intval($id),
                    'body'   => array(
                        'ext'           => 'true',
                        'private_cloud' => 'true',
                        'top'           => $limit,
                        'id'            => $id,
                    ),
                    'encode' => 'netease_AESCBC',
                    'format' => 'hotSongs',
                );
                break;
            case 'tencent':
                $api = array(
                    'method' => 'GET',
                    'url'    => 'https://c.y.qq.com/v8/fcg-bin/fcg_v8_singer_track_cp.fcg',
                    'body'   => array(
                        'singermid' => $id,
                        'begin'     => 0,
                        'num'       => $limit,
                        'order'     => 'listen',
                        'platform'  => 'mac',
                        'newsong'   => 1,
                    ),
                    'format' => 'data.list',
                );
                break;
            default:
                return json_encode(array());
        }

        return $this->exec($api);
    }

    public function playlist($id)
    {
        switch ($this->server) {
            case 'netease':
                $api = array(
                    'method' => 'POST',
                    'url'    => 'https://music.163.com/api/v6/playlist/detail',
                    'body'   => array(
                        's'  => '0',
                        'id' => $id,
                        'n'  => '1000',
                        't'  => '0',
                    ),
                    'encode' => 'netease_AESCBC',
                    'format' => 'playlist.tracks',
                );
                break;
            case 'tencent':
                $api = array(
                    'method' => 'GET',
                    'url'    => 'https://c.y.qq.com/v8/fcg-bin/fcg_v8_playlist_cp.fcg',
                    'body'   => array(
                        'id'       => $id,
                        'format'   => 'json',
                        'newsong'  => 1,
                        'platform' => 'jqspaframe.json',
                    ),
                    'format' => 'data.cdlist.0.songlist',
                );
                break;
            default:
                return json_encode(array());
        }

        return $this->exec($api);
    }

    public function url($id, $br = 320)
    {
        switch ($this->server) {
            case 'netease':
                $api = array(
                    'method' => 'POST',
                    'url'    => 'https://music.163.com/api/song/enhance/player/url',
                    'body'   => array(
                        'ids' => array($id),
                        'br'  => $br * 1000,
                    ),
                    'encode' => 'netease_AESCBC',
                    'decode' => 'netease_url',
                );
                break;
            case 'tencent':
                $api = array(
                    'method' => 'GET',
                    'url'    => 'https://c.y.qq.com/v8/fcg-bin/fcg_play_single_song.fcg',
                    'body'   => array(
                        'songmid'  => $id,
                        'platform' => 'yqq',
                        'format'   => 'json',
                    ),
                    'decode' => 'tencent_url',
                );
                break;
            default:
                return json_encode(array('url' => '', 'size' => 0, 'br' => -1));
        }
        $this->temp['br'] = $br;

        return $this->exec($api);
    }

    public function lyric($id)
    {
        switch ($this->server) {
            case 'netease':
                $api = array(
                    'method' => 'POST',
                    'url'    => 'https://music.163.com/api/song/lyric',
                    'body'   => array(
                        'id' => $id,
                        'os' => 'linux',
                        'lv' => -1,
                        'kv' => -1,
                        'tv' => -1,
                    ),
                    'encode' => 'netease_AESCBC',
                    'decode' => 'netease_lyric',
                );
                break;
            case 'tencent':
                $api = array(
                    'method' => 'GET',
                    'url'    => 'https://c.y.qq.com/lyric/fcgi-bin/fcg_query_lyric_new.fcg',
                    'body'   => array(
                        'songmid' => $id,
                        'g_tk'    => '5381',
                    ),
                    'decode' => 'tencent_lyric',
                );
                break;
            default:
                return json_encode(array('lyric' => '', 'tlyric' => ''));
        }

        return $this->exec($api);
    }

    public function pic($id, $size = 300)
    {
        $size = intval($size);
        switch ($this->server) {
            case 'netease':
                $url = 'https://p3.music.126.net/' . $this->netease_encryptId($id) . '/' . $id . '.jpg?param=' . $size . 'y' . $size;
                break;
            case 'tencent':
                $url = 'https://y.gtimg.cn/music/photo_new/T002R' . $size . 'x' . $size . 'M000' . $id . '.jpg?max_age=2592000';
                break;
            default:
                $url = '';
        }

        return json_encode(array('url' => $url));
    }

    private function curlset()
    {
        switch ($this->server) {
            case 'netease':
                return array(
                    'Referer'         => 'https://music.163.com/',
                    // 旧客户端标识（os=osx; appver=1.5.9）会被音源接口判为风险环境返回 -460。
                    // 实测 os=pc + appver=2.9.7 可正常返回音源，故改用该组合。
                    'Cookie'          => 'os=pc; appver=2.9.7; channel=netease',
                    'User-Agent'      => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
                    'Accept'          => '*/*',
                    'Accept-Language' => 'zh-CN,zh;q=0.8',
                    'Content-Type'    => 'application/x-www-form-urlencoded',
                );
            case 'tencent':
                return array(
                    'Referer'         => 'https://y.qq.com',
                    'User-Agent'      => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_13_5) AppleWebKit/605.1.15 (KHTML, like Gecko)',
                    'Accept'          => '*/*',
                    'Accept-Language' => 'zh-CN,zh;q=0.8',
                    'Content-Type'    => 'application/x-www-form-urlencoded',
                );
        }
        return array();
    }

    private function getRandomHex($length)
    {
        return bin2hex(random_bytes((int) ($length / 2)));
    }

    private function bchexdec($hex)
    {
        $dec = '0';
        $len = strlen($hex);
        for ($i = 1; $i <= $len; $i++) {
            $dec = bcadd($dec, bcmul(strval(hexdec($hex[$i - 1])), bcpow('16', strval($len - $i))));
        }

        return $dec;
    }

    private function bcdechex($dec)
    {
        $hex = '';
        do {
            $last = bcmod($dec, '16');
            $hex = dechex((int) $last) . $hex;
            $dec = bcdiv(bcsub($dec, $last), '16');
        } while (bccomp($dec, '0') > 0);

        return $hex;
    }

    private function str2hex($string)
    {
        $hex = '';
        for ($i = 0; $i < strlen($string); $i++) {
            $hexCode = dechex(ord($string[$i]));
            $hex .= substr('0' . $hexCode, -2);
        }

        return $hex;
    }

    /** 网易云 weapi AES-CBC 双层加密 + RSA secKey（openssl 必需；bcmath 可选，缺失时用固定 secKey） */
    private function netease_AESCBC($api)
    {
        $modulus = '157794750267131502212476817800345498121872783333389747424011531025366277535262539913701806290766479189477533597854989606803194253978660329941980786072432806427833685472618792592200595694346872951301770580765135349259590167490536138082469680638514416594216629258349130257685001248172188325316586707301643237607';
        $pubkey = '65537';
        $nonce = '0CoJUm6Qyw8W8jud';
        $vi = '0102030405060708';

        if (!function_exists('openssl_encrypt')) {
            $this->error = 1;
            $this->status = 'openssl extension required';
            return $api;
        }

        $skey = extension_loaded('bcmath') ? $this->getRandomHex(16) : 'B3v3kH4vRPWRJFfH';

        $body = json_encode($api['body']);
        $body = openssl_encrypt($body, 'aes-128-cbc', $nonce, false, $vi);
        $body = openssl_encrypt($body, 'aes-128-cbc', $skey, false, $vi);

        if (extension_loaded('bcmath')) {
            // skey 为 ASCII 十六进制串，strrev 即可（原 utf8_encode 在 PHP8.2 已废弃，对 ASCII 无作用）
            $skey = strrev($skey);
            $skey = $this->bchexdec($this->str2hex($skey));
            $skey = bcpowmod($skey, $pubkey, $modulus);
            $skey = $this->bcdechex($skey);
            $skey = str_pad($skey, 256, '0', STR_PAD_LEFT);
        } else {
            $skey = '85302b818aea19b68db899c25dac229412d9bba9b3fcfe4f714dc016bc1686fc446a08844b1f8327fd9cb623cc189be00c5a365ac835e93d4858ee66f43fdc59e32aaed3ef24f0675d70172ef688d376a4807228c55583fe5bac647d10ecef15220feef61477c28cae8406f6f9896ed329d6db9f88757e31848a6c2ce2f94308';
        }

        $api['url'] = str_replace('/api/', '/weapi/', $api['url']);
        $api['body'] = array(
            'params'    => $body,
            'encSecKey' => $skey,
        );

        return $api;
    }

    private function netease_encryptId($id)
    {
        $magic = str_split('3go8&$8*3*3h0k(2)2');
        $song_id = str_split((string) $id);
        for ($i = 0; $i < count($song_id); $i++) {
            $song_id[$i] = chr(ord($song_id[$i]) ^ ord($magic[$i % count($magic)]));
        }
        $result = base64_encode(md5(implode('', $song_id), true));
        $result = str_replace(array('/', '+'), array('_', '-'), $result);

        return $result;
    }

    private function netease_url($result)
    {
        $data = json_decode((string) $result, true);
        if (isset($data['data'][0]['uf']['url'])) {
            $data['data'][0]['url'] = $data['data'][0]['uf']['url'];
        }
        if (isset($data['data'][0]['url']) && $data['data'][0]['url']) {
            $url = array(
                'url'  => $data['data'][0]['url'],
                'size' => isset($data['data'][0]['size']) ? $data['data'][0]['size'] : 0,
                'br'   => isset($data['data'][0]['br']) ? $data['data'][0]['br'] / 1000 : -1,
            );
        } else {
            $url = array(
                'url'  => '',
                'size' => 0,
                'br'   => -1,
            );
        }

        return json_encode($url);
    }

    private function tencent_url($result)
    {
        $data = json_decode((string) $result, true);
        if (!isset($data['data'][0]['mid'], $data['data'][0]['file']['media_mid'])) {
            return json_encode(array('url' => '', 'size' => 0, 'br' => -1));
        }
        $guid = mt_rand() % 10000000000;

        $type = array(
            array('size_320mp3', 320, 'M800', 'mp3'),
            array('size_192aac', 192, 'C600', 'm4a'),
            array('size_128mp3', 128, 'M500', 'mp3'),
            array('size_96aac', 96, 'C400', 'm4a'),
            array('size_48aac', 48, 'C200', 'm4a'),
            array('size_24aac', 24, 'C100', 'm4a'),
        );

        $payload = array(
            'req_0' => array(
                'module' => 'vkey.GetVkeyServer',
                'method' => 'CgiGetVkey',
                'param'  => array(
                    'guid'      => (string) $guid,
                    'songmid'   => array(),
                    'filename'  => array(),
                    'songtype'  => array(),
                    'uin'       => '0',
                    'loginflag' => 1,
                    'platform'  => '20',
                ),
            ),
        );

        foreach ($type as $vo) {
            $payload['req_0']['param']['songmid'][] = $data['data'][0]['mid'];
            $payload['req_0']['param']['filename'][] = $vo[2] . $data['data'][0]['file']['media_mid'] . '.' . $vo[3];
            $payload['req_0']['param']['songtype'][] = isset($data['data'][0]['type']) ? $data['data'][0]['type'] : 0;
        }

        $api = array(
            'method' => 'GET',
            'url'    => 'https://u.y.qq.com/cgi-bin/musicu.fcg',
            'body'   => array(
                'format'      => 'json',
                'platform'    => 'yqq.json',
                'needNewCode' => 0,
                'data'        => json_encode($payload),
            ),
        );
        $response = json_decode((string) $this->exec($api), true);
        $vkeys = isset($response['req_0']['data']['midurlinfo']) ? $response['req_0']['data']['midurlinfo'] : array();
        $sip = isset($response['req_0']['data']['sip'][0]) ? $response['req_0']['data']['sip'][0] : '';

        $url = array();
        foreach ($type as $index => $vo) {
            if (!empty($data['data'][0]['file'][$vo[0]]) && $vo[1] <= $this->temp['br']) {
                if (!empty($vkeys[$index]['vkey']) && !empty($vkeys[$index]['purl'])) {
                    $url = array(
                        'url'  => $sip . $vkeys[$index]['purl'],
                        'size' => $data['data'][0]['file'][$vo[0]],
                        'br'   => $vo[1],
                    );
                    break;
                }
            }
        }
        if (!isset($url['url'])) {
            $url = array(
                'url'  => '',
                'size' => 0,
                'br'   => -1,
            );
        }

        return json_encode($url);
    }

    private function netease_lyric($result)
    {
        $result = json_decode((string) $result, true);
        $data = array(
            'lyric'  => isset($result['lrc']['lyric']) ? $result['lrc']['lyric'] : '',
            'tlyric' => isset($result['tlyric']['lyric']) ? $result['tlyric']['lyric'] : '',
        );

        return json_encode($data);
    }

    private function tencent_lyric($result)
    {
        $result = (string) $result;
        // 原实现固定 substr(18,-1) 剥离 JSONP 包裹；此处兼容裸 JSON 与回调包裹两种形态
        if (strpos($result, 'MusicJsonCallback') === 0) {
            $result = substr($result, 18, -1);
        }
        $result = json_decode($result, true);
        $data = array(
            'lyric'  => isset($result['lyric']) ? base64_decode($result['lyric']) : '',
            'tlyric' => isset($result['trans']) ? base64_decode($result['trans']) : '',
        );

        return json_encode($data);
    }

    private function format_netease($data)
    {
        if (!is_array($data) || !isset($data['id'])) {
            return null;
        }
        $result = array(
            'id'       => $data['id'],
            'name'     => isset($data['name']) ? $data['name'] : '',
            'artist'   => array(),
            'album'    => isset($data['al']['name']) ? $data['al']['name'] : '',
            'pic_id'   => isset($data['al']['pic_str']) ? $data['al']['pic_str'] : (isset($data['al']['pic']) ? $data['al']['pic'] : ''),
            'url_id'   => $data['id'],
            'lyric_id' => $data['id'],
            'source'   => 'netease',
        );
        if (isset($data['al']['picUrl'])) {
            preg_match('/\/(\d+)\./', $data['al']['picUrl'], $match);
            if (isset($match[1])) {
                $result['pic_id'] = $match[1];
            }
        }
        if (isset($data['ar']) && is_array($data['ar'])) {
            foreach ($data['ar'] as $vo) {
                $result['artist'][] = isset($vo['name']) ? $vo['name'] : '';
            }
        }

        return $result;
    }

    private function format_tencent($data)
    {
        if (!is_array($data)) {
            return null;
        }
        if (isset($data['musicData'])) {
            $data = $data['musicData'];
        }
        if (!isset($data['mid'])) {
            return null;
        }
        $result = array(
            'id'       => $data['mid'],
            'name'     => isset($data['name']) ? $data['name'] : (isset($data['title']) ? $data['title'] : ''),
            'artist'   => array(),
            'album'    => isset($data['album']['title']) ? trim($data['album']['title']) : '',
            'pic_id'   => isset($data['album']['mid']) ? $data['album']['mid'] : '',
            'url_id'   => $data['mid'],
            'lyric_id' => $data['mid'],
            'source'   => 'tencent',
        );
        if (isset($data['singer']) && is_array($data['singer'])) {
            foreach ($data['singer'] as $vo) {
                $result['artist'][] = isset($vo['name']) ? $vo['name'] : '';
            }
        }

        return $result;
    }
}