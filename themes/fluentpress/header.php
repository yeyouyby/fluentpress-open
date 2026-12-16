<?php
/**
 * 页头根模板 —— WP get_header() 入口。
 * 架构照搬原主题：根模板只做加载编排，实际输出在 component/header.php。
 */

if (!defined('ABSPATH')) exit;

get_template_part('component/header');