<?php
// Opt-in actual installation/removal checks inside Forest's owned disposable app only.
$root = dirname(__DIR__, 2);
$config = json_decode(file_get_contents(__DIR__ . '/suite.json'), true, 512, JSON_THROW_ON_ERROR);
$owner = json_decode(file_get_contents($root . '/.cache/verbb-tests/owner.json'), true, 512, JSON_THROW_ON_ERROR);
if (getenv('IS_DDEV_PROJECT') !== 'true' || getenv('DDEV_SITENAME') !== $config['project'] || ($owner['source'] ?? null) !== realpath($root) || ($owner['project'] ?? null) !== $config['project']) {
    throw new RuntimeException('Owned Forest test runtime required.');
}
foreach (['.cache', '.cache/verbb-tests', '.cache/verbb-tests/app', '.cache/replacement-sources'] as $relative) {
    if (is_link($root . '/' . $relative)) { throw new RuntimeException('Refusing symlinked runtime.'); }
}
$app = $root . '/.cache/verbb-tests/app';
$manifestPath = $app . '/composer.json';
$backup = $root . '/.cache/verbb-tests/replacement-composer.json';
$targets = json_decode(file_get_contents($root . '/tests/Fixtures/replacement-targets.json'), true, 512, JSON_THROW_ON_ERROR);
$run = function(array $command, ?string $cwd = null) use ($root): void {
    $process = proc_open($command, [STDIN, STDOUT, STDERR], $pipes, $cwd ?? $root);
    if (!is_resource($process) || proc_close($process) !== 0) { throw new RuntimeException('Failed: ' . implode(' ', $command)); }
};
$phase = $argv[1] ?? '';
if ($phase === 'install') {
    if (is_file($backup)) { throw new RuntimeException('Existing baseline backup; finish removal before reinstalling.'); }
    $original = file_get_contents($manifestPath);
    $manifest = json_decode($original, true, 512, JSON_THROW_ON_ERROR);
    $hashes = [];
    foreach ($targets as $target) {
        $path = $root . '/.cache/replacement-sources/' . $target['source'];
        if (is_link($path) || !is_file($path . '/composer.json')) { throw new RuntimeException('Pinned source missing: ' . $path); }
        $package = json_decode(file_get_contents($path . '/composer.json'), true, 512, JSON_THROW_ON_ERROR);
        if ($package['name'] !== $target['package']) { throw new RuntimeException('Unexpected package.'); }
        $manifest['repositories'][] = ['type'=>'path', 'url'=>$path, 'options'=>['symlink'=>true, 'versions'=>[$package['name']=>$target['version']]]];
        $manifest['require'][$package['name']] = $target['version'];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->isFile()) { $hashes[$target['source'] . '/' . substr($file->getPathname(), strlen($path)+1)] = hash_file('sha256', $file->getPathname()); }
        }
    }
    file_put_contents($backup, $original);
    file_put_contents($manifestPath, json_encode($manifest, JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES) . "\n");
    file_put_contents($root . '/.cache/verbb-tests/replacement-source-hashes.json', json_encode($hashes, JSON_PRETTY_PRINT) . "\n");
    $run(['composer','update',...array_column($targets, 'package'),'--with-dependencies','--no-interaction','--no-progress'], $app);
    foreach ($targets as $target) { $run(['php','tests/runtime/craft.php','plugin/install',$target['handle'],'--interactive=0']); }
} elseif ($phase === 'remove') {
    if (!is_file($backup)) { throw new RuntimeException('Missing baseline manifest.'); }
    foreach (array_reverse($targets) as $target) { $run(['php','tests/runtime/craft.php','plugin/uninstall',$target['handle'],'--interactive=0']); }
    file_put_contents($manifestPath, file_get_contents($backup));
    $run(['composer','update',...array_column($targets, 'package'),'--no-interaction','--no-progress'], $app);
    $run(['php','tests/runtime/craft.php','clear-caches/compiled-templates','--interactive=0']);
    unlink($backup);
} else {
    throw new InvalidArgumentException('Use install or remove. Workers run separately so failed comparisons can be inspected before removal.');
}
