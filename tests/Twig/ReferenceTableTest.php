<?php

use Tests\Support\Examples;

it('lists every name and form in the published reference', function() {
    $table = file_get_contents(__DIR__ . '/../../docs/reference/functions-filters-and-tests.md');
    preg_match_all('/^\\| `(\\w+)` \\| ([^|]+) \\|/m', $table, $rows);
    $published = array_combine($rows[1], $rows[2]);
    $actual = [];
    foreach (Examples::definitions() as $definition) { $actual[$definition->name][] = ucfirst($definition->type); }
    expect(array_keys($published))->toEqualCanonicalizing(array_keys($actual));
    foreach ($actual as $name => $forms) { expect($published[$name], $name)->toBe(implode(', ', $forms)); }
});

it('names only real operations on the other plugins page', function() {
    $page = file_get_contents(__DIR__ . '/../../docs/get-started/other-plugins.md');
    $names = array_column(array_map(fn($definition) => ['name' => $definition->name], Examples::definitions()), 'name');
    preg_match_all('/`([a-z]+_[a-z0-9_]+)`/', $page, $matches);
    expect(array_values(array_diff(array_unique($matches[1]), $names)))->toBe([]);
});
