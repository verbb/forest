<?php

use verbb\forest\helpers\Html;
use Twig\Markup;
use Twig\Error\RuntimeError;

it('inlines selectors with specificity source order inline overrides and important rules', function() {
    $input = '<div><p id="main" class="note" style="padding: 2px; color: green">Café 👋</p><p>Other</p></div>';
    $output = Html::inlineCss($input, 'p{color:red; margin:1px} .note{margin:3px} #main{margin:4px} .note{margin:5px; padding:8px !important} p{font-weight:bold !important} p{font-weight:normal}');
    expect($output)->toContain('Café 👋', 'margin: 4px;', 'padding: 2px;', 'color: green;', 'font-weight: bold !important;');
    expect($output)->not->toContain('<html', '<body', '<!DOCTYPE', 'padding: 8px', 'font-weight: normal');
    expect(Html::inlineCss('<p>Hi</p>', 'p{color:red}p{color:blue}'))->toBe('<p style="color: blue;">Hi</p>');
});

it('retains embedded styles media rules comments and full document structure', function() {
    $html = '<!DOCTYPE html><html lang="en"><head><title>Mail</title><style>p{color:red}@media (max-width:600px){p{color:blue}} p:hover{color:green}</style></head><body><!--[if mso]>Outlook<![endif]--><p>Hello</p></body></html>';
    $output = Html::inlineCss($html, 'p{font-weight:bold}');
    expect($output)->toStartWith('<!doctype html>')->toContain('<html lang="en">', '<title>Mail</title>', '@media (max-width:600px)', 'p:hover', '<!--[if mso]>Outlook<![endif]-->', 'color: red;', 'font-weight: bold;');
    $fragment = Html::inlineCss('<style>p{color:red}</style><p>A</p><p>B</p>');
    expect($fragment)->toContain('<style>p{color:red}</style>', '<p style="color: red;">A</p>', '<p style="color: red;">B</p>')->not->toContain('<html', '<head');
});

it('converts reviewed HTML structures to Markdown', function(string $html, string $expected) {
    expect(Html::toMarkdown($html))->toBe($expected);
})->with([
    'headings and emphasis' => ['<h2>Forest</h2><p>A <strong>useful</strong> toolkit.</p>', "## Forest\n\nA **useful** toolkit."],
    'nested list' => ['<ul><li>One<ul><li>Nested</li></ul></li><li>Two</li></ul>', "- One\n    - Nested\n- Two"],
    'links and images' => ['<p><a href="https://example.com/guide">Guide</a> <img src="/tree.png" alt="Tree"></p>', '[Guide](https://example.com/guide) ![Tree](/tree.png)'],
    'quote' => ['<blockquote><p>A quote</p></blockquote>', '> A quote'],
    'code' => ['<pre><code class="language-php">echo &quot;Hi&quot;;</code></pre>', "```php\necho \"Hi\";\n```"],
    'break and italics' => ['<p>A<br>B <em>C</em></p>', "A  \nB _C_"],
    'table' => ['<table><tr><th>Name</th><th>Value</th></tr><tr><td>Café</td><td>1|2</td></tr></table>', "| Name | Value |\n|---|---|\n| Café | 1\\|2 |"],
    'unsupported tags and removed nodes' => ['<script>alert(1)</script><style>p{color:red}</style><p>A <span>word</span>.</p>', 'A word.'],
    'unicode' => ['<p>Café 👨‍👩‍👧‍👦 &amp; tea</p>', 'Café 👨‍👩‍👧‍👦 &amp; tea'],
    'malformed' => ['<p>Hello <b>world', 'Hello **world**'],
    'empty' => ['', ''],
]);

it('supports explicit formatting and raw HTML policy without retaining options between calls', function() {
    expect(Html::toMarkdown('<h1>Title</h1>', ['headerStyle'=>'setext']))->toBe("Title\n=====");
    expect(Html::toMarkdown('<h1>Title</h1>'))->toBe('# Title');
    expect(Html::toMarkdown('<p><strong>B</strong> <em>I</em><br>N</p>', ['boldStyle'=>'__', 'italicStyle'=>'*', 'hardBreak'=>true]))->toBe("__B__ *I*\nN");
    expect(Html::toMarkdown('<ul><li>A</li></ul>', ['listItemStyle'=>'+']))->toBe('+ A');
    expect(Html::toMarkdown('<p><a href="https://example.com">https://example.com</a></p>', ['useAutolinks'=>false]))->toBe('[https://example.com](https://example.com)');
    expect(Html::toMarkdown('<span>Kept</span><!--note--><script>drop()</script>', ['stripTags'=>false, 'preserveComments'=>true]))->toContain('<span>Kept</span>', '<!--note-->')->not->toContain('drop()');
    expect(Html::toMarkdown('<p>Keep</p><aside>Drop</aside>', ['removeNodes'=>['aside']]))->toBe('Keep');
    expect(Html::toMarkdown('<a>Label</a>', ['stripPlaceholderLinks'=>true]))->toBe('Label');
    expect(Html::toMarkdown('<table><tr><td>A</td></tr></table>', ['tables'=>false, 'stripTags'=>false]))->toContain('<table>');
    expect(Html::toMarkdown('<table><caption>Heading</caption><tr><th>A</th></tr></table>', ['tableCaptionSide'=>null]))->not->toContain('Heading');
});

it('accepts captured markup but returns escaped strings through every Twig form', function() {
    expect((string)Html::inlineCss(new Markup('<p>Hello</p>', 'UTF-8'), new Markup('p{color:red}', 'UTF-8')))->toBe('<p style="color: red;">Hello</p>');
    expect(Html::toMarkdown(new Markup('<strong>Hello</strong>', 'UTF-8')))->toBe('**Hello**');
    $twig = Craft::$app->getView()->createTwig();
    foreach (['html_inline_css(html, css)', 'html|html_inline_css(css)', 'forest.html_inline_css(html, css)'] as $call) {
        expect($twig->createTemplate('{{ ' . $call . ' }}')->render(['html'=>'<p>Hello</p>', 'css'=>'p{color:red}']))->toBe('&lt;p style=&quot;color: red;&quot;&gt;Hello&lt;/p&gt;');
    }
    foreach (['html_to_markdown(html, {stripTags: false})', 'html|html_to_markdown({stripTags: false})', 'forest.html_to_markdown(html, {stripTags: false})'] as $call) {
        expect($twig->createTemplate('{{ ' . $call . ' }}')->render(['html'=>'<span>Hello</span>']))->toBe('&lt;span&gt;Hello&lt;/span&gt;');
    }
});

it('rejects unsupported transform inputs and entity declarations', function(mixed $input) {
    expect(fn()=>Html::inlineCss($input))->toThrow(InvalidArgumentException::class);
    expect(fn()=>Html::toMarkdown($input))->toThrow(InvalidArgumentException::class);
})->with([
    'array'=>[[]], 'bad utf8'=>["\xff"],
    'external dtd'=>['<!DOCTYPE html SYSTEM "file:///etc/passwd"><p>x</p>'],
    'entity'=>['<!ENTITY x SYSTEM "http://127.0.0.1:9/">&x;'],
]);

it('rejects invalid option maps values and combined size before conversion', function() {
    foreach ([null, 'options', ['unknown'=>true], ['tables'=>'yes'], ['headerStyle'=>'bad'], ['removeNodes'=>['a.b']], ['removeNodes'=>['x'=>'p']], ['preserveComments'=>[]]] as $options) {
        expect(fn()=>Html::toMarkdown('<p>x</p>', $options))->toThrow(InvalidArgumentException::class);
    }
    expect(Html::inlineCss(str_repeat('x',200000),str_repeat(' ',70000)))->toBe(str_repeat('x',200000));
    $twig = Craft::$app->getView()->createTwig();
    expect(fn()=>$twig->createTemplate('{{ html_to_markdown("x", {tables: "bad"}) }}')->render())->toThrow(RuntimeError::class, 'Forest html_to_markdown:');
});

it('restores libxml mode and does not fetch linked documents styles or images', function() {
    $original = libxml_use_internal_errors(false);
    $requests = [];
    libxml_set_external_entity_loader(function($public, $system) use (&$requests) { $requests[]=$system; return null; });
    try {
        $html = '<link rel="stylesheet" href="http://127.0.0.1:9/private.css"><p><img src="file:///etc/passwd">Hello</p>';
        Html::inlineCss($html, '@import url("http://127.0.0.1:9/import.css"); p{background:url(http://127.0.0.1:9/image.png)}');
        expect(libxml_use_internal_errors())->toBeFalse();
        Html::toMarkdown($html);
        expect(libxml_use_internal_errors())->toBeFalse();
        expect($requests)->toBe([]);
        libxml_use_internal_errors(true);
        Html::toMarkdown('<p>broken<b>');
        expect(libxml_use_internal_errors())->toBeTrue();
    } finally {
        libxml_set_external_entity_loader(null);
        libxml_use_internal_errors($original);
    }
    expect(Html::inlineCss(''))->toBe('');
    expect(Html::inlineCss('<p>Second</p>'))->not->toContain('background', 'private.css');
});


it('preserves Craft page asset placeholders through a captured full document', function() {
    $view = Craft::$app->getView();
    $oldMode = $view->getTemplateMode();
    $view->setTemplateMode(\craft\web\View::TEMPLATE_MODE_SITE);
    $oldPath = $view->getTemplatesPath();
    $bufferLevel = ob_get_level();
    $directory = dirname(__DIR__, 2) . '/.cache/html-transform-templates';
    if (!is_dir($directory)) { mkdir($directory, 0775, true); }
    $guide = file_get_contents(dirname(__DIR__, 2) . '/docs/user-guides/styled-email-content.md');
    preg_match('/```twig\n(.*?)\n```/s', $guide, $match);
    file_put_contents($directory . '/inline.twig', '{% css ".from-craft { color: blue; }" %}' . $match[1]);
    try {
        $view->setTemplatesPath($directory);
        $output = $view->renderPageTemplate('inline', [], \craft\web\View::TEMPLATE_MODE_SITE);
        expect($output)->toContain('Ada &lt;Lovelace&gt;', '.from-craft { color: blue; }', 'color: #14532d;')->not->toContain('YII-BLOCK-', 'forest-inline-');
    } finally {
        $view->setTemplatesPath($oldPath);
        $view->setTemplateMode($oldMode);
        while (ob_get_level() > $bufferLevel) { ob_end_clean(); }
    }
});
