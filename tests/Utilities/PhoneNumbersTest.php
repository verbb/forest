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

it('formats local phone numbers for the site country', function() {
    expect(withLanguage('en-AU', fn() => Phone::format('03 9000 0000')))->toBe('+61 3 9000 0000');
    expect(withLanguage('en-AU', fn() => Phone::format('020 7031 3000', 'international', 'GB')))->toBe('+44 20 7031 3000');
    expect(withLanguage('en', fn() => Phone::format('03 9000 0000')))->toBeNull();
});

it('parses international numbers while preserving leading zeros extensions and shared calling codes', function() {
    // With no region and no country in the site language, a national number can't be read.
    expect(withLanguage('en', fn() => Phone::parse('020 7031 3000')))->toBeNull();
    $gb = Phone::parse('020 7031 3000 ext. 123', 'gb');
    expect($gb)->toMatchArray(['callingCode' => 44, 'nationalNumber' => '2070313000', 'extension' => '123', 'region' => 'GB', 'type' => 'fixed_line', 'valid' => true, 'possible' => true, 'e164' => '+442070313000']);
    expect($gb['uri'])->toBe('tel:+44-20-7031-3000;ext=123');
    expect(Phone::parse('+39 02 3661 8300')['nationalNumber'])->toBe('0236618300');
    expect(Phone::parse('+1 650 253 0000')['region'])->toBe('US');
    expect(Phone::parse('+1 416 555 0123')['region'])->toBe('CA');
    expect(Phone::parse('+800 1234 5678')['region'])->toBe('001');
    expect(Phone::parse('+18686191234')['type'])->toBe('voicemail');
    expect(Phone::valid('03 9010 1234', 'AU'))->toBeTrue();
    expect(Phone::possible('+1 200 123 0101'))->toBeTrue();
    expect(Phone::valid('+1 200 123 0101'))->toBeFalse();
    expect(Phone::valid('+44 20 7031 3000', null, 'US'))->toBeFalse();
    foreach (['', 'not a number', '+999 123456'] as $value) {
        expect(Phone::parse($value))->toBeNull();
        expect(Phone::valid($value))->toBeFalse();
        expect(Phone::possible($value))->toBeFalse();
        expect(Phone::format($value))->toBeNull();
        expect(Phone::link($value))->toBeNull();
        expect(Phone::info($value))->toBeNull();
    }
});

it('formats local international outbound mobile and extension-aware telephone numbers', function() {
    $value = '+44 20 7031 3000';
    expect(Phone::format($value))->toBe('+44 20 7031 3000');
    expect(Phone::format($value, 'national'))->toBe('020 7031 3000');
    expect(Phone::format($value, 'e164'))->toBe('+442070313000');
    expect(Phone::format($value, 'tel'))->toBe('tel:+44-20-7031-3000');
    expect(Phone::format($value, 'out_of_country', null, 'US'))->toBe('011 44 20 7031 3000');
    expect(Phone::format($value, 'mobile', null, 'GB', false))->toBe('02070313000');
    expect(Phone::format($value . ' ext. 123', 'national'))->toContain('123');
});

it('provides explicitly localized offline data and region choices', function() {
    expect(Phone::info('+44 20 7031 3000'))->toBe('London');
    expect(Phone::info('+44 20 7031 3000', 'timezones'))->toBe(['Europe/London']);
    expect(Phone::info('+41 79 123 45 67', 'carrier'))->toBe('Swisscom');
    $regions = Phone::regions('en');
    expect($regions['AU'])->toBe(['region' => 'AU', 'callingCode' => 61, 'countryName' => 'Australia']);
    expect(Phone::regions('de')['DE']['countryName'])->toBe('Deutschland');
    expect(Phone::info('+1 200 123 0101', 'carrier'))->toBeNull();
});

it('extracts unicode offsets and renders plain text telephone links with escaped content', function() {
    $text = '🌲 Café: +44 20 7031 3000 & +1 650 253 0000';
    $matches = Phone::find($text);
    expect($matches)->toHaveCount(2);
    expect($matches[0]['start'])->toBe(8);
    expect(mb_substr($text, $matches[1]['start'], $matches[1]['length'], 'UTF-8'))->toBe('+1 650 253 0000');
    expect(Phone::find($text, null, 1))->toHaveCount(1);
    expect((string)Phone::linkify($text))->toBe('🌲 Café: <a href="tel:+44-20-7031-3000">+44 20 7031 3000</a> &amp; <a href="tel:+1-650-253-0000">+1 650 253 0000</a>');
    expect((string)Phone::linkify('<script>alert(1)</script>'))->toBe('&lt;script&gt;alert(1)&lt;/script&gt;');
    expect((string)Phone::link('+44 20 7031 3000', null, '<img onerror=x>', ['title' => '"><script>']))->toContain('&lt;img onerror=x&gt;', '&quot;&gt;&lt;script&gt;')->not->toContain('<script>');
    foreach (['href', 'onclick', 'style'] as $attribute) {
        expect(fn() => Phone::link('+44 20 7031 3000', null, null, [$attribute => 'x']))->toThrow(InvalidArgumentException::class);
        expect(fn() => Phone::linkify('test', null, [$attribute => 'x']))->toThrow(InvalidArgumentException::class);
    }
    expect((string)Phone::linkify($text, null, [], 1))->toEndWith('&amp; +1 650 253 0000');
});

it('rejects invalid phone options and bounds work independently of input validity', function() {
    foreach ([
        fn() => Phone::parse([]), fn() => Phone::parse('bad', 'XX'), fn() => Phone::parse(str_repeat('1', 251)),
        fn() => Phone::format('bad', 'unknown'), fn() => withLanguage('en', fn() => Phone::format('bad', 'mobile')),
        fn() => Phone::format('bad', 'national', null, null, 'yes'), fn() => Phone::info('bad', 'unknown'),
        fn() => Phone::info('bad', 'carrier', null, '../en'), fn() => Phone::regions([]),
        fn() => Phone::find(str_repeat('a', 65537)), fn() => Phone::find('bad', null, 1001),
        fn() => Phone::find('bad', null, 0), fn() => Phone::link('bad', null, [], []),
    ] as $call) {
        expect($call)->toThrow(InvalidArgumentException::class);
    }
});

it('loads engines lazily and bounds repeat and diverse-region workload costs', function() {
    $process = proc_open([PHP_BINARY, __DIR__ . '/../Fixtures/units-phone-workload.php'], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]);
    $errors = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $status = proc_close($process);
    if ($status !== 0) { throw new RuntimeException($errors . $output); }
    expect($status)->toBe(0);
    $report = json_decode($output, true, 512, JSON_THROW_ON_ERROR);
    expect($report['loadedAtRegistration'])->toBe([]);
    expect($report['metadataLoadedAfterParse'])->toBe([]);
    expect($report['repeatMemoryBytes'])->toBeLessThan(2 * 1024 * 1024);
    expect($report['metadataMemoryBytes'])->toBeLessThan(96 * 1024 * 1024);
    expect($report['repeatSeconds'])->toBeLessThan(10);
    expect($report['metadataSeconds'])->toBeLessThan(15);
    expect($report['searchSeconds'])->toBeLessThan(5);
    file_put_contents(dirname(__DIR__, 2) . '/.cache/verbb-tests/units-phone-workload.json', json_encode($report, JSON_PRETTY_PRINT));
});

it('reads national numbers in the site region and dials out from it unless told otherwise', function() {
    withLanguage('en-AU', function() {
        expect(Phone::parse('03 9010 1234')['region'])->toBe('AU');
        expect(Phone::valid('03 9010 1234'))->toBeTrue();
        expect(Phone::possible('03 9010 1234'))->toBeTrue();
        expect(Phone::info('03 9010 1234'))->toBe('Melbourne');
        expect((string)Phone::link('03 9010 1234'))->toContain('href="tel:+61-3-9010-1234"');
        expect(Phone::find('Call 03 9010 1234 today'))->toHaveCount(1);
        expect((string)Phone::linkify('Call 03 9010 1234'))->toContain('tel:+61-3-9010-1234');
        expect(Phone::format('+44 20 7031 3000', 'out_of_country'))->toBe('0011 44 20 7031 3000');
        expect(Phone::format('+44 20 7031 3000', 'out_of_country', null, 'US'))->toBe('011 44 20 7031 3000');
        expect(Phone::parse('020 7031 3000', 'GB')['region'])->toBe('GB');
    });
    expect(fn() => withLanguage('en', fn() => Phone::format('+44 20 7031 3000', 'mobile')))->toThrow(InvalidArgumentException::class, 'site language has no country');
});
