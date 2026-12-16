<?php
/**
 * 特殊文章类型渲染 —— 移植自 原主题 9.2.1 libs/content/TypePost.php。
 * 目前支持相册（image 分类）与普通文章两种。
 *
 * 原 CMS → WordPress：$obj->hidden（密码保护未解锁）→ post_password_required()
 */

if (!defined('ABSPATH')) exit;

class HF_TypePost
{
    /**
     * @param string   $content
     * @param WP_Post|int|null $obj
     * @return string
     */
    public static function postImagePost($content, $obj)
    {
        $post = get_post($obj);
        if ($post && !HF_Content_Access::canRead($post)) {
            return post_password_required($post) ? get_the_password_form($post) : '';
        }
        return self::parseContentToImage($content, "album");
    }

    /**
     * 解析文章内容为图片列表（相册）
     * @param string $content
     * @param string $type album|photos
     * @return string
     */
    public static function parseContentToImage($content, $type)
    {
        preg_match_all('/<img.*?src="(.*?)"(.*?)(alt="(.*?)")??(.*?)\/?>/', (string) $content, $matches);

        if (is_array($matches) && count($matches[0]) > 0) {
            $html = ($type === "photos") ? "<div class='album-photos'>" : "<div class='photos'>";

            for ($i = 0; $i < count($matches[0]); $i++) {
                $info = trim(isset($matches[5][$i]) ? $matches[5][$i] : '');
                preg_match('/alt="(.*?)"/', $info, $alt);
                $info = (isset($alt[1])) ? $alt[1] : '';

                if ($type == "photos") {
                    $html .= '<figure>' . $matches[0][$i] . '<figcaption>' . esc_html($info) . '</figcaption></figure>';
                } else {
                    $html .= '<figure class="image-thumb" itemprop="associatedMedia" itemscope itemtype="https://schema.org/ImageObject">'
                        . $matches[0][$i]
                        . '<figcaption itemprop="caption description">' . esc_html($info) . '</figcaption></figure>';
                }
            }

            $html .= "</div>";
            return $html;
        }

        //解析失败，就不解析，交给前端进行解析，还原之前的短代码
        $typeAttr = ($type == "photos") ? ' type="photos"' : "";
        return "<div class='album_block'>\n\n[album" . $typeAttr . "]\n" . $content . "[/album] </div>";
    }
}