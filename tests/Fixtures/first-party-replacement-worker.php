<?php
require dirname(__DIR__) . '/runtime/bootstrap.php';
$app = require CRAFT_VENDOR_PATH . '/craftcms/cms/bootstrap/console.php';
$app->getErrorHandler()->unregister();
$mode = $argv[1] ?? '';
$root = dirname(__DIR__, 2);
$path = $root . '/.cache/verbb-tests/first-party-before.json';
$cases = require __DIR__ . '/first-party-cases.php';
$twig = $app->getView()->getTwig();
$normalise = function($value, $name) {
    // All-day dates are timezone-independent in Forest; the named-zone Google
    // query is an intentional representation change, not a changed calendar date.
    if (str_starts_with($name, 'calendar/google') && str_ends_with($name, '/1')) {
        return str_replace('Australia\\/Melbourne', 'UTC', $value);
    }
    if (!str_starts_with($name, 'calendar/ics')) { return $value; }
    $text = json_decode($value, true, 512, JSON_THROW_ON_ERROR);
    if (str_starts_with($text, 'data:')) { $text = base64_decode(explode(',', $text, 2)[1], true); }
    $text = str_replace("\r\n ", '', trim($text));
    $text = preg_replace('/DTSTART;VALUE=DATE:/', 'DTSTART:', $text);
    $text = preg_replace('/DTSTAMP:(\d{8})T000000Z/', 'DTSTAMP:$1', $text);
    return $text;
};
$results = []; $failures = [];
if ($mode === 'before') {
    foreach (['craft-color-mixer','calendar-links','readability'] as $handle) {
        if (!$app->getPlugins()->isPluginInstalled($handle)) { throw new RuntimeException('Original plugin not installed: ' . $handle); }
    }
}
if ($mode === 'after') {
    $expected = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
    foreach (['color-mixer','calendar-links','readability'] as $name) {
        if ($app->getPlugins()->isPluginInstalled($name === 'color-mixer' ? 'craft-color-mixer' : $name) || \Composer\InstalledVersions::isInstalled('verbb/' . $name)) { throw new RuntimeException('Original plugin still present: ' . $name); }
    }
}
foreach ($cases as $name => $case) {
    try {
        $key = $mode === 'before' ? 'before' : 'after';
        $result = isset($case[$key . 'Callable']) ? $case[$key . 'Callable']() : $twig->createTemplate($case[$key])->render($case['context']);
        $results[$name] = $normalise($result, $name);
        if ($mode === 'before') {
            // Compile migrated expressions before removal to exercise the deployment cache transition.
            if (isset($case['after'])) { $twig->createTemplate($case['after'])->render($case['context']); }
        } elseif ($results[$name] !== $expected[$name]) {
            $failures[$name] = ['expected'=>$expected[$name], 'actual'=>$results[$name]];
        }
    } catch (Throwable $error) { $failures[$name] = get_class($error) . ': ' . $error->getMessage(); }
}
$out = $root . '/.cache/verbb-tests/first-party-' . $mode . '.json';
file_put_contents($out, json_encode($results, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR) . "\n");
file_put_contents($root . '/.cache/verbb-tests/first-party-failures.json', json_encode($failures, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE) . "\n");
if ($failures) { throw new RuntimeException(json_encode($failures, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)); }
echo count($results) . ' ' . $mode . " replacement fixtures passed.\n";
