<?php
/**
 * 缓存层 —— 移植自原插件 cache/driver/controller/cache_util.php 的 CacheUtil。
 * 原自建 cache 数据表（md5 key + type 分组 + 过期时间）换为 WordPress transient：
 *  - 有过期时间 → set_transient（WP 自动清理过期项，取代原构造时的 DELETE 过期行）；
 *  - 永久条目（$not_expired_time，搜索索引/评论日历）→ 非 autoload 的普通 option，避免大体积索引每请求 autoload；
 *  - cacheClear($type) → 单条 prepared LIKE DELETE，按 type 前缀整组冲刷，无 N+1。
 * 公开方法名与签名与原 CacheUtil 完全一致。
 */

if (!defined('ABSPATH')) exit;

class HFC_CacheUtil
{
    /** @var string|null 构造时指定的分组 */
    private $type;

    public static $comment_key = 'comment';
    public static $search_key = 'search';
    public static $not_expired_time = 1577880000; // 原注释：过期时间设置为50年，此处语义为“永久”

    public function __construct($type = null, $check_db = true)
    {
        // $check_db 保留原签名；WP 侧无需建表自检（transient 由核心管理）
        $this->type = sanitize_key($type ? $type : 'default');
    }

    /** transient/option 名：分组前缀 + md5(key)，与原 dao 的 md5 key 语义一致 */
    private function name($key, $type = null): string
    {
        $group = sanitize_key($type ? $type : $this->type);
        return 'hfc_c_' . $group . '_' . md5((string) $key);
    }

    /**
     * 写缓存。失败结果同样写入（由调用方决定失败哨兵值与较短 TTL），读取端必须识别。
     * $isAppend 追加；$isUnique 在 WP 中由 set 覆盖语义天然满足，保留参数兼容原签名。
     */
    public function cacheWrite($key, $value, $time, $type = null, $isAppend = false, $isUnique = false)
    {
        $name = $this->name($key, $type);
        $value = (string) $value;
        if ($isAppend) {
            $old = $this->cacheRead($key);
            $value = ($old === false ? '' : $old) . $value;
        }
        $time = (int) $time;
        if ($time <= 0 || $time >= self::$not_expired_time) {
            // 永久条目：非 autoload option，避免搜索索引等大值进入每请求 autoload 集合
            return update_option($name, $value, false) || get_option($name, false) === $value;
        }
        return set_transient($name, $value, $time) || get_transient($name) === $value;
    }

    /** 读缓存：未命中返回 false（与原 dao get 一致）；失败哨兵值也会被原样读出 */
    public function cacheRead($key)
    {
        $name = $this->name($key);
        $value = get_transient($name);
        if ($value !== false) {
            return $value;
        }
        // 永久条目存于普通 option
        return get_option($name, false);
    }

    /** 按分组冲刷（单条 prepared SQL，覆盖 transient / timeout / 永久 option 三种形态） */
    public function cacheClear($type = null)
    {
        global $wpdb;
        $group = sanitize_key($type ? $type : $this->type);
        if ($group === '') {
            return;
        }
        $prefix = 'hfc_c_' . $group . '_';
        $like = $wpdb->esc_like($prefix) . '%';
        $tlike = $wpdb->esc_like('_transient_' . $prefix) . '%';
        $ttimeout = $wpdb->esc_like('_transient_timeout_' . $prefix) . '%';
        $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
                $like,
                $tlike,
                $ttimeout
            )
        );
        // 直接 SQL 删除绕过了对象缓存，需失效 options 缓存组
        if (function_exists('wp_cache_flush_group')) {
            wp_cache_flush_group('options');
        } else {
            wp_cache_flush();
        }
    }

    /** 按 key 删除 */
    public function cacheClearByKey($key)
    {
        $name = $this->name($key);
        delete_transient($name);
        delete_option($name);
    }
}
