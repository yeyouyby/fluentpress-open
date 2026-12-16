<?php
/** Published rendering and assets for the Markdown and LaTeX block. */

if (!defined('ABSPATH')) exit;

final class HFC_Math_Markdown
{
    const BLOCK = 'fluentpress-core/math-markdown';
    const ASSET = 'hfc-math-markdown';
    private const SOURCE_PREFIX = 'v1:';
    private const SOURCE_ESCAPES = array('~' => '~7E', '<' => '~3C', '>' => '~3E', '&' => '~26', '[' => '~5B', ']' => '~5D');

    public static function register(): void
    {
        add_action('init', array(__CLASS__, 'registerBlock'));
    }

    public static function registerBlock(): void
    {
        $assets = HFC_CORE_URL . 'assets/';
        $version = HFC_CORE_VERSION;
        wp_register_script('hfc-markdown-it', $assets . 'vendor/markdown/markdown-it.min.js', array(), $version, true);
        wp_register_script('hfc-turndown', $assets . 'vendor/markdown/turndown.js', array(), $version, true);
        wp_register_script('hfc-turndown-gfm', $assets . 'vendor/markdown/turndown-plugin-gfm.js', array('hfc-turndown'), $version, true);
        wp_register_script('hfc-math-katex', $assets . 'vendor/katex/katex.min.js', array(), $version, true);
        wp_register_script(self::ASSET . '-codec', $assets . 'js/math-markdown-codec.js', array(
            'wp-i18n', 'hfc-markdown-it', 'hfc-turndown-gfm', 'hfc-math-katex',
        ), $version, true);
        wp_register_style('hfc-math-katex', $assets . 'vendor/katex/katex.min.css', array(), $version);
        wp_register_style(self::ASSET, $assets . 'css/math-markdown.css', array(), $version);
        wp_register_style('hfc-writer', $assets . 'css/writer.css', array('hfc-math-katex'), $version);
        wp_register_script('hfc-writer-canvas', $assets . 'js/writer-canvas.js', array(self::ASSET . '-codec'), $version, true);
        wp_register_script(self::ASSET . '-view', $assets . 'js/math-markdown-view.js', array('hfc-math-katex'), $version, true);
        wp_register_script(self::ASSET . '-editor', $assets . 'js/math-markdown-editor.js', array(
            'wp-blocks', 'wp-block-editor', 'wp-components', 'wp-element', 'wp-i18n',
            'hfc-writer-canvas',
        ), $version, true);

        register_block_type(self::BLOCK, array(
            'api_version' => 3,
            'attributes' => array(
                'source' => array('type' => 'string', 'default' => ''),
                'encodedSource' => array('type' => 'string', 'default' => ''),
            ),
            'supports' => array('html' => false),
            'editor_script_handles' => array(self::ASSET . '-editor'),
            'editor_style_handles' => array('hfc-writer'),
            'render_callback' => array(__CLASS__, 'render'),
        ));
    }

    public static function render(array $attributes): string
    {
        $source = self::source($attributes);
        if (!is_string($source) || trim($source) === '') {
            return '';
        }

        $vendor = HFC_CORE_DIR . 'assets/vendor/parsedown/Parsedown.php';
        $wrapper = get_block_wrapper_attributes(array('class' => self::ASSET));
        wp_enqueue_style(self::ASSET);
        if (!is_readable($vendor)) {
            return '<div ' . $wrapper . '><pre>' . self::literalBrackets(esc_html($source)) . '</pre></div>';
        }
        require_once $vendor;
        require_once __DIR__ . '/MathMarkdownParser.php';

        $parser = new HFC_Math_Markdown_Parser();
        $html = wp_kses($parser->text($source), self::allowedHtml(), array('http', 'https', 'mailto', 'tel'));
        if (strpos($html, ' data-hfc-tex=') !== false) {
            wp_enqueue_style('hfc-math-katex');
            wp_enqueue_script(self::ASSET . '-view');
        }
        return '<div ' . $wrapper . '>' . self::literalBrackets($html) . '</div>';
    }

    public static function source(array $attributes): ?string
    {
        $encoded = $attributes['encodedSource'] ?? '';
        if (is_string($encoded) && strpos($encoded, self::SOURCE_PREFIX) === 0) {
            // Treat the decoded payload as Markdown text through the same parser and allowlist.
            $decoded = strtr(substr($encoded, strlen(self::SOURCE_PREFIX)), array_flip(self::SOURCE_ESCAPES));
            if (preg_match('//u', $decoded) === 1 && self::encodeSource($decoded) === $encoded) {
                return $decoded;
            }
        }
        $source = $attributes['source'] ?? '';
        return is_string($source) ? $source : null;
    }

    public static function encodeSource(string $source): string
    {
        return self::SOURCE_PREFIX . strtr($source, self::SOURCE_ESCAPES);
    }

    private static function literalBrackets(string $html): string
    {
        // WordPress expands shortcodes after rendering dynamic blocks.
        return strtr($html, array('[' => '&#91;', ']' => '&#93;'));
    }

    private static function allowedHtml(): array
    {
        $allowed = array_fill_keys(array(
            'p', 'br', 'hr', 'strong', 'em', 'del', 'ul', 'li', 'blockquote', 'pre',
            'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'table', 'thead', 'tbody', 'tr',
        ), array());
        $allowed['a'] = array('href' => true, 'title' => true);
        $allowed['img'] = array('src' => true, 'alt' => true, 'title' => true);
        $allowed['ol'] = array('start' => true);
        $allowed['code'] = array('class' => true);
        $allowed['td'] = $allowed['th'] = array('style' => true);
        $allowed['span'] = $allowed['div'] = array('class' => true, 'data-hfc-tex' => true, 'data-hfc-display' => true);
        return $allowed;
    }
}
