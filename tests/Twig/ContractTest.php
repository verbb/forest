<?php

use verbb\forest\web\twig\Extension;
use Twig\Environment;
use Twig\Error\RuntimeError;
use Twig\Source;
use Twig\TwigFunction;

function contractEnvironment(array $templates, string $policy = 'warn'): Environment
{
    $environment = projectEnvironment(['functions' => ['contract_sample' => fn($value = 'forest') => $value], 'collisionPolicy' => $policy]);
    foreach ($templates as $name => $template) { $environment->getLoader()->setTemplate($name, $template); }
    return $environment;
}

it('verifies direct staging ownership before output under both policies', function() {
    $environment = contractEnvironment(['direct' => '{{ contract_sample() }}']);
    $environment->addFunction(new TwigFunction('contract_sample', fn() => 'direct'));
    expect($environment->render('direct'))->toBe('direct');
    expect(forestOutcome($environment, 'function', 'contract_sample'))->toMatchArray(['owner' => 'unknown', 'status' => 'skipped-collision', 'qualified' => true]);
    $environment = contractEnvironment(['strict' => 'before{{ contract_sample() }}'], 'error');
    $environment->addFunction(new TwigFunction('contract_sample', fn() => 'direct'));
    expect(fn() => $environment->render('strict'))->toThrow(RuntimeError::class, 'direct Twig registration');
});

it('renders includes inheritance macros and strings', function() {
    $environment = contractEnvironment([
        'base' => 'base:{% block body %}{% endblock %}',
        'child' => '{% extends "base" %}{% block body %}{% include "part" %}{% import "macro" as m %}{{ m.sample() }}{% endblock %}',
        'part' => '{{ contract_sample("include") }}:',
        'macro' => '{% macro sample() %}{{ contract_sample("macro") }}{% endmacro %}',
    ]);
    expect($environment->render('child'))->toBe('base:include:macro');
    expect($environment->render('child'))->toBe('base:include:macro');
    expect($environment->createTemplate('{{ contract_sample("string") }}')->render())->toBe('string');
});

it('preserves another visitors constructor node', function() {
    $environment = contractEnvironment(['visitor' => 'preserved']);
    $environment->addNodeVisitor(new class implements \Twig\NodeVisitor\NodeVisitorInterface {
        public function enterNode(\Twig\Node\Node $node, Environment $env): \Twig\Node\Node { return $node; }
        public function leaveNode(\Twig\Node\Node $node, Environment $env): ?\Twig\Node\Node {
            if ($node instanceof \Twig\Node\ModuleNode) {
                $node->setNode('constructor_end', new class extends \Twig\Node\Node {
                    public function compile(\Twig\Compiler $compiler): void { $compiler->write('$GLOBALS["forest_constructor_probe"] = true;' . "\n"); }
                });
            }
            return $node;
        }
        public function getPriority(): int { return -1; }
    });
    unset($GLOBALS['forest_constructor_probe']);
    expect($environment->render('visitor'))->toBe('preserved');
    expect($GLOBALS['forest_constructor_probe'] ?? false)->toBeTrue();
    unset($GLOBALS['forest_constructor_probe']);
});

it('keeps rendering a warm compiled cache after a peer global changes', function() {
    $cache = sys_get_temp_dir() . '/forest-contract-' . bin2hex(random_bytes(8));
    $run = function(string $global) use ($cache): array {
        $process = proc_open([PHP_BINARY, __DIR__ . '/../Fixtures/contract-cache.php', $cache, $global], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]);
        $errors = stream_get_contents($pipes[2]);
        fclose($pipes[1]); fclose($pipes[2]);
        return [proc_close($process), $output, $errors];
    };
    try {
        expect($run('first_set'))->toBe([0, 'one', '']);
        expect($run('first_set'))->toBe([0, 'one', '']);
        expect($run('second_set'))->toBe([0, 'one', '']);
    } finally {
        if (is_dir($cache)) {
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($cache, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $file) {
                $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
            }
            rmdir($cache);
        }
    }
});

it('compiles a template that uses no Forest names to the same code', function() {
    $source = new Source('<h1>{{ title|upper }}</h1>{% for row in rows %}{{ row.name }}{{ date(row.date) }}{% endfor %}', 'plain');
    $plain = new Environment(new \Twig\Loader\ArrayLoader(['plain' => $source->getCode()]));
    $forest = new Environment(new \Twig\Loader\ArrayLoader(['plain' => $source->getCode()]));
    $forest->addExtension(new Extension($forest));
    // The class name hashes the installed extensions; everything else must match.
    $normalize = fn(string $code) => preg_replace('/__TwigTemplate_\w+/', '__TwigTemplate', $code);
    expect($normalize($forest->compileSource($source)))->toBe($normalize($plain->compileSource($source)));
});

it('compiles a Forest call into a direct static call', function() {
    $forest = new Environment(new \Twig\Loader\ArrayLoader(['direct' => '']));
    $forest->addExtension(new Extension($forest));
    expect($forest->compileSource(new Source('{{ "one/two"|before("/") }}', 'direct')))->toContain('verbb\\forest\\helpers\\Strings::before(');
});
