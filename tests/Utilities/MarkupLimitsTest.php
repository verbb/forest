<?php

use verbb\forest\helpers\Formats;
use verbb\forest\helpers\Html;
use verbb\forest\helpers\HtmlFragment;
use verbb\forest\helpers\HtmlParser;
use verbb\forest\helpers\Hyphenation;
use verbb\forest\helpers\Minification;
use verbb\forest\helpers\Obfuscation;
use verbb\forest\helpers\Svg;
use verbb\forest\helpers\Typography;
use verbb\forest\helpers\XmlDocument;
use Masterminds\HTML5;
use Twig\Markup;

it('keeps escaped attribute text inside noscript escaped through every reserialising transform', function() {
    $payload = '&lt;/noscript&gt;&lt;img src=x onerror=alert(1)&gt;';
    $html = new Markup('<p>Hi there</p><h2>Title</h2><noscript><img alt="' . $payload . '"></noscript>', 'UTF-8');
    $outputs = [
        'minify' => Minification::minify($html),
        'minify all' => Minification::minify($html, 'all'),
        'classes' => Html::classes($html, 'p', ['x']),
        'attributes' => Html::attributes($html, 'p', ['data-x' => '1']),
        'rename' => Html::rename($html, 'p', 'div'),
        'remove' => Html::remove($html, 'h2'),
        'wrap' => Html::wrap($html, 'p', 'section'),
        'unwrap' => Html::unwrap($html, 'p'),
        'strip comments' => Html::stripComments($html),
        'normalize headings' => Html::normalizeHeadings($html, 3),
        'widont' => Typography::widont($html),
        'obfuscate' => Obfuscation::html($html),
        'hyphenate' => Hyphenation::html($html),
    ];

    foreach ($outputs as $name => $output) {
        expect($output, $name)->toBeInstanceOf(Markup::class);
        expect((string)$output, $name)->not->toContain('</noscript><img');
        expect((string)$output, $name)->toContain('&lt;/noscript&gt;');
    }
});

it('encodes angle brackets in attribute values without changing the parsed document', function() {
    $html = '<a title="1 < 2 > 0" href="/?a=1&amp;b=2" data-x=\'say "hi"\'>x</a>';
    $output = HtmlParser::serialize(HtmlParser::fragment($html));

    expect($output)->toBe('<a title="1 &lt; 2 &gt; 0" href="/?a=1&amp;b=2" data-x="say &quot;hi&quot;">x</a>');
    expect(HtmlParser::serialize(HtmlParser::fragment($output)))->toBe($output);
});

it('builds the same tree as the upstream parser across a deterministic messy corpus', function() {
    $random = new Random\Randomizer(new Random\Engine\Mt19937(20261110));
    $tokens = ['<p>', '</p>', '<div>', '</div>', '<b>', '</b>', '<i>', '</i>', '<ul>', '<li>', '</li>', '</ul>', '<table>', '<tr>', '<td>', '</td>', '</table>', '<span>', '</span>', '<h2>', '</h2>', '<br>', '</br>', '<img alt="a">', '<svg>', '<circle/>', '</svg>', '<math>', '</math>', '<pre>', '</pre>', '<select>', '<option>', '</select>', '</x>', 'text', ' ', '&amp;', '<!-- c -->', '<blockquote>', '</blockquote>', '<a href="/">', '</a>', '<form>', '</form>', '<dl>', '<dt>', '<dd>', '</dl>'];
    $upstream = new HTML5();

    for ($case = 0; $case < 300; $case++) {
        $html = implode('', array_map(fn() => $tokens[$random->getInt(0, count($tokens) - 1)], range(1, $random->getInt(1, 80))));

        expect(HtmlParser::serialize(HtmlParser::fragment($html)), $html)->toBe($upstream->saveHTML($upstream->loadHTMLFragment($html)));
    }

    foreach (['<!DOCTYPE html><html><head><title>T</title></head><body><p>a<div>b</div></body></html>', '<p>one<p>two<ul><li>a<li>b</ul>'] as $html) {
        expect(HtmlParser::serialize(HtmlParser::document($html)))->toBe($upstream->saveHTML($upstream->loadHTML($html)));
    }
});

it('refuses nesting beyond the browser limit and input over 1 MiB', function() {
    expect(HtmlParser::serialize(HtmlParser::fragment(str_repeat('<div>', 512))))->toBe(str_repeat('<div>', 512) . str_repeat('</div>', 512));
    expect(fn() => Html::text(str_repeat('<div>', 513)))->toThrow(InvalidArgumentException::class, "Forest html_text: parameter 'html' must not nest elements more than 512 levels deep.");
    expect(fn() => new HtmlFragment(str_repeat('<b>', 20000)))->toThrow(InvalidArgumentException::class, 'levels deep');
    expect(fn() => new HtmlFragment(str_repeat('a', HtmlParser::MAX_BYTES + 1)))->toThrow(InvalidArgumentException::class, 'must not exceed 1 MiB');
});

it('leaves over-nested markup unminified rather than failing the page', function() {
    $html = new Markup(str_repeat('<b>', 600) . 'x', 'UTF-8');

    expect(Minification::minify($html))->toBe($html);
});

it('refuses rename and wrap targets whose content a browser reads as text', function() {
    foreach (['script', 'style', 'title', 'textarea', 'noscript', 'xmp', 'iframe', 'noembed', 'noframes', 'plaintext', 'STYLE'] as $tag) {
        expect(fn() => Html::rename('<p>&lt;/style&gt;</p>', 'p', $tag), $tag)->toThrow(InvalidArgumentException::class, 'read as text');
        expect(fn() => Html::wrap('<p>x</p>', 'p', $tag), $tag)->toThrow(InvalidArgumentException::class, 'read as text');
    }

    expect(Html::rename('<p>x</p>', 'p', 'div'))->toBe('<div>x</div>');
    expect(Html::removeEmpty('<p></p><textarea></textarea>'))->toBe('<textarea></textarea>');
});

it('rejects malformed XML in one pass before libxml parses it', function() {
    $cases = [
        '<svg>' . str_repeat('<!--', 80000) . '</svg>' => 'unterminated comment',
        '<svg><![CDATA[ open</svg>' => 'unterminated comment',
        '<?xml version="1.0"' => 'unterminated comment',
        "<svg>\0<g/></svg>" => 'must be UTF-8 XML',
        '<?xml version="1.0" encoding="UTF-16"?><svg/>' => 'must be UTF-8 XML',
        '<!DOCTYPE svg><svg/>' => 'DOCTYPE',
        '<svg><!ENTITY x "y"></svg>' => 'DOCTYPE',
        '<svg/>' . str_repeat(' ', XmlDocument::MAX_BYTES) => 'must not exceed 1 MiB',
    ];

    foreach ($cases as $xml => $message) {
        expect(fn() => Svg::title($xml, 'T', 't'), substr($xml, 0, 40))->toThrow(InvalidArgumentException::class, $message);
    }

    expect((string)Svg::title('<?xml version="1.0" encoding="utf-8"?><svg xmlns="http://www.w3.org/2000/svg"><!-- <!DOCTYPE --><![CDATA[ <!ENTITY ]]></svg>', 'T', 't'))->toContain('>T</title>');
});

it('rejects error-heavy XML without collecting every libxml error', function() {
    memory_reset_peak_usage();
    $before = memory_get_usage();

    foreach (['&#', '<a ', '<a b="'] as $unit) {
        $xml = '<svg>' . str_repeat($unit, intdiv(1000000, strlen($unit))) . '</svg>';

        expect(fn() => Formats::xmlDecode($xml))->toThrow(InvalidArgumentException::class, 'well-formed');
    }

    expect(memory_get_peak_usage() - $before)->toBeLessThan(32 * 1024 * 1024);
    expect(fn() => Formats::xmlDecode('<root><x:a/></root>'))->toThrow(InvalidArgumentException::class, 'malformed XML namespaces');
    expect(Formats::xmlDecode('<root xmlns="relative"/>')['name'])->toBe('root');
});
