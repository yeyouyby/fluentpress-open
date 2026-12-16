<?php
/** Standalone FluentPress writing page and WordPress post persistence. */

if (!defined('ABSPATH')) exit;

final class HFC_Writer
{
    const PAGE = 'hfc-writer';
    const ASSET = 'hfc-writer';
    const MARKER = '_hfc_writer';
    const ROUTE = '/writer';
    const REST_NAMESPACE = 'fluentpress-core/v1';
    const STATUSES = array('draft', 'pending', 'publish', 'private', 'future');

    private static $screen = '';
    private static $post;

    public static function register(): void
    {
        add_action('admin_menu', array(__CLASS__, 'adminMenu'));
        add_action('admin_enqueue_scripts', array(__CLASS__, 'enqueue'));
        add_filter('post_row_actions', array(__CLASS__, 'rowActions'), 10, 2);
        add_action('rest_api_init', array(__CLASS__, 'registerRoute'));
    }

    public static function adminMenu(): void
    {
        self::$screen = add_submenu_page(
            'edit.php',
            __('FluentPress 写作', 'fluentpress-writer'),
            __('FluentPress 写作', 'fluentpress-writer'),
            'edit_posts',
            self::PAGE,
            array(__CLASS__, 'page')
        );
        if (self::$screen) {
            add_action('load-' . self::$screen, array(__CLASS__, 'loadPage'));
            // Keep existing articles reachable via their edit links.
            if (!self::canCreate()) remove_submenu_page('edit.php', self::PAGE);
        }
    }

    private static function canCreate(): bool
    {
        $type = get_post_type_object('post');
        return $type && !empty($type->cap->create_posts) && current_user_can($type->cap->create_posts);
    }

    public static function loadPage(): void
    {
        if (!isset($_GET['post'])) {
            if (!self::canCreate()) {
                wp_die(esc_html__('当前账号没有新建文章的权限。', 'fluentpress-writer'), '', array('response' => 403, 'back_link' => true));
            }
            return;
        }

        $id = is_scalar($_GET['post']) ? absint($_GET['post']) : 0;
        $post = self::editablePost($id);
        if (is_wp_error($post)) {
            wp_die(esc_html($post->get_error_message()), '', array(
                'response' => $post->get_error_data()['status'],
                'back_link' => true,
            ));
        }

        $lock = self::checkPostLock($post);
        if (is_wp_error($lock)) {
            wp_die(esc_html($lock->get_error_message()), '', array('response' => 409, 'back_link' => true));
        }
        self::$post = $post;
    }

    public static function enqueue(string $screen): void
    {
        if ($screen !== self::$screen) return;
        if (current_user_can("upload_files")) wp_enqueue_media();

        $assets = FPW_URL . 'assets/';
        wp_enqueue_style(self::ASSET);
        wp_enqueue_script(self::ASSET, $assets . 'js/writer.js', array(self::ASSET . '-canvas'), FPW_VERSION, true);
    }

    public static function page(): void
    {
        $document = self::document(self::$post) + array(
            'saveUrl' => rest_url(self::REST_NAMESPACE . self::ROUTE),
            'nonce' => wp_create_nonce('wp_rest'),
            'postListUrl' => admin_url('edit.php'),
            'newUrl' => self::canCreate() ? self::url() : '',
            'canPublish' => current_user_can('publish_posts'),
        );
        ?>
        <div id="hfc-writer" class="wrap hfc-writer">
            <noscript><p><?php esc_html_e('FluentPress 写作需要启用 JavaScript。', 'fluentpress-writer'); ?></p></noscript>
        </div>
        <script type="application/json" id="hfc-writer-data"><?php
            echo wp_json_encode($document, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        ?></script>
        <?php
    }

    public static function rowActions(array $actions, WP_Post $post): array
    {
        if (current_user_can('edit_post', $post->ID) && self::managedSource($post) !== null) {
            $actions['hfc_writer'] = '<a href="' . esc_url(self::url($post->ID)) . '">'
                . esc_html__('用 FluentPress 编辑', 'fluentpress-writer') . '</a>';
        }
        return $actions;
    }

    public static function registerRoute(): void
    {
        register_rest_route(self::REST_NAMESPACE, self::ROUTE, array(
            'methods' => WP_REST_Server::CREATABLE,
            'permission_callback' => static function () {
                return current_user_can('edit_posts');
            },
            'callback' => array(__CLASS__, 'save'),
            'args' => array(
                'id' => array('type' => 'integer', 'minimum' => 0, 'default' => 0),
                'title' => array('type' => 'string', 'required' => true),
                'source' => array('type' => 'string', 'required' => true),
                'version' => array('type' => 'string', 'default' => ''),
                'intent' => array('type' => 'string', 'enum' => array('save', 'publish'), 'default' => 'save'),
            ),
        ));
    }

    public static function save(WP_REST_Request $request)
    {
        $id = $request['id'];
        if (!$id && !self::canCreate()) {
            return new WP_Error('hfc_writer_create', __('当前账号没有新建文章的权限。', 'fluentpress-writer'), array('status' => 403));
        }
        $post = $id ? self::editablePost($id) : null;
        if (is_wp_error($post)) return $post;

        $title = sanitize_text_field($request['title']);
        $source = $request['source'];
        if ($title === '' && trim($source) === '') {
            return new WP_Error('hfc_writer_empty', __('请输入文章标题或正文。', 'fluentpress-writer'), array('status' => 400));
        }
        $status = $post ? $post->post_status : 'draft';
        if ($request['intent'] === 'publish' && in_array($status, array('draft', 'pending'), true)) {
            if (!current_user_can('publish_posts')) {
                return new WP_Error('hfc_writer_publish', __('当前账号没有发布文章的权限。', 'fluentpress-writer'), array('status' => 403));
            }
            $status = 'publish';
        }

        if ($post) {
            if (!hash_equals(self::version($post), $request['version'])) {
                return new WP_Error('hfc_writer_conflict', __('文章已在其他窗口更新。请保留当前内容，并重新打开文章后再编辑。', 'fluentpress-writer'), array('status' => 409));
            }
            $lock = self::checkPostLock($post);
            if (is_wp_error($lock)) return $lock;
        }

        // WordPress owns revisions, status changes, cache invalidation and save hooks.
        $record = array(
            'post_type' => 'post',
            'post_status' => $status,
            'post_title' => $title,
            // Block-comment KSES otherwise strips literal HTML from fenced Markdown code.
            'post_content' => get_comment_delimited_block_content(HFC_Math_Markdown::BLOCK, array('encodedSource' => HFC_Math_Markdown::encodeSource($source)), ''),
        );
        if ($post) {
            $record['ID'] = $post->ID;
            $saved = wp_update_post(wp_slash($record), true);
        } else {
            $record['meta_input'] = array(self::MARKER => '1');
            $saved = wp_insert_post(wp_slash($record), true);
        }
        if (is_wp_error($saved) || !$saved) {
            return new WP_Error('hfc_writer_save', __('WordPress 未能保存文章。请重试。', 'fluentpress-writer'), array('status' => 500));
        }
        if (!$post) {
            require_once ABSPATH . 'wp-admin/includes/post.php';
            wp_set_post_lock($saved);
        }
        $response = rest_ensure_response(self::document(get_post($saved)));
        $response->header('Cache-Control', 'private, no-store, no-cache, max-age=0, must-revalidate');
        return $response;
    }

    private static function url(int $id = 0): string
    {
        $url = admin_url('edit.php?page=' . self::PAGE);
        return $id ? add_query_arg('post', $id, $url) : $url;
    }

    private static function editablePost(int $id)
    {
        $post = $id ? get_post($id) : null;
        if (!$post || $post->post_type !== 'post' || !in_array($post->post_status, self::STATUSES, true)) {
            return new WP_Error('hfc_writer_missing', __('找不到可编辑的文章。', 'fluentpress-writer'), array('status' => 404));
        }
        if (!current_user_can('edit_post', $post->ID)) {
            return new WP_Error('hfc_writer_forbidden', __('当前账号没有编辑这篇文章的权限。', 'fluentpress-writer'), array('status' => 403));
        }
        if (self::managedSource($post) === null) {
            return new WP_Error('hfc_writer_native', __('这篇文章请继续在 WordPress 自带编辑器中编辑。', 'fluentpress-writer'), array('status' => 409));
        }
        return $post;
    }

    private static function managedSource(WP_Post $post): ?string
    {
        if ($post->post_type !== 'post' || !in_array($post->post_status, self::STATUSES, true)
            || get_post_meta($post->ID, self::MARKER, true) !== '1') {
            return null;
        }

        $blocks = array_values(array_filter(parse_blocks($post->post_content), static function (array $block): bool {
            return $block['blockName'] !== null || trim($block['innerHTML']) !== '';
        }));
        if (count($blocks) !== 1 || $blocks[0]['blockName'] !== HFC_Math_Markdown::BLOCK
            || $blocks[0]['innerBlocks'] || trim($blocks[0]['innerHTML']) !== '') {
            return null;
        }
        return HFC_Math_Markdown::source($blocks[0]['attrs']);
    }

    private static function checkPostLock(WP_Post $post)
    {
        require_once ABSPATH . 'wp-admin/includes/post.php';
        if (wp_check_post_lock($post)) {
            return new WP_Error('hfc_writer_locked', __('另一位用户正在编辑这篇文章。请稍后重新打开。', 'fluentpress-writer'), array('status' => 409));
        }
        wp_set_post_lock($post);
        return true;
    }

    private static function version(WP_Post $post): string
    {
        return hash('sha256', serialize(array($post->post_modified_gmt, $post->post_status, $post->post_title, $post->post_content)));
    }

    private static function document(?WP_Post $post): array
    {
        $id = $post ? $post->ID : 0;
        $preview = '';
        if ($post) {
            $preview = $post->post_status === 'publish' ? get_permalink($post) : get_preview_post_link($post);
        }
        return array(
            'postId' => $id,
            'title' => $post ? $post->post_title : '',
            'source' => $post ? self::managedSource($post) ?? '' : '',
            'status' => $post ? $post->post_status : 'draft',
            'version' => $post ? self::version($post) : '',
            'previewUrl' => esc_url_raw($preview ?: ''),
            'editUrl' => $post ? esc_url_raw(get_edit_post_link($id, 'raw') ?? '') : '',
            'writerUrl' => self::url($id),
        );
    }
}
