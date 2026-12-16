<?php
/**
 * Database.php —— 移植自 原主题 libs/utils/Database.php。
 *
 * 原实现在原 CMS 的 contents / comments 表上动态 ALTER TABLE 增列
 * （views / stars 等计数字段）。WordPress 下不再改动核心表结构：
 * 同样的「按表 + 主键读写一个扩展字段」语义，落到 WP 原生元数据表：
 *
 *   contents → postmeta      (cid  = post ID)
 *   comments → commentmeta   (coid = comment ID)
 *   metas    → termmeta      (mid  = term ID)
 *   users    → usermeta      (uid  = user ID)
 *
 * public 方法名、参数顺序、返回语义保持一致：
 *   - createFiledInTable() 字段可用返回 true（WP 元数据无需建列）
 *   - getDataByField() 对象存在但无值时返回声明的 DEFAULT（计数字段即 0），
 *     对象不存在返回 null —— 与原「列已存在且行存在则取默认值」一致
 *   - updateField() 无返回值
 * 所有读写走 WP 元数据 API（内部均为预处理语句），不拼接任何裸 SQL。
 */

if (!defined('ABSPATH')) exit;

class HF_Database
{
    /** int 字段声明，沿用原字符串形态（调用方以此表示「需要保证字段存在」） */
    public static $type_int_10 = 'INTEGER DEFAULT 0';

    /** @var array 表名 => 元数据类型 */
    private static $tableMap = array(
        'contents' => 'post',
        'content'  => 'post',
        'posts'    => 'post',
        'post'     => 'post',
        'comments' => 'comment',
        'comment'  => 'comment',
        'metas'    => 'term',
        'meta'     => 'term',
        'terms'    => 'term',
        'term'     => 'term',
        'users'    => 'user',
        'user'     => 'user',
    );

    /** @var array 主键名 => 元数据类型 */
    private static $keyMap = array(
        'cid'        => 'post',
        'id'         => 'post',
        'post_id'    => 'post',
        'coid'       => 'comment',
        'comment_id' => 'comment',
        'mid'        => 'term',
        'term_id'    => 'term',
        'uid'        => 'user',
        'user_id'    => 'user',
    );

    /**
     * 主题启动必须保证可用的字段：评论的 stars。
     * WP 侧注册元数据键即可，无需建列。
     */
    public static function initField()
    {
        self::createFiledInTable('stars', self::$type_int_10, 'comments');
    }

    /**
     * @param string      $filed      字段名
     * @param mixed|null  $filed_type 字段类型声明；null 表示不校验字段直接取值
     * @param string      $table      表名
     * @param mixed       ...$args    定位条件，支持 ('cid = ?', 10) / array('cid'=>10) / 10
     * @return mixed|null
     */
    public static function getDataByField($filed, $filed_type, $table)
    {
        $args = array_slice(func_get_args(), 3);
        $resolved = self::resolve($table, $args);
        if ($resolved === null) {
            return null;
        }
        list($metaType, $objectId) = $resolved;

        if ($filed_type && !self::createFiledInTable($filed, $filed_type, $table)) {
            return null;
        }
        if (!self::objectExists($metaType, $objectId)) {
            return null;
        }

        $value = get_metadata_raw($metaType, $objectId, $filed, true);
        if ($value === null || $value === '') {
            return self::defaultValue($filed_type);
        }
        return $value;
    }

    /**
     * 保证字段可用。WP 元数据表是通用键值结构，无需 ALTER TABLE。
     *
     * @return bool 支持该表返回 true；不支持的表返回 false
     */
    public static function createFiledInTable($field, $filed_type, $table)
    {
        $metaType = self::metaType($table);
        if ($metaType === null) {
            return false;
        }

        $field = sanitize_key($field);
        if ($field === '') {
            return false;
        }

        static $registered = array();
        $cacheKey = $metaType . ':' . $field;
        if (!isset($registered[$cacheKey])) {
            register_meta($metaType, $field, array(
                'type'         => self::isIntegerType($filed_type) ? 'integer' : 'string',
                'single'       => true,
                'show_in_rest' => false,
                'default'      => self::defaultValue($filed_type),
            ));
            $registered[$cacheKey] = true;
        }
        return true;
    }

    /**
     * 修改某条记录的某个字段。
     *
     * @param string $filed
     * @param mixed  $field_value
     * @param string $table
     * @param mixed  ...$args 定位条件
     */
    public static function updateField($filed, $field_value, $table)
    {
        $args = array_slice(func_get_args(), 3);
        $resolved = self::resolve($table, $args);
        if ($resolved === null) {
            return;
        }
        list($metaType, $objectId) = $resolved;

        $field = sanitize_key($filed);
        if ($field === '' || !self::objectExists($metaType, $objectId)) {
            return;
        }

        if (is_numeric($field_value)) {
            $field_value = 0 + $field_value;
        }
        update_metadata($metaType, $objectId, $field, $field_value);
    }

    /**
     * 插入一行数据。
     *
     * 原实现向 table.relationships 插入 cid/mid，但 $insertId / $mid 从未定义，
     * 属于原主题遗留的不可用死代码。WordPress 的对象-分类关系由
     * wp_set_object_terms() 原生维护，这里保留方法以维持调用契约，不做写入。
     *
     * @return bool 始终 false
     */
    public static function insertRow()
    {
        return false;
    }

    /* ---------- 内部实现 ---------- */

    private static function metaType($table)
    {
        $table = strtolower((string) $table);
        return isset(self::$tableMap[$table]) ? self::$tableMap[$table] : null;
    }

    /**
     * 解析定位条件，返回 array(metaType, objectId) 或 null。
     * 兼容原主题的 ('cid = ?', $id) 可变参数写法。
     */
    private static function resolve($table, array $args)
    {
        $metaType = self::metaType($table);
        $objectId = 0;

        if (count($args) === 1 && is_array($args[0])) {
            foreach ($args[0] as $key => $value) {
                $metaType = self::keyType($key, $metaType);
                $objectId = (int) $value;
                break;
            }
        } elseif (count($args) === 1 && is_numeric($args[0])) {
            $objectId = (int) $args[0];
        } else {
            for ($i = 0, $n = count($args); $i < $n; $i++) {
                if (!is_string($args[$i])) {
                    continue;
                }
                // 'cid = ?' / 'cid=?' / 'table.contents.cid = ?'
                if (!preg_match('/([A-Za-z_]+)\s*=\s*\?/', $args[$i], $m)) {
                    continue;
                }
                $metaType = self::keyType($m[1], $metaType);
                $objectId = isset($args[$i + 1]) ? (int) $args[$i + 1] : 0;
                $i++;
            }
        }

        if ($metaType === null || $objectId <= 0) {
            return null;
        }
        return array($metaType, $objectId);
    }

    private static function keyType($key, $fallback)
    {
        $key = strtolower((string) $key);
        return isset(self::$keyMap[$key]) ? self::$keyMap[$key] : $fallback;
    }

    private static function objectExists($metaType, $objectId)
    {
        switch ($metaType) {
            case 'post':
                return (bool) get_post($objectId);
            case 'comment':
                return (bool) get_comment($objectId);
            case 'term':
                return (bool) get_term($objectId);
            case 'user':
                return (bool) get_userdata($objectId);
        }
        return false;
    }

    private static function isIntegerType($filed_type)
    {
        return is_string($filed_type) && stripos($filed_type, 'INT') !== false;
    }

    /** 从类型声明中解析 DEFAULT 值；未声明时按原计数字段语义回落 0 */
    private static function defaultValue($filed_type)
    {
        if (is_string($filed_type) && preg_match('/DEFAULT\s+([^\s;]+)/i', $filed_type, $m)) {
            $default = trim($m[1], "'\"");
            return is_numeric($default) ? 0 + $default : $default;
        }
        return 0;
    }
}