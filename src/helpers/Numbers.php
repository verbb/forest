<?php
namespace verbb\forest\helpers;

use verbb\forest\errors\InvalidArgumentException;

use MessageFormatter;
use NumberFormatter;

class Numbers
{
    // Static Methods
    // =========================================================================

    public static function compact(mixed $value, mixed $decimals = 1, mixed $locale = null, mixed $style = 'short'): string
    {
        self::_finite($value, 'value');
        $decimals = Values::integer($decimals, 'decimals', 0, 6);
        $locale = self::_locale($locale);

        if (!in_array($style, ['short', 'long'], true)) {
            throw new InvalidArgumentException("parameter 'style' must be short or long.");
        }

        $precision = $decimals ? '.' . str_repeat('#', $decimals) : 'precision-integer';
        $formatter = new MessageFormatter($locale, '{value, number, ::compact-' . $style . ' ' . $precision . '}');
        $result = $formatter->format(['value' => $value]);

        if ($result === false) {
            throw new InvalidArgumentException("parameter 'value' could not be formatted for this locale.");
        }

        return $result;
    }

    public static function ordinal(mixed $value, mixed $locale = null): string
    {
        if (!is_int($value)) {
            throw new InvalidArgumentException("parameter 'value' must be an integer.");
        }

        $locale = self::_locale($locale);
        $result = (new NumberFormatter($locale, NumberFormatter::ORDINAL))->format($value);

        if ($result === false) {
            throw new InvalidArgumentException("parameter 'value' could not be formatted for this locale.");
        }

        return $result;
    }

    public static function clamp(mixed $value, mixed $minimum, mixed $maximum): int|float
    {
        self::_bounds($value, $minimum, $maximum);

        return $value < $minimum ? $minimum : ($value > $maximum ? $maximum : $value);
    }

    public static function between(mixed $value, mixed $minimum, mixed $maximum, mixed $inclusive = true): bool
    {
        self::_bounds($value, $minimum, $maximum);

        if (!is_bool($inclusive)) {
            throw new InvalidArgumentException("parameter 'inclusive' must be a boolean.");
        }

        return $inclusive ? $value >= $minimum && $value <= $maximum : $value > $minimum && $value < $maximum;
    }

    private static function _locale(mixed $locale): string
    {
        $locale = Values::string($locale ?? Values::language(), 'locale');

        if (!preg_match('/^[a-zA-Z]{2,3}(?:[_-][a-zA-Z0-9]{2,8})*$/D', $locale)) {
            throw new InvalidArgumentException("parameter 'locale' must be a language or language-region locale.");
        }

        return $locale;
    }

    private static function _bounds(mixed $value, mixed $minimum, mixed $maximum): void
    {
        self::_finite($value, 'value');
        self::_finite($minimum, 'minimum');
        self::_finite($maximum, 'maximum');

        if ($minimum > $maximum) {
            throw new InvalidArgumentException("parameter 'minimum' must not exceed maximum.");
        }
    }

    private static function _finite(mixed $value, string $parameter): void
    {
        if ((!is_int($value) && !is_float($value)) || !is_finite((float)$value)) {
            throw new InvalidArgumentException("parameter '{$parameter}' must be a finite integer or float.");
        }
    }
}
