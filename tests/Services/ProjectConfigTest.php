<?php

use verbb\forest\errors\InvalidExtensionException;
use verbb\forest\helpers\Dates;
use verbb\forest\helpers\Hyphenation;
use verbb\forest\helpers\Media;
use verbb\forest\helpers\Minification;
use verbb\forest\helpers\Numbers;
use verbb\forest\helpers\Obfuscation;
use verbb\forest\helpers\Phone;
use verbb\forest\helpers\Strings;
use verbb\forest\helpers\TextAnalysis;
use verbb\forest\helpers\Units;
use verbb\forest\helpers\Urls;
use verbb\forest\models\Settings;
use verbb\forest\services\Extensions;
use Twig\Error\RuntimeError;
use Twig\Markup;
use yii\web\View as YiiView;

class ForestProjectCallables
{
    public static function named($value) { return 'static:' . $value; }
}

it('loads all project kinds and environment overrides from a normal Craft configuration file', function() {
    $path = CRAFT_CONFIG_PATH . '/forest.php';
    $before = is_file($path) ? file_get_contents($path) : null;
    $run = function(): array {
        $process = proc_open([PHP_BINARY, __DIR__ . '/../Fixtures/project-config.php'], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        fclose($pipes[0]); $output = stream_get_contents($pipes[1]); $error = stream_get_contents($pipes[2]);
        fclose($pipes[1]); fclose($pipes[2]);
        return [proc_close($process), $output, $error];
    };
    try {
        copy(__DIR__ . '/../Fixtures/forest-config.php', $path);
        [$status, $output, $error] = $run();
        if ($status) { throw new RuntimeException($error . $output); }
        expect(json_decode($output, true))->toBe(['output' => 'Hello guest|Hello Ada|TEXT|yes|testing|literal|context|nested', 'closure' => true]);
        file_put_contents($path, "<?php return ['functions' => ['broken' => ['callable' => false]]];");
        [$status, $output, $error] = $run();
        expect($status)->toBe(2);
        expect($error)->toContain('functions.broken', 'callable');
    } finally {
        $before === null ? unlink($path) : file_put_contents($path, $before);
    }
});

it('accepts PHP callable forms and rejects project duplicates of built-in definitions', function() {
    $object = new class {
        public function __invoke($value) { return 'invoke:' . $value; }
        public function method($value) { return 'method:' . $value; }
    };
    $environment = projectEnvironment(['functions' => [
        'project_invoke' => $object,
        'project_method' => [$object, 'method'],
        'project_static' => [ForestProjectCallables::class, 'named'],
        'project_function' => 'strtoupper',
    ]]);
    expect($environment->createTemplate('{{ project_invoke("v") }}|{{ forest.project_method("v") }}|{{ project_static("v") }}|{{ project_function("v") }}')->render())->toBe('invoke:v|method:v|static:v|V');
    expect(fn() => (new Extensions(['settings' => new Settings(['functions' => ['get' => fn() => null]])]))->getDeclarations('function'))->toThrow(InvalidExtensionException::class, 'Duplicate');
    expect(fn() => (new Extensions(['settings' => new Settings(['functions' => ['broken' => 'not_a_php_function']])]))->getDeclarations('function'))->toThrow(InvalidExtensionException::class, 'callable');
});

it('rejects collection macros that are not Closures', function() {
    expect(fn() => projectEnvironment(['collectionMacros' => ['x' => 'strlen']]))->toThrow(\verbb\forest\errors\InvalidExtensionException::class, 'collectionMacros');
});
