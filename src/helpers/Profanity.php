<?php
namespace verbb\forest\helpers;

use verbb\forest\errors\InvalidArgumentException;

use RuntimeException;

class Profanity
{
    // Static Methods
    // =========================================================================

    public static function words(): array
    {
        // Only the immutable packaged list is retained; project lists and text
        // are never cached across calls or stored in Craft's shared cache.
        static $words = null;

        return $words ??= array_values(array_unique(array_filter(array_map('trim', file(dirname(__DIR__) . '/resources/profanity/profanity-en.txt', FILE_IGNORE_NEW_LINES)))));
    }

    public static function has(mixed $text, mixed $words = null, mixed $obfuscated = true): bool
    {
        return self::_matches($text, $words, $obfuscated) !== [];
    }

    public static function mask(mixed $text, mixed $mask = '*', mixed $words = null, mixed $obfuscated = true): string
    {
        $mask = Values::string($mask, 'mask');

        if (mb_strlen($mask, 'UTF-8') > 16) {
            throw new InvalidArgumentException('mask must contain at most 16 Unicode code points.');
        }

        $matches = self::_matches($text, $words, $obfuscated);
        $text = Values::text($text);
        $result = '';
        $offset = 0;

        foreach ($matches as [$value, $start]) {
            $result .= substr($text, $offset, $start - $offset) . str_repeat($mask, mb_strlen($value, 'UTF-8'));
            $offset = $start + strlen($value);
        }

        return $result . substr($text, $offset);
    }

    private static function _batches(mixed $words, bool $obfuscated): array
    {
        if (!is_array($words) || !array_is_list($words) || count($words) > 1000) {
            throw new InvalidArgumentException("parameter 'words' must be a list of at most 1000 words.");
        }

        $patterns = [];
        $bytes = 0;

        foreach ($words as $word) {
            $word = Values::string($word, 'words');
            $bytes += strlen($word);

            if ($word === '' || strlen($word) > 128 || $bytes > 65536) {
                throw new InvalidArgumentException('Words must be nonempty, at most 128 bytes each and 65536 bytes total.');
            }

            $parts = [];

            foreach (mb_str_split(mb_strtolower($word, 'UTF-8')) as $char) {
                $literal = preg_quote($char, '~');
                $parts[] = $obfuscated ? (self::SUBSTITUTIONS[$char] ?? $literal) . '+' : $literal;
            }

            $patterns[$word] = $obfuscated ? implode('[\s._-]*', $parts) : implode('', $parts);
        }

        // Longest dictionary entries win at the same offset. Small batches keep
        // PCRE bytecode bounded even with a large project dictionary.
        uksort($patterns, fn($a, $b) => strlen($b) <=> strlen($a));
        $batches = [];

        foreach (array_chunk($patterns, 25) as $batch) {
            $batches[] = '~(*LIMIT_MATCH=100000)(*LIMIT_DEPTH=1000)(?<![\p{L}\p{N}_])(?<![\p{L}\p{N}][\'’])(?:' . implode('|', $batch) . ')(?![\p{L}\p{N}_])~iu';
        }

        return $batches;
    }

    private static function _matches(mixed $text, mixed $words, mixed $obfuscated): array
    {
        $text = Values::text($text);

        if (strlen($text) > 65536) {
            throw new InvalidArgumentException("parameter 'text' must not exceed 65536 bytes.");
        }

        if (!is_bool($obfuscated)) {
            throw new InvalidArgumentException("parameter 'obfuscated' must be a boolean.");
        }

        // The packaged list never changes, so its compiled batches are kept for
        // the request. Project lists are validated and compiled on every call.
        static $packaged = [];

        if ($words === null || $words === self::words()) {
            $batches = $packaged[(int)$obfuscated] ??= self::_batches(self::words(), $obfuscated);
        } else {
            $batches = self::_batches($words, $obfuscated);
        }

        if (!$batches || $text === '') {
            return [];
        }

        $matches = [];

        foreach ($batches as $pattern) {
            $count = preg_match_all($pattern, $text, $found, PREG_OFFSET_CAPTURE);

            if ($count === false) {
                throw new RuntimeException('Profanity matching exceeded its processing budget.');
            }

            if (count($matches) + $count > 65536) {
                throw new RuntimeException('Profanity matching exceeded its candidate-match budget.');
            }

            array_push($matches, ...$found[0]);
        }

        usort($matches, fn($a, $b) => ($a[1] <=> $b[1]) ?: (strlen($b[0]) <=> strlen($a[0])));
        $result = [];
        $end = 0;

        foreach ($matches as $match) {
            if ($match[1] >= $end) {
                $result[] = $match;
                $end = $match[1] + strlen($match[0]);
            }
        }

        return $result;
    }


    // Constants
    // =========================================================================

    private const SUBSTITUTIONS = ['a' => '[a@4]', 'b' => '[b8]', 'e' => '[e3]', 'g' => '[g9]', 'i' => '[i1!|]', 'l' => '[l1|]', 'o' => '[o0]', 's' => '[s$5]', 't' => '[t7+]', 'z' => '[z2]'];
}
