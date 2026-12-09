<?php

it('exposes the installed plugin through the existing Twig variable', function() {
    expect(Craft::$app->getView()->renderString('{{ craft.forest.getPlugin().handle }}'))->toBe('forest');
});

it('keeps the Twig toolkit out of control panel navigation and settings', function() {
    $plugin = \verbb\forest\Forest::$plugin;
    expect($plugin->hasCpSection)->toBeFalse();
    expect($plugin->hasCpSettings)->toBeFalse();
    expect($plugin->hasReadOnlyCpSettings)->toBeFalse();
    expect($plugin->has('vite'))->toBeFalse();
});

it('does not expose a Forest control panel page', function(string $path) {
    $process = proc_open([PHP_BINARY, __DIR__ . '/../Fixtures/cp-request.php', $path], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    fclose($pipes[0]);
    $html = stream_get_contents($pipes[1]);
    $errors = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $status = proc_close($process);
    if ($status !== 0) {
        throw new RuntimeException($errors . strip_tags($html));
    }
    expect($status)->toBe(0);
    expect(trim($html))->toBe('404');
})->with(['forest', 'forest/settings', 'settings/plugins/forest']);


it('renders the Forest proxy in a normal site request', function() {
    $process = proc_open([PHP_BINARY, __DIR__ . '/../Fixtures/site-request.php'], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    fclose($pipes[0]);
    $html = stream_get_contents($pipes[1]); $errors = stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]);
    $status = proc_close($process);
    if ($status !== 0) { throw new RuntimeException($errors . strip_tags($html)); }
    expect(trim($html))->toBe('forest|forest');
});
