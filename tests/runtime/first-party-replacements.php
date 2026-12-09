<?php
// Deliberately opt-in: operates only inside the normal owned, disposable Forest test application.
$root = dirname(__DIR__, 2);
$config = json_decode(file_get_contents(__DIR__ . '/suite.json'), true, 512, JSON_THROW_ON_ERROR);
if (getenv('IS_DDEV_PROJECT') !== 'true' || getenv('DDEV_SITENAME') !== $config['project']) { throw new RuntimeException('Owned Forest test runtime required.'); }
$owner = json_decode(file_get_contents($root . '/.cache/verbb-tests/owner.json'), true, 512, JSON_THROW_ON_ERROR);
if (($owner['source'] ?? null) !== realpath($root) || ($owner['project'] ?? null) !== $config['project']) { throw new RuntimeException('Runtime ownership mismatch.'); }
foreach (['.cache', '.cache/verbb-tests', '.cache/verbb-tests/app'] as $relative) {
    if (is_link($root . '/' . $relative)) { throw new RuntimeException('Refusing symlinked runtime.'); }
}
$app = $root . '/.cache/verbb-tests/app';
$manifestPath = $app . '/composer.json';
$original = file_get_contents($manifestPath);
$manifest = json_decode($original, true, 512, JSON_THROW_ON_ERROR);
$names = ['color-mixer','calendar-links','readability'];
$handles = ['craft-color-mixer','calendar-links','readability'];
$hashes = [];
foreach ($names as $name) {
    $path = $root . '/.cache/first-party-sources/' . $name;
    if (!is_file($path . '/composer.json') || is_link($path)) { throw new RuntimeException('Provide a pinned original-plugin snapshot at ' . $path); }
    $package = json_decode(file_get_contents($path . '/composer.json'), true, 512, JSON_THROW_ON_ERROR);
    if ($package['name'] !== 'verbb/' . $name) { throw new RuntimeException('Unexpected source package.'); }
    $manifest['repositories'][] = ['type'=>'path', 'url'=>$path, 'options'=>['symlink'=>true]];
    $manifest['require'][$package['name']] = $package['version'];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS)) as $file) {
        if ($file->isFile()) { $hashes[$name . '/' . substr($file->getPathname(), strlen($path)+1)] = hash_file('sha256', $file->getPathname()); }
    }
}
$run = function(array $command, ?string $cwd = null) use ($root): void {
    $process = proc_open($command, [STDIN, STDOUT, STDERR], $pipes, $cwd ?? $root);
    if (!is_resource($process) || proc_close($process) !== 0) { throw new RuntimeException('Failed: ' . implode(' ', $command)); }
};
file_put_contents($manifestPath, json_encode($manifest, JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES) . "\n");
$run(['composer','update','verbb/color-mixer','verbb/calendar-links','verbb/readability','--with-dependencies','--no-interaction','--no-progress'], $app);
foreach ($handles as $name) { $run(['php','tests/runtime/craft.php','plugin/install',$name,'--interactive=0']); }
$run(['php','tests/Fixtures/first-party-replacement-worker.php','before']);
foreach ($handles as $name) { $run(['php','tests/runtime/craft.php','plugin/uninstall',$name,'--interactive=0']); }
file_put_contents($manifestPath, $original);
$run(['composer','update','verbb/color-mixer','verbb/calendar-links','verbb/readability','--no-interaction','--no-progress'], $app);
$run(['php','tests/runtime/craft.php','clear-caches/compiled-templates','--interactive=0']);
$run(['php','tests/Fixtures/first-party-replacement-worker.php','after']);
file_put_contents($root . '/.cache/verbb-tests/first-party-source-hashes.json', json_encode($hashes, JSON_PRETTY_PRINT) . "\n");
