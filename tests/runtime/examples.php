<?php

require __DIR__ . '/bootstrap.php';
$app = require CRAFT_VENDOR_PATH . '/craftcms/cms/bootstrap/console.php';
$app->getErrorHandler()->unregister();
require_once dirname(__DIR__) . '/Support/Examples.php';
$rows = \Tests\Support\Examples::render($app->getView()->createTwig());
$root = dirname(__DIR__, 2) . '/.cache/forest-examples';
if (!is_dir($root . '/templates')) { mkdir($root . '/templates', 0775, true); }
$escape = static fn($value) => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$pretty = static fn($value) => json_encode(json_decode($value, true, 512, JSON_THROW_ON_ERROR), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
$families = [];
$cards = '';
foreach ($rows as $row) {
    if ($row['actual'] !== $row['expected']) { throw new RuntimeException('Example does not match reviewed output: ' . $row['name']); }
    $families[$row['family']][] = $row;
    $cards .= '<article data-family="' . $escape($row['family']) . '"><div class="label">' . $escape($row['family']) . ' · ' . $escape($row['output']) . '</div><h2 id="' . $escape($row['name']) . '">' . $escape($row['name']) . '</h2><h3>Complete Twig and Inputs</h3><pre><code>' . $escape($row['template']) . '</code></pre><div class="results"><section><h3>Expected</h3><pre>' . $escape($pretty($row['expected'])) . '</pre></section><section><h3>Rendered Result <span class="pass">Matches</span></h3><pre>' . $escape($pretty($row['actual'])) . '</pre></section></div></article>';
}
$options = '';
$links = '';
foreach ($families as $family => $examples) {
    $template = '{# Forest ' . $family . ' examples. Fixed local demonstration inputs. #}' . "\n";
    foreach ($examples as $row) { $template .= "\n" . $row['name'] . ":\n" . $row['template'] . "\n"; }
    file_put_contents($root . '/templates/' . $family . '.twig', $template);
    $options .= '<option value="' . $escape($family) . '">' . $escape(ucfirst($family)) . ' (' . count($examples) . ')</option>';
    $links .= '<a href="templates/' . $escape($family) . '.twig">' . $escape(ucfirst($family)) . '</a> ';
}
$html = <<<'HTML'
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Forest — Local Examples</title><style>
:root{color-scheme:light;font:16px/1.6 system-ui,sans-serif;color:#24352c;background:#f4f6f2}*{box-sizing:border-box}body{margin:0}header,main{max-width:1120px;margin:auto;padding:32px}header{padding-bottom:12px}h1{font-size:44px;letter-spacing:-.04em;line-height:1.15;margin:12px 0}h2{font-size:25px;margin:6px 0 18px;letter-spacing:-.02em}h3{font-size:13px;text-transform:uppercase;letter-spacing:.06em;margin:12px 0;color:#506253}.eyebrow,.label{font-size:12px;font-weight:650;letter-spacing:.08em;text-transform:uppercase;color:#617365}.intro{max-width:780px}.toolbar{display:flex;gap:12px;flex-wrap:wrap;position:sticky;top:0;background:#f4f6f2f5;padding:18px 0;z-index:1}input,select{font:inherit;padding:11px 14px;border:1px solid #bdcbbb;border-radius:8px;background:white;color:inherit}input{flex:1;min-width:220px}article{background:#fff;border:1px solid #dae2d7;border-radius:12px;padding:25px;margin:0 0 24px;scroll-margin-top:100px}pre{font:13px/1.65 ui-monospace,monospace;background:#f2f5f0;padding:16px;border-radius:7px;white-space:pre-wrap;overflow-wrap:anywhere;margin:8px 0;color:#203628}.results{display:grid;grid-template-columns:1fr 1fr;gap:18px}.results section{min-width:0}.pass{font-size:11px;color:#246438;background:#e4f1df;padding:3px 7px;border-radius:4px;letter-spacing:0;margin-left:6px}a{color:#28683d;text-underline-offset:3px}nav{display:flex;gap:8px 16px;flex-wrap:wrap;margin:14px 0}details{margin:16px 0}summary{cursor:pointer}.count{padding:0 0 15px;color:#617365;font-size:14px}[hidden]{display:none!important}@media(max-width:700px){header,main{padding:22px}h1{font-size:34px}.results{grid-template-columns:1fr}article{padding:18px}}
</style></head><body><header><div class="eyebrow">Forest · Local Reference</div><h1>Every Utility, With a Working Example</h1><p class="intro">EXAMPLE_COUNT examples, rendered through Craft and Twig against reviewed, fixed expected results. Choose a family or search for a utility, input or output. Results use JSON notation so strings, booleans, arrays and null remain distinguishable.</p><details><summary>Using These Examples</summary><p>The complete snippets define their own inputs. The two numeric predicate examples use PHP context values <code>infinity = INF</code> and <code>notANumber = NAN</code>. The final <code>json_encode|raw</code> line displays the result as JSON; it is a local inspection aid, not a recommendation for embedding arbitrary JSON in a production HTML page.</p><p>This is a static local gallery. It executes only repository fixtures when generated, accepts no template input and adds no public Craft routes. HTML and SVG results are displayed as text.</p><h3>Download the Complete Family Templates</h3><nav>FAMILY_LINKS</nav></details></header><main><div class="toolbar"><input id="search" type="search" aria-label="Search examples" placeholder="Search names, Twig, inputs or results…"><select id="family" aria-label="Choose family"><option value="">All Families</option>FAMILY_OPTIONS</select></div><div class="count" id="count" aria-live="polite">EXAMPLE_COUNT examples</div>CARDS</main><script>
const search=document.getElementById('search'),family=document.getElementById('family'),cards=[...document.querySelectorAll('article')];function filter(){const query=search.value.toLocaleLowerCase();let count=0;for(const card of cards){card.hidden=!!((family.value&&card.dataset.family!==family.value)||!card.textContent.toLocaleLowerCase().includes(query));if(!card.hidden)count++;}document.getElementById('count').textContent=`${count} of ${cards.length} examples`;}search.addEventListener('input',filter);family.addEventListener('change',filter);
</script></body></html>
HTML;
file_put_contents($root . '/index.html', str_replace(['FAMILY_LINKS', 'FAMILY_OPTIONS', 'CARDS', 'EXAMPLE_COUNT'], [$links, $options, $cards, count($rows)], $html));
file_put_contents($root . '/results.json', json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
echo 'Generated ' . count($rows) . ' verified examples at .cache/forest-examples/index.html' . PHP_EOL;
