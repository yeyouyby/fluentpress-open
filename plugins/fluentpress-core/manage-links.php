<?php
/**
 * 友情链接管理页 —— 移植自原插件 manage-links.php（原 extending.php panel）。
 * WP 化：add_menu_page 独立后台页；表格/表单换为 Fluent 卡片视觉；
 * 拖拽排序原 tableDnD + $.post 换为原生 drag & drop + fetch（admin-ajax hfc_links_sort）。
 * 所有写操作走 admin-post hfc_links_edit（nonce hfc_links_edit + manage_options）。
 */

if (!defined('ABSPATH')) exit;

/** 后台页面渲染回调 */
function hfc_manage_links_page()
{
    if (!current_user_can('manage_options')) {
        wp_die(esc_html__('权限不足。', 'fluentpress-core'), 403);
    }

    $notice = isset($_GET['hfc-notice']) ? sanitize_key($_GET['hfc-notice']) : '';
    $msg = isset($_GET['hfc-msg']) ? sanitize_text_field(wp_unslash($_GET['hfc-msg'])) : '';
    $messages = array(
        'inserted' => '链接已增加',
        'updated'  => '链接已更新',
        'deleted'  => '链接已删除',
        'notice'   => '没有链接被删除',
        'sorted'   => '链接顺序已保存',
        'error'    => '操作失败',
    );
    $edit_lid = isset($_GET['lid']) ? absint($_GET['lid']) : 0;
    $links = HFC_Links_Action::getLinks();
    $sortLabels = array(
        'ten'    => '全站链接',
        'one'    => '内页链接',
        'good'   => '推荐链接',
        'others' => '失效链接',
    );
    $nopic = HFC_CORE_URL . 'assets/image/link.svg';
    $postUrl = admin_url('admin-post.php');
    ?>
    <div class="wrap hfc-admin hfc-links" style="<?php echo esc_attr(HFC_Plugin::adminPalette()); ?>">
        <header class="hfc-header hfc-header--overview hfc-header--compact">
            <div class="hfc-header__content">
                <span class="hfc-header__icon"><?php echo HFC_Plugin::adminIcon('link', 'admin-links'); ?></span>
                <h1><?php esc_html_e('友情链接', 'fluentpress-core'); ?></h1>
                <p><?php esc_html_e('添加链接、分组和调整网站上的显示顺序。', 'fluentpress-core'); ?></p>
            </div>
            <a href="<?php echo esc_url(admin_url(HFC_Config_Action::PAGE)); ?>" class="hfc-btn hfc-btn--glass"><?php echo HFC_Plugin::adminIcon('settings', 'admin-tools'); ?><?php esc_html_e('插件设置', 'fluentpress-core'); ?></a>
        </header>
        <?php if ($notice && isset($messages[$notice])): ?>
            <div class="hfc-alert <?php echo $notice === 'error' ? 'hfc-alert--err' : 'hfc-alert--ok'; ?>" role="status">
                <?php echo esc_html($msg !== '' ? $msg : $messages[$notice]); ?>
            </div>
        <?php endif; ?>
        <div class="hfc-cols">
            <div class="hfc-card" role="main">
                <form method="post" action="<?php echo esc_url($postUrl); ?>" id="hfc-links-bulk">
                    <input type="hidden" name="action" value="hfc_links_edit" />
                    <input type="hidden" name="do" value="delete" />
                    <?php wp_nonce_field('hfc_links_edit'); ?>
                    <div class="hfc-toolbar">
                        <label><input type="checkbox" id="hfc-links-all" /> <?php esc_html_e('全选', 'fluentpress-core'); ?></label>
                        <button type="submit" class="hfc-btn hfc-btn--danger"><?php esc_html_e('删除选中项', 'fluentpress-core'); ?></button>
                        <span class="hfc-selection" data-hfc-selection role="status" hidden></span>
                        <span id="hfc-sort-status" class="hfc-sort-status" role="status" aria-live="polite"></span>
                    </div>
                    <div class="hfc-table-wrap">
                    <table id="hfc-links-table">
                        <thead>
                            <tr>
                                <th scope="col"><span class="screen-reader-text"><?php esc_html_e('选择', 'fluentpress-core'); ?></span></th>
                                <th><?php esc_html_e('链接名称', 'fluentpress-core'); ?></th>
                                <th><?php esc_html_e('链接地址', 'fluentpress-core'); ?></th>
                                <th style="width:90px"><?php esc_html_e('分类', 'fluentpress-core'); ?></th>
                                <th scope="col"><?php esc_html_e('图片', 'fluentpress-core'); ?></th>
                                <th scope="col"><?php esc_html_e('顺序', 'fluentpress-core'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php if (!empty($links)): ?>
                            <?php foreach ($links as $link): ?>
                                <tr data-lid="<?php echo esc_attr($link['lid']); ?>">
                                    <td><input type="checkbox" name="lid[]" value="<?php echo esc_attr($link['lid']); ?>" aria-label="<?php echo esc_attr(sprintf(__('选择 %s', 'fluentpress-core'), $link['name'])); ?>" /></td>
                                    <td><a href="<?php echo esc_url(add_query_arg('lid', (int) $link['lid'], admin_url(HFC_Action::LINKS_PAGE))); ?>"><?php echo esc_html($link['name']); ?></a></td>
                                    <td class="hfc-link-url"><?php echo esc_html($link['url']); ?></td>
                                    <td><?php echo esc_html(isset($sortLabels[$link['sort']]) ? $sortLabels[$link['sort']] : $link['sort']); ?></td>
                                    <td><img class="hfc-avatar" src="<?php echo esc_url($link['image'] ? $link['image'] : $nopic); ?>" alt="" width="32" height="32" loading="lazy" /></td>
                                    <td>
                                        <div class="hfc-sort-controls" hidden>
                                            <button type="button" class="hfc-btn hfc-btn--ghost hfc-btn--icon" data-hfc-sort="up" aria-label="<?php echo esc_attr(sprintf(__('上移 %s', 'fluentpress-core'), $link['name'])); ?>"><?php echo HFC_Plugin::adminIcon('chevron-up', 'arrow-up-alt2'); ?></button>
                                            <button type="button" class="hfc-btn hfc-btn--ghost hfc-btn--icon" data-hfc-sort="down" aria-label="<?php echo esc_attr(sprintf(__('下移 %s', 'fluentpress-core'), $link['name'])); ?>"><?php echo HFC_Plugin::adminIcon('chevron-down', 'arrow-down-alt2'); ?></button>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr><td colspan="6"><?php esc_html_e('没有任何链接', 'fluentpress-core'); ?></td></tr>
                        <?php endif; ?>
                        </tbody>
                    </table>
                    </div>
                </form>
            </div>
            <div class="hfc-card">
                <?php echo HFC_Plugin::form($edit_lid ? 'update' : 'insert'); // 已按语境转义 ?>
            </div>
        </div>
    </div>
    <?php
}
