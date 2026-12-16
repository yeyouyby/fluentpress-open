<?php
/**
 * 后台表单骨架 —— 移植自 原主题 libs/admin/FormElements.php。
 * 原类 Title / CustomLabel / EndSymbol 的职责保留；渲染由 mdui 面板换为 Fluent 卡片。
 * 收集器 HF_Form 取代 Typecho 的 $form，字段名统一 hf[name]，保存为单一数组。
 */

if (!defined('ABSPATH')) exit;

/** 原样 HTML 片段（原 CustomLabel） */
class HF_CustomLabel
{
    public $html;

    public function __construct($html)
    {
        $this->html = $html;
    }

    public function render(array $current = array())
    {
        echo $this->html;
    }
}

/** 闭合 N 层容器（原 EndSymbol） */
class HF_EndSymbol
{
    private $num;

    public function __construct($num)
    {
        $this->num = (int) $num;
    }

    public function render(array $current = array())
    {
        echo str_repeat('</div>', $this->num);
    }
}

/** 整理后台设置的标题与导航。 */
class HF_Title
{
    public $id = '';
    public $title;
    public $subtitle;
    public $isOpen;

    public function __construct($titleName, $subtitleName = null, $isOpen = false)
    {
        $this->title = $titleName;
        $this->subtitle = $subtitleName;
        $this->isOpen = (bool) $isOpen;
    }

    public function render(array $current = array())
    {
        printf(
            '<section class="hf-group" id="%1$s" aria-labelledby="%1$s-title"><header class="hf-group__header"><h2 class="hf-group__title" id="%1$s-title" tabindex="-1">%2$s</h2>%3$s</header><div class="hf-group__body">',
            esc_attr($this->id),
            esc_html($this->title),
            $this->subtitle ? '<p class="hf-group__subtitle">' . esc_html($this->subtitle) . '</p>' : ''
        );
    }
}

/** 表单元素基类：统一构造签名 ($name, $options, $value, $label, $description) */
abstract class HF_Form_Element
{
    public $name;
    public $options = array();
    public $default;
    public $label;
    public $description;

    /** text|textarea|raw —— raw 用于合法 HTML/JSON/CSS 字段 */
    protected $mode = 'text';

    /** 是否为多值（原 multiMode） */
    protected $multi = false;

    private $validator;


    public function __construct($name = null, ?array $options = null, $value = null, $label = null, $description = null)
    {
        $this->name = $name;
        $this->options = $options ?: array();
        $this->default = $value;
        $this->label = $label;
        $this->description = $description;
    }

    /** 原 Checkbox::multiMode() 语义 */
    public function multiMode()
    {
        $this->multi = true;
        return $this;
    }

    /** 声明该字段承载合法 HTML/JSON/CSS，保存时不做文本净化 */
    public function raw()
    {
        $this->mode = 'raw';
        return $this;
    }

    public function isMulti(): bool
    {
        return $this->multi;
    }

    public function fieldName(): string
    {
        return 'hf[' . $this->name . ']' . ($this->multi ? '[]' : '');
    }

    public function validatedWith(callable $validator): self
    {
        $this->validator = $validator;
        return $this;
    }

    public function accepts($raw, $value): bool
    {
        if ($this->multi ? !is_array($raw) : !is_scalar($raw)) {
            return false;
        }
        if (!$this->multi && $this->options && !array_key_exists((string) $raw, $this->options)) {
            return false;
        }
        return $this->validator === null || (bool) call_user_func($this->validator, $value);
    }

    public function sanitize($value)
    {
        if ($this->multi) {
            $values = is_array($value) ? $value : array();
            $values = array_map('strval', array_filter($values, 'is_scalar'));
            $allowed = array_map('strval', array_keys($this->options));
            return array_values(array_intersect($allowed, $values));
        }
        if (!is_scalar($value)) {
            return $this->default;
        }
        $value = (string) $value;
        if ($this->options) {
            return array_key_exists($value, $this->options) ? $value : (string) $this->default;
        }
        if ($this->mode === 'raw') {
            return $value;
        }
        return $this->mode === 'textarea' ? sanitize_textarea_field($value) : sanitize_text_field($value);
    }

    /** 描述允许有限 HTML（原 schema 描述内含 code/b/br/a） */
    protected function descriptionHtml(): string
    {
        if (!$this->description) {
            return '';
        }
        $allowed = array(
            'br' => array(), 'b' => array(), 'strong' => array(), 'small' => array(),
            'code' => array(), 'span' => array('class' => array(), 'style' => array()),
            'a' => array('href' => array(), 'target' => array(), 'rel' => array()),
            'p' => array(), 'ul' => array(), 'li' => array(),
        );
        return '<div class="hf-field__desc" id="hf-desc-' . esc_attr($this->name) . '">' . wp_kses($this->description, $allowed) . '</div>';
    }

    protected function open(string $extraClass = '')
    {
        printf(
            '<div class="hf-field%1$s" id="hf-field-%2$s"><div class="hf-field__head"><label class="hf-field__label" for="%3$s">%4$s</label></div><div class="hf-field__control">',
            $extraClass ? ' ' . $extraClass : '',
            esc_attr($this->name),
            esc_attr($this->name . '-0'),
            esc_html($this->label)
        );
    }

    protected function close()
    {
        echo '</div>' . $this->descriptionHtml() . '</div>';
    }

    abstract public function render(array $current = array());
}

/** 收集器：取代 Typecho $form，addItem / addInput 同义 */
class HF_Form
{
    /** @var array */
    public $items = array();

    public function addItem($item)
    {
        $this->items[] = $item;
        return $this;
    }

    public function addInput($item)
    {
        return $this->addItem($item);
    }

    /** @return HF_Form_Element[] */
    public function elements(): array
    {
        return array_values(array_filter($this->items, function ($i) {
            return $i instanceof HF_Form_Element;
        }));
    }

    public function defaults(): array
    {
        $out = array();
        foreach ($this->elements() as $el) {
            if ($el->name !== null) {
                $out[$el->name] = $el->default;
            }
        }
        return $out;
    }

    /** @return HF_Title[] */
    public function groups(): array
    {
        $groups = array();
        $section = null;
        foreach ($this->items as $item) {
            if ($item instanceof HF_Title) {
                $groups[] = $item;
                $item->id = 'hf-group-' . count($groups);
                $section = $item;
            } elseif ($section && $item instanceof HF_Form_Element && $item->name) {
                $section->id = 'hf-group-' . sanitize_key($item->name);
                $section = null;
            }
        }
        return $groups;
    }

    public function render(array $current = array())
    {
        $this->groups();
        foreach ($this->items as $item) {
            $item->render($current);
        }
    }

    /** Save the submitted fields. An empty checkbox marker clears the group. */
    public function sanitizeSubmitted(array $submitted, array &$invalid = array(), array $previous = array()): array
    {
        $out = array();
        foreach ($this->elements() as $el) {
            if ($el->name === null || !array_key_exists($el->name, $submitted)) {
                continue;
            }
            $raw = $submitted[$el->name];
            $value = $el->sanitize($raw);
            if (!$el->accepts($raw, $value)) {
                if (!array_key_exists($el->name, $previous) || $previous[$el->name] !== $raw) {
                    $invalid[] = $el->name;
                }
                continue;
            }
            $out[$el->name] = $value;
        }
        return $out;
    }
}
