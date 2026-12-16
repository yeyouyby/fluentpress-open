<?php
/**
 * 友情链接数据访问 —— 对应原插件 action/LinksAction.php（原为空壳类，CRUD 在 Action.php）。
 * WP 化：表 {$wpdb->prefix}hfc_links（原 links 表），全部 SQL 走 $wpdb->prepare。
 * 前台分组输出单次查询取全表后内存分组，避免按分组 N+1。
 */

if (!defined('ABSPATH')) exit;

class HFC_Links_Action
{
    /** 输出位置分组（与原 sort 取值一致） */
    const SORTS = array('ten', 'one', 'good', 'others');

    public static function table(): string
    {
        global $wpdb;
        return $wpdb->prefix . 'hfc_links';
    }

    /** 取链接：$sort 为空取全部（前台输出时排除 others 失效组）；单次查询 */
    public static function getLinks($sort = null, $limit = 0, bool $includeDisabled = true): array
    {
        global $wpdb;
        $table = self::table();
        $limit = (int) $limit;
        if (!$includeDisabled && $sort === 'others') {
            return array();
        }
        $sql = "SELECT * FROM {$table}";
        if ($sort !== null && $sort !== '') {
            $sql .= $wpdb->prepare(' WHERE sort = %s', $sort);
        } elseif (!$includeDisabled) {
            $sql .= " WHERE (sort IS NULL OR sort <> 'others')";
        }
        $sql .= ' ORDER BY `order` ASC, lid ASC';
        if ($limit > 0) {
            $sql .= $wpdb->prepare(' LIMIT %d', $limit);
        }
        $rows = $wpdb->get_results($sql, ARRAY_A);
        return is_array($rows) ? $rows : array();
    }

    /** 前台分组（ten 全站 / one 内页 / good 推荐），others 不输出 */
    public static function groups(): array
    {
        $groups = array('ten' => array(), 'one' => array(), 'good' => array());
        foreach (self::getLinks() as $row) {
            $sort = isset($row['sort']) ? $row['sort'] : 'ten';
            if (isset($groups[$sort])) {
                $groups[$sort][] = $row;
            }
        }
        return $groups;
    }

    public static function exists($lid): bool
    {
        global $wpdb;
        $table = self::table();
        $found = $wpdb->get_var($wpdb->prepare("SELECT lid FROM {$table} WHERE lid = %d LIMIT 1", (int) $lid));
        return $found !== null;
    }

    public static function get($lid)
    {
        global $wpdb;
        $table = self::table();
        return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE lid = %d", (int) $lid), ARRAY_A);
    }

    public static function nextOrder(): int
    {
        global $wpdb;
        $table = self::table();
        $max = $wpdb->get_var("SELECT MAX(`order`) FROM {$table}");
        return ((int) $max) + 1;
    }

    public static function insert(array $data): int
    {
        global $wpdb;
        $inserted = $wpdb->insert(self::table(), $data, array('%s', '%s', '%s', '%s', '%s', '%s', '%d'));
        return $inserted === 1 ? (int) $wpdb->insert_id : 0;
    }

    public static function update($lid, array $data): bool
    {
        global $wpdb;
        return $wpdb->update(self::table(), $data, array('lid' => (int) $lid)) !== false;
    }

    public static function delete($lid): bool
    {
        global $wpdb;
        return $wpdb->delete(self::table(), array('lid' => (int) $lid), array('%d')) === 1;
    }

    /** 一条更新语句保存整组顺序，避免只保存一半。 */
    public static function reorder(array $ids): bool
    {
        global $wpdb;
        $table = self::table();
        $known = $wpdb->get_col("SELECT lid FROM {$table} ORDER BY lid");
        $expected = $ids;
        sort($expected, SORT_NUMERIC);
        if (!$ids || !is_array($known) || $expected !== array_map('intval', $known)) {
            return false;
        }

        $when = implode(' ', array_fill(0, count($ids), 'WHEN %d THEN %d'));
        $parameters = array();
        foreach ($ids as $position => $id) {
            $parameters[] = $id;
            $parameters[] = $position + 1;
        }
        $where = implode(', ', array_fill(0, count($ids), '%d'));
        $sql = "UPDATE {$table} SET `order` = CASE lid {$when} ELSE `order` END WHERE lid IN ({$where})";
        return $wpdb->query($wpdb->prepare($sql, array_merge($parameters, $ids))) !== false;
    }
}
