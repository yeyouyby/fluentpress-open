<?php
/**
 * 请求分发 —— 移植自原插件 Action.php（原主题_Action，Helper::addAction 统一分发）。
 * 原 /action/* 路由换为 WP admin-ajax / admin-post：
 *  - links-edit（insert/update/delete/sort）→ admin-post.php?action=hfc_links_edit（nonce + manage_options）；
 *  - multi-upload → admin-ajax.php?action=hfc_upload；
 *  - fp-meting-api → admin-ajax.php?action=hfc_meting_api（do=parse 走登录+nonce）；
 *  - 管理员读取搜索索引 → admin-ajax.php?action=hfc_search_cache。
 * 时光机相关分发已按要求移除。保留公开方法名：insertLink/updateLink/deleteLink/sortLink/uploadApi/metingApi/action。
 */

if (!defined('ABSPATH')) exit;

require_once HFC_CORE_DIR . 'action/MultiUpload.php';
require_once HFC_CORE_DIR . 'action/MetingAction.php';
require_once HFC_CORE_DIR . 'action/LinksAction.php';
require_once HFC_CORE_DIR . 'libs/Tool.php';

class HFC_Action
{
    const LINKS_PAGE = 'admin.php?page=hfc-manage-links';

    /** 端点注册（由 HFC_Plugin::register 调用） */
    public static function register()
    {
        // metingApi / uploadApi / sortLink / action 是实例方法，必须用实例注册，
        // 否则 WP 以静态方式调用会抛 TypeError。
        $self = new self();
        add_action('wp_ajax_hfc_meting_api', array($self, 'metingApi'));
        add_action('wp_ajax_nopriv_hfc_meting_api', array($self, 'metingApi'));
        add_action('wp_ajax_hfc_upload', array($self, 'uploadApi'));
        add_action('wp_ajax_hfc_links_sort', array($self, 'sortLink'));
        add_action('admin_post_hfc_links_edit', array($self, 'action'));
        add_action('wp_ajax_hfc_search_cache', array(__CLASS__, 'searchCache'));
    }

    /** 友链 CRUD 入口（原 action() 的 links-edit 分支） */
    public function action()
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            wp_die(esc_html__('请提交链接管理表单。', 'fluentpress-core'), '', array('response' => 405));
        }
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('权限不足。', 'fluentpress-core'), '', array('response' => 403));
        }
        check_admin_referer('hfc_links_edit');
        $do = sanitize_key(self::postText('do'));
        switch ($do) {
            case 'insert':
                $this->insertLink();
                break;
            case 'update':
                $this->updateLink();
                break;
            case 'delete':
                $this->deleteLink();
                break;
            case 'sort':
                $this->sortLink();
                break;
        }
        wp_safe_redirect(admin_url(self::LINKS_PAGE));
        exit;
    }

    private function linkFromRequest(): array
    {
        $sort = sanitize_key(self::postText('sort'));
        if (!in_array($sort, HFC_Links_Action::SORTS, true)) {
            $sort = 'ten';
        }
        return array(
            'name'        => sanitize_text_field(self::postText('name')),
            'url'         => self::httpUrl(self::postText('url')),
            'sort'        => $sort,
            'image'       => self::httpUrl(self::postText('image')),
            'description' => sanitize_textarea_field(self::postText('description')),
            'user'        => sanitize_text_field(self::postText('user')),
        );
    }

    private static function postText(string $key): string
    {
        return isset($_POST[$key]) && is_string($_POST[$key]) ? trim(wp_unslash($_POST[$key])) : '';
    }

    private static function httpUrl(string $url): string
    {
        if (!preg_match('#^https?://#i', $url) || !wp_parse_url($url, PHP_URL_HOST)) {
            return '';
        }
        return esc_url_raw($url, array('http', 'https'));
    }

    private function requireLinkFields(array $link, int $lid = 0): void
    {
        if ($link['name'] === '' || $link['url'] === '' || (self::postText('image') !== '' && $link['image'] === '')) {
            $this->back('error', __('请填写链接名称及有效的 HTTP(S) 链接。图片留空或填写 HTTP(S) 地址。', 'fluentpress-core'), $lid);
        }
    }

    public function insertLink()
    {
        $link = $this->linkFromRequest();
        $this->requireLinkFields($link);
        $link['order'] = HFC_Links_Action::nextOrder();
        $lid = HFC_Links_Action::insert($link);
        if (!$lid) {
            $this->back('error', __('链接保存失败。请检查字段长度后重试。', 'fluentpress-core'));
        }
        $this->back('inserted', __('链接已添加。', 'fluentpress-core'));
    }

    public function updateLink()
    {
        $lid = absint(self::postText('lid'));
        if (!$lid || !HFC_Links_Action::exists($lid)) {
            $this->back('error', '链接不存在');
        }
        $link = $this->linkFromRequest();
        $this->requireLinkFields($link, $lid);
        if (!isset($_POST['user'])) {
            unset($link['user']);
        }
        if (!HFC_Links_Action::update($lid, $link)) {
            $this->back('error', __('链接更新失败。请检查字段长度后重试。', 'fluentpress-core'), $lid);
        }
        $this->back('updated', __('链接已更新。', 'fluentpress-core'), $lid);
    }

    public function deleteLink()
    {
        $lids = isset($_POST['lid']) ? (array) wp_unslash($_POST['lid']) : array();
        $deleteCount = 0;
        foreach ($lids as $lid) {
            if (is_string($lid) && ctype_digit($lid) && (int) $lid > 0 && HFC_Links_Action::delete((int) $lid)) {
                $deleteCount++;
            }
        }
        $this->back(
            $deleteCount > 0 ? 'deleted' : 'notice',
            $deleteCount > 0 ? sprintf(__('删除了 %d 条链接。', 'fluentpress-core'), $deleteCount)
                : __('没有链接被删除。请检查选择后重试。', 'fluentpress-core')
        );
    }

    /** 拖拽排序（AJAX）或表单 do=sort；nonce + manage_options */
    public function sortLink()
    {
        $ajax = wp_doing_ajax();
        if ($ajax) {
            if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
                wp_send_json(array('code' => 405, 'msg' => 'method not allowed'), 405);
            }
            if (!current_user_can('manage_options')) {
                wp_send_json(array('code' => 403, 'msg' => 'permission denied'), 403);
            }
            check_ajax_referer('hfc_links_edit', 'nonce');
        }

        $rawOrder = self::postText('order');
        if ($rawOrder === '' && isset($_POST['lid']) && is_array($_POST['lid'])) {
            $rawOrder = implode(',', array_filter(wp_unslash($_POST['lid']), 'is_string'));
        }
        $ids = HFC_Options::idList($rawOrder);
        if (!HFC_Links_Action::reorder($ids)) {
            $message = __('未能保存顺序。请刷新链接列表后重试。', 'fluentpress-core');
            if ($ajax) {
                wp_send_json(array('code' => 409, 'msg' => $message), 409);
            }
            $this->back('error', $message);
        }
        if ($ajax) {
            wp_send_json(array('code' => 0, 'msg' => 'sorted'));
        }
        $this->back('sorted', __('链接顺序已保存。', 'fluentpress-core'));
    }

    public function uploadApi()
    {
        $upload = new HFC_Upload();
        $upload->action();
    }

    public function metingApi()
    {
        $meting = new HFC_Meting_Action();
        $meting->action();
    }

    /** Use the index for candidate IDs. Read and authorize each current post. */
    public static function searchCache()
    {
        nocache_headers();
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('权限不足。', 'fluentpress-core')), 403);
        }
        $cache = new HFC_CacheUtil('search');
        $stored = $cache->cacheRead('search');
        $items = $stored !== false ? json_decode($stored, true) : array();
        $output = array();
        if (is_array($items)) {
            $ids = array();
            foreach ($items as $item) {
                if (is_array($item) && !empty($item['cid']) && is_numeric($item['cid'])) {
                    $ids[] = (int) $item['cid'];
                }
            }
            $ids = array_unique($ids);
            _prime_post_caches($ids, true, false);
            foreach ($ids as $id) {
                if (!self::canIncludeInSearch($id)) {
                    continue;
                }

                $post = get_post($id);
                $output[] = array(
                    'cid' => $post->ID,
                    'title' => $post->post_title,
                    'date' => get_post_time('c', true, $post),
                    'path' => get_permalink($post),
                    'content' => trim(wp_strip_all_tags(strip_shortcodes(HFC_Plugin::stripGated($post->post_content)))),
                    'info' => array('type' => $post->post_status === 'private' ? 'private' : 'normal'),
                );
            }
        }

        wp_send_json($output);
    }

    /** Authorize search results using current WordPress and category permissions. */
    public static function filterSearchItem($item, $isLogin = null)
    {
        $id = is_array($item) && isset($item['cid']) && is_numeric($item['cid']) ? (int) $item['cid'] : 0;
        return self::canIncludeInSearch($id);
    }

    private static function canIncludeInSearch(int $id): bool
    {
        $post = $id > 0 ? get_post($id) : null;
        if (!$post instanceof WP_Post || !in_array($post->post_status, array('publish', 'private'), true)) {
            return false;
        }
        if (current_user_can('edit_post', $id)) {
            return true;
        }
        if ($post->post_status !== 'publish' || $post->post_password !== '' || !is_post_publicly_viewable($post)) {
            return false;
        }
        return class_exists('HF_Content_Access')
            ? HF_Content_Access::canRead($post, false)
            : !self::hasRestrictedCategory($post);
    }

    public static function hasRestrictedCategory(WP_Post $post): bool
    {
        $date = get_post_time('U', true, $post);
        foreach (get_the_category($post->ID) as $category) {
            $lock = json_decode($category->description, true);
            if (!is_array($lock) || (empty($lock['password']) && empty($lock['lock']))) {
                continue;
            }
            $start = !empty($lock['start']) ? strtotime($lock['start']) : false;
            $end = !empty($lock['end']) ? strtotime($lock['end']) : false;
            if (!$date || !(($start !== false && $date < $start) || ($end !== false && $date > $end))) {
                return true;
            }
        }
        return false;
    }

    /** 回跳管理页并带提示 */
    private function back($notice, $message, $lid = 0)
    {
        $url = add_query_arg(
            array('hfc-notice' => $notice, 'hfc-msg' => $message, 'lid' => (int) $lid),
            admin_url(self::LINKS_PAGE)
        );
        wp_safe_redirect($url);
        exit;
    }
}
