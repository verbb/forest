<?php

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
use verbb\forest\helpers\XmlDocument;
use Twig\Error\RuntimeError;
use Twig\Markup;
use yii\web\View as YiiView;

it('updates SVG attributes and dimensions while retaining namespaces and escaping values', function() {
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="20" height="30" viewBox="0 0 20 30"><use xlink:href="#shape"/></svg>';
    $result = Svg::attributes($svg, ['class' => 'icon', 'aria-label' => '<&"', 'width' => null]);
    $document = XmlDocument::parse((string)$result);
    expect($document->documentElement->namespaceURI)->toBe('http://www.w3.org/2000/svg');
    expect($document->documentElement->getAttribute('aria-label'))->toBe('<&"');
    expect($document->documentElement->hasAttribute('width'))->toBeFalse();
    expect($document->getElementsByTagName('use')[0]->getAttributeNS('http://www.w3.org/1999/xlink', 'href'))->toBe('#shape');
    $result = Svg::dimensions($svg, ['width' => null, 'viewBox' => [-1, 0, 40, 50]]);
    expect($result)->toContain('height="30"', 'viewBox="-1 0 40 50"')->not->toContain('width=');
    expect(fn() => Svg::dimensions($svg, ['viewBox' => '0 0 10']))->toThrow(InvalidArgumentException::class, 'viewBox');
    expect(fn() => Svg::dimensions($svg, ['viewBox' => '0 0 -1 10']))->toThrow(InvalidArgumentException::class, 'viewBox');
    expect(fn() => Svg::dimensions($svg, ['other' => 10]))->toThrow(InvalidArgumentException::class, 'dimensions');
    expect(fn() => Svg::attributes($svg, ['bad name' => 'x']))->toThrow(InvalidArgumentException::class, 'attributes');
    expect(fn() => Svg::attributes($svg, ['title' => "\x01"]))->toThrow(InvalidArgumentException::class, 'XML 1.0');
    expect(fn() => Svg::attributes($svg, ['xmlns' => 'wrong']))->toThrow(InvalidArgumentException::class, 'namespace');
});

it('connects escaped titles without losing other labels and replaces only exact fill and stroke attributes', function() {
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" aria-labelledby="desc old"><title id="old">Old</title><desc id="desc">Description</desc><path fill="red" stroke="#f00" style="fill:red"/><style>path {fill:red}</style></svg>';
    $result = Svg::title($svg, '<Title> & text', 'new-title');
    expect($result)->toContain('aria-labelledby="desc new-title"', '<title id="new-title">&lt;Title&gt; &amp; text</title>')->not->toContain('id="old"');
    expect(Svg::replaceColors($result, ['red' => 'blue']))->toContain('fill="blue"', 'stroke="#f00"', 'style="fill:red"', 'path {fill:red}');
    expect(fn() => Svg::title($svg, 'Title', 'desc'))->toThrow(InvalidArgumentException::class, 'conflicts');
    expect(fn() => Svg::title($svg, 'Title', ''))->toThrow(InvalidArgumentException::class, 'id');
});

it('rejects DTDs and nonmarkup inputs, restores libxml mode and keeps transformed SVG as safe as its input', function() {
    $previous = libxml_use_internal_errors(false);
    try {
        foreach (['/tmp/icon.svg', 'https://example.com/icon.svg', '<div/>', '<svg>', '<!DOCTYPE svg [<!ENTITY x SYSTEM "file:///etc/passwd">]><svg>&x;</svg>'] as $svg) {
            expect(fn() => Svg::attributes($svg, []))->toThrow(InvalidArgumentException::class, 'svg');
            expect(libxml_use_internal_errors())->toBeFalse();
        }
    } finally {
        libxml_use_internal_errors($previous);
    }
    $view = Craft::$app->getView();
    $svg = new \Twig\Markup('<svg><script>run()</script></svg>', 'UTF-8');
    $template = '{{ svg_attributes(svg, {width: 10}) }}|{{ svg|svg_attributes({width: 10}) }}|{{ forest.svg_attributes(svg, {width: 10}) }}';
    expect($view->renderString($template, compact('svg'), \craft\web\View::TEMPLATE_MODE_SITE, true))->toBe('<svg width="10"><script>run()</script></svg>|<svg width="10"><script>run()</script></svg>|&lt;svg width=&quot;10&quot;&gt;&lt;script&gt;run()&lt;/script&gt;&lt;/svg&gt;');
});

it('extracts standalone symbols with inherited namespaces and rejects duplicate IDs', function() {
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink"><defs><symbol id="icon" viewBox="0 0 10 10"><use xlink:href="#shape"/></symbol></defs></svg>';
    $symbol = Svg::symbol($svg, 'icon');
    $document = XmlDocument::parse($symbol);
    expect($document->documentElement->localName)->toBe('symbol');
    expect($document->documentElement->namespaceURI)->toBe('http://www.w3.org/2000/svg');
    expect($document->getElementsByTagName('use')[0]->getAttributeNS('http://www.w3.org/1999/xlink', 'href'))->toBe('#shape');
    expect(Svg::symbol($svg, 'missing'))->toBeNull();
    expect(fn() => Svg::symbol('<svg><symbol id="same"/><g id="same"/></svg>', 'same'))->toThrow(InvalidArgumentException::class, 'duplicate');
    $twig = Craft::$app->getView()->createTwig();
    expect($twig->createTemplate('{{ svg|svg_symbol("icon")|raw }}|{{ forest.svg_symbol(svg, "icon")|raw }}')->render(compact('svg')))->toBe($symbol . '|' . $symbol);
});

it('builds only local fragment uses with escaped root attributes and ordinary string output', function() {
    $result = Svg::use('icon:one', ['class' => 'icon', 'aria-label' => '<&"']);
    $document = XmlDocument::parse((string)$result);
    expect($document->getElementsByTagName('use')[0]->getAttribute('href'))->toBe('#icon%3Aone');
    expect($document->documentElement->getAttribute('aria-label'))->toBe('<&"');
    expect(fn() => Svg::use('#icon'))->toThrow(InvalidArgumentException::class, 'id');
    expect(fn() => Svg::use('icon', ['href' => 'https://example.com/sprite.svg']))->toThrow(InvalidArgumentException::class, 'href');
    $view = Craft::$app->getView();
    $rendered = $view->renderString('{{ svg_use("icon") }}|{{ "icon"|svg_use }}|{{ forest.svg_use("icon") }}', [], \craft\web\View::TEMPLATE_MODE_SITE, true);
    expect($rendered)->toBe(implode('|', array_fill(0, 3, (string)Svg::use('icon'))));
});

it('passes Markup through svg transforms and always marks svg_use safe', function() {
    $twig = Craft::$app->getView()->createTwig();
    $svg = '<svg xmlns="http://www.w3.org/2000/svg"></svg>';
    expect($twig->createTemplate('{{ svg_use("icon") }}')->render())->toContain('<svg');
    expect($twig->createTemplate('{{ value|svg_attributes({width: 1}) }}')->render(['value' => new Markup($svg, 'UTF-8')]))->toStartWith('<svg');
    expect($twig->createTemplate('{{ value|svg_attributes({width: 1}) }}')->render(['value' => $svg]))->toStartWith('&lt;svg');
});

it('rejects event handlers on svg_use', function() {
    expect(fn() => \verbb\forest\helpers\Svg::use('i', ['onload' => 'x']))->toThrow(InvalidArgumentException::class, 'onload');
});

it('recolours SVG attributes throughout the tree preserving none and foreign namespaces', function() {
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" fill="red"><g stroke="blue"><path fill="none"/><x:item xmlns:x="urn:other" fill="green"/></g></svg>';
    $output = Svg::recolor($svg);
    expect($output)->toContain('fill="currentColor"', 'stroke="currentColor"', 'fill="none"', 'fill="green"');
    expect(substr_count($output, 'currentColor'))->toBe(2);
});

it('makes a titled icon announceable by removing aria-hidden and adding the image role', function() {
    $result = (string)Svg::title('<svg xmlns="http://www.w3.org/2000/svg" aria-hidden="true" viewBox="0 0 1 1"><path/></svg>', 'Search', 's-title');
    expect($result)->toContain('role="img"', 'aria-labelledby="s-title"')->not->toContain('aria-hidden');
    // A role the icon already has is kept.
    expect((string)Svg::title('<svg xmlns="http://www.w3.org/2000/svg" role="graphics-symbol"/>', 'Search', 's-title'))->toContain('role="graphics-symbol"')->not->toContain('role="img"');
});

it('draws QR codes as inline SVG with colours, size and an accessible name', function() {
    $svg = (string)Svg::qrCode('https://verbb.io', ['size' => 120, 'title' => 'Verbb & co']);
    expect($svg)->toStartWith('<svg role="img" aria-label="Verbb &amp; co" xmlns="http://www.w3.org/2000/svg" version="1.1" width="120" height="120" viewBox="0 0 120 120"><rect x="0" y="0" width="120" height="120" fill="#ffffff"/>');
    expect($svg)->toContain('fill="#000000"')->not->toContain('<?xml');
    expect((string)Svg::qrCode('https://verbb.io'))->toStartWith('<svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" version="1.1" width="200" height="200"');
    $coloured = (string)Svg::qrCode('x', ['color' => 'rgb(31, 77, 58)', 'background' => 'transparent']);
    expect($coloured)->toContain('fill="#1f4d3a"')->not->toContain('<rect')->toEndWith('</svg>');
    // Each level gives a different module pattern for the same data, and identical calls give identical output.
    $levels = array_map(fn($level) => (string)Svg::qrCode('Forest', ['errorCorrection' => $level]), ['L', 'M', 'Q', 'H']);
    expect(array_unique($levels))->toHaveCount(4);
    expect((string)Svg::qrCode('Forest'))->toBe($levels[1]);
    expect((string)Svg::qrCode('Zoë 🌲'))->toStartWith('<svg aria-hidden="true"');
    expect(Svg::qrCode(str_repeat('a', 2900), ['errorCorrection' => 'L']))->toBeInstanceOf(Markup::class);
    expect(fn() => Svg::qrCode(str_repeat('a', 3000), ['errorCorrection' => 'L']))->toThrow(InvalidArgumentException::class, 'too long');
    expect(fn() => Svg::qrCode(str_repeat('a', 2900), ['errorCorrection' => 'H']))->toThrow(InvalidArgumentException::class, 'too long');
    expect((string)Svg::qrCode(''))->toBe('');
    expect(Svg::qrCode(null))->toBeInstanceOf(Markup::class);
    expect((string)Svg::qrCode(null))->toBe('');
    expect(fn() => Svg::qrCode('', ['size' => 1]))->toThrow(InvalidArgumentException::class, 'size');
    expect(fn() => Svg::qrCode('x', ['size' => 8]))->toThrow(InvalidArgumentException::class, 'size');
    expect(fn() => Svg::qrCode('x', ['margin' => 21]))->toThrow(InvalidArgumentException::class, 'margin');
    expect(fn() => Svg::qrCode('x', ['errorCorrection' => 'X']))->toThrow(InvalidArgumentException::class, 'errorCorrection');
    expect(fn() => Svg::qrCode('x', ['color' => 'nope']))->toThrow(InvalidArgumentException::class, 'color');
    expect(fn() => Svg::qrCode('x', ['title' => ' ']))->toThrow(InvalidArgumentException::class, 'title');
    expect(fn() => Svg::qrCode('x', ['label' => 'x']))->toThrow(InvalidArgumentException::class, 'unknown setting');
    $twig = Craft::$app->getView()->createTwig();
    $rendered = $twig->createTemplate("{{ qr_code('x', {size: 50}) }}|{{ 'x'|qr_code({size: 50})|svg_attributes({class: 'qr'}) }}")->render();
    [$plain, $classed] = explode('|', $rendered);
    expect($plain)->toStartWith('<svg aria-hidden="true"')->and($classed)->toContain('class="qr"');
});
