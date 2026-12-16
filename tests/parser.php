<?php
// Run with PHP CLI only. No database or active WordPress installation is needed.
if (PHP_SAPI !== 'cli') exit;
define('ABSPATH', __DIR__);
$root = dirname(__DIR__) . '/plugins/fluentpress-writer/';
require $root . 'assets/vendor/parsedown/Parsedown.php';
require $root . 'includes/MathMarkdown.php';
require $root . 'includes/MathMarkdownParser.php';

function check_case(bool $ok, string $name): void {
    if (!$ok) throw new RuntimeException($name);
}

$sample = <<<'MD'
## 示例

速度 $v=x/t$，`$literal$`

$$
\frac{1}{2}
$$

```tex
$code$
```

| A | B |
| --- | --- |
| 1 | 2 |

[example] & <tag> ~ ~3C ~26
MD;
$encoded = HFC_Math_Markdown::encodeSource($sample);
check_case(HFC_Math_Markdown::source(['encodedSource'=>$encoded]) === $sample, 'encoded round trip');
check_case(HFC_Math_Markdown::source(['source'=>$sample]) === $sample, 'old block');
$parser = new HFC_Math_Markdown_Parser();
$html = $parser->text($sample);
check_case(substr_count($html, 'data-hfc-tex=') === 2, 'inline and display math');
check_case(substr_count($html, 'data-hfc-display=') === 1, 'display flag');
check_case(str_contains($html, '$code$') && str_contains($html, '$literal$'), 'code');
check_case(str_contains($html, '<table>') && str_contains($html, '<td>2</td>'), 'table');
check_case(!str_contains($html, '<tag>'), 'raw markup');
check_case(!str_contains($parser->text('$' . str_repeat('x', 2049) . '$'), 'data-hfc-tex'), 'length limit');
check_case(!str_contains($parser->text('\$price\$'), 'data-hfc-tex'), 'escaped dollars');
echo "Parser checks passed\n";
