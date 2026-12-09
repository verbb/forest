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
use Twig\Error\RuntimeError;
use Twig\Markup;
use yii\web\View as YiiView;

it('infers a conversion quantity from its units', function() {
    expect(round(Units::convert(1, 'kg', 'lb'), 3))->toBe(2.205);
    expect(Units::convert(1, 'km', 'm'))->toBe(1000.0);
    expect(Units::convert(1, 'km', 'm', 'length'))->toBe(1000.0);
    expect(fn() => Units::convert(1, 'kg', 'm'))->toThrow(InvalidArgumentException::class, 'same quantity');
    expect(fn() => Units::convert(1, 'kg', 'm', 'mass'))->toThrow(InvalidArgumentException::class, 'same quantity');
});

it('converts independently specified physical quantities including affine temperatures', function(string $quantity, float $value, string $from, string $to, float $expected) {
    expect(Units::convert($value, $from, $to, $quantity))->toEqualWithDelta($expected, max(1e-10, abs($expected) * 1e-10));
})->with([
    ['acceleration', 3, 'm/s^2', 'm/s^2', 3],
    ['angle', 180, 'deg', 'rad', M_PI],
    ['area', 1, 'ha', 'm^2', 10000],
    ['electricCurrent', 1, 'A', 'mA', 1000],
    ['energy', 1, 'Wh', 'J', 3600],
    ['length', 1, 'ft', 'm', 0.3048],
    ['length', 1, 'miles', 'm', 1609.344],
    ['luminousIntensity', 1, 'cd', 'mcd', 1000],
    ['mass', 1, 'lb', 'kg', 0.45359237],
    ['pressure', 1, 'atm', 'Pa', 101325],
    ['quantity', 1, 'mol', 'mmol', 1000],
    ['solidAngle', 1, 'sr', 'msr', 1000],
    ['temperature', 0, 'C', 'F', 32],
    ['temperature', -40, 'C', 'F', -40],
    ['temperature', 273.15, 'K', 'C', 0],
    ['time', 2, 'h', 's', 7200],
    // Upstream publishes the rounded km/h factor 0.277778; preserve it explicitly.
    ['velocity', 36, 'km/h', 'm/s', 10.000008],
    ['volume', 1, 'm^3', 'cm^3', 1000000],
]);

it('discovers aliases and rejects class names dimensions malformed values and overflow', function() {
    expect(Units::quantities())->toHaveCount(15);
    expect(Units::units('length', true)['m'])->toContain('metre', 'meters');
    foreach ([[1, 'm', 'kg', 'length'], [1, 'm', 'm', 'stdClass'], [INF, 'm', 'm', 'length'], ['1', 'm', 'm', 'length'], [PHP_FLOAT_MAX, 'km', 'mm', 'length']] as $args) {
        expect(fn() => Units::convert(...$args))->toThrow(InvalidArgumentException::class);
    }
    expect(fn() => Units::units('length', 1))->toThrow(InvalidArgumentException::class);
});

it('formats signed bounded rational approximations without losing whole values', function(float $input, int $maximum, string $expected) {
    expect(Units::fraction($input, $maximum))->toBe($expected);
})->with([
    [0, 1000000, '0'], [2, 1000000, '2'], [-2.5, 1000000, '-2 1/2'],
    [-0.5, 1000000, '-1/2'], [1/3, 1000000, '1/3'], [M_PI, 100, '3 14/99'],
    [0.99, 8, '1'], [0.001, 8, '0'], [1e12, 1000000, '1000000000000'],
    [1e-100, 1000000, '0'],
]);

it('matches bounded fraction results against a brute force nearest rational oracle', function() {
    foreach ([1, 2, 8, 16, 100] as $bound) {
        for ($i = 0; $i <= 80; $i++) {
            $value = $i / 81;
            $text = Units::fraction($value, $bound);
            $parts = explode('/', $text);
            $actual = count($parts) === 2 ? $parts[0] / $parts[1] : (float)$text;
            $best = INF;
            for ($denominator = 1; $denominator <= $bound; $denominator++) {
                $best = min($best, abs(round($value * $denominator) / $denominator - $value));
            }
            expect(abs($actual - $value))->toBeLessThanOrEqual($best + 1e-14);
        }
    }
    foreach ([[INF, 16], [1e13, 16], [1, 0], [1, 1000001], [1, 2.5]] as $args) {
        expect(fn() => Units::fraction(...$args))->toThrow(InvalidArgumentException::class);
    }
});
