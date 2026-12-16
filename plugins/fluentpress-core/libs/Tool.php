<?php
/**
 * JSON 工具 —— 移植自原插件 libs/Tool.php，方法名与语义不变。
 */

if (!defined('ABSPATH')) exit;

class HFC_Tool
{
    public static function json_decode($str, $flag = false)
    {
        $ret = json_decode((string) $str, $flag);
        if ($ret === null) {
            return array();
        }
        return $ret;
    }
}