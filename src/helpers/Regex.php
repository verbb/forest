<?php
namespace verbb\forest\helpers;

use verbb\forest\errors\InvalidArgumentException;

use Closure;

class Regex
{
    // Static Methods
    // =========================================================================

    public static function match(mixed $text, mixed $pattern): ?array
    {
        $text = Values::text($text);
        $pattern = Values::string($pattern, 'pattern');
        $matches = [];
        $count = self::_execute(static function() use ($text, $pattern, &$matches) {
            return preg_match($pattern, $text, $matches, PREG_UNMATCHED_AS_NULL);
        });

        return $count ? $matches : null;
    }

    public static function matches(mixed $text, mixed $pattern): array
    {
        $text = Values::text($text);
        $pattern = Values::string($pattern, 'pattern');
        $matches = [];
        self::_execute(static function() use ($text, $pattern, &$matches) {
            return preg_match_all($pattern, $text, $matches, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);
        });

        return $matches;
    }

    public static function split(mixed $text, mixed $pattern, mixed $limit = -1): array
    {
        $text = Values::text($text);
        $pattern = Values::string($pattern, 'pattern');
        Values::integer($limit, 'limit', -1);

        if ($limit === 0) {
            throw new InvalidArgumentException("parameter 'limit' must be -1 or positive.");
        }

        return self::_execute(static fn() => preg_split($pattern, $text, $limit));
    }

    public static function escape(mixed $text, mixed $delimiter = '/'): string
    {
        $text = Values::text($text);
        $delimiter = Values::string($delimiter, 'delimiter');

        if (strlen($delimiter) !== 1) {
            throw new InvalidArgumentException("parameter 'delimiter' must be one byte.");
        }

        return preg_quote($text, $delimiter);
    }

    public static function replace(mixed $text, mixed $pattern, mixed $replacement = '', mixed $limit = -1): string|array
    {
        return self::_replacement($text, $pattern, $replacement, $limit, false);
    }

    public static function filter(mixed $text, mixed $pattern, mixed $replacement = '', mixed $limit = -1): string|array|null
    {
        return self::_replacement($text, $pattern, $replacement, $limit, true);
    }

    public static function replaceCallbacks(mixed $text, mixed $callbacks, mixed $limit = -1): string|array
    {
        $text = self::_subjects($text);
        $limit = Values::integer($limit, 'limit', -1);

        if (!is_array($callbacks)) {
            throw new InvalidArgumentException("parameter 'callbacks' must map patterns to Closures.");
        }

        foreach ($callbacks as $pattern => $callback) {
            Values::string($pattern, 'pattern');

            if (!$callback instanceof Closure) {
                throw new InvalidArgumentException("parameter 'callbacks' must contain Closures, not PHP callable names.");
            }
        }

        return self::_execute(static fn() => preg_replace_callback_array($callbacks, $text, $limit));
    }

    public static function grep(mixed $texts, mixed $pattern, mixed $invert = false): array
    {
        if (!is_array($texts)) {
            throw new InvalidArgumentException("parameter 'texts' must be an array.");
        }

        if (!is_bool($invert)) {
            throw new InvalidArgumentException("parameter 'invert' must be a boolean.");
        }

        $texts = self::_subjects($texts);
        $pattern = Values::string($pattern, 'pattern');

        return self::_execute(static fn() => preg_grep($pattern, $texts, $invert ? PREG_GREP_INVERT : 0));
    }

    public static function result(mixed $text, mixed $pattern, mixed $replacement = '', mixed $operation = 'replace', mixed $limit = -1): array
    {
        // Capture the result at the operation boundary rather than expose ambient
        // preg_last_error(), which unrelated Twig rendering can overwrite.
        try {
            $value = match ($operation) {
                'replace' => self::replace($text, $pattern, $replacement, $limit),
                'filter' => self::filter($text, $pattern, $replacement, $limit),
                'callbacks' => self::replaceCallbacks($text, $pattern, $limit),
                'grep' => self::grep($text, $pattern),
                'match' => self::match($text, $pattern),
                'matches' => self::matches($text, $pattern),
                'split' => self::split($text, $pattern, $limit),
                default => throw new InvalidArgumentException("parameter 'operation' is not a supported regex operation."),
            };
        } catch (InvalidArgumentException $exception) {
            if (!$exception->getPrevious() instanceof \RuntimeException) {
                throw $exception;
            }

            return ['value' => null, 'error' => $exception->getPrevious()->getCode(), 'message' => $exception->getPrevious()->getMessage()];
        }

        return ['value' => $value, 'error' => PREG_NO_ERROR, 'message' => 'No error'];
    }

    private static function _subjects(mixed $text): string|array
    {
        return is_array($text) ? array_map(static fn($value) => Values::text($value), $text) : Values::text($text);
    }

    private static function _replacement(mixed $text, mixed $pattern, mixed $replacement, mixed $limit, bool $filter): string|array|null
    {
        $text = self::_subjects($text);
        $pattern = is_array($pattern) ? array_map(static fn($value) => Values::string($value, 'pattern'), $pattern) : Values::string($pattern, 'pattern');
        $limit = Values::integer($limit, 'limit', -1);

        if ($replacement instanceof Closure) {
            if ($filter) {
                throw new InvalidArgumentException('regex_filter uses replacement strings; use regex_replace for callbacks.');
            }

            return self::_execute(static fn() => preg_replace_callback($pattern, $replacement, $text, $limit));
        }

        $replacement = is_array($replacement) ? array_map(static fn($value) => Values::string($value, 'replacement'), $replacement) : Values::string($replacement, 'replacement');

        if (is_array($replacement) && !is_array($pattern)) {
            throw new InvalidArgumentException('replacement arrays require a pattern array.');
        }

        return self::_execute(static fn() => $filter ? preg_filter($pattern, $replacement, $text, $limit) : preg_replace($pattern, $replacement, $text, $limit));
    }

    private static function _execute(Closure $operation): mixed
    {
        $warning = null;
        set_error_handler(static function(int $severity, string $message) use (&$warning) {
            $warning = $message;

            return true;
        }, E_WARNING);

        try {
            $result = $operation();
            $code = preg_last_error();
        } finally {
            restore_error_handler();
        }

        if ($result === false || ($result === null && $code !== PREG_NO_ERROR)) {
            $message = self::_failure($code, $warning);

            throw new InvalidArgumentException($message, 0, new \RuntimeException($message, $code));
        }

        return $result;
    }

    /**
     * Describes one cause in template terms. PHP's own wording names the regex function and engine,
     * which mean nothing to a template author, so only a compile warning's detail is kept.
     */
    private static function _failure(int $code, ?string $warning): string
    {
        $detail = $warning === null ? '' : lcfirst(preg_replace('/^\w+\(\):\s*(?:Compilation failed:\s*)?/', '', $warning));

        return match ($code) {
            PREG_BACKTRACK_LIMIT_ERROR => "parameter 'pattern' could not be evaluated within the backtracking limit. Simplify the pattern or shorten the text.",
            PREG_RECURSION_LIMIT_ERROR => "parameter 'pattern' could not be evaluated within the recursion limit. Simplify the pattern or shorten the text.",
            PREG_JIT_STACKLIMIT_ERROR => "parameter 'pattern' could not be evaluated within the matching stack limit. Simplify the pattern or shorten the text.",
            PREG_BAD_UTF8_ERROR, PREG_BAD_UTF8_OFFSET_ERROR => "parameter 'text' must be valid UTF-8.",
            default => $detail !== '' ? "parameter 'pattern' is not a valid regular expression ({$detail})." : "parameter 'pattern' could not be evaluated.",
        };
    }
}
