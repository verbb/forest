<?php

use verbb\forest\helpers\Dates;
use verbb\forest\helpers\Hyphenation;
use verbb\forest\helpers\Media;
use verbb\forest\helpers\Minification;
use verbb\forest\helpers\Numbers;
use verbb\forest\helpers\Obfuscation;
use verbb\forest\helpers\Phone;
use verbb\forest\helpers\Strings;
use verbb\forest\helpers\TextAnalysis;
use verbb\forest\helpers\Units;
use verbb\forest\helpers\Urls;
use Twig\Error\RuntimeError;
use Twig\Markup;
use yii\web\View as YiiView;

it('defaults to the site language, then its base language, then American English, and accepts en', function() {
    $hyphenate = fn(?string $language) => Hyphenation::text('Silbentrennung hyphenation', $language, ['hyphen' => '-']);

    // An exact dictionary, the base language for a regional site, and en-us when neither exists.
    foreach (['fr' => 'fr', 'en-GB' => 'en-gb', 'de-CH' => 'de', 'pt_BR' => 'pt', 'zh-CN' => 'en-us', 'en' => 'en-us'] as $site => $dictionary) {
        expect(withLanguage($site, fn() => $hyphenate(null)), $site)->toBe($hyphenate($dictionary));
    }

    expect(withLanguage('de', fn() => Hyphenation::html('<p>Silbentrennung</p>', options: ['hyphen' => '-'])))->toBe('<p>Sil-ben-tren-nung</p>');
    expect(Hyphenation::text('hyphenation', 'en', ['hyphen' => '-']))->toBe('hy-phen-ation');
    expect(fn() => Hyphenation::text('hyphenation', 'xx'))->toThrow(InvalidArgumentException::class);
});

it('hyphenates known words with isolated options and HTML text boundaries', function() {
    expect(Hyphenation::text('hyphenation', 'en-us', ['hyphen' => '-']))->toBe('hy-phen-ation');
    expect(Hyphenation::text('hyphenation', 'en-us', ['exceptions' => ['hyphen-ation'],'hyphen' => '-']))->toBe('hyphen-ation');
    expect(Hyphenation::text('hyphenation', 'en-us', ['hyphen' => '-']))->toBe('hy-phen-ation');
    expect(Hyphenation::text('hyphenation', 'en-us', ['minWordLength' => 20]))->toBe('hyphenation');
    expect(Hyphenation::text('hyphenation', 'en_US'))->toBe("hy\u{00AD}phen\u{00AD}ation");
    $html = '<p title="hyphenation">hyphenation <code>hyphenation</code><span translate="no">hyphenation</span></p>';
    expect((string)Hyphenation::html(new Markup($html, 'UTF-8'), 'en-us', ['hyphen' => '-']))->toBe('<p title="hyphenation">hy-phen-ation <code>hyphenation</code><span translate="no">hyphenation</span></p>');
    expect(Hyphenation::html('<p>hyphenation</p>', 'en-us', ['hyphen' => '<']))->toBe('<p>hy&lt;phen&lt;ation</p>');
    expect(Hyphenation::languages())->toContain('en-us', 'en-gb', 'de-1996', 'fr');
    expect(Hyphenation::text(''))->toBe('');
    expect(Hyphenation::html(''))->toBe('');
    expect(Craft::$app->getView()->createTwig()->createTemplate("{{ html_hyphenate('<p>hyphenation</p>') }}")->render())->toContain('&lt;p&gt;');
});

it('restores mbstring settings without vendor cache writes', function() {
    $path = \Composer\InstalledVersions::getInstallPath('vanderlee/syllable').'/cache';
    $before = glob($path.'/*');
    $encoding = mb_internal_encoding();
    $regex = mb_regex_encoding();

    try {
        mb_internal_encoding('ISO-8859-1');
        mb_regex_encoding('ISO-8859-1');
        expect(Hyphenation::text('hyphenation', 'en-us', ['hyphen' => '-']))->toBe('hy-phen-ation');
        expect(mb_internal_encoding())->toBe('ISO-8859-1');
        expect(mb_regex_encoding())->toBe('ISO-8859-1');
    } finally {
        mb_internal_encoding($encoding);
        mb_regex_encoding($regex);
    }

    expect(glob($path.'/*'))->toBe($before);
});

it('leaves oversized content unhyphenated instead of failing', function() {
    $long = str_repeat('a ', 32769);
    expect(Hyphenation::text($long))->toBe($long);
    expect(Hyphenation::text(str_repeat('a', 257)))->toBe(str_repeat('a', 257));
    expect(Hyphenation::text(null))->toBe('');
    expect(Hyphenation::html('<p>'.str_repeat('a', 257).'</p>'))->toBe('<p>'.str_repeat('a', 257).'</p>');
    $deep = str_repeat('<div>', 130).'hello'.str_repeat('</div>', 130);
    expect(Hyphenation::html($deep))->toBe($deep);
    $markup = new \Twig\Markup('<p>'.$long.'</p>', 'UTF-8');
    expect(Hyphenation::html($markup))->toBe($markup);
});

it('rejects invalid hyphenation input traversal and unbounded options', function(Closure $call) {
    expect($call)->toThrow(InvalidArgumentException::class);
})->with([
    fn() => Hyphenation::text("\xFF"),fn() => Hyphenation::text('hello', '../en-us'),
    fn() => Hyphenation::text('hello', 'en-us', ['minWordLength' => -1]),fn() => Hyphenation::text('hello', 'en-us', ['exceptions' => ['../../file']]),fn() => Hyphenation::text('hello', 'en-us', ['hyphen' => '']),fn() => Hyphenation::text('hello', 'en-us', ['unknown' => true]),
    fn() => Hyphenation::html('<!DOCTYPE x SYSTEM "file:///etc/passwd"><p>hello</p>'),
]);

it('leaves email addresses, URLs and contact links whole', function() {
    $text = Hyphenation::text('Email information@example.com or visit https://www.example.com/information or www.example.com/information for information', 'en-us', ['hyphen' => '-']);
    expect($text)->toContain('information@example.com', 'https://www.example.com/information', 'www.example.com/information', 'in-for-ma-tion');
    $html = (string)Hyphenation::html('<p><a href="mailto:information@example.com">information desk</a> <a href="tel:+61390001234">information line</a> <a href="/information">information</a></p>', 'en-us', ['hyphen' => '-']);
    expect($html)->toContain('>information desk<', '>information line<', '>in-for-ma-tion<');
});

it('hyphenates repeated words and the text between them the same as single words', function() {
    $word = Hyphenation::text('hyphenation', 'en', ['hyphen' => '-']);
    $text = str_repeat("Hyphenation, hyphenation's — hyphenation! ", 3);

    expect(Hyphenation::text($text, 'en', ['hyphen' => '-']))->toBe(str_repeat('Hy-phen-ation, hy-phen-ation\'s — ' . $word . '! ', 3));
});
