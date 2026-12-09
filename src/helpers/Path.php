<?php
namespace verbb\forest\helpers;

use verbb\forest\errors\InvalidArgumentException;

use craft\base\ElementInterface;
use craft\elements\db\ElementQueryInterface;

use yii\base\BaseObject;

use ArrayAccess;
use ReflectionMethod;
use Traversable;

use Twig\Environment;
use Twig\Extension\CoreExtension;
use Twig\Extension\SandboxExtension;
use Twig\Sandbox\SecurityPolicyInterface;

class Path
{
    // Static Methods
    // =========================================================================

    public static function segments(mixed $path): array
    {
        if (is_array($path)) {
            foreach ($path as $segment) {
                if (!is_int($segment) && !is_string($segment)) {
                    throw new InvalidArgumentException("parameter 'path' must contain string or integer segments.");
                }
            }

            return array_values($path);
        }

        Values::string($path, 'path');

        if ($path === '') {
            return [];
        }

        $segments = [];
        $segment = '';

        for ($i = 0, $length = strlen($path); $i < $length; $i++) {
            if ($path[$i] === '\\') {
                if (++$i === $length || !in_array($path[$i], ['.', '\\'], true)) {
                    throw new InvalidArgumentException("parameter 'path' can only escape a dot or backslash.");
                }

                $segment .= $path[$i];
            } elseif ($path[$i] === '.') {
                $segments[] = $segment;
                $segment = '';
            } else {
                $segment .= $path[$i];
            }
        }

        $segments[] = $segment;

        return $segments;
    }

    public static function get(mixed $value, mixed $path, mixed $default = null, ?Environment $environment = null, bool $isSandboxed = false): mixed
    {
        $policy = self::_policy($environment, $isSandboxed);

        foreach (self::segments($path) as $segment) {
            [$exists, $value] = self::_read($value, $segment, $policy, true);

            if (!$exists) {
                return $default;
            }
        }

        return $value;
    }

    public static function has(mixed $value, mixed $path, ?Environment $environment = null, bool $isSandboxed = false): bool
    {
        $segments = self::segments($path);
        $policy = self::_policy($environment, $isSandboxed);

        foreach ($segments as $index => $segment) {
            [$exists, $value] = self::_read($value, $segment, $policy, $index !== array_key_last($segments));

            if (!$exists) {
                return false;
            }
        }

        return true;
    }

    public static function set(mixed $array, mixed $path, mixed $value): array
    {
        if (!is_array($array)) {
            throw new InvalidArgumentException("parameter 'data' must be an array.");
        }

        return self::_set($array, self::segments($path), $value);
    }

    private static function _set(array $array, array $segments, mixed $value): array
    {
        if (!$segments) {
            if (!is_array($value)) {
                throw new InvalidArgumentException("parameter 'value' must be an array when replacing the root.");
            }

            return $value;
        }

        $key = array_shift($segments);
        $copy = [];

        // Copy entries by value so an input array reference cannot mutate its source.
        foreach ($array as $itemKey => $item) {
            $copy[$itemKey] = $item;
        }

        if (!$segments) {
            $copy[$key] = $value;

            return $copy;
        }

        if (array_key_exists($key, $array) && !is_array($array[$key])) {
            throw new InvalidArgumentException("parameter 'path' crosses an existing non-array parent.");
        }

        $copy[$key] = self::_set($array[$key] ?? [], $segments, $value);

        return $copy;
    }

    private static function _policy(?Environment $environment, bool $isSandboxed): ?SecurityPolicyInterface
    {
        // $isSandboxed was worked out for the calling template, so ask the policy directly, as Twig's
        // own column filter does, rather than having the extension decide again without that context.
        return $isSandboxed ? $environment?->getExtension(SandboxExtension::class)->getSecurityPolicy() : null;
    }

    private static function _read(mixed $value, string|int $segment, ?SecurityPolicyInterface $policy, bool $read): array
    {
        if ($value instanceof ElementQueryInterface || ($value instanceof Traversable && !$value instanceof ArrayAccess)) {
            $value = Values::collection($value, 'data');
        }

        if (is_array($value)) {
            return [array_key_exists($segment, $value), $read ? ($value[$segment] ?? null) : null];
        }

        if (!is_object($value)) {
            return [false, null];
        }

        $name = (string)$segment;

        if ($value instanceof BaseObject && ($value->canGetProperty($name) || ($value instanceof ElementInterface && isset($value->$name)))) {
            $policy?->checkPropertyAllowed($value, $name);

            return [true, $read ? $value->$name : null];
        }

        if ($value instanceof ArrayAccess) {
            if (!in_array($value::class, CoreExtension::ARRAY_LIKE_CLASSES, true)) {
                $policy?->checkPropertyAllowed($value, $name);
            }

            $exists = $value->offsetExists($segment);

            return [$exists, $exists && $read ? $value[$segment] : null];
        }

        if (array_key_exists($name, get_object_vars($value))) {
            $policy?->checkPropertyAllowed($value, $name);

            return [true, $read ? $value->$name : null];
        }

        foreach (['get', 'is', 'has'] as $prefix) {
            $method = $prefix . ucfirst($name);

            if (!method_exists($value, $method)) {
                continue;
            }

            $reflection = new ReflectionMethod($value, $method);

            if ($reflection->isPublic() && !$reflection->isStatic() && $reflection->getNumberOfRequiredParameters() === 0) {
                $policy?->checkMethodAllowed($value, $method);

                return [true, $read ? $value->$method() : null];
            }
        }

        return [false, null];
    }
}
