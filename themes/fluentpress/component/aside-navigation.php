<?php
/** Native disclosure navigation shared by categories, pages and WordPress menus. */

if (!defined('ABSPATH')) exit;

class HF_Aside_Navigation
{
    public static function label(string $title, string $icon = '', ?int $count = null): string
    {
        $markup = $icon !== '' ? '<span class="nav-icon" aria-hidden="true">' . $icon . '</span>' : '';
        $markup .= '<span class="hf-nav-title">' . esc_html($title) . '</span>';
        if ($count !== null) {
            $markup .= '<span class="badge" aria-hidden="true">' . esc_html(number_format_i18n($count)) . '</span>';
        }
        return $markup;
    }

    public static function link(string $title, string $url, string $icon = '', bool $current = false, ?int $count = null, string $target = ''): string
    {
        $attributes = $current ? ' aria-current="page"' : '';
        if ($target === '_blank') {
            $attributes .= ' target="_blank" rel="noopener"';
        }
        return '<a href="' . esc_url($url) . '" aria-label="' . esc_attr($title) . '"' . $attributes . '>'
            . self::label($title, $icon, $count) . '</a>';
    }

    public static function disclosure(string $title, string $icon, bool $open, bool $split = false): string
    {
        $label = $split ? sprintf(__('展开或收起“%s”的子项', 'fluentpress'), $title) : $title;
        $contents = $split ? '' : self::label($title, $icon);
        return '<details class="hf-nav-branch' . ($split ? ' hf-nav-branch--split' : '') . '"' . ($open ? ' open' : '') . '>'
            . '<summary class="hf-nav-summary" aria-label="' . esc_attr($label) . '">' . $contents
            . '<span class="hf-nav-chevron" aria-hidden="true">' . hf_icon('chevron-down') . '</span></summary>';
    }

    public static function group(string $title, string $icon, string $items, string $empty, bool $open = false): string
    {
        if ($items === '') {
            $items = '<li class="hf-nav-empty">' . esc_html($empty) . '</li>';
        }
        return '<li>' . self::disclosure($title, $icon, $open) . self::sublist($items) . '</details></li>';
    }

    private static function sublist(string $items): string
    {
        return '<ul class="nav nav-sub hf-nav-sub">' . $items . '</ul>';
    }

    public static function categories(int $current): string
    {
        $entries = array();
        foreach (get_categories(array('hide_empty' => false, 'orderby' => 'name')) as $category) {
            $url = get_category_link($category);
            if (!is_wp_error($url)) {
                $entries[$category->term_id] = array(
                    'parent' => (int) $category->parent, 'title' => $category->name, 'url' => $url, 'count' => (int) $category->count,
                );
            }
        }
        return self::tree($entries, $current, array_fill_keys(get_ancestors($current, 'category', 'taxonomy'), true));
    }

    public static function pages(int $current): string
    {
        $entries = array();
        foreach (get_pages(array('sort_column' => 'menu_order,post_title', 'sort_order' => 'ASC')) as $page) {
            if (get_post_meta($page->ID, 'navbar', true) === 'hide' || !HF_Content_Access::isPublic($page)) {
                continue;
            }
            $entries[$page->ID] = array(
                'parent' => (int) $page->post_parent, 'title' => get_the_title($page), 'url' => get_permalink($page), 'count' => null,
            );
        }
        $ancestors = $current ? get_post_ancestors($current) : array();
        return self::tree($entries, $current, array_fill_keys($ancestors, true));
    }

    private static function tree(array $entries, int $current, array $ancestors): string
    {
        $children = array();
        foreach ($entries as $id => $entry) {
            $parent = isset($entries[$entry['parent']]) ? $entry['parent'] : 0;
            $children[$parent][] = $id;
        }
        return self::branch(0, $entries, $children, $current, $ancestors);
    }

    private static function branch(int $parent, array $entries, array $children, int $current, array $ancestors): string
    {
        $items = '';
        foreach ($children[$parent] ?? array() as $id) {
            $entry = $entries[$id];
            $has_children = !empty($children[$id]);
            $items .= self::itemStart($id === $current, $has_children)
                . self::link($entry['title'], $entry['url'], '', $id === $current, $entry['count']);
            if ($has_children) {
                $items .= self::disclosure($entry['title'], '', $id === $current || isset($ancestors[$id]), true)
                    . self::sublist(self::branch($id, $entries, $children, $current, $ancestors)) . '</details>';
            }
            $items .= '</li>';
        }
        return $items;
    }

    public static function itemStart(bool $current, bool $split): string
    {
        return '<li class="hf-nav-item' . ($current ? ' active' : '') . ($split ? ' hf-nav-item--split' : '') . '">';
    }

    public static function customItems(array $entries): string
    {
        $markup = '';
        foreach ($entries as $entry) {
            if (strtoupper($entry->status ?? '') === 'HIDE' || empty($entry->name)) {
                continue;
            }
            $title = __($entry->name, 'fluentpress');
            $name = trim((string) ($entry->feather ?? '')) ?: (string) ($entry->class ?? '');
            $icon = HF_ScodeParse::returnIconHtml($name);
            $url = esc_url($entry->link ?? '');
            $children = is_array($entry->sub ?? null) ? self::customItems($entry->sub) : '';
            if ($url === '' || $url === '#') {
                if ($children !== '') {
                    $markup .= self::group($title, $icon ?: hf_icon('folder'), $children, '');
                }
                continue;
            }
            $markup .= self::itemStart(false, $children !== '')
                . self::link($title, $url, $icon, false, null, $entry->target ?? '');
            if ($children !== '') {
                $markup .= self::disclosure($title, '', false, true) . self::sublist($children) . '</details>';
            }
            $markup .= '</li>';
        }
        return $markup;
    }
}

class HF_Aside_Nav_Walker extends Walker_Nav_Menu
{
    private $branches = array();

    public function display_element($element, &$children_elements, $max_depth, $depth, $args, &$output)
    {
        if ($element) {
            $this->branches[$element->ID] = !empty($children_elements[$element->ID])
                && ($max_depth === 0 || $depth + 1 < $max_depth);
        }
        parent::display_element($element, $children_elements, $max_depth, $depth, $args, $output);
    }

    public function start_lvl(&$output, $depth = 0, $args = null)
    {
        $output .= '<ul class="nav nav-sub hf-nav-sub">';
    }

    public function end_lvl(&$output, $depth = 0, $args = null)
    {
        $output .= '</ul>';
    }

    public function start_el(&$output, $item, $depth = 0, $args = null, $id = 0)
    {
        $has_children = $this->branches[$item->ID];
        $classes = (array) $item->classes;
        $current = in_array('current-menu-item', $classes, true);
        $open = $current || in_array('current-menu-ancestor', $classes, true);
        $title = (string) apply_filters('the_title', $item->title, $item->ID);
        $url = esc_url($item->url);
        $has_link = $url !== '' && (!$has_children || $url !== '#');
        $icon = hf_icon($has_children ? 'folder' : 'link');
        $output .= HF_Aside_Navigation::itemStart($current, $has_children && $has_link);
        if ($has_link) {
            $output .= HF_Aside_Navigation::link($title, $url, $icon, $current, null, (string) $item->target);
        }
        if ($has_children) {
            $output .= HF_Aside_Navigation::disclosure($title, $icon, $open, $has_link);
        }
    }

    public function end_el(&$output, $item, $depth = 0, $args = null)
    {
        $output .= ($this->branches[$item->ID] ? '</details>' : '') . '</li>';
    }
}
