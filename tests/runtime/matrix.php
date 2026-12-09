<?php

declare(strict_types=1);

// Produce a verification snapshot; the canonical checkout and product constraints stay intact.
$root = dirname(__DIR__, 2);
$presets = json_decode(file_get_contents($root . '/tests/compatibility/presets.json'), true, 512, JSON_THROW_ON_ERROR);
$lane = $argv[1] ?? '';
$preset = $presets[$lane] ?? throw new RuntimeException('Choose minimum or current.');
if (getenv('IS_DDEV_PROJECT') !== 'true' || getenv('DDEV_SITENAME') !== 'forest-craft5-tests') {
    throw new RuntimeException('Prepare compatibility snapshots from the canonical Forest test project.');
}
$target = $root . '/.cache/forest-matrix/' . $lane;
foreach (['.cache', '.cache/forest-matrix', '.cache/forest-matrix/' . $lane] as $relative) {
    if (is_link($root . '/' . $relative)) {
        throw new RuntimeException('Refusing symlinked snapshot directory.');
    }
}
$owner = ['source' => realpath($root), 'project' => $preset['project'], 'lane' => $lane];
$ownerPath = $target . '/snapshot-owner.json';
if (is_dir($target) && (!is_file($ownerPath) || json_decode(file_get_contents($ownerPath), true) !== $owner)) {
    throw new RuntimeException('Snapshot ownership mismatch.');
}
if (!is_dir($target)) {
    mkdir($target, 0775, true);
}
file_put_contents($ownerPath, json_encode($owner, JSON_PRETTY_PRINT) . "\n");
// Use the checkout's distributable working-tree inventory, including untracked source.
// Generated DDEV files, local overrides, credentials, vendors and caches stay excluded.
$process = proc_open(['git', 'ls-files', '-z', '--cached', '--others', '--exclude-standard'], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $root);
fclose($pipes[0]);
$listing = stream_get_contents($pipes[1]);
$errors = stream_get_contents($pipes[2]);
fclose($pipes[1]);
fclose($pipes[2]);
if (proc_close($process) !== 0) {
    throw new RuntimeException('Cannot enumerate the canonical checkout: ' . $errors);
}
$sourceFiles = array_values(array_unique(array_filter(explode("\0", $listing))));
if (!$sourceFiles) {
    throw new RuntimeException('Refusing an empty source snapshot.');
}
$validatePath = static function(string $base, string $name): void {
    if (str_contains($name, '..') || str_starts_with($name, '/')) {
        throw new RuntimeException('Invalid snapshot path.');
    }
    foreach (explode('/', $name) as $part) {
        $base .= '/' . $part;
        if (is_link($base)) {
            throw new RuntimeException('Refusing a symlink in snapshot source/destination.');
        }
    }
};
// Remove only files from our previous source inventory, so deleted source cannot survive a refresh.
$previous = is_file($target . '/snapshot.json') ? json_decode(file_get_contents($target . '/snapshot.json'), true) : [];
foreach (array_keys($previous['sourceHashes'] ?? []) as $name) {
    $validatePath($target, $name);
    if (is_file($target . '/' . $name)) {
        unlink($target . '/' . $name);
    }
}
$hashes = [];
foreach ($sourceFiles as $name) {
    $validatePath($root, $name);
    $validatePath($target, $name);
    if (!is_file($root . '/' . $name)) {
        continue;
    }
    if (!is_dir(dirname($target . '/' . $name))) {
        mkdir(dirname($target . '/' . $name), 0775, true);
    }
    copy($root . '/' . $name, $target . '/' . $name);
    chmod($target . '/' . $name, fileperms($root . '/' . $name) & 0777);
    $hashes[$name] = hash_file('sha256', $root . '/' . $name);
}
$manifest = json_decode(file_get_contents($target . '/composer.json'), true, 512, JSON_THROW_ON_ERROR);
$originalRequirements = $manifest['require'];
$manifest['require-dev']['craftcms/cms'] = $preset['craft'];
$manifest['require-dev']['twig/twig'] = $preset['twig'];
foreach ($preset['packages'] ?? [] as $package => $version) {
    $manifest['require-dev'][$package] = $version;
}
if (isset($preset['auditIgnore'])) {
    $manifest['config']['audit']['ignore'] = $preset['auditIgnore'];
}
file_put_contents($target . '/composer.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
$config = file_get_contents($target . '/.ddev/config.yaml');
$config = preg_replace('/^name: .*$/m', 'name: ' . $preset['project'], $config);
$config = preg_replace('/^php_version: .*$/m', 'php_version: "' . $preset['php'] . '"', $config);
file_put_contents($target . '/.ddev/config.yaml', $config);
$suite = json_decode(file_get_contents($target . '/tests/runtime/suite.json'), true);
$suite['project'] = $preset['project'];
file_put_contents($target . '/tests/runtime/suite.json', json_encode($suite, JSON_PRETTY_PRINT) . "\n");
$laneLock = $root . '/tests/compatibility/' . $lane . '.lock';
$targetLock = $target . '/tests/runtime/composer.lock';
if (is_file($laneLock)) {
    copy($laneLock, $targetLock);
} elseif (is_file($targetLock)) {
    unlink($targetLock);
}
$allowedChanges = ['composer.json', '.ddev/config.yaml', 'tests/runtime/suite.json', 'tests/runtime/composer.lock'];
foreach ($hashes as $name => $hash) {
    if (!in_array($name, $allowedChanges, true) && hash_file('sha256', $target . '/' . $name) !== $hash) {
        throw new RuntimeException('Unexpected snapshot difference: ' . $name);
    }
}
if ($manifest['require'] !== $originalRequirements) {
    throw new RuntimeException('Product requirements must remain unchanged.');
}
file_put_contents($target . '/snapshot.json', json_encode(['lane' => $lane, 'preset' => $preset, 'sourceHashes' => $hashes, 'allowedChanges' => $allowedChanges], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
echo 'Verified ' . count($hashes) . ' source files for ' . $lane . ".\n";
