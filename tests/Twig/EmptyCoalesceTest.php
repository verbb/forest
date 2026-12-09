<?php

use verbb\forest\models\Settings;
use verbb\forest\services\Extensions;
use verbb\forest\web\twig\Extension;
use Twig\Environment;
use Twig\Error\RuntimeError;
use Twig\Loader\ArrayLoader;
use Twig\Extension\AbstractExtension;
use Twig\ExpressionParser\Infix\BinaryOperatorExpressionParser;
use Twig\ExpressionParser\InfixAssociativity;
use Twig\Node\Expression\Binary\NullCoalesceBinary;
use Twig\TwigFunction;

function emptyEnvironment(string $template, ?object $peer = null, bool $peerFirst = false, string $policy = 'warn', array $reserved = []): Environment
{
    $twig = new Environment(new ArrayLoader(['example' => $template]), ['strict_variables' => true]);

    if ($peer && $peerFirst) {
        $twig->addExtension($peer);
    }

    $twig->addExtension(new Extension($twig, new Extensions(['settings' => new Settings(['collisionPolicy' => $policy, 'reservedNames' => $reserved])])));

    if ($peer && !$peerFirst) {
        $twig->addExtension($peer);
    }

    return $twig;
}

it('coalesces exactly Twig empty values under strict variables', function(string $expression, string $expected) {
    $twig = emptyEnvironment('{{ (' . $expression . ')|json_encode|raw }}');
    expect($twig->render('example'))->toBe($expected);
})->with([
    ['missing ??? "fallback"', '"fallback"'], ['missing.deep.key ??? "fallback"', '"fallback"'],
    ['null ??? "fallback"', '"fallback"'], ['false ??? "fallback"', '"fallback"'],
    ['"" ??? "fallback"', '"fallback"'], ['[] ??? "fallback"', '"fallback"'],
    ['0 ??? "fallback"', '0'], ['"0" ??? "fallback"', '"0"'],
    ['" " ??? "fallback"', '" "'], ['[1] ??? "fallback"', '[1]'],
    ['missing ??? "" ??? "third"', '"third"'],
    ['"yes" ??? "fallback"', '"yes"'],
    ['false ??? null ?? "third"', '"third"'],
]);

it('evaluates the left expression once and only evaluates a needed fallback', function() {
    $calls = 0;
    $fallbacks = 0;
    $twig = emptyEnvironment('{{ first() ??? fallback() }}');
    $twig->addFunction(new TwigFunction('first', function() use (&$calls) {
        $calls++;

        return 'value';
    }));
    $twig->addFunction(new TwigFunction('fallback', function() use (&$fallbacks) {
        $fallbacks++;

        return 'fallback';
    }));
    expect($twig->render('example'))->toBe('value');
    expect($calls)->toBe(1);
    expect($fallbacks)->toBe(0);
    $object = new class () {
        public int $calls = 0;
        public function getValue(): string
        {
            $this->calls++;

            return '';
        }
    };
    $twig = emptyEnvironment('{{ object.value ??? "fallback" }}');
    expect($twig->render('example', ['object' => $object]))->toBe('fallback');
    expect($object->calls)->toBe(1);
});

it('keeps undefined arguments and application exceptions visible', function() {
    $twig = emptyEnvironment('{{ first(missing) ??? "fallback" }}');
    $twig->addFunction(new TwigFunction('first', fn($value) => $value));
    expect(fn() => $twig->render('example'))->toThrow(RuntimeError::class, 'does not exist');
    $twig = emptyEnvironment('{{ first() ??? "fallback" }}');
    $twig->addFunction(new TwigFunction('first', fn() => throw new LogicException('application failure')));
    expect(fn() => $twig->render('example'))->toThrow(RuntimeError::class, 'application failure');
});

it('retains autoescaping and sandbox checks for both branches', function() {
    $twig = emptyEnvironment('{{ value ??? fallback }}');
    expect($twig->render('example', ['value' => '<value>', 'fallback' => '<fallback>']))->toBe('&lt;value&gt;');
    expect($twig->render('example', ['fallback' => '<fallback>']))->toBe('&lt;fallback&gt;');
    $object = new class () {
        public string $secret = 'secret';
        public int $calls = 0;
        public function __toString(): string
        {
            $this->calls++;

            return '';
        }
    };

    foreach (['value.secret ??? "fallback"', 'value ??? "fallback"', 'missing ??? value.secret'] as $expression) {
        $twig = sourceSandbox('{{ ' . $expression . ' }}', [], []);
        expect(fn() => $twig->render('untrusted', ['value' => $object]))->toThrow(\Twig\Error\Error::class, 'not allowed');
    }

    expect($object->calls)->toBe(0);
});

it('defers to peer operators in both orders', function(bool $first, bool $legacy) {
    $peer = $legacy ? new class () extends AbstractExtension {
        public function getOperators(): array
        {
            return [[], ['???' => ['class' => NullCoalesceBinary::class, 'precedence' => 300, 'associativity' => \Twig\ExpressionParser::OPERATOR_RIGHT]]];
        }
    } : new class () extends AbstractExtension {
        public function getExpressionParsers(): array
        {
            return [new BinaryOperatorExpressionParser(NullCoalesceBinary::class, '???', 300, InfixAssociativity::Right)];
        }
    };
    $template = '{{ ("" ??? "peer fallback")|json_encode|raw }}';
    $twig = emptyEnvironment($template, $peer, $first);
    expect($twig->getExtension(Extension::class)->getExpressionParsers())->toBe([]);
    expect(@$twig->render('example'))->toBe('""');
    expect(forestOutcome($twig, 'operator', '???')['status'])->toBe('skipped-collision');
    $twig = emptyEnvironment($template . ' strict', $peer, $first, 'error');
    expect(fn() => @$twig->render('example'))->toThrow(\Twig\Error\SyntaxError::class, "operator '???'");
})->with([[true, false], [false, false], [true, true], [false, true]]);

it('allows explicitly reserving the operator without creating a callable alias', function() {
    $twig = emptyEnvironment('reserved operator', reserved: ['operator' => ['???']]);
    expect($twig->getExtension(Extension::class)->getExpressionParsers())->toBe([]);
    expect($twig->getExtension(Extension::class)->getExtensions()->getQualifiedFunction('empty_coalesce'))->toBeNull();
    expect($twig->render('example'))->toBe('reserved operator');
});

it('keeps an already compiled template working when a peer starts owning the operator', function() {
    $peer = new class (false) extends AbstractExtension {
        public function __construct(public bool $enabled)
        {
        }
        public function getExpressionParsers(): array
        {
            return $this->enabled ? [new BinaryOperatorExpressionParser(NullCoalesceBinary::class, '???', 300, InfixAssociativity::Right)] : [];
        }
    };
    $template = '{{ "" ??? "cache-specific-fallback" }}';
    $twig = emptyEnvironment($template, $peer);
    expect($twig->render('example'))->toBe('cache-specific-fallback');
    $nextPeer = clone $peer;
    $nextPeer->enabled = true;
    $next = emptyEnvironment($template, $nextPeer);
    expect($next->render('example'))->toBe('cache-specific-fallback');
    $fresh = emptyEnvironment($template . '{# deployment cache clear equivalent #}', $nextPeer);
    expect($fresh->render('example'))->toBe('');
});

it('uses Twig empty semantics for Countable and Stringable values', function() {
    $template = '{{ (value ??? "empty")|json_encode|raw }}';
    $twig = emptyEnvironment($template);
    expect($twig->render('example', ['value' => new ArrayObject()]))->toBe('"empty"');
    expect($twig->render('example', ['value' => new ArrayObject(['a'])]))->toBe('{"0":"a"}');
    $value = new class () implements Stringable {
        public int $calls = 0;
        public function __toString(): string
        {
            $this->calls++;

            return '';
        }
    };
    expect($twig->render('example', ['value' => $value]))->toBe('"empty"');
    expect($value->calls)->toBe(1);
    $twig = emptyEnvironment('{{ value[missing] ??? "fallback" }}');
    expect(fn() => $twig->render('example', ['value' => []]))->toThrow(RuntimeError::class, 'does not exist');
});

it('maps empty final fallbacks explicitly and preserves precedence', function() {
    $twig = emptyEnvironment('{{ (missing ??? "")|json_encode|raw }}|{{ (missing ??? "" ??? null)|json_encode|raw }}|{{ ((false ??? 2) + 3)|json_encode|raw }}');
    expect($twig->render('example'))->toBe('""|null|5');
    $twig = emptyEnvironment('{{ value ??? "empty" }}');
    expect($twig->render('example', ['value' => new ArrayIterator([])]))->toBe('empty');
    $twig = emptyEnvironment('{{ (value ??? [])|join(",") }}');
    expect($twig->render('example', ['value' => new ArrayIterator([1, 2])]))->toBe('1,2');
});

it('checks the value, not its escaped string, inside an autoescaped print', function() {
    $empty = new \Illuminate\Support\Collection();
    $twig = emptyEnvironment('{{ items ??? "none yet" }}|{{ name ??? "guest" }}|{{ html ??? "x" }}|{% autoescape false %}{{ items ??? "none" }}{% endautoescape %}');
    expect($twig->render('example', ['items' => $empty, 'name' => '<b>Ada</b>', 'html' => new \Twig\Markup('<i>ok</i>', 'UTF-8')]))->toBe('none yet|&lt;b&gt;Ada&lt;/b&gt;|<i>ok</i>|none');
    // A value that isn't empty is still escaped when printed.
    expect($twig->render('example', ['items' => new \Illuminate\Support\Collection(['<a>']), 'name' => '', 'html' => '']))->toContain('[&quot;&lt;a&gt;&quot;]|guest|x|');
});

it('falls back for an element query that finds nothing, as an empty relation field gives', function() {
    $twig = Craft::$app->getView()->createTwig();
    $empty = \craft\elements\Entry::find()->id(-1);

    expect($twig->createTemplate("{{ related ??? 'No related entries' }}")->render(['related' => $empty]))->toBe('No related entries');
    expect($twig->createTemplate("{{ (related ??? [])|length }}")->render(['related' => $empty]))->toBe('0');
});

it('checks the value, not its escaped string, in Craft\'s own Twig environment', function() {
    // Craft loads the sandbox extension, which wraps the escaped operand in a to-string check.
    $twig = Craft::$app->getView()->createTwig();
    $template = $twig->createTemplate('{{ items ??? "none yet" }}|{{ name ??? "guest" }}');

    expect($template->render(['items' => new \Illuminate\Support\Collection(), 'name' => '<b>Ada</b>']))->toBe('none yet|&lt;b&gt;Ada&lt;/b&gt;');
    expect($template->render(['items' => [], 'name' => '']))->toBe('none yet|guest');
});
