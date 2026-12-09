<?php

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
use verbb\forest\variables\ForestVariable;
use verbb\forest\web\twig\Extension;
use Twig\Environment;
use Twig\Error\Error;
use Twig\Error\RuntimeError;
use Twig\Extension\SandboxExtension;
use Twig\Loader\ArrayLoader;
use Twig\Markup;
use Twig\Sandbox\SecurityPolicy;
use Twig\Sandbox\SourcePolicyInterface;
use Twig\Source;
use yii\web\View as YiiView;

it('enforces source-only sandbox permissions in each Forest accessor form', function(string $expression) {
    $object = new class {
        public string $secret = 'private value';
    };
    $twig = sourceSandbox('{{ ' . $expression . ' }}');
    expect(fn() => $twig->render('untrusted', ['value' => $object]))->toThrow(Error::class, 'not allowed');
    expect($twig->render('trusted', ['value' => $object]))->not->toBe('');
})->with([
    'function' => ['get(value, "secret")'],
    'filter' => ['value|get("secret")'],
    'has' => ['has(value, "secret")'],
    'has any' => ['has_any(value, ["secret"])'],
    'selector' => ['difference_by([value], [], "secret")|length'],
    'qualified function' => ['forest.get(value, "secret")'],
    'qualified has' => ['forest.has(value, "secret")'],
]);

it('finds the calling source for qualified calls in includes, macros and arrow functions', function() {
    $twig = sourceSandbox('{{ [value]|map(v => forest.get(v, "secret"))|join }}');
    $loader = $twig->getLoader();
    $loader->setTemplate('trusted-parent', '{% include "untrusted-child" %}');
    $loader->setTemplate('untrusted-child', '{{ forest.get(value, "secret") }}');
    $loader->setTemplate('untrusted-macro', '{% macro read(value) %}{{ forest.get(value, "secret") }}{% endmacro %}{{ _self.read(value) }}');
    $policy = $twig->getExtension(SandboxExtension::class)->getSecurityPolicy();
    $policy->setAllowedTags(['set', 'macro', 'include']);
    $policy->setAllowedFilters(['escape', 'map', 'join']);
    $policy->setAllowedFunctions(['get', 'include']);
    $object = (object)['secret' => 'private value'];
    expect(fn() => $twig->render('untrusted', ['value' => $object]))->toThrow(Error::class, 'not allowed');
    expect(fn() => $twig->render('trusted-parent', ['value' => $object]))->toThrow(Error::class, 'not allowed');
    expect(fn() => $twig->render('untrusted-macro', ['value' => $object]))->toThrow(Error::class, 'not allowed');
    expect($twig->render('trusted', ['value' => $object]))->toBe('private value');
});

it('checks the function policy for qualified calls only in sandboxed sources', function() {
    $twig = sourceSandbox('{{ forest.before("one/two", "/") }}', ['get'], ['get', 'before']);
    expect(fn() => $twig->render('untrusted'))->toThrow(Error::class, 'not allowed');
    expect($twig->render('trusted'))->toBe('one');
});

it('blocks source-only getter and ArrayAccess reads before executing them', function(string $kind) {
    $object = match ($kind) {
        'getter' => new class {
            public int $calls = 0;
            public function getSecret(): string { $this->calls++; return 'private value'; }
        },
        'offset' => new class implements ArrayAccess {
            public int $calls = 0;
            public function offsetExists(mixed $offset): bool { $this->calls++; return true; }
            public function offsetGet(mixed $offset): mixed { $this->calls++; return 'private value'; }
            public function offsetSet(mixed $offset, mixed $value): void {}
            public function offsetUnset(mixed $offset): void {}
        },
        'yii' => new class extends \yii\base\BaseObject {
            public int $calls = 0;
            public function getSecret(): string { $this->calls++; return 'private value'; }
        },
    };
    $twig = sourceSandbox('{{ get({nested: value}, "nested.secret") }}');
    expect(fn() => $twig->render('untrusted', ['value' => $object]))->toThrow(Error::class, 'not allowed');
    expect($object->calls)->toBe(0);
    expect($twig->render('trusted', ['value' => $object]))->toBe('private value');
})->with(['getter', 'offset', 'yii']);

it('checks qualified calls against a sandbox that is on for every template', function() {
    $twig = new Environment(new ArrayLoader(['read' => '{{ forest.get(value, "secret") }}', 'denied' => '{{ forest.before("one/two", "/") }}']));
    $policy = new SecurityPolicy([], ['escape'], [ForestVariable::class => ['get', 'before']], [], ['get']);
    $policy->setStrict(true);
    $twig->addExtension(new SandboxExtension($policy, true));
    $twig->addExtension(new Extension($twig));
    expect(fn() => $twig->render('read', ['value' => (object)['secret' => 'private value']]))->toThrow(Error::class, 'not allowed');
    expect(fn() => $twig->render('denied'))->toThrow(Error::class, 'not allowed');
});

it('retains the child source for includes and macros without leaking it into trusted renders', function() {
    $twig = sourceSandbox('{{ get(value, "secret") }}');
    $loader = $twig->getLoader();
    $loader->setTemplate('trusted-parent', '{% include "untrusted-child" %}');
    $loader->setTemplate('untrusted-child', '{{ get(value, "secret") }}');
    $loader->setTemplate('untrusted-macro', '{% macro read(value) %}{{ get(value, "secret") }}{% endmacro %}{{ _self.read(value) }}');
    $policy = $twig->getExtension(SandboxExtension::class)->getSecurityPolicy();
    $policy->setAllowedTags(['set', 'macro']);
    $object = (object)['secret' => 'private value'];
    expect(fn() => $twig->render('trusted-parent', ['value' => $object]))->toThrow(Error::class, 'not allowed');
    expect(fn() => $twig->render('untrusted-macro', ['value' => $object]))->toThrow(Error::class, 'not allowed');
    expect($twig->render('trusted', ['value' => $object]))->toBe('private value');
});

it('keeps sandbox checks on the has and has_any filters', function() {
    $twig = new \Twig\Environment(new \Twig\Loader\ArrayLoader(['t' => '{{ value|has("secret") }}']));
    $policy = new \Twig\Sandbox\SecurityPolicy([], ['has', 'escape'], [], [], []);
    $twig->addExtension(new \Twig\Extension\SandboxExtension($policy, true));
    $twig->addExtension(new \verbb\forest\web\twig\Extension($twig));
    expect(fn() => $twig->render('t', ['value' => (object)['secret' => 1]]))->toThrow(\Twig\Error\Error::class, 'not allowed');
});
