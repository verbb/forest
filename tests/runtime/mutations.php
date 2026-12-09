<?php
// Deliberately small, reviewable mutation set. Production files are never edited.
$root = dirname(__DIR__, 2);
$directory = $root . '/.cache/forest-mutations';
if (!is_dir($directory)) { mkdir($directory, 0775, true); }
$cases = [
    'strict-equality' => ['src/helpers/Collections.php', 'in_array($selected, $keys, true)', 'in_array($selected, $keys, false)', 'tests/Utilities/CollectionsTest.php'],
    'compact-zero' => ['src/helpers/Collections.php', "$" . "value !== null && $" . "value !== ''", '!empty($value)', 'tests/Utilities/CollectionsTest.php'],
    'null-is-present' => ['src/helpers/Path.php', 'array_key_exists($segment, $value)', 'isset($value[$segment])', 'tests/Utilities/ValuesTest.php'],
    'paragraph-escaping' => ['src/helpers/Html.php', 'CraftHtml::encode($block)', '$block', 'tests/Utilities/HtmlTest.php'],
    'calendar-end-boundary' => ['src/helpers/Urls.php', '$end < $start', 'false', 'tests/Utilities/CalendarTest.php'],
    'sort-sandbox' => ['src/helpers/Collections.php', '$isSandboxed && !in_array($operation', 'false && !in_array($operation', 'tests/Twig/SortingSandboxTest.php'],
    'source-sandbox' => ['src/helpers/Path.php', '$isSandboxed ? $environment?->getExtension(SandboxExtension::class)->getSecurityPolicy() : null', 'null', 'tests/Twig/SandboxSourceTest.php'],
    'base32-validation' => ['src/helpers/Formats.php', '!Encodings::isBase32($text)', 'false', 'tests/Utilities/FormatsTest.php'],
    'ics-date-type' => ['src/helpers/CalendarIcs.php', "'DTSTART;VALUE=DATE:'", "'DTSTART:'", 'tests/Utilities/CalendarTest.php'],
];
// Establish that the same focused tests pass before evaluating mutants.
$baseline = [PHP_BINARY, $root . '/tests/runtime/pest.php', '--configuration=' . $root . '/phpunit.craft.xml'];
foreach (array_unique(array_column($cases, 3)) as $test) { $baseline[] = $root . '/' . $test; }
$process = proc_open($baseline, [0 => ['pipe', 'r'], 1 => ['file', $directory . '/baseline.log', 'w'], 2 => ['file', $directory . '/baseline.log', 'a']], $pipes, $root);
fclose($pipes[0]);
if (proc_close($process) !== 0) { throw new RuntimeException('Mutation baseline must pass first.'); }
$results = [];
foreach ($cases as $name => [$file, $from, $to, $test]) {
    $source = file_get_contents($root . '/' . $file);
    if (substr_count($source, $from) !== 1) { throw new RuntimeException('Mutation anchor is not unique: ' . $name); }
    $path = $directory . '/' . $name . '.php';
    file_put_contents($path, str_replace($from, $to, $source));
    $command = [PHP_BINARY, $root . '/tests/runtime/pest.php', '--configuration=' . $root . '/phpunit.craft.xml', '--bootstrap=' . __DIR__ . '/mutation-bootstrap.php', $root . '/' . $test];
    $log = $directory . '/' . $name . '.log';
    $environment = getenv(); $environment['FOREST_MUTANT'] = $path;
    $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['file', $log, 'w'], 2 => ['file', $log, 'a']], $pipes, $root, $environment);
    fclose($pipes[0]); $code = proc_close($process); $output = file_get_contents($log);
    $killed = $code === 1 && str_contains($output, 'FAILURES!') && str_contains($output, 'Assertions:');
    $results[$name] = ['source' => $file, 'test' => $test, 'exitCode' => $code, 'killedByAssertion' => $killed, 'mutantSha256' => hash_file('sha256', $path)];
    echo $name . ': ' . ($killed ? 'killed' : 'CHECK LOG') . PHP_EOL;
}
file_put_contents($directory . '/results.json', json_encode($results, JSON_PRETTY_PRINT));
exit(count(array_filter($results, fn($row) => !$row['killedByAssertion'])) ? 1 : 0);
