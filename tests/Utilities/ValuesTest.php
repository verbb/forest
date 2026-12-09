<?php

use verbb\forest\helpers\Callbacks;
use verbb\forest\helpers\Path;
use verbb\forest\helpers\Values;
use verbb\forest\variables\ForestVariable;
use Twig\Environment;
use Twig\Extension\SandboxExtension;
use Twig\Sandbox\SecurityPolicy;

it('distinguishes null and missing values through escaped literal and root paths', function() {
    $default = fn() => 'never invoked';
    $value = ['a.b' => ['c\\d' => null], 'a' => ['' => ['b' => 3]], 0 => false];
    expect(Path::get($value, 'a\\.b.c\\\\d', $default))->toBeNull();
    expect(Path::has($value, ['a.b', 'c\\d']))->toBeTrue();
    expect(Path::get($value, 'missing', $default))->toBe($default);
    expect(Path::get($value, 'a..b'))->toBe(3);
    expect(Path::get($value, [0]))->toBeFalse();
    expect(Path::get($value, ''))->toBe($value);
    expect(Path::has(null, []))->toBeTrue();
    expect(Path::has($value, 'a.missing'))->toBeFalse();
    expect(fn() => Path::segments('bad\\q'))->toThrow(InvalidArgumentException::class, 'path');
    expect(fn() => Path::segments([new stdClass()]))->toThrow(InvalidArgumentException::class, 'path');
});

it('sets arrays without mutating reference-linked inputs or replacing incompatible parents', function() {
    $linked = ['value' => 1];
    $input = ['linked' => &$linked, 'object' => new stdClass()];
    $output = Path::set($input, 'linked.value', 2);
    expect($output['linked']['value'])->toBe(2);
    expect($linked['value'])->toBe(1);
    expect($input['linked']['value'])->toBe(1);
    expect($output['object'])->toBe($input['object']);
    expect(Path::set([], 'nested.key', false))->toBe(['nested' => ['key' => false]]);
    expect(Path::set(['old' => 1], [], ['new' => 2]))->toBe(['new' => 2]);
    expect(fn() => Path::set(['a' => null], 'a.b', 1))->toThrow(InvalidArgumentException::class, 'non-array parent');
    expect(fn() => Path::set(new stdClass(), '', []))->toThrow(InvalidArgumentException::class, 'array');
    expect(fn() => Path::set([], '', null))->toThrow(InvalidArgumentException::class, 'root');
});

it('reads permitted public and Yii attributes without invoking arbitrary methods', function() {
    $object = new class () extends \yii\base\BaseObject {
        public $nullable = null;
        public function getLazy(): array
        {
            return ['child' => null];
        }
        public function getBroken(): mixed
        {
            throw new DomainException('getter failed');
        }
        public function arbitrary(): string
        {
            throw new LogicException('must not run');
        }
    };
    expect(Path::has($object, 'nullable'))->toBeTrue();
    expect(Path::get($object, 'lazy.child', 'default'))->toBeNull();
    expect(Path::get($object, 'arbitrary', 'absent'))->toBe('absent');
    expect(fn() => Path::get($object, 'broken'))->toThrow(DomainException::class, 'getter failed');
    $user = new \craft\elements\User(['username' => 'fixture']);
    expect(Path::get($user, 'username'))->toBe('fixture');
    expect(Path::has(new ArrayObject(['null' => null]), 'null'))->toBeTrue();
    $offset = new class () implements ArrayAccess {
        public function offsetExists(mixed $offset): bool
        {
            return false;
        }
        public function offsetGet(mixed $offset): mixed
        {
            throw new LogicException('must not run');
        }
        public function offsetSet(mixed $offset, mixed $value): void
        {
        }
        public function offsetUnset(mixed $offset): void
        {
        }
    };
    expect(Path::get($offset, 'null', 'missing'))->toBe('missing');
});

it('materialises finite iterables and element queries once while preserving keys and criteria', function() {
    $calls = 0;
    $generator = (function() use (&$calls) {
        $calls++;
        yield 'b' => false;
        yield 'a' => null;
    })();
    expect(Values::collection($generator))->toBe(['b' => false, 'a' => null]);
    expect($calls)->toBe(1);
    $query = new class (\craft\elements\Entry::class) extends \craft\elements\db\EntryQuery {
        public int $calls = 0;
        public function all($db = null): array
        {
            $this->calls++;

            return ['kept' => ['id' => 8]];
        }
    };
    $query->limit(5)->status(null)->orderBy(['id' => SORT_DESC]);
    $criteria = [$query->limit, $query->status, $query->orderBy];
    expect(Values::collection($query))->toBe(['kept' => ['id' => 8]]);
    expect($query->calls)->toBe(1);
    expect([$query->limit, $query->status, $query->orderBy])->toBe($criteria);
    // Craft's `collect()` returns an Illuminate collection. Its PHP signature changed in Craft 5.12.3, so build the same value.
    expect(Values::collection(\Illuminate\Support\Collection::make(['key' => false])))->toBe(['key' => false]);
    expect(fn() => Values::collection((function() {
        yield 'a' => 1;
        yield 'a' => 2;
    })()))->toThrow(InvalidArgumentException::class, 'duplicate');
    expect(fn() => Values::collection('text'))->toThrow(InvalidArgumentException::class, 'values');
});

it('accepts only closure or data-path selectors and rejects invalid text categories', function() {
    expect(Callbacks::select(fn($value, $key) => $key . $value, 4, 'k'))->toBe('k4');
    expect(Callbacks::select('item.id', ['item' => ['id' => 3]], 'k'))->toBe(3);
    expect(Callbacks::select('strtoupper', ['strtoupper' => 'data'], 0))->toBe('data');
    expect(fn() => Callbacks::select(['strtoupper'], 'data', 0))->toThrow(InvalidArgumentException::class, 'selector');
    expect(Values::text(''))->toBe('');
    expect(Values::text(null))->toBe('');
    expect(Values::text(new \Twig\Markup('<b>', 'UTF-8')))->toBe('<b>');
    expect(Values::text(12))->toBe('12');
    expect(fn() => Values::text(new stdClass()))->toThrow(InvalidArgumentException::class, 'UTF-8');
    expect(fn() => Values::string(null))->toThrow(InvalidArgumentException::class, 'UTF-8');
    expect(fn() => Values::text("\xFF"))->toThrow(InvalidArgumentException::class, 'UTF-8');
});

it('enforces sandbox property access on both direct and qualified nested reads', function() {
    $environment = projectEnvironment(['functions' => ['path_sample' => ['callable' => fn(Environment $env, $value, $path) => Path::get($value, $path, null, $env, true), 'options' => ['needs_environment' => true]]]]);
    $object = new class () extends \yii\base\BaseObject {
        public string $allowed = 'readable';
        public string $privateValue = 'denied';
    };
    $policy = new SecurityPolicy([], ['escape'], [ForestVariable::class => ['path_sample']], [$object::class => ['allowed']], ['path_sample']);
    $policy->setStrict(true);
    $environment->addExtension(new SandboxExtension($policy, true));
    expect($environment->createTemplate('{{ path_sample(value, "allowed") }}|{{ forest.path_sample(value, "allowed") }}')->render(['value' => $object]))->toBe('readable|readable');
    expect(fn() => $environment->createTemplate('{{ path_sample(value, "privateValue") }}')->render(['value' => $object]))->toThrow(\Twig\Error\Error::class, 'not allowed');
    expect(fn() => $environment->createTemplate('{{ forest.path_sample(value, "privateValue") }}')->render(['value' => $object]))->toThrow(\Twig\Error\Error::class, 'not allowed');
});

it('reads a real Craft custom field including null without treating it as missing', function() {
    $field = new \craft\fields\PlainText(['handle' => 'forestFixture', 'name' => 'Forest fixture', 'uid' => \craft\helpers\StringHelper::UUID()]);
    $fields = Craft::$app->getFields();

    if (!$fields->saveField($field)) {
        throw new RuntimeException(json_encode($field->getErrors()));
    }

    try {
        $layout = new \craft\models\FieldLayout(['type' => \craft\elements\Entry::class]);
        $tab = new \craft\models\FieldLayoutTab(['name' => 'Content']);
        $tab->setLayout($layout);
        $tab->setElements([new \craft\fieldlayoutelements\CustomField($field)]);
        $layout->setTabs([$tab]);
        $entry = new class () extends \craft\elements\Entry {
            public ?\craft\models\FieldLayout $fixtureLayout = null;
            public function getFieldLayout(): ?\craft\models\FieldLayout
            {
                return $this->fixtureLayout;
            }
        };
        $entry->fixtureLayout = $layout;
        $entry->setFieldValue('forestFixture', null);
        expect(Path::has($entry, 'forestFixture'))->toBeTrue();
        expect(Path::get($entry, 'forestFixture', 'missing'))->toBeNull();
        $entry->setFieldValue('forestFixture', 'field content');
        expect(Path::get($entry, 'forestFixture'))->toBe('field content');
    } finally {
        $fields->deleteField($field);
        Craft::$app->getProjectConfig()->flush();
    }
});
