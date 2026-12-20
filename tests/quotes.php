<?php
// Exercise all quote modes without network access or WordPress data.
if (PHP_SAPI !== 'cli') exit;
define('ABSPATH', __DIR__);
define('MONTH_IN_SECONDS', 2592000);
define('MINUTE_IN_SECONDS', 60);
$options = $cache = $calls = array();
$events = false;
$offline = false;
function add_action(...$args) {}
function mget($key, $default = null) {return $GLOBALS['options'][$key] ?? $default;}
class HF_Utils { public static function checkArray($input) {return (array)$input;} }
function get_transient($key) {return $GLOBALS['cache'][$key] ?? false;}
function set_transient($key, $value, $ttl) {$GLOBALS['cache'][$key] = $value;}
function wp_html_excerpt($value, $max, $more) {return mb_substr($value,0,$max);}
function sanitize_text_field($value) {return strip_tags($value);}
function wp_next_scheduled($name) {return $GLOBALS['events'];}
function wp_schedule_event(...$args) {$GLOBALS['events'] = true;}
function wp_clear_scheduled_hook($name) {$GLOBALS['events'] = false;}
function add_query_arg($params, $url) {return $url . '?' . http_build_query($params);}
function wp_safe_remote_get($url, $args) {
    $GLOBALS['calls'][] = $url;
    if ($GLOBALS['offline']) return false;
    return strpos($url, 'https://v1.jinrishici.com/') === 0
        ? ['content'=>'诗句', 'origin'=>'篇名','author'=>'作者']
        : ['hitokoto'=>'一言', 'from'=>'出处'];
}
function is_wp_error($result) {return $result === false;}
function wp_remote_retrieve_response_code($result) {return 200;}
function wp_remote_retrieve_body($result) {return json_encode($result);}
function checkQuotes($valid) {if (!$valid) throw new RuntimeException('Failed quote check at ' . debug_backtrace()[0]['line']);}
require dirname(__DIR__) . '/themes/fluentpress/libs/content/IndexContent.php';
foreach (['local'=>0, '1'=>3, 'poetry'=>1, 'mixed'=>4, 'custom'=>0, '0'=>0] as $source => $count) {
    $calls = [];
    $options['home_quote_rotation'] = (string)$source;
    $options['home_quote_lines'] = "自定义|署名\n自定义\n<b>第二句</b>";
    HF_IndexContent::scheduleQuotes();
    checkQuotes($events === ($count > 0));
    checkQuotes(HF_IndexContent::quotesEnabled() === ((string)$source !== '0'));
    HF_IndexContent::refreshQuotes();
    checkQuotes(count($calls) === $count);
    $list = HF_IndexContent::quotes();
    checkQuotes(count($calls) === $count && count($list) <= 8);
    $lines = array_column($list,'text');
    checkQuotes(in_array('一言',$lines,true) === in_array((string)$source, ['1','mixed'],true));
    checkQuotes(in_array('诗句',$lines,true) === in_array($source, ['poetry','mixed'],true));
    if ($source === 'custom') checkQuotes($lines === ['自定义','第二句'] && $list[0]['credit']==='署名');
    $offline = true;
    HF_IndexContent::refreshQuotes();
    checkQuotes(HF_IndexContent::quotes() === $list);
    $offline = false;
}
$options['featuresetup'] = ['hitokoto'];
checkQuotes(HF_IndexContent::quotes()[0]['text'] === '一言');
echo "Quote providers, cache isolation and fallback passed\n";
