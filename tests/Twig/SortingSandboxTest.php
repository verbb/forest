<?php

use verbb\forest\Forest;
use verbb\forest\web\twig\Extension;
use verbb\forest\variables\ForestVariable;
use Twig\Environment;
use Twig\Error\Error;
use Twig\Extension\SandboxExtension;
use Twig\Loader\ArrayLoader;
use Twig\Sandbox\SecurityPolicy;
use Twig\Sandbox\SourcePolicyInterface;
use Twig\Source;

class ForestSortStringable
{
    public int $calls = 0;
    public function __construct(private string $text = 'z') {}
    public function __toString(): string { $this->calls++; return $this->text; }
}

class ForestSortGetter
{
    public int $calls = 0;
    public function __construct(private mixed $value) {}
    public function getKey(): mixed { $this->calls++; return $this->value; }
}

function forestSortSandbox(string $template, bool $sourceOnly, bool $allowString = false): Environment
{
    $twig = new Environment(new ArrayLoader(['untrusted'=>$template, 'trusted'=>$template]));
    $methods = [ForestVariable::class=>['sort_values'], ForestSortGetter::class=>['getKey']];
    if ($allowString) { $methods[ForestSortStringable::class] = ['__toString']; }
    $policy = new SecurityPolicy(['set'], ['escape','sort_values','length','keys','join'], $methods, [stdClass::class=>['key']], ['sort_values']);
    $policy->setStrict(true);
    $sourcePolicy = new class implements SourcePolicyInterface {
        public function enableSandbox(Source $source): bool { return $source->getName() === 'untrusted'; }
    };
    $twig->addExtension($sourceOnly ? @new SandboxExtension($policy, false, $sourcePolicy) : new SandboxExtension($policy, true));
    $twig->addExtension(new Extension($twig));
    return $twig;
}

it('blocks sandbox-denied string conversion after deriving sort values', function(string $form, bool $sourceOnly, string $method, string $flags) {
    foreach (['property','getter','arrow','nested'] as $kind) {
        if ($kind === 'nested' && ($method !== 'asort' || $flags !== 'regular')) { continue; }
        $secret = new ForestSortStringable();
        $selected = $kind === 'nested' ? [$secret] : $secret;
        $plain = $kind === 'nested' ? ['a'] : 'a';
        $rows = $kind === 'getter' ? [new ForestSortGetter($selected), new ForestSortGetter($plain)] : [(object)['key'=>$selected], (object)['key'=>$plain]];
        $selector = $kind === 'arrow' ? 'row => row.key' : '"key"';
        $arguments = '"' . $method . '", "' . $flags . '", ' . $selector;
        $expression = match ($form) {
            'function' => 'sort_values(rows, ' . $arguments . ')',
            'filter' => 'rows|sort_values(' . $arguments . ')',
            'qualified' => 'forest.sort_values(rows, ' . $arguments . ')',
        };
        $twig = forestSortSandbox('{{ ' . $expression . '|length }}', $sourceOnly);
        expect(fn() => $twig->render('untrusted', ['rows'=>$rows]))->toThrow(Error::class, '__tostring');
        expect($secret->calls)->toBe(0);
    }
})->with(function() {
    $sorts = [
        ['natsort', 'regular'], ['natcasesort', 'regular'],
        ['asort', 'string'], ['arsort', 'string'], ['sort', 'string'], ['rsort', 'string'],
        ['asort', 'locale'], ['asort', 'natural'],
        ['asort', 'string_ignore_case'], ['asort', 'natural_ignore_case'],
        ['asort', 'regular'],
    ];
    $cases = [];
    foreach (['function', 'filter', 'qualified'] as $form) {
        foreach ([false, true] as $sourceOnly) {
            // A qualified call has no template source, so a source-only sandbox doesn't apply to it.
            // Sandboxes that are on for every template are covered by the other rows.
            if ($form === 'qualified' && $sourceOnly) { continue; }
            foreach ($sorts as [$method, $flags]) { $cases[] = [$form, $sourceOnly, $method, $flags]; }
        }
    }
    return $cases;
});

it('preserves permitted sort conversions and trusted source behaviour', function(bool $sourceOnly, bool $allowString) {
    $secret = new ForestSortStringable();
    $first = new ForestSortGetter($secret);
    $second = new ForestSortGetter('a');
    $twig = forestSortSandbox('{{ sort_values(rows, "asort", "string", "key")|keys|join(",") }}', $sourceOnly, $allowString);
    $source = $allowString ? 'untrusted' : 'trusted';
    expect($twig->render($source, ['rows'=>['secret'=>$first,'plain'=>$second]]))->toBe('plain,secret');
    expect($secret->calls)->toBeGreaterThan(0);
    expect($first->calls)->toBe(1)->and($second->calls)->toBe(1);
})->with([[false,true],[true,true],[true,false]]);

it('does not require string permissions for strict ranking or key-only sorts', function(string $method) {
    $secret = new ForestSortStringable();
    $twig = forestSortSandbox('{{ sort_values(rows, method, "regular", "key")|length }}', true);
    expect($twig->render('untrusted', ['rows'=>[(object)['key'=>$secret],(object)['key'=>'a']], 'method'=>$method]))->toBe('2');
    expect($secret->calls)->toBe(0);
})->with(['ksort','krsort','custom','customKeys','shuffle']);

it('rejects opaque regular comparison keys without accessing their hidden state', function(string $kind) {
    $secret = new ForestSortStringable();
    $key = match ($kind) {
        'object' => (object)['hidden'=>$secret],
        'private' => new class($secret) { public function __construct(private mixed $hidden) {} },
        'iterator' => new ArrayIterator([$secret]),
        'generator' => (static function() use ($secret) { yield $secret; })(),
    };
    $twig = forestSortSandbox('{{ sort_values(rows, "asort", "regular", "key")|length }}', true);
    expect(fn() => $twig->render('untrusted', ['rows'=>[(object)['key'=>$key],(object)['key'=>'a']]]))->toThrow(Error::class, 'scalar or array keys');
    expect($secret->calls)->toBe(0);
    if ($kind === 'generator') { expect($key->current())->toBe($secret); }
})->with(['object','private','iterator','generator']);

it('accepts scalar array keys and rejects recursive keys without looping', function() {
    $twig = forestSortSandbox('{{ sort_values(rows, "asort", "regular", "key")|keys|join(",") }}', true);
    expect($twig->render('untrusted', ['rows'=>['later'=>(object)['key'=>[2]],'first'=>(object)['key'=>[1]]]]))->toBe('first,later');
    $recursive = []; $recursive['self'] = &$recursive;
    expect(fn() => $twig->render('untrusted', ['rows'=>[(object)['key'=>$recursive],(object)['key'=>[]]]]))->toThrow(Error::class, 'Recursive sort keys');
});
