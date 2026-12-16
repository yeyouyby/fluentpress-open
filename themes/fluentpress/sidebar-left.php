<?php
/**
 * 左侧边栏根模板 —— WP get_sidebar('left') 入口。
 * 实际输出在 component/aside.php（含全站布局开标签与顶部功能区）。
 */

if (!defined('ABSPATH')) exit;

get_template_part('component/aside');