<?php

use verbb\forest\errors\InvalidExtensionException;
use verbb\forest\helpers\Html;
use verbb\forest\helpers\Obfuscation;
use verbb\forest\helpers\Regex;
use verbb\forest\helpers\Svg;
use verbb\forest\helpers\Typography;
use verbb\forest\helpers\Urls;
use verbb\forest\models\Settings;
use Twig\Environment;
use Twig\Error\RuntimeError;
use Twig\Error\SyntaxError;

it('shares positional named and default arguments through all callable forms', function() {
    $callable = fn(string $value = 'default', string $tailText = '!') => $value . $tailText;
    $environment = projectEnvironment(['functions' => ['project_join' => $callable], 'filters' => ['project_join' => $callable], 'tests' => ['project_equal' => fn($value, $other = 'yes') => $value === $other]]);
    expect($environment->createTemplate('{{ project_join(tail_text="?") }}|{{ forest.project_join(tail_text="?") }}|{{ "value"|project_join(tail_text=".") }}|{{ "yes" is project_equal ? "yes" : "no" }}')->render())->toBe('default?|default?|value.|yes');
    expect(fn() => $environment->createTemplate('{{ project_join(unknown="x") }}')->render())->toThrow(SyntaxError::class, 'Unknown argument "unknown"');
    expect(fn() => $environment->createTemplate('{{ forest.project_join(unknown="x") }}')->render())->toThrow(RuntimeError::class, "unknown parameter 'unknown'");
    expect(fn() => $environment->createTemplate('{{ forest.missing() }}')->render())->toThrow(RuntimeError::class, 'no qualified function');
});

it('injects its own environment and only the actual current context', function() {
    $environment = projectEnvironment(['functions' => [
        'project_environment' => ['callable' => fn(Environment $env) => $env->getCharset(), 'options' => ['needs_environment' => true]],
        'project_context' => ['callable' => fn(Environment $env, array $context, $key) => $context[$key], 'options' => ['needs_environment' => true, 'needs_context' => true]],
    ], 'filters' => ['project_context' => ['callable' => fn(array $context, $value) => $context['prefix'] . $value, 'options' => ['needs_context' => true]]]]);
    expect($environment->createTemplate('{{ project_environment() }}|{{ forest.project_environment() }}|{{ project_context("prefix") }}|{{ "value"|project_context }}')->render(['prefix' => 'actual:']))->toBe('UTF-8|UTF-8|actual:|actual:value');
    expect(fn() => $environment->createTemplate('{{ forest.project_context("prefix") }}')->render())->toThrow(RuntimeError::class, 'Context-aware');
});

it('supports explicitly variadic project callables and literal globals', function() {
    $closure = fn() => throw new RuntimeException('A global must not be invoked as a factory.');
    $object = new stdClass();
    $environment = projectEnvironment(['functions' => [
        'project_variadic' => ['callable' => fn($first, ...$rest) => $first . implode('', $rest), 'options' => ['is_variadic' => true]],
        'project_array_variadic' => ['callable' => fn($first, array $rest = []) => $first . implode('', $rest), 'options' => ['is_variadic' => true]],
    ], 'globals' => ['project_object' => $object, 'project_closure' => $closure, 'project_null' => null]]);
    expect($environment->createTemplate('{{ project_variadic("a", second="b") }}|{{ forest.project_variadic("a", second="b") }}|{{ project_array_variadic("a", second="b") }}')->render())->toBe('ab|ab|ab');
    expect($environment->getGlobals()['project_object'])->toBe($object);
    expect($environment->getGlobals()['project_closure'])->toBe($closure);
    expect($environment->getGlobals())->toHaveKey('project_null');
});

it('keeps HTML safety and pre-escape explicit', function() {
    $environment = projectEnvironment(['functions' => [
        'project_unsafe' => fn() => '<b>text</b>',
        'project_safe' => ['callable' => fn() => '<b>text</b>', 'options' => ['is_safe' => ['html']]],
    ], 'filters' => ['project_wrap' => ['callable' => fn($value) => '<b>' . $value . '</b>', 'options' => ['pre_escape' => 'html', 'is_safe' => ['html']]]]]);
    expect($environment->createTemplate('{{ project_unsafe() }}|{{ project_safe() }}|{{ input|project_wrap }}')->render(['input' => '<i>']))->toBe('&lt;b&gt;text&lt;/b&gt;|<b>text</b>|<b>&lt;i&gt;</b>');
});

it('rejects unsupported project shapes options and reserved names', function(array $configuration) {
    expect(fn() => projectEnvironment($configuration))->toThrow(InvalidExtensionException::class);
})->with([
    [['functions' => ['getPlugin' => fn() => 'x']]],
    [['functions' => ['plugin' => fn() => 'x']]],
    [['functions' => ['bad-name' => fn() => 'x']]],
    [['functions' => ['sample' => ['callable' => fn() => 'x', 'unknown' => true]]]],
    [['functions' => ['sample' => ['callable' => fn() => 'x', 'options' => ['needs_charset' => true]]]]],
    [['functions' => ['sample' => ['callable' => fn() => 'x', 'options' => ['needs_context' => 1]]]]],
    [['filters' => ['sample' => ['callable' => fn($x) => $x, 'options' => ['is_safe' => [false]]]]]],
    [['tests' => ['sample' => ['callable' => fn($x) => true, 'options' => ['needs_environment' => true]]]]],
    [['globals' => ['forest' => null]]],
    [['functions' => ['sample' => ['callable' => fn() => 'x', 'options' => null]]]],
]);

it('gives the forest global to anything else that declares it', function(bool $peerFirst) {
    $environment = projectEnvironment([]);
    $environment->addGlobal('forest', 'competing');
    expect($environment->createTemplate('{{ forest }}|{{ "a/b"|before("/") }}')->render())->toBe('competing|a');
    $peer = new class extends \Twig\Extension\AbstractExtension implements \Twig\Extension\GlobalsInterface {
        public function getGlobals(): array { return ['forest' => 'peer']; }
    };
    $environment = new Environment(new \Twig\Loader\ArrayLoader());
    $forest = new \verbb\forest\web\twig\Extension($environment);
    foreach ($peerFirst ? [$peer, $forest] : [$forest, $peer] as $extension) { $environment->addExtension($extension); }
    expect($environment->createTemplate('{{ forest }}')->render())->toBe('peer');
})->with([true, false]);

it('keeps craft.forest working when a Global Set takes the forest handle', function() {
    $twig = Craft::$app->getView()->createTwig();
    $twig->addExtension(new class extends \Twig\Extension\AbstractExtension implements \Twig\Extension\GlobalsInterface {
        public function getGlobals(): array { return ['forest' => 'set']; }
    });
    expect($twig->createTemplate('{{ forest }}|{{ craft.forest.before("a/b", "/") }}')->render())->toBe('set|a');
});

it('honours direct global collisions and ordinary lexical shadowing', function() {
    $environment = projectEnvironment(['globals' => ['project_global' => 'forest']]);
    $environment->addGlobal('project_global', 'direct');
    expect($environment->createTemplate('{{ project_global }}|{{ forest }}')->render(['forest' => 'local']))->toBe('direct|local');
    expect(forestOutcome($environment, 'global', 'project_global'))->toMatchArray(['owner' => 'unknown', 'status' => 'skipped-collision']);
    $strict = projectEnvironment(['globals' => ['project_global' => 'forest'], 'collisionPolicy' => 'error']);
    $strict->addGlobal('project_global', 'direct');
    expect(fn() => $strict->createTemplate('strict-global')->render())->toThrow(RuntimeError::class, 'direct Twig global');
});

it('does not serialise executable or request-specific project configuration', function() {
    $settings = new Settings(['functions' => ['sample' => fn() => null], 'globals' => ['private' => new stdClass()]]);
    expect($settings->toArray())->toBe([]);
});

it('lets PHP construct fresh object defaults without sharing them across calls', function() {
    $environment = projectEnvironment(['functions' => ['project_default' => fn($value = new stdClass(), $unused = null) => $value]]);
    $proxy = $environment->getGlobals()['forest'];
    $first = $proxy->project_default();
    $second = $proxy->project_default(unused: 'named');
    expect($first)->toBeInstanceOf(stdClass::class);
    expect($second)->not->toBe($first);
});

it('requires the variadic option for unknown named arguments', function() {
    $environment = projectEnvironment(['functions' => ['project_rest' => fn(...$rest) => implode('', $rest)]]);
    expect($environment->createTemplate('{{ project_rest("a", "b") }}')->render())->toBe('ab');
    expect(fn() => $environment->createTemplate('{{ forest.project_rest(unknown="a") }}')->render())->toThrow(RuntimeError::class, 'is_variadic');
});

it('accepts project reference callables with local argument semantics', function() {
    $twig = projectEnvironment(['functions' => ['project_sort' => function(array &$values) { sort($values); return $values; }]]);
    expect($twig->createTemplate("{% set original = [3, 1] %}{{ project_sort(original)|join }}|{{ original|join }}")->render())->toBe('13|31');
});
