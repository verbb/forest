<?php
namespace verbb\forest\helpers;

use verbb\forest\errors\InvalidArgumentException;


use TalesFromADev\TailwindMerge\TailwindMerge;

class CssClasses
{
    // Static Methods
    // =========================================================================

    public static function compose(mixed ...$values): string
    {
        $tokens = [];

        foreach ($values as $value) {
            self::_collect($value, $tokens);
        }

        return implode(' ', array_unique($tokens));
    }

    public static function tailwindMerge(mixed ...$values): string
    {
        $tokens = [];

        foreach ($values as $value) {
            self::_collect($value, $tokens);
        }

        // Initialise only when used. The library owns a bounded in-memory LRU.
        static $merger = null;
        $merger ??= new TailwindMerge();

        return $merger->merge(implode(' ', $tokens));
    }

    public static function tailwindMergeV3(mixed ...$values): string
    {
        $tokens = [];

        foreach ($values as $value) {
            self::_collect($value, $tokens);
        }

        // The Tailwind 3 engine rebuilds its class map on every merge unless it
        // has a cache, so it gets a bounded in-memory one for the request.
        static $merger = null;
        $merger ??= \TailwindMerge\TailwindMerge::factory()->withCache(new MemoryCache())->make();

        return $merger->merge(implode(' ', $tokens));
    }

    private static function _collect(mixed $value, array &$tokens): void
    {
        if ($value === null || is_bool($value)) {
            return;
        }

        if (is_int($value) || is_float($value)) {
            if (is_float($value) && !is_finite($value)) {
                throw new InvalidArgumentException("parameter 'values' must contain finite numbers.");
            }

            $value = (string)$value;
        }

        if (is_string($value)) {
            foreach (preg_split('/[\x09-\x0D ]+/', Values::string($value, 'values'), -1, PREG_SPLIT_NO_EMPTY) as $token) {
                $tokens[] = $token;
            }

            return;
        }

        if (!is_array($value)) {
            throw new InvalidArgumentException("parameter 'values' must contain strings, lists, conditional maps, false or null.");
        }

        if (array_is_list($value)) {
            foreach ($value as $item) {
                self::_collect($item, $tokens);
            }
        } else {
            foreach ($value as $classes => $condition) {
                if (is_int($classes)) {
                    self::_collect($condition, $tokens);

                    continue;
                }

                if ($condition) {
                    self::_collect($classes, $tokens);
                }
            }
        }
    }
}
