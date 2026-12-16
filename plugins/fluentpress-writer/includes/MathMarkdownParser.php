<?php
/** Recognize math within Markdown parser contexts, preserving literal code. */

if (!defined('ABSPATH')) exit;

final class HFC_Math_Markdown_Parser extends \HFC\Vendor\Parsedown
{
    private const FORMULA_LIMIT = 2048;
    private const FORMULA_BYTES = 8192;

    public function __construct()
    {
        $this->setSafeMode(true)->setMarkupEscaped(true)->setUrlsLinked(false);
        $this->InlineTypes['$'] = array('HfcMath');
        $this->BlockTypes['$'] = array('HfcMath');
        $this->inlineMarkerList .= '$';
        $this->specialCharacters[] = '$';
    }

    protected function inlineHfcMath($excerpt)
    {
        $text = $excerpt['text'];
        $first = $text[1] ?? '';
        if ($first === '' || $first === '$' || ctype_space($first)) {
            return null;
        }

        $limit = strcspn($text, "\n", 1, self::FORMULA_BYTES + 1) + 1;
        for ($end = strpos($text, '$', 1); $end !== false && $end < $limit; $end = strpos($text, '$', $end + 1)) {
            if (self::escaped($text, $end)) {
                continue;
            }
            $next = $text[$end + 1] ?? '';
            if ($next === '$' || ctype_space($text[$end - 1]) || ctype_digit($next)) {
                return null;
            }
            return array('extent' => $end + 1, 'element' => self::formula(substr($text, 1, $end - 1), false));
        }
        return null;
    }

    protected function blockHfcMath($line)
    {
        if ($line['indent'] >= 4) {
            return null;
        }
        $text = rtrim($line['text']);
        if (substr($text, 0, 2) !== '$$' || ($text[2] ?? '') === '$') {
            return null;
        }
        if ($text === '$$') {
            return array('source' => '', 'closed' => false);
        }
        if (strlen($text) > 4 && substr($text, -2) === '$$'
            && !self::escaped($text, strlen($text) - 2)) {
            $tex = trim(substr($text, 2, -2));
            if ($tex !== '') {
                return array('closed' => true, 'element' => self::formula($tex, true));
            }
        }
        return null;
    }

    protected function blockHfcMathContinue($line, $block)
    {
        if ($block['closed']) {
            return null;
        }
        if (isset($block['interrupted'])) {
            $block['source'] .= str_repeat("\n", $block['interrupted']);
            unset($block['interrupted']);
        }
        if ($line['indent'] < 4 && rtrim($line['text']) === '$$') {
            $block['closed'] = true;
            $tex = trim($block['source']);
            $block['element'] = $tex === '' ? array('name' => 'p', 'text' => "$$\n$$") : self::formula($tex, true);
        } else {
            $block['source'] .= "\n" . $line['body'];
        }
        return $block;
    }

    protected function blockHfcMathComplete($block)
    {
        if (!$block['closed']) {
            // Treat an unfinished fence as literal Markdown without swallowing the following blocks.
            $block['element'] = array('elements' => $this->linesElements(explode("\n", '\$\$' . $block['source'])));
        }
        return $block;
    }

    private static function escaped(string $text, int $at): bool
    {
        $start = $at;
        while ($at > 0 && $text[$at - 1] === '\\') {
            --$at;
        }
        return ($start - $at) % 2 === 1;
    }

    private static function formula(string $text, bool $display): array
    {
        $mark = $display ? '$$' : '$';
        $element = array('name' => $display ? 'div' : 'span', 'text' => $mark . $text . $mark);
        if (strlen($text) <= self::FORMULA_BYTES && mb_strlen($text, 'UTF-8') <= self::FORMULA_LIMIT) {
            $element['attributes'] = array('class' => 'hfc-math-markdown__formula', 'data-hfc-tex' => $text);
            if ($display) {
                $element['attributes']['data-hfc-display'] = '1';
            }
        }
        return $element;
    }
}
