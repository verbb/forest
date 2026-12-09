<?php

use verbb\forest\helpers\Dates;
use verbb\forest\helpers\Html;
use verbb\forest\helpers\Hyphenation;
use verbb\forest\helpers\Media;
use verbb\forest\helpers\Minification;
use verbb\forest\helpers\Numbers;
use verbb\forest\helpers\Obfuscation;
use verbb\forest\helpers\Phone;
use verbb\forest\helpers\Regex;
use verbb\forest\helpers\Strings;
use verbb\forest\helpers\Svg;
use verbb\forest\helpers\TextAnalysis;
use verbb\forest\helpers\Typography;
use verbb\forest\helpers\Units;
use verbb\forest\helpers\Urls;
use verbb\forest\web\twig\Extension;
use Twig\Error\RuntimeError;
use Twig\Markup;
use yii\web\View as YiiView;

it('renders documented nested collection function filter and qualified forms', function() {
    $twig = Craft::$app->getView()->createTwig();
    $value = ['profile' => ['name' => 'Ada', 'null' => null], 'a.b' => 'literal'];
    $source = '{{ get(data, "profile.name") }}|{{ data|get("profile.name") }}|{{ forest.get(data, "profile.name") }}|{{ get(data, ["a.b"]) }}|{{ get(data, "missing", default="fallback") }}|{{ has(data, "profile.null") ? "exists" : "absent" }}|{{ has_any(data, ["missing", "profile.null"]) ? "any" : "none" }}|{{ set(data, "profile.name", "Grace")|get("profile.name") }}|{{ data|set("profile.name", value="Lin")|get("profile.name") }}';
    expect($twig->createTemplate($source)->render(['data' => $value]))->toBe('Ada|Ada|Ada|literal|fallback|exists|any|Grace|Lin');
    expect($value['profile']['name'])->toBe('Ada');
    expect($twig->createTemplate('{{ get(data, "profile.null", "fallback") is null ? "null" : "wrong" }}')->render(['data' => $value]))->toBe('null');
    expect($twig->getExtension(Extension::class)->getExtensions()->getQualifiedFunction('collect'))->toBeNull();
});

it('preserves qualified collection ownership when a peer claims its function', function() {
    $twig = Craft::$app->getView()->createTwig();
    $twig->addFunction(new \Twig\TwigFunction('get', fn(...$arguments) => 'peer'));
    expect($twig->createTemplate('{{ get(data, "name") }}|{{ forest.get(data, "name") }}')->render(['data' => ['name' => 'forest']]))->toBe('peer|forest');
});

it('supplies contextual collection errors and consumes has_any input once', function() {
    $twig = Craft::$app->getView()->createTwig();
    $calls = 0;
    $input = (function() use (&$calls) { $calls++; yield 'first' => null; })();
    expect($twig->createTemplate('{{ has_any(data, ["missing", "first"]) ? "yes" : "no" }}')->render(['data' => $input]))->toBe('yes');
    expect($calls)->toBe(1);
    expect(fn() => $twig->createTemplate('{{ set(data, "parent.child", 2) }}')->render(['data' => ['parent' => false]]))->toThrow(RuntimeError::class, "Forest set: parameter 'path'");
    expect(fn() => $twig->createTemplate('{{ get(data, path=null) }}')->render(['data' => []]))->toThrow(RuntimeError::class, "Forest get: parameter 'path'");
    expect($twig->createTemplate('{{ collect(data).except("parent.child").all()|json_encode }}')->render(['data' => ['parent' => ['child' => 1, 'kept' => 2]]]))->toContain('kept');
});

it('finds the first strict matching neighbour and handles boundaries', function() {
    $twig = Craft::$app->getView()->createTwig();
    expect($twig->createTemplate('{{ previous_item(values, 1) }}|{{ next_item(values, 1) }}|{{ forest.next_item(values, 1) }}')->render(['values' => ['first' => '1', 'second' => 1, 'third' => 'after', 'fourth' => 1]]))->toBe('1|after|after');
    expect(\verbb\forest\helpers\Collections::previousItem([1, 2], 1))->toBeNull();
    expect(\verbb\forest\helpers\Collections::nextItem([1, 2], 2))->toBeNull();
    expect(\verbb\forest\helpers\Collections::nextItem([1, 2], '1'))->toBeNull();
});

it('evaluates derived selectors once and preserves left keys and strict identities', function() {
    $twig = Craft::$app->getView()->createTwig();
    $calls = [];
    $selector = function($value, $key) use (&$calls) { $calls[] = $key; return $value['id']; };
    $left = ['a' => ['id' => 1], 'b' => ['id' => '1'], 'c' => ['id' => 2]];
    $right = ['r' => ['id' => 1]];
    expect(\verbb\forest\helpers\Collections::differenceBy($twig, false, $left, $right, $selector))->toBe(['b' => ['id' => '1'], 'c' => ['id' => 2]]);
    expect($calls)->toBe(['r', 'a', 'b', 'c']);
    expect($twig->createTemplate('{{ difference_by(left, right, "id")|keys|join(",") }}|{{ forest.difference_by(left, right, "id")|keys|join(",") }}')->render(['left' => $left, 'right' => $right]))->toBe('b,c|b,c');
    $same = new stdClass(); $distinct = new stdClass();
    expect(\verbb\forest\helpers\Collections::symmetricDifference([1, '1', $same, 1], [1, $distinct]))->toBe(['1', $same, $distinct]);
    expect($twig->createTemplate('{{ symmetric_difference([1, 2, 2], [2, 3])|join(",") }}')->render())->toBe('1,3');
});

it('unzips ragged rows and compacts only null and empty strings', function() {
    $twig = Craft::$app->getView()->createTwig();
    expect(\verbb\forest\helpers\Collections::unzip([['a', 1], ['b'], []]))->toBe([['a', 'b', null], [1, null, null]]);
    expect(\verbb\forest\helpers\Collections::unzip([]))->toBe([]);
    expect(\verbb\forest\helpers\Collections::compact(['n' => null, 'e' => '', 'f' => false, 'i' => 0, 's' => '0', 'w' => ' ']))->toBe(['f' => false, 'i' => 0, 's' => '0', 'w' => ' ']);
    expect($twig->createTemplate('{{ unzip([["a", 1], ["b", 2]])|first|join(",") }}|{{ values|compact|keys|join(",") }}|{{ forest.compact(values)|keys|join(",") }}')->render(['values' => ['a' => null, 'b' => '', 'c' => 0]]))->toBe('a,b|c|c');
});

it('sorts with named types', function() {
    $twig = Craft::$app->getView()->createTwig();
    expect($twig->createTemplate('{{ ["a10", "a2"]|sort_values("sort", "natural")|join(",") }}|{{ ["10", "9"]|sort_values("sort", "numeric")|join(",") }}')->render())->toBe('a2,a10|9,10');
    expect(fn() => $twig->createTemplate('{{ [1]|sort_values("sort", 2) }}')->render())->toThrow(RuntimeError::class, "parameter 'type'");
});

it('removes the no-name macro form and list and map tests', function() {
    $twig = Craft::$app->getView()->createTwig();
    expect(fn() => $twig->createTemplate('{{ collection_macro([1]) }}')->render())->toThrow(\Twig\Error\SyntaxError::class);
    expect(fn() => $twig->createTemplate('{{ [] is list }}')->render())->toThrow(\Twig\Error\SyntaxError::class);
    expect(fn() => $twig->createTemplate('{{ [] is map }}')->render())->toThrow(\Twig\Error\SyntaxError::class);
});

it('sorts values keys computed object keys and archetypes with stable ties', function() {
    $twig = Craft::$app->getView()->createTwig();
    $values = ['a' => ['rank' => 2], 'b' => ['rank' => 1], 'c' => ['rank' => 2]];
    expect(array_keys(\verbb\forest\helpers\Collections::sortValues($twig, false, $values, selector: 'rank')))->toBe(['b', 'a', 'c']);
    expect(\verbb\forest\helpers\Collections::sortValues($twig, false, ['b' => 1, 'a' => 2], 'ksort'))->toBe(['a' => 2, 'b' => 1]);
    expect(\verbb\forest\helpers\Collections::sortValues($twig, false, ['ten' => 'item10', 'two' => 'Item2'], 'natcasesort'))->toBe(['two' => 'Item2', 'ten' => 'item10']);
    expect(\verbb\forest\helpers\Collections::sortValues($twig, false, ['later', 'first', 'unknown'], 'custom', order: ['first']))->toBe([1 => 'first', 0 => 'later', 2 => 'unknown']);
    $count = 0;
    \verbb\forest\helpers\Collections::sortValues($twig, false, $values, selector: function($v) use (&$count) { $count++; return $v['rank']; });
    expect($count)->toBe(3);
    expect($twig->createTemplate("{{ ([{a: 3}, {a: 1}]|sort_values(selector: v => v.a * 2)|first).a }}")->render())->toBe('1');
});

it('runs configured collection macros without globally modifying native collections', function() {
    $settings = \verbb\forest\Forest::$plugin->getSettings();
    $old = $settings->collectionMacros;
    try {
        $settings->collectionMacros = ['doubled' => function() { return $this->map(fn($v) => $v * 2); }, 'plus' => static fn($collection, $amount) => $collection->map(fn($v) => $v + $amount)];
        expect(\verbb\forest\helpers\Collections::macro([1, 2], 'doubled')->all())->toBe([2, 4]);
        expect(\verbb\forest\helpers\Collections::macro([1, 2], 'plus', [3])->all())->toBe([4, 5]);
        expect(\Illuminate\Support\Collection::hasMacro('doubled'))->toBeFalse();
        expect(fn() => \verbb\forest\helpers\Collections::macro([], 'missing'))->toThrow(InvalidArgumentException::class);
    } finally { $settings->collectionMacros = $old; }
});

it('finds neighbouring elements loaded by a separate query', function() {
    $entries = array_map(fn(int $id) => new \craft\elements\Entry(['id' => $id, 'siteId' => 1, 'title' => "Entry {$id}"]), [1, 2, 3]);
    $page = new \craft\elements\Entry(['id' => 2, 'siteId' => 1, 'title' => 'Entry 2']);
    expect(\verbb\forest\helpers\Collections::nextItem($entries, $page)->title)->toBe('Entry 3');
    expect(\verbb\forest\helpers\Collections::previousItem($entries, $page)->title)->toBe('Entry 1');
    expect(\verbb\forest\helpers\Collections::nextItem($entries, new \craft\elements\Entry(['id' => 2, 'siteId' => 2])))->toBeNull();
    expect(\verbb\forest\helpers\Collections::nextItem(['a', 'b'], 'a'))->toBe('b');
});

it('matches numeric keys listed as strings when sorting by custom keys', function() {
    $twig = Craft::$app->getView()->createTwig();

    expect($twig->createTemplate("{{ {'1': 'a', '2': 'b'}|sort_values('customKeys', order=['2', '1'])|json_encode|raw }}")->render())->toBe('{"2":"b","1":"a"}');
    expect($twig->createTemplate("{{ ['a', 'b', 'c']|sort_values('customKeys', order=['2', '0', '1'])|json_encode|raw }}")->render())->toBe('{"2":"c","0":"a","1":"b"}');
    expect($twig->createTemplate("{{ {'1': 'a', '2': 'b'}|sort_values('customKeys', order=[2, 1])|json_encode|raw }}")->render())->toBe('{"2":"b","1":"a"}');
});
