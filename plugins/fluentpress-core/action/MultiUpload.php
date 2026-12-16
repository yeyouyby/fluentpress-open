<?php
/**
 * 图片上传端点 —— 移植自原插件 action/MultiUpload.php（原主题_Upload）。
 * 原 /action/multi-upload?do=uploadfile 路由换为 WP admin-ajax.php?action=hfc_upload。
 * 安全强化（硬性）：登录 + upload_files 权限 + nonce + MIME 白名单（真实文件检测）
 *   + 大小上限 + 随机文件名 + 目录限定（uploads/hfc/年/月，禁止路径穿越）。
 * 外链图片 sideload 走 HFC_Http 守卫（拒绝私网 + 限体积 + 超时 + 不跟随重定向）。
 * 原 modify/modifyHandle/deleteHandle/attachmentHandle/attachmentDataHandle 由 WP 媒体库原生取代，不移植。
 * 保留公开方法名：uploadHandle / checkFileType / getDataFromWebUrl / upload / action。
 */

if (!defined('ABSPATH')) exit;

class HFC_Upload
{
    /** 图片大小上限 5MB（同时受 wp_max_upload_size 约束） */
    const MAX_SIZE = 5242880;
    const REMOTE_MIME = array(
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/gif' => 'gif',
        'image/webp' => 'webp',
    );

    /** 图片扩展名白名单 */
    private static $allowed_ext = array('jpg', 'jpeg', 'png', 'gif', 'webp');

    /** 检查扩展名白名单（原方法名保留） */
    public static function checkFileType($ext)
    {
        return in_array(strtolower((string) $ext), self::$allowed_ext, true);
    }

    /** 外链图片抓取（原方法名保留；原 file_get_contents/curl 无守卫 → HFC_Http） */
    public static function getDataFromWebUrl($url)
    {
        $response = HFC_Http::get($url, array(
            'timeout'             => 10,
            'limit_response_size' => self::MAX_SIZE,
        ));
        return HFC_Http::body($response);
    }

    /**
     * 上传处理（原方法名保留）。$file 支持 tmp_name（表单上传）或 bytes（外链抓取）两种形态。
     * 返回 array{name,path,size,type,mime,url} 或错误字符串（与原语义一致）。
     */
    public static function uploadHandle($file)
    {
        if (empty($file['name'])) {
            return '需要上传文件名为空';
        }

        $name = (string) $file['name'];
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if ($ext === 'jpeg') {
            $ext = 'jpg';
        }
        if (!self::checkFileType($ext)) {
            return '文件类型不支持';
        }

        $size = isset($file['size']) ? (int) $file['size'] : (isset($file['bytes']) ? strlen($file['bytes']) : 0);
        $limit = min(self::MAX_SIZE, (int) wp_max_upload_size());
        if ($size <= 0) {
            return '文件大小为空';
        }
        if ($size > $limit) {
            return '文件大小超过上限 ' . size_format($limit);
        }

        // 表单上传：移动前做真实 MIME 检测（不信任客户端 type / 扩展名）
        if (!function_exists('wp_check_filetype_and_ext')) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }
        if (isset($file['tmp_name'])) {
            if (!is_uploaded_file($file['tmp_name'])) {
                return '非法的上传文件';
            }
            $check = wp_check_filetype_and_ext($file['tmp_name'], $name);
            if (empty($check['ext']) || !self::checkFileType($check['ext']) || empty($check['type'])) {
                return '文件类型不支持';
            }
            $ext = strtolower($check['ext']) === 'jpeg' ? 'jpg' : strtolower($check['ext']);
            $mime = $check['type'];
        } else {
            $bytes = $file['bytes'] ?? '';
            if (!is_string($bytes) || strlen($bytes) !== $size) {
                return '文件大小无效';
            }
            $image = @getimagesizefromstring($bytes);
            $mime = $image['mime'] ?? '';
            if (!isset(self::REMOTE_MIME[$mime]) || empty($image[0]) || empty($image[1])
                || $image[0] * $image[1] > 40000000) {
                return '文件类型或图片尺寸不支持';
            }
            $ext = self::REMOTE_MIME[$mime];
        }

        // 目录限定：uploads/hfc/年/月（对应原 usr/uploads/年/月）
        $uploads = wp_upload_dir();
        if (!empty($uploads['error'])) {
            return '上传目录不可用';
        }
        $subdir = '/hfc/' . gmdate('Y') . '/' . gmdate('m');
        $dir = $uploads['basedir'] . $subdir;
        if (!wp_mkdir_p($dir)) {
            return '创建upload文件夹失败，检查权限';
        }
        $real_base = realpath($uploads['basedir']);
        $real_dir = realpath($dir);
        if ($real_base === false || $real_dir === false
            || strpos($real_dir, trailingslashit($real_base)) !== 0) {
            return '上传目录越界';
        }

        // 随机文件名（禁止路径穿越：文件名完全由服务端生成）
        $fileName = bin2hex(random_bytes(8)) . '.' . $ext;
        $path = $real_dir . '/' . $fileName;

        if (isset($file['tmp_name'])) {
            if (!move_uploaded_file($file['tmp_name'], $path)) {
                return '移动临时文件失败，检查权限';
            }
        } elseif (file_put_contents($path, $bytes, LOCK_EX) !== $size) {
            wp_delete_file($path);
            return '写入文件失败，检查权限';
        }
        $size = (int) filesize($path);

        return array(
            'name' => sanitize_file_name($name),
            'path' => $uploads['baseurl'] . $subdir . '/' . $fileName,
            'file' => $path,
            'size' => $size,
            'type' => $ext,
            'mime' => $mime,
            'url'  => $uploads['baseurl'] . $subdir . '/' . $fileName,
        );
    }

    /** 上传端点主体（原方法名保留） */
    public function upload()
    {
        $uploadType = 'file';
        $original = '';
        $file = null;

        if (!empty($_FILES)) {
            $file = array_pop($_FILES);
            if (isset($file['error']) && is_array($file['error'])) {
                // 兼容 file[] 数组形态（与原实现一致）
                $file = array(
                    'name'     => $file['name'][0],
                    'type'     => $file['type'][0],
                    'error'    => $file['error'][0],
                    'tmp_name' => $file['tmp_name'][0],
                    'size'     => $file['size'][0],
                );
            }
            if (!empty($file['error'])) {
                $this->jsonOut(array('code' => 500, 'msg' => '上传失败，错误码 ' . (int) $file['error'] . ''), 500);
            }
            if (empty($file['size'])) {
                $this->jsonOut(array('code' => 500, 'msg' => '文件大小超过服务器允许的上限'), 500);
            }
        } else {
            // 外链图片 sideload（原 php://input {url} 形态）
            $body = (string) file_get_contents('php://input', false, null, 0, 16385);
            $post = strlen($body) <= 16384 ? json_decode($body, true) : null;
            $imageUrl = is_string($post['url'] ?? null) ? trim($post['url']) : '';
            if ($imageUrl === '') {
                $this->jsonOut(array('code' => 100, 'msg' => '图片外链格式不正确', 'data' => array('url' => '')));
            }
            $original = $imageUrl;
            $ret = wp_parse_url($imageUrl);
            $home = wp_parse_url(home_url());
            if (isset($ret['host'], $home['host']) && strtolower($ret['host']) === strtolower($home['host'])) {
                $this->jsonOut(array('code' => 100, 'msg' => 'it is uploaded, need do nothing', 'data' => array('url' => '')));
            }
            $fileName = isset($ret['path']) ? basename($ret['path']) : '';
            $ext = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
            if (!self::checkFileType($ext)) {
                $fileName = ($fileName !== '' ? $fileName : 'image') . '.jpg';
            }
            $bytes = self::getDataFromWebUrl($imageUrl);
            if ($bytes === '') {
                $this->jsonOut(array('code' => 500, 'msg' => '外链图片抓取失败', 'data' => array('url' => '')), 500);
            }
            $file = array(
                'name'  => $fileName,
                'error' => 0,
                'bytes' => $bytes,
                'size'  => strlen($bytes),
            );
            $uploadType = 'web';
        }

        $result = self::uploadHandle($file);
        if (!is_array($result)) {
            $this->jsonOut(array('code' => 500, 'msg' => '上传文件失败，原因：' . $result), 500);
        }

        // 登记为 WP 附件（对应原 attachment 内容条目）
        $parent = isset($_REQUEST['cid']) ? absint($_REQUEST['cid']) : 0;
        if ($parent && !current_user_can('edit_post', $parent)) {
            $parent = 0;
        }
        $attachment = array(
            'post_mime_type' => $result['mime'],
            'post_title'     => $result['name'],
            'post_content'   => '',
            'post_status'    => 'inherit',
        );
        $attach_id = wp_insert_attachment($attachment, $result['file'], $parent, true);
        if (is_wp_error($attach_id) || !$attach_id) {
            wp_delete_file($result['file']);
            $this->jsonOut(array('code' => 500, 'msg' => '媒体登记失败，文件未保存'), 500);
        }
        require_once ABSPATH . 'wp-admin/includes/image.php';
        $metadata = wp_generate_attachment_metadata($attach_id, $result['file']);
        wp_update_attachment_metadata($attach_id, $metadata);

        $data = array(
            'cid'         => (int) $attach_id,
            'title'       => $result['name'],
            'type'        => $result['type'],
            'size'        => $result['size'],
            'bytes'       => number_format(ceil($result['size'] / 1024)) . ' Kb',
            'isImage'     => true,
            'url'         => $result['url'],
            'permalink'   => get_permalink($attach_id),
            'originalURL' => $original,
        );
        $this->jsonOut(array(
            'code' => 0,
            'msg'  => $uploadType === 'file' ? 'upload success' : 'url image upload success',
            'data' => $data,
        ));
    }

    /** 端点入口（原方法名保留）：nonce + 登录 + upload_files 权限 */
    public function action()
    {
        check_ajax_referer('hfc_upload', 'nonce');
        if (!is_user_logged_in() || !current_user_can('upload_files')) {
            $this->jsonOut(array('code' => 403, 'msg' => 'permission denied'), 403);
        }
        $this->upload();
    }

    private function jsonOut($data, $code = 200)
    {
        status_header($code);
        header('Content-Type: application/json; charset=utf-8');
        echo wp_json_encode($data);
        exit;
    }
}