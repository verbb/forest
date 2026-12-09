<?php

it('keeps catalogue setup bounded and specialist engines lazy in a fresh request', function() {
    $process = proc_open([PHP_BINARY, __DIR__ . '/../Fixtures/performance.php'], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]); $errors = stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]);
    expect(proc_close($process), $errors)->toBe(0);
    $result = json_decode($output, true, 512, JSON_THROW_ON_ERROR);
    file_put_contents(__DIR__ . '/../../.cache/verbb-tests/performance.json', json_encode($result, JSON_PRETTY_PRINT));
    expect($result['definitions'])->toBeGreaterThan(200);
    expect($result['outputLength'])->toBe(6000);
    expect($result['specialistsLoadedByIdleRender'])->toBe([]);
    expect($result['finalPeerCalls'])->toBe($result['initialPeerCalls']);
    expect(max($result['initialPeerCalls']))->toBeLessThanOrEqual(3);
    expect($result['registrationP95Ms'])->toBeLessThanOrEqual(25);
    expect($result['warm1000CallsMs'])->toBeLessThanOrEqual(100);
    expect($result['memoryDeltaBytes'])->toBeLessThanOrEqual(16 * 1024 * 1024);
})->group('perf');

it('bounds repeated media number heading and Tailwind work including cache churn', function() {
    $start = hrtime(true); $memory = memory_get_usage(true);
    for ($index = 0; $index < 1000; $index++) {
        $classes = \verbb\forest\helpers\CssClasses::tailwindMerge('p-2 p-4', 'w-[' . $index . 'px]');
        $media = \verbb\forest\helpers\Media::url('https://youtu.be/dQw4w9WgXcQ?t=' . $index);
        $number = \verbb\forest\helpers\Numbers::compact(1234);
        if ($index % 10 === 0) { $heading = \verbb\forest\helpers\Html::normalizeHeadings('<h2>Top</h2><h4>Detail</h4>', 3); }
    }
    $result = ['elapsedMs' => (hrtime(true) - $start) / 1e6, 'memoryDeltaBytes' => memory_get_usage(true) - $memory];
    file_put_contents(__DIR__ . '/../../.cache/verbb-tests/expansion-performance.json', json_encode($result, JSON_PRETTY_PRINT));
    expect($classes)->toBe('p-4 w-[999px]');
    expect($media['provider'])->toBe('youtube');
    expect($number)->toBe('1.2K');
    expect($heading)->toBe('<h3>Top</h3><h5>Detail</h5>');
    expect($result['elapsedMs'])->toBeLessThan(3000);
    expect($result['memoryDeltaBytes'])->toBeLessThanOrEqual(16 * 1024 * 1024);
})->group('perf');

it('keeps deep, wide and malformed markup bounded in time and memory', function() {
    memory_reset_peak_usage();
    $memory = memory_get_usage();
    $start = hrtime(true);
    // Upstream, each start tag under 500 inline ancestors walked all of them: about 17 s for this input.
    $deep = new \verbb\forest\helpers\HtmlFragment(str_repeat('<b>', 500) . str_repeat('<div></div>', 50000) . str_repeat('</x>', 50000));
    $wide = new \verbb\forest\helpers\HtmlFragment(str_repeat('<p>a', 200000));
    $result = ['elapsedMs' => (hrtime(true) - $start) / 1e6, 'peakDeltaBytes' => memory_get_peak_usage() - $memory];
    file_put_contents(__DIR__ . '/../../.cache/verbb-tests/markup-limits-performance.json', json_encode($result, JSON_PRETTY_PRINT));

    expect($deep->root->getElementsByTagName('div')->length)->toBe(50000);
    expect($wide->root->childNodes->length)->toBe(200000);
    expect($result['elapsedMs'])->toBeLessThan(8000);
    expect($result['peakDeltaBytes'])->toBeLessThanOrEqual(32 * 1024 * 1024);
})->group('perf');
