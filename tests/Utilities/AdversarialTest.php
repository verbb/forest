<?php

use verbb\forest\helpers\Path;
use verbb\forest\helpers\Formats;
use verbb\forest\helpers\Regex;
use verbb\forest\helpers\Strings;
use verbb\forest\helpers\Urls;

it('matches RFC4648 vectors and round trips a bounded deterministic byte corpus', function() {
    $vectors = ['' => '', 'f' => 'MY======', 'fo' => 'MZXQ====', 'foo' => 'MZXW6===', 'foob' => 'MZXW6YQ=', 'fooba' => 'MZXW6YTB', 'foobar' => 'MZXW6YTBOI======'];
    foreach ($vectors as $bytes => $encoded) {
        expect(Formats::base32Encode($bytes))->toBe($encoded);
        expect(Formats::base32Decode($encoded))->toBe($bytes);
    }
    $random = new Random\Randomizer(new Random\Engine\Mt19937(20261011));
    for ($length = 1; $length <= 256; $length++) {
        $bytes = $random->getBytes($length);
        expect(Formats::hexDecode(Formats::hexEncode($bytes)))->toBe($bytes);
        expect(Formats::base32Decode(Formats::base32Encode($bytes)))->toBe($bytes);
    }
    foreach (['MZ======', 'MZXQ===', 'mzxq====', 'MZXW7===', 'A=======', "MY======\n"] as $invalid) {
        expect(fn() => Formats::base32Decode($invalid))->toThrow(InvalidArgumentException::class);
    }
});

it('keeps CSV cell boundaries and query pair ordering across adversarial scalar text', function() {
    $random = new Random\Randomizer(new Random\Engine\Mt19937(20261012));
    $parts = ['', 'a', ',', '"', "\r", "\n", 'é', '👨‍👩‍👧‍👦', '\\', '=SUM(A1)', '&', '%', '+', '<script>'];
    for ($case = 0; $case < 120; $case++) {
        $cells = [];
        for ($cell = 0; $cell < 4; $cell++) {
            $cells[] = $parts[$random->getInt(0, count($parts) - 1)] . $parts[$random->getInt(0, count($parts) - 1)];
        }
        expect(Formats::csvDecode(Formats::csvEncode([$cells])))->toBe([$cells]);
        $pairs = [['repeated', $cells[0]], ['', $cells[1]], ['repeated', $cells[2]], [$cells[3], '']];
        expect(Urls::queryPairs(Urls::queryString($pairs)))->toBe($pairs);
    }
});

it('preserves complete graphemes and source arrays across a deterministic Unicode corpus', function() {
    $random = new Random\Randomizer(new Random\Engine\Mt19937(20261013));
    $alphabet = ['a', 'é', "e\u{0301}", '👨‍👩‍👧‍👦', '🇦🇺', '中'];
    for ($case = 0; $case < 100; $case++) {
        $parts = array_map(fn() => $alphabet[$random->getInt(0, count($alphabet) - 1)], range(1, 8));
        $text = implode('', $parts);
        expect(Strings::charAt($text, 3))->toBe($parts[3]);
        expect(Strings::charAt($text, -1))->toBe($parts[7]);
        expect(Strings::mask($text, 1, 1, '*'))->toBe($parts[0] . '******' . $parts[7]);
        $source = ['a.b' => ['value' => $text, 'kept' => null]];
        $changed = Path::set($source, 'a\\.b.value', 'changed');
        expect($source['a.b']['value'])->toBe($text);
        expect($changed)->toBe(['a.b' => ['value' => 'changed', 'kept' => null]]);
    }
});

it('round trips ordered XML data and rejects parser directives and excessive record nesting', function() {
    foreach (['<tag>&"', 'é', "one\ntwo", ''] as $value) {
        $node = ['type' => 'element', 'name' => 'root', 'namespace' => null, 'attributes' => [], 'children' => $value === '' ? [] : [['type' => 'text', 'value' => $value]]];
        expect(Formats::xmlDecode(Formats::xmlEncode($node)))->toBe($node);
    }
    foreach (['<!DOCTYPE r [<!ENTITY x SYSTEM "file:///not-read">]><r>&x;</r>', '<!DOCTYPE r SYSTEM "https://example.invalid/not-fetched"><r/>', '<r xmlns:p=""><p:x/></r>'] as $xml) {
        expect(fn() => Formats::xmlDecode($xml))->toThrow(InvalidArgumentException::class);
    }
    $node = ['type' => 'element', 'name' => 'r', 'namespace' => null, 'attributes' => [], 'children' => []];
    for ($depth = 0; $depth < 257; $depth++) { $node = array_replace($node, ['children' => [$node]]); }
    expect(fn() => Formats::xmlEncode($node))->toThrow(InvalidArgumentException::class, 'depth');
});

it('turns bounded PCRE exhaustion into an error and restores process handlers', function() {
    $before = ini_get('pcre.backtrack_limit');
    $handler = static fn() => false;
    set_error_handler($handler);
    try {
        ini_set('pcre.backtrack_limit', '100');
        expect(fn() => Regex::match(str_repeat('a', 128) . '!', '/(*NO_JIT)^(a+)+$/'))->toThrow(InvalidArgumentException::class, 'could not be evaluated');
        $current = set_error_handler($handler);
        restore_error_handler();
        expect($current)->toBe($handler);
        expect(Regex::match('abc12', '/[0-9]+/'))->toBe(['12']);
    } finally {
        ini_set('pcre.backtrack_limit', $before);
        restore_error_handler();
    }
});
