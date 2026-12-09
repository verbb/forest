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
use verbb\forest\helpers\Strings;
use verbb\forest\helpers\TextAnalysis;
use verbb\forest\helpers\Units;
use verbb\forest\helpers\Urls;
use Twig\Error\RuntimeError;
use Twig\Markup;
use yii\web\View as YiiView;

it('extracts literal boundaries with signed occurrences and defined missing results', function() {
    $twig = Craft::$app->getView()->createTwig();
    expect($twig->createTemplate('{{ before("a/b/c", "/", -1) }}|{{ "a/b/c"|after("/", occurrence=2) }}|{{ forest.before("a/b/c", "/") }}|{{ between("[inside]", "[", "]") }}')->render())->toBe('a/b|c|a|inside');
    expect(Strings::before('a/b/c', '/', 9))->toBe('a/b/c');
    expect(Strings::after('', '/', -1))->toBe('');
    expect(Strings::between('end-start', 'start', 'end'))->toBeNull();
    expect(Strings::between('[]', '[', ']'))->toBe('');
    expect(fn() => $twig->createTemplate('{{ before("text", "") }}')->render())->toThrow(RuntimeError::class, "parameter 'delimiter'");
    expect(fn() => Strings::after('text', '/', 0))->toThrow(InvalidArgumentException::class, 'occurrence');
    expect(Strings::before(null, '/'))->toBe('');
    expect(fn() => Strings::before(new stdClass(), '/'))->toThrow(InvalidArgumentException::class, 'text');
});

it('counts extended graphemes and preserves exact case-sensitive boundaries', function() {
    $text = "a\u{0301}👨‍👩‍👧‍👦🇦🇺";
    expect(Strings::charAt($text, 0))->toBe("a\u{0301}");
    expect(Strings::charAt($text, 1))->toBe('👨‍👩‍👧‍👦');
    expect(Strings::charAt($text, -1))->toBe('🇦🇺');
    expect(Strings::charAt($text, 3))->toBeNull();
    expect(Strings::charAt('', -1))->toBeNull();
    expect(Strings::commonPrefix(["a\u{0301}b", "a\u{0301}c"]))->toBe("a\u{0301}");
    expect(Strings::commonPrefix(["a\u{0301}", 'a']))->toBe('');
    expect(Strings::commonSuffix(['a🇦🇺', 'b🇦🇺']))->toBe('🇦🇺');
    expect(Strings::commonPrefix([]))->toBe('');
    expect(Strings::ensurePrefix('prefix', 'pre'))->toBe('prefix');
    expect(Strings::ensurePrefix('Prefix', 'pre'))->toBe('prePrefix');
    expect(Strings::ensureSuffix('file', '.txt'))->toBe('file.txt');
    expect(Strings::removePrefix('aa', 'a'))->toBe('a');
    expect(Strings::removeSuffix('aa', 'a'))->toBe('a');
    $twig = Craft::$app->getView()->createTwig();
    expect($twig->createTemplate('{{ text|char_at(1) }}|{{ forest.char_at(text, -1) }}|{{ "file"|ensure_suffix(".txt")|remove_suffix(".txt") }}|{{ common_prefix(["test-a", "test-b"]) }}')->render(['text' => $text]))->toBe('👨‍👩‍👧‍👦|🇦🇺|file|test-');
});

it('performs literal replacements and unwraps only complete nonoverlapping boundaries', function() {
    expect(Strings::replaceFirst('a.*a.*', '.*', '$1'))->toBe('a$1a.*');
    expect(Strings::replaceLast('a.*a.*', '.*', '$1'))->toBe('a.*a$1');
    expect(Strings::replaceFirst('same', 'absent', ''))->toBe('same');
    expect(Strings::unwrap('[inside]', '[', ']'))->toBe('inside');
    expect(Strings::unwrap('[]', '[', ']'))->toBe('');
    expect(Strings::unwrap('aaa', 'aa', 'aa'))->toBe('aaa');
    expect(Strings::unwrap('[partial', '[', ']'))->toBe('[partial');
    expect(Strings::collapseRepeats('$1$1$1', '$1'))->toBe('$1');
    expect(Strings::collapseRepeats('abcabcXabc', 'abc'))->toBe('abcXabc');
    $twig = Craft::$app->getView()->createTwig();
    expect($twig->createTemplate('{{ "a-a"|replace_last("a", "b") }}|{{ forest.replace_first("a-a", "a", "b") }}|{{ unwrap("[x]", "[", "]") }}|{{ "///"|collapse_repeats("/") }}')->render())->toBe('a-b|b-a|x|/');
});

it('normalizes Unicode whitespace forms and line endings without losing blank lines', function() {
    expect(Strings::squish("  a\u{00A0}\u{2003}b\u{0085}c\t "))->toBe('a b c');
    expect(Strings::removeWhitespace(" a\u{2003}b\n"))->toBe('ab');
    expect(Strings::squish("a\u{200B}b"))->toBe("a\u{200B}b");
    expect(Strings::normalizeLines("a\r\nb\rc\n\n", 'crlf'))->toBe("a\r\nb\r\nc\r\n\r\n");
    expect(Strings::indent("a\r\n\r\nb\n", 2))->toBe("  a\r\n\r\n  b\n");
    expect(Strings::outdent(" a\r\n    b\n\ttext", 2))->toBe("a\r\n  b\n\ttext");
    expect(Strings::normalizeUnicode("e\u{0301}"))->toBe('é');
    expect(Strings::normalizeUnicode('é', 'NFD'))->toBe("e\u{0301}");
    expect(Strings::normalizeUnicode('①', 'NFKC'))->toBe('1');
    expect(fn() => Strings::normalizeUnicode("\xFF"))->toThrow(InvalidArgumentException::class, 'UTF-8');
    expect(fn() => Strings::normalizeLines('text', 'invalid'))->toThrow(InvalidArgumentException::class, 'ending');
    expect(fn() => Strings::indent('text', -1))->toThrow(InvalidArgumentException::class, 'width');
    $twig = Craft::$app->getView()->createTwig();
    expect($twig->createTemplate('{{ "  a   b "|squish }}|{{ forest.normalize_unicode(text) }}|{{ "a b"|remove_whitespace }}')->render(['text' => "e\u{0301}"]))->toBe('a b|é|ab');
});

it('uses ICU words for cleanup and initials without changing case', function() {
    expect(Strings::stripPunctuation('Hi—there! €5 + 2'))->toBe('Hithere €5 + 2');
    expect(Strings::removeShortWords('I am a happy coder', 3))->toBe('happy coder');
    expect(Strings::removeShortWords('a, big dog!', 3))->toBe(', big dog!');
    expect(Strings::initials('élise van Gogh', 3))->toBe('évG');
    expect(Strings::initials('  123 Name', 2))->toBe('1N');
    expect(Strings::initials('nothing', 0))->toBe('');
    $twig = Craft::$app->getView()->createTwig();
    expect($twig->createTemplate('{{ "a big dog"|remove_short_words }}|{{ forest.initials("Ada Lovelace") }}|{{ "Hi!"|strip_punctuation }}')->render())->toBe('big dog|AL|Hi');
});

it('escapes highlighted source and attributes with equivalent safe qualified output', function() {
    $twig = Craft::$app->getView()->createTwig();
    $source = '{{ highlight(text, "word", "span", {title: title}) }}|{{ text|highlight("word") }}|{{ forest.highlight(text, "word") }}';
    $output = $twig->createTemplate($source)->render(['text' => '<img>word & word', 'title' => '"<>']);
    expect($output)->toContain('&lt;img&gt;', 'word</span> &amp;', 'title="&quot;&lt;&gt;"', '<mark>word</mark>');
    expect($output)->not->toContain('<img>');
    expect((string)Strings::highlight('<b>', 'absent'))->toBe('&lt;b&gt;');
    expect(fn() => Strings::highlight('text', 'text', 'script'))->toThrow(InvalidArgumentException::class, 'tag');
    expect(fn() => Strings::highlight('text', 'text', 'mark', ['bad name' => 'x']))->toThrow(InvalidArgumentException::class, 'attributes');
    expect(Craft::$app->getView()->renderString('{{ text|highlight("word") }}', ['text' => '<b>word'], \craft\web\View::TEMPLATE_MODE_SITE, true))->toBe('&lt;b&gt;<mark>word</mark>');
});

it('masks the whole value when the visible window covers it', function(string $value, int $start, int $end, string $expected) {
    expect(Strings::mask($value, $start, $end))->toBe($expected);
})->with([
    ['1234', 0, 4, '••••'], ['123', 0, 4, '•••'], ['1234', 2, 2, '••••'], ['12345', 2, 2, '12•45'], ['', 0, 4, ''],
]);

it('converts identifiers to labels and inflects English words while leaving native casing available', function() {
    expect(Strings::humanize('customer_name_id'))->toBe('Customer name');
    expect(Strings::humanize('customerName'))->toBe('Customer name');
    expect(Strings::headlineCase('customer_name'))->toBe('Customer Name');
    expect(Strings::headlineCase('élise_name'))->toBe('Élise Name');
    expect(Strings::humanize(''))->toBe('');
    expect(Strings::pluralize('child'))->toBe('children');
    expect(Strings::singularize('children'))->toBe('child');
    expect(Strings::pluralize('sheep'))->toBe('sheep');
    expect(Strings::singularize('people'))->toBe('person');
    expect(fn() => Strings::humanize("\xFF"))->toThrow(InvalidArgumentException::class);
    $twig = Craft::$app->getView()->createTwig();
    expect($twig->createTemplate('{{ "hELLO WORLD"|capitalize }}|{{ "post_title"|camel }}|{{ "post_title"|pascal }}|{{ "PostTitle"|snake }}')->render())->toBe('Hello world|postTitle|PostTitle|post_title');
    expect($twig->createTemplate('{{ craft.app.formatter.asSpellout(42) }}|{{ craft.app.formatter.asOrdinal(42) }}')->render())->toBe('forty-two|42nd');
});

it('makes slugs with Craft rules, a separator and a language', function() {
    expect(Strings::slug('Crème Brûlée & Co.'))->toBe('creme-brulee-co');
    expect(Strings::slug('Crème Brûlée & Co.', '_'))->toBe('creme_brulee_co');
    expect(Strings::slug('Ærøskøbing Straße', '-', 'de'))->toBe('aeroskobing-strasse');
    expect(Strings::slug(null))->toBe('');
    expect(Strings::slug('!!!'))->toBe('');
    expect(Strings::slug(new Markup('Hello World', 'UTF-8')))->toBe('hello-world');
    $twig = Craft::$app->getView()->createTwig();
    expect($twig->createTemplate("{{ 'Hello World'|slug }}|{{ slug('A B', '.') }}|{{ forest.slug('Zoë') }}")->render())->toBe('hello-world|a.b|zoe');
    expect(fn() => Strings::slug('a', 'abcdefghijk'))->toThrow(InvalidArgumentException::class, 'separator');
    expect(fn() => Strings::slug('a', 1))->toThrow(InvalidArgumentException::class, 'separator');
    expect(fn() => Strings::slug('a', '-', 5))->toThrow(InvalidArgumentException::class, 'language');
});

it('chooses the singular or plural form for a count from either form', function() {
    foreach ([['child', 1, 'child'], ['child', 2, 'children'], ['children', 1, 'child'], ['children', 2, 'children'], ['comment', 0, 'comments'], ['comment', -1, 'comment'], ['comment', 1.0, 'comment'], ['comment', 1.5, 'comments'], ['person', 3, 'people'], ['sheep', 2, 'sheep']] as [$word, $count, $expected]) {
        expect(Strings::pluralize($word, $count), "pluralize {$word} {$count}")->toBe($expected);
        expect(Strings::singularize($word, $count), "singularize {$word} {$count}")->toBe($expected);
    }
    // Without a count, each keeps converting in its own direction.
    expect(Strings::pluralize('child'))->toBe('children');
    expect(Strings::singularize('children'))->toBe('child');
    $twig = Craft::$app->getView()->createTwig();
    expect($twig->createTemplate("{{ 'comment'|pluralize(1) }} {{ 'comment'|pluralize(3) }} {{ singularize('people', count: 2) }}")->render())->toBe('comment comments people');
    foreach (['2', true, INF, NAN, []] as $count) {
        expect(fn() => Strings::pluralize('comment', $count))->toThrow(InvalidArgumentException::class, 'count');
        expect(fn() => Strings::singularize('comment', $count))->toThrow(InvalidArgumentException::class, 'count');
    }
});
