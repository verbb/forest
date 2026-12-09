<?php

use verbb\forest\helpers\Html;
use verbb\forest\helpers\Obfuscation;
use verbb\forest\helpers\Regex;
use verbb\forest\helpers\Svg;
use verbb\forest\helpers\Typography;
use verbb\forest\helpers\Urls;
use Twig\Error\RuntimeError;

it('returns numbered and named captures with null unmatched groups', function() {
    expect(Regex::match('a', '/(?<letter>a)(b)?/'))->toBe([0 => 'a', 'letter' => 'a', 1 => 'a', 2 => null]);
    expect(Regex::match('x', '/a/'))->toBeNull();
    expect(Regex::matches('ab a', '/(?<letter>a)(b)?/'))->toBe([
        [0 => 'ab', 'letter' => 'a', 1 => 'a', 2 => 'b'],
        [0 => 'a', 'letter' => 'a', 1 => 'a', 2 => null],
    ]);
    expect(Regex::matches('ab', '/(?=.)/'))->toBe([[0 => ''], [0 => '']]);
    $twig = Craft::$app->getView()->createTwig();
    expect($twig->createTemplate('{{ regex_match("a", "/(?<letter>a)(b)?/").letter }}|{{ "ab a"|regex_matches("/a/")|length }}|{{ forest.regex_match("a", "/a/")[0] }}')->render())->toBe('a|2|a');
});

it('preserves split empties and treats pattern quoting as literal bytes', function() {
    expect(Regex::split(',a,,', '/,/'))->toBe(['', 'a', '', '']);
    expect(Regex::split('a,b,c', '/,/', 2))->toBe(['a', 'b,c']);
    expect(Regex::split('', '/,/'))->toBe(['']);
    expect(Regex::split('a,b', '/(,)/'))->toBe(['a', 'b']);
    expect(Regex::escape('a.b/c'))->toBe('a\.b\/c');
    expect(Regex::escape('a~b', '~'))->toBe('a\~b');
    expect(fn() => Regex::split('text', '/,/', 0))->toThrow(InvalidArgumentException::class, 'limit');
    expect(fn() => Regex::escape('text', ''))->toThrow(InvalidArgumentException::class, 'delimiter');
    $twig = Craft::$app->getView()->createTwig();
    expect($twig->createTemplate('{{ "a,b,c"|regex_split("/,/", limit=2)|last }}')->render())->toBe('b,c');
});

it('turns malformed patterns into contextual errors without leaking warnings or handlers', function() {
    $warnings = [];
    set_error_handler(function($severity, $message) use (&$warnings) { $warnings[] = $message; return true; }, E_WARNING | E_USER_WARNING);
    try {
        $twig = Craft::$app->getView()->createTwig();
        expect(fn() => $twig->createTemplate('{{ regex_match("text", "/[/") }}')->render())->toThrow(RuntimeError::class, "Forest regex_match: parameter 'pattern'");
        expect(fn() => Regex::matches('text', '/[/'))->toThrow(InvalidArgumentException::class, 'pattern');
        expect(fn() => Regex::split('text', '/[/'))->toThrow(InvalidArgumentException::class, 'pattern');
        expect($warnings)->toBe([]);
        trigger_error('outer handler restored', E_USER_WARNING);
        expect($warnings)->toBe(['outer handler restored']);
    } finally { restore_error_handler(); }
});

it('replaces regex subjects with limits arrays and permitted callbacks', function() {
    expect(Regex::replace('one one one', '/one/', 'two', 2))->toBe('two two one');
    expect(Regex::replace(['first' => 'ab ab', 'second' => 'ac'], ['/a/', '/b/'], ['x', 'y'], 1))->toBe(['first' => 'xy ab', 'second' => 'xc']);
    expect(Regex::replace('a1 b2', '/\d/', fn($match) => (string)((int)$match[0] * 2)))->toBe('a2 b4');
    expect(Regex::replaceCallbacks('a1 b2', ['/\d/' => fn($match) => (string)((int)$match[0] + 1), '/a/' => fn() => 'A']))->toBe('A2 b3');
    expect(Regex::filter(['first' => 'cat', 'second' => 'dog'], '/cat/', 'kitten'))->toBe(['first' => 'kitten']);
    expect(Regex::filter('dog', '/cat/', 'kitten'))->toBeNull();
    expect(Regex::grep(['a' => 'cat', 'b' => 'dog'], '/cat/', true))->toBe(['b' => 'dog']);
    expect(fn() => Regex::replaceCallbacks('a', ['/a/' => 'system']))->toThrow(InvalidArgumentException::class, 'Closures');
    expect(fn() => Regex::replace('a', '/a/', [], 1))->toThrow(InvalidArgumentException::class, 'pattern array');
});

it('returns operation-scoped regex diagnostics and keeps throwing APIs strict', function() {
    $result = Regex::result('abc', '/[/');
    expect($result['value'])->toBeNull();
    expect($result['error'])->toBe(PREG_INTERNAL_ERROR);
    expect($result['message'])->toContain('pattern');
    expect(Regex::result('abc', '/z/', '', 'filter'))->toBe(['value' => null, 'error' => 0, 'message' => 'No error']);
    expect(Regex::result('a a', '/a/', '', 'matches')['value'])->toHaveCount(2);
    expect(fn() => Regex::replace('abc', '/[/', ''))->toThrow(InvalidArgumentException::class);
    expect(fn() => Regex::result('abc', '/a/', '', 'unknown'))->toThrow(InvalidArgumentException::class, 'operation');
});

it('describes regex failures by cause without PHP function or engine names', function() {
    $message = Regex::result('one two', '/(two/', '', 'match')['message'];
    expect($message)->toStartWith("parameter 'pattern' is not a valid regular expression (");
    expect($message)->not->toContain('preg_');
    expect($message)->not->toContain('Compilation failed');
    expect(fn() => Regex::split('text', '/a'))->toThrow(InvalidArgumentException::class, "parameter 'pattern' is not a valid regular expression (no ending delimiter");
    $before = ini_get('pcre.backtrack_limit');
    try {
        ini_set('pcre.backtrack_limit', '100');
        expect(Regex::result(str_repeat('a', 128) . '!', '/(*NO_JIT)^(a+)+$/', '', 'match'))->toBe(['value' => null, 'error' => PREG_BACKTRACK_LIMIT_ERROR, 'message' => "parameter 'pattern' could not be evaluated within the backtracking limit. Simplify the pattern or shorten the text."]);
    } finally {
        ini_set('pcre.backtrack_limit', $before);
    }
});
