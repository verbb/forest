<?php
namespace verbb\forest\helpers;

use DateInterval;
use Psr\SimpleCache\CacheInterface;

/**
 * A small least-recently-used cache that lives for the current request only.
 * It holds values derived from template input, so nothing is shared between
 * requests or written to Craft's cache.
 */
class MemoryCache implements CacheInterface
{
    // Properties
    // =========================================================================

    private int $_limit;
    private array $_values = [];


    // Public Methods
    // =========================================================================

    public function __construct(int $limit = 500)
    {
        $this->_limit = $limit;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        if (!array_key_exists($key, $this->_values)) {
            return $default;
        }

        // Move the entry to the end so the oldest unused entry is dropped first.
        $value = $this->_values[$key];
        unset($this->_values[$key]);
        $this->_values[$key] = $value;

        return $value;
    }

    public function set(string $key, mixed $value, null|int|DateInterval $ttl = null): bool
    {
        unset($this->_values[$key]);
        $this->_values[$key] = $value;

        if (count($this->_values) > $this->_limit) {
            unset($this->_values[array_key_first($this->_values)]);
        }

        return true;
    }

    public function delete(string $key): bool
    {
        unset($this->_values[$key]);

        return true;
    }

    public function clear(): bool
    {
        $this->_values = [];

        return true;
    }

    public function getMultiple(iterable $keys, mixed $default = null): iterable
    {
        $values = [];

        foreach ($keys as $key) {
            $values[$key] = $this->get($key, $default);
        }

        return $values;
    }

    public function setMultiple(iterable $values, null|int|DateInterval $ttl = null): bool
    {
        foreach ($values as $key => $value) {
            $this->set((string)$key, $value);
        }

        return true;
    }

    public function deleteMultiple(iterable $keys): bool
    {
        foreach ($keys as $key) {
            $this->delete($key);
        }

        return true;
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->_values);
    }
}
