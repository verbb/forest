<?php

use verbb\forest\helpers\CssClasses;
use verbb\forest\helpers\Html;
use verbb\forest\helpers\Media;
use verbb\forest\helpers\Numbers;
use verbb\forest\helpers\Strings;

it('formats compact numbers with locale-aware ICU rounding and explicit precision', function() {
    expect(Numbers::compact(1234))->toBe('1.2K');
    expect(Numbers::compact(-1234, 2))->toBe('-1.23K');
    expect(Numbers::compact(999950, 1))->toBe('1M');
    expect(Numbers::compact(1234, 0))->toBe('1K');
    expect(Numbers::compact(0))->toBe('0');
    expect(Numbers::compact(0.125, 2))->toBe('0.12');
    expect(Numbers::compact(1200000, 1, 'en', 'long'))->toBe('1.2 million');
    expect(Numbers::compact(1200, 1, 'fr'))->toBe("1,2\u{00A0}k");
    foreach ([null, true, '1234', INF, NAN, []] as $value) {
        expect(fn() => Numbers::compact($value))->toThrow(InvalidArgumentException::class);
    }
    foreach ([[-1, 'en', 'short'], [7, 'en', 'short'], [1, 'en}', 'short'], [1, 'en', 'invalid']] as $options) {
        expect(fn() => Numbers::compact(1, ...$options))->toThrow(InvalidArgumentException::class);
    }
});

it('clamps and compares finite numbers without truncation coercion or swapped bounds', function() {
    expect(Numbers::clamp(3, 0, 10))->toBe(3);
    expect(Numbers::clamp(3.5, 0, 10))->toBe(3.5);
    expect(Numbers::clamp(-3, 0.0, 10))->toBe(0.0);
    expect(Numbers::clamp(20, 0, 10))->toBe(10);
    expect(Numbers::clamp(PHP_INT_MAX, PHP_INT_MAX - 1, PHP_INT_MAX))->toBe(PHP_INT_MAX);
    expect(Numbers::between(PHP_INT_MAX, PHP_INT_MAX - 1, PHP_INT_MAX - 1))->toBeFalse();
    expect(Numbers::between(5, 5, 5))->toBeTrue();
    expect(Numbers::between(5, 5, 5, false))->toBeFalse();
    expect(Numbers::between(4.9, 0, 5, false))->toBeTrue();
    expect(Numbers::between(0, 0, 5, false))->toBeFalse();
    expect(Numbers::between(5, 0, 5, false))->toBeFalse();
    foreach ([[1, 2, 0], ['1', 0, 2], [1, null, 2], [NAN, 0, 2], [1, 0, INF]] as $args) {
        expect(fn() => Numbers::clamp(...$args))->toThrow(InvalidArgumentException::class);
        expect(fn() => Numbers::between(...$args))->toThrow(InvalidArgumentException::class);
    }
    expect(fn() => Numbers::between(1, 0, 2, 'false'))->toThrow(InvalidArgumentException::class);
});

it('writes ordinals for the site language or a given locale', function() {
    expect(Numbers::ordinal(1))->toBe('1st');
    expect(Numbers::ordinal(22))->toBe('22nd');
    expect(Numbers::ordinal(113))->toBe('113th');
    expect(Numbers::ordinal(-3))->toBe('−3rd');
    expect(Numbers::ordinal(3, 'fr'))->toBe('3e');
    expect(Numbers::ordinal(3, 'de-DE'))->toBe('3.');
    expect(withLanguage('fr', fn() => Numbers::ordinal(1)))->toBe('1er');
    $twig = Craft::$app->getView()->createTwig();
    expect($twig->createTemplate("{{ 21|number_ordinal }} {{ number_ordinal(2, 'en') }} {{ forest.number_ordinal(3) }}")->render())->toBe('21st 2nd 3rd');
    foreach ([1.0, '3', null, true] as $value) {
        expect(fn() => Numbers::ordinal($value))->toThrow(InvalidArgumentException::class, 'value');
    }
    expect(fn() => Numbers::ordinal(1, 'not a locale'))->toThrow(InvalidArgumentException::class, 'locale');
});
