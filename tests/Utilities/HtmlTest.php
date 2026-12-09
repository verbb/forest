<?php

use verbb\forest\helpers\CssClasses;
use verbb\forest\helpers\Dates;
use verbb\forest\helpers\Html;
use verbb\forest\helpers\Hyphenation;
use verbb\forest\helpers\Media;
use verbb\forest\helpers\Minification;
use verbb\forest\helpers\Numbers;
use verbb\forest\helpers\Obfuscation;
use verbb\forest\helpers\Phone;
use verbb\forest\helpers\Regex;
use verbb\forest\helpers\Strings;
use verbb\forest\helpers\Svg;
use verbb\forest\helpers\TextAnalysis;
use verbb\forest\helpers\Typography;
use verbb\forest\helpers\Units;
use verbb\forest\helpers\Urls;
use Twig\Error\RuntimeError;
use Twig\Markup;
use yii\web\View as YiiView;

it('selects outermost fragments in document order and preserves foreign namespaces', function() {
    $html = '<div class="hit"><span class="hit">One</span></div><p class="hit">Two &amp; three</p>';
    expect(Html::select($html, '.hit'))->toBe(['<div class="hit"><span class="hit">One</span></div>', '<p class="hit">Two &amp; three</p>']);
    expect(Html::select($html, '.missing'))->toBe([]);
    expect(Html::select('', '*'))->toBe([]);
    expect(Html::select('<svg viewBox="0 0 10 10"><path d="M0 0"/></svg>', 'svg|path')[0])->toContain('<path', 'd="M0 0"');
    expect(Html::select('<p>One<p>Two', 'p'))->toBe(['<p>One</p>', '<p>Two</p>']);
});

it('merges classes and styles while replacing removing and renaming attributes', function() {
    $source = '<a href="/old" title="old" class="a b" style="color: red; width: 1px;">Text</a>';
    expect(Html::attributes($source, 'a', ['href' => '/new?x="&', 'title' => null, 'class' => ['b', 'c'], 'style' => ['color' => 'blue', 'width' => null]], ['href' => 'data-old']))
        ->toBe('<a class="a b c" style="color: blue;" data-old="/old" href="/new?x=&quot;&amp;">Text</a>');
    expect(Html::classes('<p class="a b a">Hi</p>', 'p', ['b', "c\td"], ['a'], ['b', 'e']))->toBe('<p class="e b c d">Hi</p>');
    expect(Html::styles('<p style="color: red;">Hi</p>', 'p', ['color' => null]))->toBe('<p>Hi</p>');
    expect(fn() => Html::attributes('<p a="1" b="2"></p>', 'p', [], ['a' => 'b']))->toThrow(InvalidArgumentException::class, 'conflicts');
    expect(fn() => Html::attributes('<p/>', 'p', [], ['a' => 'x', 'b' => 'x']))->toThrow(InvalidArgumentException::class, 'conflicting');
    expect(fn() => Html::attributes('', '*', ['bad name' => 'x']))->toThrow(InvalidArgumentException::class, 'names');
    expect(fn() => Html::styles('', '*', ['color' => []]))->toThrow(InvalidArgumentException::class, 'styles');
});

it('rejects malformed selectors and fragments with contextual errors without making transformed HTML safe', function() {
    $view = Craft::$app->getView();
    $twig = $view->createTwig();
    expect(fn() => $twig->createTemplate('{{ html_select("<p>x</p>", "[") }}')->render())->toThrow(RuntimeError::class, 'selector');
    expect(fn() => Html::select([], '*'))->toThrow(InvalidArgumentException::class, 'html');
    expect(fn() => Html::select('<p>x</p>', ''))->toThrow(InvalidArgumentException::class, 'selector');
    $source = new Markup('<p onclick="run()">&amp;</p>', 'UTF-8');
    $result = Html::attributes($source, 'p', ['title' => '<x>']);
    expect($result)->toBeInstanceOf(Markup::class);
    expect((string)$result)->toContain('onclick="run()"');
    $template = '{{ html_classes(html, "p", ["x"]) }}|{{ html|html_classes("p", ["x"]) }}|{{ forest.html_classes(html, "p", ["x"]) }}';
    // Twig passes method arguments as plain strings, so the qualified form can't see Markup and stays escaped.
    $expected = '<p onclick="run()" class="x">&amp;</p>|<p onclick="run()" class="x">&amp;</p>|&lt;p onclick=&quot;run()&quot; class=&quot;x&quot;&gt;&amp;amp;&lt;/p&gt;';
    expect($view->renderString($template, ['html' => $source], \craft\web\View::TEMPLATE_MODE_SITE, true))->toBe($expected);
    expect($twig->createTemplate('{{ html_styles("<p>x</p>", "p", {color: "red"})|raw }}')->render())->toBe('<p style="color: red;">x</p>');
});

it('changes DOM structure from stable selections including nested ancestor matches', function() {
    $html = '<section><div class="hit"><span class="hit">One</span></div><div>Two</div></section>';
    expect(Html::rename($html, '.hit', 'strong'))->toBe('<section><strong class="hit"><strong class="hit">One</strong></strong><div>Two</div></section>');
    expect(Html::remove($html, '.hit'))->toBe('<section><div>Two</div></section>');
    expect(Html::keep($html, '.hit'))->toBe('<div class="hit"><span class="hit">One</span></div>');
    expect(Html::unwrap($html, '.hit'))->toBe('<section>One<div>Two</div></section>');
    expect(Html::wrap('<p>One</p><p>Two</p>', 'p', 'div', ['title' => '<&"']))->toBe('<div title="&lt;&amp;&quot;"><p>One</p></div><div title="&lt;&amp;&quot;"><p>Two</p></div>');
    expect(Html::unwrap(Html::wrap($html, '.hit', 'article'), 'article'))->toBe($html);
    expect(fn() => Html::wrap($html, '.hit', 'br'))->toThrow(InvalidArgumentException::class, 'void');
    expect(fn() => Html::rename($html, '.hit', 'img'))->toThrow(InvalidArgumentException::class, 'void');
    expect(fn() => Html::rename($html, '.hit', 'bad tag'))->toThrow(InvalidArgumentException::class, 'tag');
});

it('inserts parsed content in each mode and removes empty nodes from children to parents', function() {
    $html = '<p>One</p><p>Two</p>';
    expect(Html::content($html, 'p', '<b>X</b>Y'))->toBe('<p><b>X</b>Y</p><p><b>X</b>Y</p>');
    expect(Html::content($html, 'p', '<b>X</b>Y', 'append'))->toBe('<p>One<b>X</b>Y</p><p>Two<b>X</b>Y</p>');
    expect(Html::content($html, 'p', '<b>X</b>Y', 'prepend'))->toBe('<p><b>X</b>YOne</p><p><b>X</b>YTwo</p>');
    expect(Html::content($html, 'p', ''))->toBe('<p></p><p></p>');
    expect(fn() => Html::content('<br>', 'br', 'x'))->toThrow(InvalidArgumentException::class, 'void');
    expect(fn() => Html::content($html, 'p', 'x', 'other'))->toThrow(InvalidArgumentException::class, 'mode');
    expect(Html::removeEmpty('<section><p> &nbsp;<!-- hi --></p></section><div><br></div><img src="a"><p>yes</p>'))->toBe('<div><br></div><img src="a"><p>yes</p>');
    expect(Html::removeEmpty('<div><i></i></div>', 'div'))->toBe('<div><i></i></div>');
    expect(Html::stripComments('<!--outer--><p>A<!--inner-->B</p>'))->toBe('<p>AB</p>');
    $twig = Craft::$app->getView()->createTwig();
    expect($twig->createTemplate('{{ html|html_rename("p", "div")|raw }}|{{ forest.html_unwrap(html, "p") }}|{{ html_keep(html, "p")|raw }}')->render(['html' => '<p>X</p>']))->toBe('<div>X</div>|X|<p>X</p>');
});

it('extracts visible headings and generates stable IDs shared with nested tables of contents', function() {
    $html = '<div id="hello"></div><h2>Hello</h2><h4>Hello</h4><h3 id="authored">Other &amp; more</h3><h1><script>hidden</script>Last</h1><h2>!!!</h2>';
    expect(Html::headings($html)[0])->toBe(['level' => 2, 'text' => 'Hello', 'id' => null, 'order' => 0]);
    expect(Html::headings($html)[3]['text'])->toBe('Last');
    $anchors = Html::headingAnchors($html);
    expect($anchors)->toContain('id="hello-2"', 'id="hello-3"', 'id="heading"', '<h3 id="authored">Other &amp; more</h3><a href="#authored" class="heading-anchor" aria-label="Link to Other &amp; more">#</a>');
    $toc = Html::tableOfContents($html);
    expect($toc[0]['id'])->toBe('hello-2');
    expect($toc[0]['children'][0]['id'])->toBe('hello-3');
    expect($toc[0]['children'][1]['id'])->toBe('authored');
    expect($toc[1]['id'])->toBe('last');
    expect($toc[1]['children'][0]['id'])->toBe('heading');
    expect(Html::headingAnchors('<h2>Hello</h2>', ['prefix' => 'doc-']))->toContain('id="doc-hello"', 'href="#doc-hello"');
    expect(Html::headingAnchors('<h2 id="same">A</h2><h3 id="same">B</h3>'))->toContain('<h2 id="same">', '<h3 id="same">');
    expect(Html::headings(''))->toBe([]);
    expect(Html::tableOfContents(''))->toBe([]);
});

it('extracts block-aware visible text and balanced decoded-grapheme excerpts', function() {
    $html = '<p>A &amp; <b>B</b><br>C</p><div>D<script>secret</script><style>hidden</style><!--ignore--></div>';
    expect(Html::text($html))->toBe("A & B\nC\nD");
    expect(Html::excerpt('<p>A &amp; <strong>👨‍👩‍👧‍👦BC</strong></p><p>later</p>', 5, '…', ['wordBoundary' => false]))->toBe('<p>A &amp; <strong>👨‍👩‍👧‍👦…</strong></p>');
    expect(Html::excerpt('<p>A<script>secret</script>B</p>', 10))->toBe('<p>AB</p>');
    expect(Html::excerpt('<p>abc</p>', 0, '<more>'))->toBe('&lt;more&gt;');
    expect(Html::excerpt('<p>a<b>́</b>bc</p>', 1, '…', ['wordBoundary' => false]))->toBe('<p>a<b>́…</b></p>');
    expect(Html::excerpt('<p>abc</p>', 3))->toBe('<p>abc</p>');
    expect(fn() => Html::excerpt('x', -1))->toThrow(InvalidArgumentException::class, 'limit');
    $view = Craft::$app->getView();
    expect($view->renderString('{{ html|html_excerpt(1, options={wordBoundary: false}) }}', ['html' => new Markup('<b>AB</b>', 'UTF-8')], \craft\web\View::TEMPLATE_MODE_SITE, true))->toBe('<b>A…</b>');
    expect($view->createTwig()->createTemplate('{{ headings(html)|length }}|{{ forest.table_of_contents(html)|length }}|{{ html|html_text }}')->render(['html' => '<h2>One</h2>']))->toBe('1|1|One');
});

it('generates safe paragraphs from escaped text with equivalent Twig forms', function() {
    expect((string)Html::paragraphs("<b>A</b>\r\nB\r\n\r\nC"))->toBe('<p>&lt;b&gt;A&lt;/b&gt;<br>B</p><p>C</p>');
    expect((string)Html::paragraphs(''))->toBe('');
    $view = Craft::$app->getView();
    expect($view->renderString('{{ paragraphs(text) }}|{{ text|paragraphs }}|{{ forest.paragraphs(text) }}', ['text' => '<script>'], \craft\web\View::TEMPLATE_MODE_SITE, true))->toBe(implode('|', array_fill(0, 3, '<p>&lt;script&gt;</p>')));
});

it('preserves case-sensitive foreign attributes while normalizing HTML names', function() {
    $source = '<svg viewBox="0 0 10 10"><path/></svg><p TITLE="old">Text</p>';
    $output = Html::attributes($source, 'svg|svg', ['viewBox' => '0 0 24 24']);
    expect($output)->toContain('viewBox="0 0 24 24"')->not->toContain('viewbox=');
    expect(Html::attributes($output, 'p', ['TITLE' => 'new']))->toContain('<p title="new">Text</p>');
    expect(Html::attributes($source, 'svg|svg', ['viewBox' => null]))->not->toContain('viewBox=');
    expect(Html::attributes($source, 'svg|svg', [], ['viewBox' => 'data-viewbox']))->toContain('data-viewbox="0 0 10 10"')->not->toContain(' viewBox=');
    expect(fn() => Html::attributes('<p a="1" b="2">X</p>', 'p', [], ['a' => 'X', 'b' => 'x']))->toThrow(InvalidArgumentException::class, 'conflicting');
});

it('parses editor content leniently', function(string $html, string $expected) {
    expect(Html::text($html))->toContain($expected);
})->with([
    ['AT&T', 'AT&T'], ['Q&A', 'Q&A'], ['&copy 2026', '2026'], ['1 < 2', '1'], ['</div><p>x</p>', 'x'], ['<p></b>x</p>', 'x'],
]);

it('keeps elements that mean something when removing empty ones', function(string $html) {
    expect(Html::removeEmpty($html))->toBe($html);
})->with([
    ['<iframe src="x"></iframe>'], ['<video src="x"></video>'], ['<canvas></canvas>'], ['<textarea></textarea>'], ['<button></button>'],
    ['<table><tr><td></td><td>x</td></tr></table>'], ['<i class="icon"></i>'],
]);

it('keeps SVG content and removes other empty elements', function() {
    $html = Html::removeEmpty('<div><svg xmlns="http://www.w3.org/2000/svg"><path d="M0 0"></path></svg></div><p></p><span> </span>');
    expect($html)->toContain('<svg', '<path')->not->toContain('<p>', '<span>');
});

it('returns Markup only for Markup input, so transforms print without raw', function() {
    $markup = new Markup('<h2>One</h2>', 'UTF-8');
    expect(Html::headingAnchors($markup))->toBeInstanceOf(Markup::class);
    expect(Html::headingAnchors('<h2>One</h2>'))->toBeString();
    expect(Html::content($markup, 'h2', 'plain'))->toBeString();
    expect(Html::content($markup, 'h2', new Markup('<b>safe</b>', 'UTF-8')))->toBeInstanceOf(Markup::class);
    expect(Html::content('<h2>One</h2>', 'h2', new Markup('<b>safe</b>', 'UTF-8')))->toBeString();
    $twig = Craft::$app->getView()->createTwig();
    expect($twig->createTemplate('{{ body|html_classes("h2", "big") }}|{{ text|html_classes("h2", "big") }}|{{ text|raw|html_classes("h2", "big") }}')->render(['body' => $markup, 'text' => '<h2>One</h2>']))
        ->toBe('<h2 class="big">One</h2>|&lt;h2 class=&quot;big&quot;&gt;One&lt;/h2&gt;|<h2 class="big">One</h2>');
});

it('reports the real heading level and translates its anchor label', function() {
    expect(array_column(Html::headings('<h2>A</h2><h3>B</h3>', ['tags' => ['h2', 'h3']]), 'level'))->toBe([2, 3]);
    expect(Html::headingAnchors('<h2>Hello</h2>', ['anchorLabel' => 'Jump to {heading}']))->toContain('aria-label="Jump to Hello"');
    expect(Html::headingAnchors('<h2>Hello</h2>'))->toContain('aria-label="Link to Hello"');
});

it('passes long presentation transforms through and keeps failing where passing through is wrong', function() {
    $long = str_repeat('x', 262145);
    expect(Html::inlineCss($long))->toBe($long);
    expect(fn() => Html::toMarkdown($long))->toThrow(InvalidArgumentException::class, '256 KiB');
    expect(Html::toMarkdown(str_repeat('x', 262144)))->toBe(str_repeat('x', 262144));
});

it('cuts html_excerpt at a word boundary by default', function() {
    expect(Html::excerpt('<p>One two three</p>', 5))->toBe('<p>One…</p>');
    expect(Html::excerpt('<p>One two three</p>', 5, '…', ['wordBoundary' => false]))->toBe('<p>One t…</p>');
});

it('checks attributes the same way for every element Forest builds', function(string $attribute) {
    expect(fn() => Strings::highlight('a', 'a', 'mark', [$attribute => 'x']))->toThrow(InvalidArgumentException::class, $attribute);
    expect(fn() => Obfuscation::email('a@example.com', null, [$attribute => 'x']))->toThrow(InvalidArgumentException::class, $attribute);
    expect(fn() => Phone::link('+44 20 7031 3000', null, null, [$attribute => 'x']))->toThrow(InvalidArgumentException::class, $attribute);
})->with(['onclick', 'ONLOAD', 'href', 'src', 'style', 'xlink:href']);

it('keeps form elements when removing empty ones', function() {
    $html = '<select><option value=""></option></select><label for="x"></label><output></output>';
    expect(\verbb\forest\helpers\Html::removeEmpty($html))->toContain('<option', '<label', '<output');
});

it('never adds unencoded text to raw-text elements', function(string $tag) {
    $html = new Markup("<{$tag}>hello world</{$tag}><p>hello world and more</p>", 'UTF-8');
    $output = (string)\verbb\forest\helpers\Html::excerpt($html, 5, "</{$tag}><img src=x onerror=alert(1)>");
    expect($output)->not->toContain('<img');
    $hyphenated = (string)Hyphenation::html(new Markup("<{$tag}>hyphenation</{$tag}>", 'UTF-8'), 'en-us', ['hyphen' => "</{$tag}><img>"]);
    expect($hyphenated)->not->toContain('<img');
})->with(['iframe', 'noembed', 'noframes']);

it('shifts complete heading hierarchies and preserves contents attributes and nonheadings', function() {
    expect(Html::normalizeHeadings('<h2 id="one" class="a">One <em>two</em></h2><p>Text</p><h4>Three</h4>', 3))->toBe('<h3 id="one" class="a">One <em>two</em></h3><p>Text</p><h5>Three</h5>');
    expect(Html::normalizeHeadings('<h6>Deep</h6><h3>Top</h3>', 1))->toBe('<h4>Deep</h4><h1>Top</h1>');
    expect(Html::normalizeHeadings('<p>No headings</p>'))->toBe('<p>No headings</p>');
    expect(Html::normalizeHeadings(''))->toBe('');
    expect(Html::normalizeHeadings('<H2><script>alert(1)</script>Two</H2>', 2))->toBe('<h2><script>alert(1)</script>Two</h2>');
    expect(fn() => Html::normalizeHeadings('<h1>Top</h1><h6>Deep</h6>', 2))->toThrow(InvalidArgumentException::class, 'beyond h6');
    foreach ([0, 7, '2', null] as $level) {
        expect(fn() => Html::normalizeHeadings('', $level))->toThrow(InvalidArgumentException::class);
    }
});

it('cuts HTML at whole words with tag selection and conditional trimming', function() {
    expect(Html::excerpt('<p>Hello <em>beautiful</em> world!</p>', 12, '…', ['wordBoundary' => true]))->toBe('<p>Hello…</p>');
    expect(Html::excerpt('<p>Hello, <em>world!</em></p>', 7, '', ['wordBoundary' => true, 'trimPunctuation' => true, 'allowedTags' => []]))->toBe('Hello');
    expect(Html::excerpt('<p>Hello, <em>world!</em></p>', 100, '', ['trimPunctuation' => true, 'allowedTags' => ['em']]))->toBe('Hello, <em>world!</em>');
    expect(Html::excerpt('<p>Unbrokenword</p>', 4, '…', ['wordBoundary' => true]))->toBe('…');
    expect(Html::excerpt('<p>éé éé</p>', 3, '', ['wordBoundary' => true]))->toBe('<p>éé</p>');
    expect(fn() => Html::excerpt('text', 4, '', ['allowedTags' => 'p']))->toThrow(InvalidArgumentException::class);
});

it('coordinates selected TOC tags markup labels language and generated IDs', function() {
    $html = '<h2>Résumé <em>One</em></h2><h4>Next</h4><h2>Résumé <em>One</em></h2>';
    $options = ['tags' => ['h2', 'h4'], 'htmlLabels' => true, 'prefix' => 'article-', 'flat' => true, 'links' => false, 'language' => 'fr'];
    $toc = Html::tableOfContents($html, $options);
    expect(array_column($toc, 'level'))->toBe([2, 4, 2]);
    expect($toc[0]['text'])->toBe('Résumé <em>One</em>');
    $output = Html::headingAnchors($html, options: $options);
    foreach ($toc as $row) { expect($output)->toContain('id="' . $row['id'] . '"'); }
    expect($toc[2]['id'])->toBe($toc[0]['id'] . '-2');
    expect($output)->not->toContain('<a');
    expect(Html::headingAnchors('<h2>Read <em>this</em></h2>', options: ['htmlLabels' => true]))->toContain('aria-label="Link to Read this"');
});

it('treats block, cell and line-break edges as word breaks when excerpting', function() {
    expect(Html::excerpt('<p>Hello</p><p>World again</p>', 7))->toBe('<p>Hello…</p>');
    expect(Html::excerpt('<ul><li>Apples</li><li>Pears and plums</li></ul>', 10))->toBe('<ul><li>Apples…</li></ul>');
    expect(Html::excerpt('<h2>Delivery</h2><p>Your order is ready.</p>', 10))->toBe('<h2>Delivery…</h2>');
    expect(Html::excerpt('<p>Our new range launches today.</p><p>Visit the shop to see it.</p>', 32))->toBe('<p>Our new range launches today.…</p>');
    expect(Html::excerpt('<p>One<br>Two three</p>', 5))->toBe('<p>One…</p>');
    expect(Html::excerpt('<table><tr><td>Tea</td><td>Coffee</td></tr></table>', 5))->toContain('Tea…')->not->toContain('Coffee');
    expect(Html::excerpt('<p>Hello</p><p>World again</p>', 100, '', ['allowedTags' => []]))->toBe('Hello World again');
    expect(Html::excerpt('<p>One<br>Two</p><p>Three</p>', 100, '', ['allowedTags' => []]))->toBe('One Two Three');
    expect(Html::excerpt('<p>Fish &amp; chips</p>', 100, '', ['allowedTags' => []]))->toBe('Fish &amp; chips');
    // Words inside one block still behave as before.
    expect(Html::excerpt('<p>Hello <b>wor</b>ld again</p>', 8))->toBe('<p>Hello…</p>');
});

it('separates table cells and structural blocks in plain text and widow control', function() {
    expect(Html::text('<table><tr><th>Name</th><th>Price</th></tr><tr><td>Tea</td><td>4</td></tr></table>'))->toBe("Name Price\nTea 4");
    expect(Html::text('<details><summary>More</summary>Hidden text</details>'))->toBe("More\nHidden text");
    expect(TextAnalysis::stats('<table><tr><td>Tea</td><td>Coffee</td></tr></table>', true)['words'])->toBe(2);
    // Each cell is its own run of text, so the last cell's word isn't joined to the cell before it.
    expect(Typography::widont('<table><tr><td>One two</td><td>Three</td></tr></table>'))->toContain('<td>One&nbsp;two</td><td>Three</td>');
});

it('drops whitespace-only lines between paragraphs', function() {
    expect((string)Html::paragraphs("A\n  \n  \nB"))->toBe('<p>A</p><p>B</p>');
    expect((string)Html::paragraphs("A\n\t\nB\nC"))->toBe('<p>A</p><p>B<br>C</p>');
});

it('refuses to insert content into elements whose content is read as text', function(string $target) {
    $html = new Markup("<h1>Title</h1><{$target}></{$target}>", 'UTF-8');
    $content = new Markup('{"name": "&lt;/script&gt;&lt;img src=x onerror=alert(1)&gt;"}', 'UTF-8');
    expect(fn() => Html::content($html, $target, $content))->toThrow(InvalidArgumentException::class, 'read as text');
})->with(['script', 'style', 'iframe', 'noembed', 'noframes', 'title', 'textarea']);

it('keeps template content out of stripped excerpts', function() {
    $body = new Markup('<p>Hello <template><img src=x onerror=alert(1)></template>world</p>', 'UTF-8');
    expect((string)Html::excerpt($body, 180, '…', ['allowedTags' => ['img', 'em']]))->toBe('Hello world');
});

it('keeps link targets, labelled elements, roles and live regions when removing empty elements', function() {
    $html = '<h2><a id="delivery"></a>Delivery</h2><p>See <a href="#delivery" aria-label="Jump to delivery"></a></p><div aria-live="polite"></div><span role="img" aria-label="4 out of 5 stars" class="stars"></span><a href="/basket" aria-label="Basket" class="icon-basket"></a><p></p>';
    expect(Html::removeEmpty($html))->toBe('<h2><a id="delivery"></a>Delivery</h2><p>See <a href="#delivery" aria-label="Jump to delivery"></a></p><div aria-live="polite"></div><span role="img" aria-label="4 out of 5 stars" class="stars"></span><a href="/basket" aria-label="Basket" class="icon-basket"></a>');
    expect(\verbb\forest\helpers\Predicates::meaningfulHtml('<p><a href="/basket" aria-label="Basket" class="icon-basket"></a></p>'))->toBeTrue();
    // An anchor target alone isn't content to show.
    expect(\verbb\forest\helpers\Predicates::meaningfulHtml('<p id="intro"></p>'))->toBeFalse();
});

it('adds one anchor link per heading when content is anchored twice', function() {
    $once = (string)Html::headingAnchors('<h2>Delivery</h2>');
    expect((string)Html::headingAnchors($once))->toBe($once);
});

it('reads SVG and MathML title, style and script content the way a browser does', function() {
    // A browser reads an SVG title as markup, so the closing tag inside the attribute never ends it.
    $result = (string)Html::classes(new Markup('<p>Icon</p><svg><title><a title="</title><img src=y onerror=alert(1)>">Logo</a></title></svg>', 'UTF-8'), 'p', ['lead']);
    expect($result)->toContain('<p class="lead">Icon</p>')->not->toContain('<img');
    expect(Html::classes('<svg><title>Logo</title></svg>', 'svg', ['icon']))->toContain('<title>Logo</title>');
    // Tags in foreign raw text can't be read the same way, so the input is refused.
    expect(fn() => Html::classes('<svg><style><img src=y title="</style><img src=x onerror=alert(1)>"></style></svg>', 'p', ['lead']))->toThrow(InvalidArgumentException::class, 'SVG or MathML');
    expect(Html::classes('<svg><style>path { fill: red; }</style></svg>', 'svg', ['icon']))->toContain('path { fill: red; }');
    $input = '<svg><style><img src=y title="</style><img src=x onerror=alert(1)>"></style></svg>';
    expect(Minification::minify($input))->toBe($input);
    expect(fn() => Html::inlineCss('<svg><title><a title="</title><img src=y onerror=alert(1)>">Logo</a></title></svg>', 'p {color: red}'))->toThrow(InvalidArgumentException::class, 'title');
    expect(fn() => Html::inlineCss('<svg><style><img title="</style><img src=x onerror=alert(1)>"></style></svg>', 'p {color: red}'))->toThrow(InvalidArgumentException::class, 'SVG or MathML');
});

it('places heading anchors with custom text, classes and positions', function() {
    expect((string)Html::headingAnchors('<h2>One</h2>', ['anchorText' => '¶', 'anchorClass' => 'a b', 'targetClass' => 'target', 'position' => 'before']))
        ->toBe('<a href="#one" class="a b" aria-label="Link to One">¶</a><h2 id="one" class="target">One</h2>');
    expect((string)Html::headingAnchors('<h2 class="x">One</h2>', ['position' => 'inside-start', 'anchorClass' => '']))
        ->toBe('<h2 class="x" id="one"><a href="#one" aria-label="Link to One">#</a>One</h2>');
    expect((string)Html::headingAnchors('<h2 class="x target">One</h2>', ['targetClass' => 'target y', 'anchorText' => '']))
        ->toBe('<h2 class="x target y" id="one">One</h2><a href="#one" class="heading-anchor" aria-label="Link to One"></a>');
    // A second pass finds the link it added before, wherever it was placed.
    foreach (['before', 'after', 'inside', 'inside-start'] as $position) {
        $once = Html::headingAnchors('<h2>One</h2>', ['position' => $position, 'targetClass' => 't']);
        expect(Html::headingAnchors($once, ['position' => $position, 'targetClass' => 't']), $position)->toBe($once);
    }
    expect(fn() => Html::headingAnchors('<h2>One</h2>', ['position' => 'start']))->toThrow(InvalidArgumentException::class, 'position');
    expect(fn() => Html::headingAnchors('<h2>One</h2>', ['anchorText' => 5]))->toThrow(InvalidArgumentException::class, 'anchorText');
    expect(fn() => Html::headingAnchors('<h2>One</h2>', ['anchorClass' => ['a']]))->toThrow(InvalidArgumentException::class, 'anchorClass');
});
