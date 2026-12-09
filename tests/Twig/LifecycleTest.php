<?php

use verbb\forest\web\twig\Extension;
use verbb\forest\variables\ForestVariable;
use Twig\Extension\SandboxExtension;
use Twig\Sandbox\SecurityError;
use Twig\Sandbox\SecurityPolicy;

it('releases discarded environments and keeps ownership separate for each one', function() {
    $first = Craft::$app->getView()->createTwig();
    $reference = WeakReference::create($first);
    expect($first->createTemplate('{{ "one/two"|before("/") }}')->render())->toBe('one');
    $second = Craft::$app->getView()->createTwig();
    $second->addFunction(new \Twig\TwigFunction('before', fn() => 'direct'));
    expect($second->createTemplate('{{ before("one/two", "/") }}')->render())->toBe('direct');
    expect(forestOutcome($second, 'function', 'before')['status'])->toBe('skipped-collision');
    expect(forestOutcome($first, 'function', 'before')['status'])->toBe('active');
    unset($first); gc_collect_cycles();
    expect($reference->get())->toBeNull();
});

it('requires both proxy method and function permissions inside a sandbox', function() {
    $make = function(array $methods, array $functions) {
        $environment = projectEnvironment(['functions' => ['sandbox_sample' => fn() => 'allowed']]);
        $policy = new SecurityPolicy([], ['escape'], [ForestVariable::class => $methods], [], $functions);
        $policy->setStrict(true);
        $environment->addExtension(new SandboxExtension($policy, true));
        return $environment;
    };
    $environment = $make(['sandbox_sample'], ['sandbox_sample']);
    expect($environment->createTemplate('{{ sandbox_sample() }}|{{ forest.sandbox_sample() }}')->render())->toBe('allowed|allowed');
    $environment = $make(['sandbox_sample'], []);
    expect(fn() => $environment->createTemplate('{{ forest.sandbox_sample() }}')->render())->toThrow(SecurityError::class);
    expect(fn() => $environment->createTemplate('{{ sandbox_sample() }}')->render())->toThrow(SecurityError::class);
    $environment = $make([], ['sandbox_sample']);
    expect(fn() => $environment->createTemplate('{{ forest.sandbox_sample() }}')->render())->toThrow(SecurityError::class);
});

it('disables uninstalls and reinstalls through normal Craft APIs and fresh requests', function() {
    $plugins = Craft::$app->getPlugins();
    $read = function(): array {
        Craft::$app->getProjectConfig()->flush();
        $process = proc_open([PHP_BINARY, __DIR__ . '/../Fixtures/lifecycle.php'], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        fclose($pipes[0]); $output = stream_get_contents($pipes[1]); $errors = stream_get_contents($pipes[2]);
        fclose($pipes[1]); fclose($pipes[2]);
        $status = proc_close($process);
        if ($status) { throw new RuntimeException($errors . $output); }
        return json_decode($output, true, 512, JSON_THROW_ON_ERROR);
    };
    try {
        expect($read())->toBe(['installed' => true, 'enabled' => true, 'extension' => true, 'render' => 'life']);
        expect($plugins->disablePlugin('forest'))->toBeTrue();
        expect(Craft::$app->getView()->createTwig()->hasExtension(Extension::class))->toBeFalse();
        expect($read())->toBe(['installed' => true, 'enabled' => false, 'extension' => false, 'render' => 'unknown filter']);
        expect($plugins->enablePlugin('forest'))->toBeTrue();
        expect($read())->toMatchArray(['extension' => true, 'render' => 'life']);
        expect($plugins->uninstallPlugin('forest'))->toBeTrue();
        expect($read())->toBe(['installed' => false, 'enabled' => false, 'extension' => false, 'render' => 'unknown filter']);
        expect($plugins->installPlugin('forest'))->toBeTrue();
        expect($read())->toMatchArray(['extension' => true, 'render' => 'life']);
    } finally {
        if (!$plugins->isPluginInstalled('forest')) { $plugins->installPlugin('forest'); }
        if (!$plugins->isPluginEnabled('forest')) { $plugins->enablePlugin('forest'); }
        Craft::$app->getProjectConfig()->flush();
    }
})->group('slow');
