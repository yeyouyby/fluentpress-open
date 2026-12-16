<?php
/**
 * 评论根模板 —— WP comments_template() 入口。
 * 实际输出在 component/comments.php（原主题自绘评论结构 + WP 评论 API）。
 */

if (!defined('ABSPATH')) exit;

get_template_part('component/comments');