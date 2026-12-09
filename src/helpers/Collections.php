<?php
namespace verbb\forest\helpers;

use verbb\forest\errors\InvalidArgumentException;
use verbb\forest\Forest;

use craft\base\ElementInterface;
use craft\elements\db\ElementQueryInterface;

use Illuminate\Support\Collection;

use ArrayAccess;
use Closure;
use Traversable;
use ReflectionReference;
use Stringable;

use Twig\Environment;
use Twig\Extension\SandboxExtension;
use Twig\Sandbox\SecurityError;
use Twig\Sandbox\SecurityPolicyInterface;

class Collections
{
    // Constants
    // =========================================================================

    private const SORT_TYPES = [
        'regular' => SORT_REGULAR,
        'numeric' => SORT_NUMERIC,
        'string' => SORT_STRING,
        'locale' => SORT_LOCALE_STRING,
        'natural' => SORT_NATURAL,
        'string_ignore_case' => SORT_STRING | SORT_FLAG_CASE,
        'natural_ignore_case' => SORT_NATURAL | SORT_FLAG_CASE,
    ];


    // Static Methods
    // =========================================================================

    public static function macro(mixed $values, mixed $name, mixed $arguments = []): mixed
    {
        $collection = new Collection(Values::collection($values));
        $name = Values::string($name, 'name');
        $macro = Forest::$plugin->getSettings()->collectionMacros[$name] ?? null;

        if (!$macro instanceof Closure || !is_array($arguments) || !array_is_list($arguments)) {
            throw new InvalidArgumentException("parameter 'name' must name a Closure in collectionMacros, and 'arguments' must be a positional list.");
        }

        $reflection = new \ReflectionFunction($macro);

        return $reflection->isStatic() ? $macro($collection, ...$arguments) : $macro->call($collection, ...$arguments);
    }

    public static function sortValues(Environment $environment, bool $isSandboxed, mixed $values, mixed $method = 'asort', mixed $type = 'regular', mixed $selector = null, mixed $order = []): array
    {
        $values = Values::collection($values);
        $methods = ['asort', 'arsort', 'ksort', 'krsort', 'natsort', 'natcasesort', 'sort', 'rsort', 'shuffle', 'custom', 'customKeys'];

        if (!in_array($method, $methods, true)) {
            throw new InvalidArgumentException("parameter 'method' must be one of " . implode(', ', $methods) . '.');
        }

        if (!is_string($type) || !isset(self::SORT_TYPES[$type])) {
            throw new InvalidArgumentException("parameter 'type' must be one of " . implode(', ', array_keys(self::SORT_TYPES)) . '.');
        }

        $flags = self::SORT_TYPES[$type];

        if ($selector !== null) {
            Callbacks::validate($selector);
        }

        $sortKeys = [];

        foreach ($values as $key => $value) {
            $sortKeys[$key] = $selector === null ? $value : Callbacks::select($selector, $value, $key, $environment, $isSandboxed);
        }

        if (in_array($method, ['custom', 'customKeys'], true)) {
            $order = array_values(Values::collection($order, 'order'));
            $ranks = [];

            // PHP turns numeric-string keys into integers, so keys and their order entries are compared as strings.
            if ($method === 'customKeys') {
                $order = array_map(static fn($entry) => is_int($entry) || is_string($entry) ? (string)$entry : $entry, $order);
            }

            foreach ($sortKeys as $key => $value) {
                $rank = array_search($method === 'customKeys' ? (string)$key : $value, $order, true);
                $ranks[$key] = $rank === false ? count($order) : $rank;
            }

            asort($ranks, SORT_NUMERIC);
            $keys = array_keys($ranks);
        } elseif ($method === 'shuffle') {
            $keys = array_keys($sortKeys);
            shuffle($keys);
        } else {
            $operation = match ($method) {
                'sort' => 'asort',
                'rsort' => 'arsort',
                default => $method,
            };

            $natural = in_array($operation, ['natsort', 'natcasesort'], true);

            if ($isSandboxed && !in_array($operation, ['ksort', 'krsort'], true) && ($natural || $flags !== SORT_NUMERIC)) {
                $policy = $environment->getExtension(SandboxExtension::class)->getSecurityPolicy();
                $references = [];

                foreach ($sortKeys as $value) {
                    self::_checkSortKey($value, $policy, !$natural && $flags === SORT_REGULAR, $references);
                }
            }

            if ($natural) {
                $operation($sortKeys);
            } else {
                $operation($sortKeys, $flags);
            }

            $keys = array_keys($sortKeys);
        }

        $result = [];

        foreach ($keys as $key) {
            $result[$key] = $values[$key];
        }

        return in_array($method, ['sort', 'rsort', 'shuffle'], true) ? array_values($result) : $result;
    }

    public static function get(Environment $environment, bool $isSandboxed, mixed $data, mixed $path, mixed $default = null): mixed
    {
        return Path::get($data, $path, $default, $environment, $isSandboxed);
    }

    public static function has(Environment $environment, bool $isSandboxed, mixed $data, mixed $path): bool
    {
        return Path::has($data, $path, $environment, $isSandboxed);
    }

    public static function hasAny(Environment $environment, bool $isSandboxed, mixed $data, mixed $paths): bool
    {
        if ($data instanceof ElementQueryInterface || ($data instanceof Traversable && !$data instanceof ArrayAccess)) {
            $data = Values::collection($data, 'data');
        }

        foreach (Values::collection($paths, 'paths') as $path) {
            if (Path::has($data, $path, $environment, $isSandboxed)) {
                return true;
            }
        }

        return false;
    }

    public static function previousItem(mixed $values, mixed $needle): mixed
    {
        $items = array_values(Values::collection($values));
        $index = self::_position($items, $needle);

        return $index !== false && $index > 0 ? $items[$index - 1] : null;
    }

    public static function nextItem(mixed $values, mixed $needle): mixed
    {
        $items = array_values(Values::collection($values));
        $index = self::_position($items, $needle);

        return $index !== false ? ($items[$index + 1] ?? null) : null;
    }

    public static function differenceBy(Environment $environment, bool $isSandboxed, mixed $left, mixed $right, mixed $selector): array
    {
        Callbacks::validate($selector);
        $left = Values::collection($left, 'left');
        $right = Values::collection($right, 'right');
        $keys = [];

        foreach ($right as $key => $value) {
            $keys[] = Callbacks::select($selector, $value, $key, $environment, $isSandboxed);
        }

        $result = [];

        foreach ($left as $key => $value) {
            $selected = Callbacks::select($selector, $value, $key, $environment, $isSandboxed);

            if (!in_array($selected, $keys, true)) {
                $result[$key] = $value;
            }
        }

        return $result;
    }

    public static function symmetricDifference(mixed $left, mixed $right): array
    {
        $left = Values::collection($left, 'left');
        $right = Values::collection($right, 'right');
        $result = [];

        foreach ([[$left, $right], [$right, $left]] as [$items, $other]) {
            foreach ($items as $value) {
                if (!in_array($value, $other, true) && !in_array($value, $result, true)) {
                    $result[] = $value;
                }
            }
        }

        return $result;
    }

    public static function unzip(mixed $rows): array
    {
        $rows = Values::collection($rows, 'rows');
        $matrix = [];
        $width = 0;

        foreach ($rows as $row) {
            $row = array_values(Values::collection($row, 'rows'));
            $width = max($width, count($row));
            $matrix[] = $row;
        }

        $result = [];

        for ($column = 0; $column < $width; $column++) {
            $result[] = array_map(static fn($row) => $row[$column] ?? null, $matrix);
        }

        return $result;
    }

    public static function compact(mixed $values): array
    {
        return array_filter(Values::collection($values), static fn($value) => $value !== null && $value !== '');
    }

    public static function set(mixed $data, mixed $path, mixed $value): array
    {
        return Path::set($data, $path, $value);
    }

    private static function _checkSortKey(mixed $value, SecurityPolicyInterface $policy, bool $regular, array &$references): void
    {
        if ($value instanceof Stringable) {
            $policy->checkMethodAllowed($value, '__toString');
        }

        // PHP regular object comparison can inspect private or internal storage.
        // Require explicit data keys instead of traversing or consuming objects.
        if ($regular && is_object($value)) {
            throw new SecurityError('Sandboxed regular sorting requires scalar or array keys; select a scalar property or use an explicit string comparison.');
        }

        if ($regular && is_array($value)) {
            foreach ($value as $key => $item) {
                $reference = ReflectionReference::fromArrayElement($value, $key)?->getId();

                if ($reference !== null && isset($references[$reference])) {
                    throw new SecurityError('Recursive sort keys are not supported in sandboxed templates.');
                }

                if ($reference !== null) {
                    $references[$reference] = true;
                }

                self::_checkSortKey($item, $policy, true, $references);

                if ($reference !== null) {
                    unset($references[$reference]);
                }
            }
        }
    }

    // The page's entry and the same entry from another query are different objects, so elements match by ID and site.
    private static function _position(array $items, mixed $needle): int|false
    {
        if (!$needle instanceof ElementInterface || $needle->id === null) {
            return array_search($needle, $items, true);
        }

        foreach ($items as $index => $item) {
            if ($item instanceof ElementInterface && $item::class === $needle::class && $item->id === $needle->id && $item->siteId === $needle->siteId) {
                return $index;
            }
        }

        return false;
    }
}
