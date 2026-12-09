<?php

use verbb\forest\helpers\CssClasses;
use verbb\forest\helpers\Device;
use verbb\forest\helpers\Minification;
use verbb\forest\helpers\Profanity;

function forestWorkloadProcess(string $fixture, array $arguments = []): array
{
    $process = proc_open([PHP_BINARY, __DIR__ . '/../Fixtures/' . $fixture . '.php', ...$arguments], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    fclose($pipes[0]); $output = stream_get_contents($pipes[1]); $errors = stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]);
    expect(proc_close($process), $errors)->toBe(0);
    return json_decode($output, true, 512, JSON_THROW_ON_ERROR);
}

it('bounds representative workloads scaling and fresh process peak memory', function() {
    $results = [];
    foreach (['html', 'svg', 'xml', 'csv', 'collections', 'inline-css', 'markdown', 'hyphenation', 'dates', 'regional-dates'] as $kind) {
        foreach (in_array($kind, ['csv', 'collections']) ? [100, 1000, 10000] : [100, 1000] as $size) {
            $results[$kind][$size] = forestWorkloadProcess('workload', [$kind, (string)$size]);
        }
    }
    foreach (['unicode' => 100000, 'uri' => 1000, 'color' => 1000] as $kind => $size) { $results[$kind][$size] = forestWorkloadProcess('workload', [$kind, (string)$size]); }
    file_put_contents(__DIR__ . '/../../.cache/verbb-tests/workloads.json', json_encode($results, JSON_PRETTY_PRINT));
    foreach ($results as $kind => $sizes) {
        $previous = null;
        foreach ($sizes as $size => $result) {
            expect($result['valid'], $kind)->toBeTrue();
            expect($result['elapsedMs'], $kind . ':' . $size)->toBeLessThanOrEqual($size > 1000 ? 5000 : 3000);
            expect($result['peakDeltaBytes'], $kind)->toBeLessThanOrEqual(128 * 1024 * 1024);
            // Scaling measures computation, excluding time descheduled on a shared runner.
            // Keep the separate elapsed-time and fresh-process memory budgets above.
            expect($result['cpuMs'])->toBeGreaterThan(0);
            if ($previous !== null) { expect($result['cpuMs'] / max(10, $previous['cpuMs']))->toBeLessThanOrEqual(30, $kind . ' CPU scaling'); }
            $previous = $result;
        }
    }
})->group('perf');

it('releases environments and stays bounded during repeated rendering', function() {
    $result = forestWorkloadProcess('soak');
    file_put_contents(__DIR__ . '/../../.cache/verbb-tests/soak.json', json_encode($result, JSON_PRETTY_PRINT));
    expect($result['stableOutput'])->toBeTrue();
    expect($result['pageGrowthBytes'])->toBeLessThanOrEqual(8 * 1024 * 1024);
    expect($result['environmentGrowthBytes'])->toBeLessThanOrEqual(16 * 1024 * 1024);
    expect($result['liveEnvironments'])->toBe(0);
    expect($result['addedP95Ms'])->toBeLessThan(10);
})->group('perf');

it('loads every bundled hyphenation dictionary and isolates repeated options within bounded memory', function() {
    $result = forestWorkloadProcess('hyphenation-workload');
    file_put_contents(__DIR__ . '/../../.cache/verbb-tests/hyphenation-workload.json', json_encode($result, JSON_PRETTY_PRINT));
    expect($result['languages'])->toBeGreaterThanOrEqual(75);
    expect($result['valid'])->toBeTrue();
    expect($result['stable'])->toBeTrue();
    expect($result['coldMs'])->toBeLessThan(15000);
    expect($result['warmMs'])->toBeLessThan(3000);
    expect($result['retainedGrowthBytes'])->toBeLessThanOrEqual(8 * 1024 * 1024);
    expect($result['peakDeltaBytes'])->toBeLessThanOrEqual(128 * 1024 * 1024);
})->group('perf');

it('evaluates every regional calendar at supported year bounds within bounded memory', function() {
    $result = forestWorkloadProcess('regional-calendar-workload');
    file_put_contents(__DIR__ . '/../../.cache/verbb-tests/regional-calendar-workload.json', json_encode($result, JSON_PRETTY_PRINT));
    expect($result['regions'])->toBeGreaterThanOrEqual(358);
    expect($result['valid'])->toBeTrue(); expect($result['stable'])->toBeTrue();
    expect($result['coldMs'])->toBeLessThan(10000); expect($result['warmMs'])->toBeLessThan(3000);
    expect($result['retainedGrowthBytes'])->toBeLessThanOrEqual(8 * 1024 * 1024);
    expect($result['peakDeltaBytes'])->toBeLessThanOrEqual(128 * 1024 * 1024);
})->group('perf');

it('keeps minification, device and word engines lazy and bounds varied-input and dictionary workloads', function() {
    $process=proc_open([PHP_BINARY,__DIR__.'/../Fixtures/selected-engines-workload.php'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
    fclose($pipes[0]);$output=stream_get_contents($pipes[1]);$errors=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
    if(proc_close($process)!==0){throw new RuntimeException($errors.$output);}
    $report=json_decode($output,true,512,JSON_THROW_ON_ERROR);
    expect($report['loadedAtRegistration'])->toBe([]);
    expect($report['retainedBytes'])->toBeLessThan(8*1024*1024);
    expect($report['repeatSeconds'])->toBeLessThan(15);
    expect($report['dictionarySeconds'])->toBeLessThan(15);
    expect($report['htmlSeconds'])->toBeLessThan(10);
    expect($report['htmlOutputBytes'])->toBeGreaterThan(0);
    file_put_contents(dirname(__DIR__,2).'/.cache/verbb-tests/selected-engines-workload.json',json_encode($report,JSON_PRETTY_PRINT));
});
