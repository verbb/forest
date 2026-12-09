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

it('emits deterministic numeric references while preserving visible text and escaping markup', function() {
    $text = '<b>é & "quote"</b> &lt;';
    $encoded = (string)Obfuscation::obfuscate($text);
    expect($encoded)->toStartWith('&#60;&#98;&#62;&#233;');
    expect(html_entity_decode($encoded, ENT_QUOTES | ENT_HTML5, 'UTF-8'))->toBe($text);
    expect($encoded)->not->toContain('<b>', '"quote"');
    expect((string)Obfuscation::obfuscate($text))->toBe($encoded);
    expect((string)Obfuscation::obfuscate(''))->toBe('');
    $view = Craft::$app->getView();
    expect($view->renderString('{{ obfuscate(text) }}|{{ text|obfuscate }}|{{ forest.obfuscate(text) }}', compact('text'), \craft\web\View::TEMPLATE_MODE_SITE, true))->toBe(implode('|', array_fill(0, 3, $encoded)));
    $link = (string)Obfuscation::email('a@example.com', '<img onerror="bad">');
    $fragment = new \verbb\forest\helpers\HtmlFragment($link);
    expect($fragment->select('img'))->toBe([]);
    expect($fragment->select('a')[0]->getAttribute('href'))->toBe('mailto:a@example.com');
    expect($fragment->root->textContent)->toBe('<img onerror="bad">');
    expect(fn() => Obfuscation::email('not-email'))->toThrow(InvalidArgumentException::class, 'email');
});

it('masks one grapheme per hidden grapheme without duplicating overlapping visible windows', function() {
    expect(Strings::mask('12345678'))->toBe('••••5678');
    expect(Strings::mask('12345678', 2, 2, '*'))->toBe('12****78');
    expect(Strings::mask('1234', 3, 3))->toBe('••••');
    expect(Strings::mask('1234'))->toBe('••••');
    expect(Strings::mask('á👨‍👩‍👧‍👦🇦🇺z', 1, 1))->toBe('á••z');
    expect(Strings::mask('abc', 0, 0))->toBe('•••');
    expect(Strings::mask(''))->toBe('');
    expect(fn() => Strings::mask('abc', -1))->toThrow(InvalidArgumentException::class, 'visibleStart');
    expect(fn() => Strings::mask('abc', 0, 0, '**'))->toThrow(InvalidArgumentException::class, 'character');
    $twig = Craft::$app->getView()->createTwig();
    expect($twig->createTemplate('{{ "123456"|mask }}|{{ forest.mask("123456") }}|{{ mask("123456", 1, 1) }}')->render())->toBe('••3456|••3456|1••••6');
});

it('prints nothing for an empty email but still rejects a bad one', function() {
    expect((string)Obfuscation::email(null))->toBe('');
    expect((string)Obfuscation::email(''))->toBe('');
    expect((string)Obfuscation::email(new Markup('a@example.com', 'UTF-8')))->toContain('&#');
    expect(fn() => Obfuscation::email('nope'))->toThrow(InvalidArgumentException::class, 'email');
});

it('obfuscates email occurrences without escaping surrounding HTML or double linking', function() {
    $input = '<p>Contact <strong>hello@example.com</strong> or <a class="mail" href="mailto:team@example.com?subject=Hi">team@example.com</a>.</p><code>code@example.com</code>';
    $output = Obfuscation::html($input, 'emails', true);
    expect($output)->toStartWith('<p>Contact <strong><a href="&#');
    expect($output)->toContain('<a class="mail" href="&#', '<code>code@example.com</code>');
    expect(substr_count($output, '<a '))->toBe(2);
    expect(html_entity_decode($output, ENT_QUOTES | ENT_HTML5, 'UTF-8'))->toContain('hello@example.com', 'mailto:team@example.com?subject=Hi');
    expect(Obfuscation::html('<p>Hi</p>', 'text'))->toBe('<p>&#72;&#105;</p>');
    expect((string)Obfuscation::email('hello@example.com', 'Contact', ['class' => 'mail', 'title' => 'A "quote"']))->toContain('class="mail"', 'title="A &quot;quote&quot;"');
    expect(fn() => Obfuscation::email('hello@example.com', null, ['onclick' => 'alert(1)']))->toThrow(InvalidArgumentException::class);
});
