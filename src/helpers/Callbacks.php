<?php
namespace verbb\forest\helpers;

use verbb\forest\errors\InvalidArgumentException;

use Closure;

use Twig\Environment;

class Callbacks
{
    // Static Methods
    // =========================================================================

    public static function validate(mixed $selector): void
    {
        if (!$selector instanceof Closure && !is_string($selector)) {
            throw new InvalidArgumentException("parameter 'selector' must be a Closure or data path string.");
        }

        if (is_string($selector)) {
            Path::segments($selector);
        }
    }

    public static function select(mixed $selector, mixed $value, string|int $key, ?Environment $environment = null, bool $isSandboxed = false): mixed
    {
        self::validate($selector);

        if ($selector instanceof Closure) {
            return $selector($value, $key);
        }

        return Path::get($value, $selector, null, $environment, $isSandboxed);
    }
}
