<?php

use verbb\forest\helpers\Colors;

// Results recorded from other Craft plugins, replayed against the Forest calls that produce the same output.

it('runs without any of the recorded plugins installed', function() {
    $targets = json_decode(file_get_contents(__DIR__ . '/../Fixtures/replacement-targets.json'), true, 512, JSON_THROW_ON_ERROR);
    $packages = [...array_column($targets, 'package'), 'verbb/color-mixer', 'verbb/calendar-links', 'verbb/readability', 'lucasbares/craft-emailobfuscator', 'superbig/craft3-collections', 'indigoviking/expressive', 'nystudio107/craft-pathtools', 'emandiev/regex-replace-twig-filter'];
    foreach ($packages as $package) {
        expect(\Composer\InstalledVersions::isInstalled($package), $package)->toBeFalse();
    }
    foreach (array_column($targets, 'handle') as $handle) {
        expect(Craft::$app->getPlugins()->isPluginInstalled($handle), $handle)->toBeFalse();
    }
});

// Ruled 8 December 2026: translucent eight-digit hex is composited against white like rgba(), where Color Mixer
// drops the alpha. These are the only Color Mixer results Forest deliberately doesn't match.
const COLOR_MIXER_DIFFERENCES = [
    'color ["#ff00ff4c","hex"]' => '#ffb2ff',
    'colorComponents ["#ff00ff4c","hex"]' => ['ff', 'b2', 'ff'],
    'color ["#ff00ff4c","hsl"]' => 'hsl(300,100%,84.9%)',
    'colorComponents ["#ff00ff4c","hsl"]' => [300, 100, 84.9],
    'color ["#ff00ff4c","hsv"]' => 'hsv(300,30%,100%)',
    'colorComponents ["#ff00ff4c","hsv"]' => [300, 30, 100],
    'color ["#ff00ff4c","rgb"]' => 'rgb(255,178,255)',
    'colorComponents ["#ff00ff4c","rgb"]' => [255, 178, 255],
    'color ["#ff00ff4c","cmyk"]' => 'cmyk(0,30,0,0)',
    'colorComponents ["#ff00ff4c","cmyk"]' => [0, 30, 0, 0],
    'color ["#ff00ff4c","oklch"]' => 'oklch(86.08% 0.1324 326.65)',
    'colorComponents ["#ff00ff4c","oklch"]' => [86.08, 0.1324, 326.65],
];

// Ruled 8 December 2026: device_version returns null where Mobile Detect returns false, and null rather than
// Mobile Detect's "X" (or 0 as a float) for the iOS version of a Mac user agent.
const MOBILE_DETECT_DIFFERENCES = [
    'mobile-detect/6/version-iOS-text' => null,
    'mobile-detect/6/version-iOS-float' => null,
];

it('preserves pinned Color Mixer conversion and adjustment outcomes', function() {
    $cases = json_decode(file_get_contents(__DIR__ . '/../Fixtures/color-mixer-migration.json'), true, 512, JSON_THROW_ON_ERROR);
    expect($cases)->toHaveCount(264);
    $differences = 0;
    foreach ($cases as $case) {
        $actual = Colors::{$case['method']}(...$case['arguments']);
        if (is_array($actual)) { $actual = array_values($actual); }
        $key = $case['method'] . ' ' . json_encode($case['arguments']);
        $expected = $case['expected'];
        if (array_key_exists($key, COLOR_MIXER_DIFFERENCES)) {
            expect($expected, $key)->not->toEqual(COLOR_MIXER_DIFFERENCES[$key]);
            $expected = COLOR_MIXER_DIFFERENCES[$key];
            $differences++;
        }
        expect($actual, $key)->toEqual($expected);
    }
    expect($differences)->toBe(count(COLOR_MIXER_DIFFERENCES));
});

it('replays pinned Verbb plugin results', function() {
    $cases = require __DIR__ . '/../Fixtures/first-party-cases.php';
    $expected = json_decode(file_get_contents(__DIR__ . '/../Fixtures/first-party-expected.json'), true, 512, JSON_THROW_ON_ERROR);
    expect(array_keys($cases))->toBe(array_keys($expected));
    $twig = Craft::$app->getView()->createTwig();
    foreach ($cases as $name => $case) {
        $actual = isset($case['afterCallable']) ? $case['afterCallable']() : $twig->createTemplate($case['after'])->render($case['context']);
        if (str_starts_with($name, 'calendar/google') && str_ends_with($name, '/1')) {
            $actual = str_replace('Australia\\/Melbourne', 'UTC', $actual);
        }
        if (str_starts_with($name, 'calendar/ics')) {
            $actual = json_decode($actual, true, 512, JSON_THROW_ON_ERROR);
            if (str_starts_with($actual, 'data:')) { $actual = base64_decode(explode(',', $actual, 2)[1], true); }
            $actual = str_replace("\r\n ", '', trim($actual));
            $actual = str_replace('DTSTART;VALUE=DATE:', 'DTSTART:', $actual);
            $actual = preg_replace('/DTSTAMP:(\d{8})T000000Z/', 'DTSTAMP:$1', $actual);
        }
        expect($actual, $name)->toBe($expected[$name]);
    }
});

it('replays pinned results for plugins without a Craft 5 release', function() {
    $settings = \verbb\forest\Forest::$plugin->getSettings();
    $previous = $settings->collectionMacros;
    $settings->collectionMacros = ['totalPlus'=>function($extra) { return $this->sum('score')+$extra; }];
    try {
        $factory = require __DIR__ . '/../Fixtures/legacy-replacement-cases.php';
        $expected = json_decode(file_get_contents(__DIR__ . '/../Fixtures/legacy-replacement-expected.json'), true, 512, JSON_THROW_ON_ERROR);
        $cases = $factory(false);
        expect(array_keys($cases))->toBe(array_keys($expected));
        foreach ($cases as $name=>$case) { $this->assertSame($expected[$name], $case(), $name); }
    } finally {
        $settings->collectionMacros = $previous;
    }
});

it('replays pinned results for Craft 5 plugins', function() {
    $cases = (static fn() => require __DIR__ . '/../Fixtures/replacement-cases.php')();
    $expected = json_decode(file_get_contents(__DIR__ . '/../Fixtures/replacement-expected.json'), true, 512, JSON_THROW_ON_ERROR);
    expect(array_keys($cases))->toBe(array_keys($expected));
    $differences = 0;
    foreach ($cases as $name => $case) {
        $pinned = $expected[$name];
        if (array_key_exists($name, MOBILE_DETECT_DIFFERENCES)) {
            $pinned = MOBILE_DETECT_DIFFERENCES[$name];
            $differences++;
        } elseif ($pinned === false && preg_match('#^mobile-detect/\d+/version-#', $name)) {
            $pinned = null;
        } elseif (in_array($name, ['mobile-detect/getVersion', 'mobile-detect/getMobileHeaders'], true) && str_starts_with(\Composer\InstalledVersions::getPrettyVersion('mobiledetect/mobiledetectlib'), '2.')) {
            // The minimum lane runs Mobile Detect 2.8, which sites with Agent are held on. Every detection
            // result matches there, but these two are the library's own data, so they're checked against it.
            $library = new \Detection\MobileDetect(['FOREST_NO_REQUEST' => ''], '');
            $pinned = $name === 'mobile-detect/getVersion' ? $library->getScriptVersion() : $library->getMobileHeaders();
        }
        $this->assertSame($pinned, $case['after'](), $name);
    }
    expect($differences)->toBe(count(MOBILE_DETECT_DIFFERENCES));
});
