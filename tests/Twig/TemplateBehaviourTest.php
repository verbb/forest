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
use Twig\Error\RuntimeError;
use Twig\Markup;
use yii\web\View as YiiView;

it('uses the site language by default and lets arguments override it', function() {
    withLanguage('fr', function() {
        expect(Numbers::compact(1200))->toContain('k');
        expect(Numbers::compact(1200, locale: 'en'))->toBe('1.2K');
        expect(Dates::businessHolidays(2026, 'fr')[0]['name'])->toBe('Nouvel an');
    });
    expect(withLanguage('en-AU', fn() => TextAnalysis::stats('One two.')['words']))->toBe(2);
    expect(withLanguage('xx-invalid', fn() => TextAnalysis::stats('One two.')['words']))->toBe(2);
});

it('lets empty fields and numbers through text operations but no other objects', function() {
    $twig = Craft::$app->getView()->createTwig();
    expect($twig->createTemplate('[{{ null|squish }}]|[{{ missing|default(null)|limit_words(2) }}]|{{ 12|before("2") }}|{{ "<b>x</b>"|raw|squish }}')->render())->toBe('[]|[]|1|&lt;b&gt;x&lt;/b&gt;');
    $object = new class { public function __toString(): string { return 'secret'; } };
    expect(fn() => $twig->createTemplate('{{ value|squish }}')->render(['value' => $object]))->toThrow(RuntimeError::class, 'Forest squish:');
});

it('names the operation and parameter in a runtime error', function() {
    $twig = Craft::$app->getView()->createTwig();
    expect(fn() => $twig->createTemplate('{{ value|before("") }}')->render(['value' => 'x']))->toThrow(RuntimeError::class, "Forest before: parameter 'delimiter'");
    expect(fn() => $twig->createTemplate('{{ forest.mask("x", visible_end=-1) }}')->render())->toThrow(RuntimeError::class, "Forest mask: parameter 'visibleEnd'");
    expect(fn() => $twig->createTemplate('{{ path_join([]) }}')->render())->toThrow(RuntimeError::class, 'Forest path_join:');
});

it('renders arrow-function replacements, escaped text obfuscation and SVG recolouring through Twig', function() {
    $twig = Craft::$app->getView()->createTwig();
    expect($twig->createTemplate("{{ regex_replace('a1', '/[0-9]/', m => '2') }}")->render([]))->toBe('a2');
    expect($twig->createTemplate("{{ obfuscate_html('<p>Hi</p>', 'text') }}")->render([]))->toBe('&lt;p&gt;&amp;#72;&amp;#105;&lt;/p&gt;');
    expect($twig->createTemplate("{{ forest.svg_recolor('<svg><path fill=\"red\"/></svg>')|raw }}")->render([]))->toContain('fill="currentColor"');
});
