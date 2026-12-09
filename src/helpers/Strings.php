<?php
namespace verbb\forest\helpers;

use verbb\forest\errors\InvalidArgumentException;

use craft\helpers\Html;
use craft\helpers\StringHelper;

use yii\helpers\Inflector;

use Normalizer;

use Twig\Markup;

class Strings
{
    // Static Methods
    // =========================================================================

    public static function humanize(mixed $text): string
    {
        return Inflector::titleize(Values::text($text));
    }

    public static function headlineCase(mixed $text): string
    {
        return Inflector::titleize(Values::text($text), true);
    }

    public static function pluralize(mixed $word, mixed $count = null): string
    {
        $word = Values::text($word, 'word');

        return $count === null ? Inflector::pluralize($word) : self::_forCount($word, $count);
    }

    public static function singularize(mixed $word, mixed $count = null): string
    {
        $word = Values::text($word, 'word');

        return $count === null ? Inflector::singularize($word) : self::_forCount($word, $count);
    }

    public static function slug(mixed $text, mixed $separator = '-', mixed $language = null): string
    {
        $text = Values::text($text);
        $separator = Values::string($separator, 'separator');

        if (strlen($separator) > 10) {
            throw new InvalidArgumentException("parameter 'separator' must not exceed 10 bytes.");
        }

        return StringHelper::slugify($text, $separator, Values::string($language ?? Values::language(), 'language'));
    }

    public static function before(mixed $text, mixed $delimiter, mixed $occurrence = 1): string
    {
        $text = Values::text($text);
        $delimiter = self::_boundary($delimiter, 'delimiter');
        $position = self::_position($text, $delimiter, $occurrence);

        return $position === null ? $text : substr($text, 0, $position);
    }

    public static function after(mixed $text, mixed $delimiter, mixed $occurrence = 1): string
    {
        $text = Values::text($text);
        $delimiter = self::_boundary($delimiter, 'delimiter');
        $position = self::_position($text, $delimiter, $occurrence);

        return $position === null ? $text : substr($text, $position + strlen($delimiter));
    }

    public static function between(mixed $text, mixed $start, mixed $end): ?string
    {
        $text = Values::text($text);
        $start = self::_boundary($start, 'start');
        $end = self::_boundary($end, 'end');
        $position = strpos($text, $start);

        if ($position === false) {
            return null;
        }

        $position += strlen($start);
        $last = strpos($text, $end, $position);

        return $last === false ? null : substr($text, $position, $last - $position);
    }

    public static function charAt(mixed $text, mixed $index): ?string
    {
        $graphemes = Values::graphemes($text);
        $index = Values::integer($index, 'index');

        return $graphemes[$index < 0 ? count($graphemes) + $index : $index] ?? null;
    }

    public static function ensurePrefix(mixed $text, mixed $boundary): string
    {
        $text = Values::text($text);
        $boundary = self::_boundary($boundary, 'boundary');

        return str_starts_with($text, $boundary) ? $text : $boundary . $text;
    }

    public static function ensureSuffix(mixed $text, mixed $boundary): string
    {
        $text = Values::text($text);
        $boundary = self::_boundary($boundary, 'boundary');

        return str_ends_with($text, $boundary) ? $text : $text . $boundary;
    }

    public static function removePrefix(mixed $text, mixed $boundary): string
    {
        $text = Values::text($text);
        $boundary = self::_boundary($boundary, 'boundary');

        return str_starts_with($text, $boundary) ? substr($text, strlen($boundary)) : $text;
    }

    public static function removeSuffix(mixed $text, mixed $boundary): string
    {
        $text = Values::text($text);
        $boundary = self::_boundary($boundary, 'boundary');

        return str_ends_with($text, $boundary) ? substr($text, 0, -strlen($boundary)) : $text;
    }

    public static function commonPrefix(mixed $texts): string
    {
        return self::_common($texts, false);
    }

    public static function commonSuffix(mixed $texts): string
    {
        return self::_common($texts, true);
    }

    public static function replaceFirst(mixed $text, mixed $search, mixed $replacement): string
    {
        return self::_replace($text, $search, $replacement, false);
    }

    public static function replaceLast(mixed $text, mixed $search, mixed $replacement): string
    {
        return self::_replace($text, $search, $replacement, true);
    }

    public static function unwrap(mixed $text, mixed $prefix, mixed $suffix): string
    {
        $text = Values::text($text);
        $prefix = self::_boundary($prefix, 'prefix');
        $suffix = self::_boundary($suffix, 'suffix');
        $length = strlen($prefix) + strlen($suffix);

        return strlen($text) >= $length && str_starts_with($text, $prefix) && str_ends_with($text, $suffix) ? substr($text, strlen($prefix), strlen($text) - $length) : $text;
    }

    public static function collapseRepeats(mixed $text, mixed $token): string
    {
        $text = Values::text($text);
        $token = self::_boundary($token, 'token');
        $parts = explode($token, $text);
        $last = array_key_last($parts);

        return implode($token, array_filter($parts, static fn($part, $index) => $part !== '' || $index === 0 || $index === $last, ARRAY_FILTER_USE_BOTH));
    }

    public static function squish(mixed $text): string
    {
        return trim(preg_replace('/[\\p{Z}\\x{0009}-\\x{000D}\\x{0085}]+/u', ' ', Values::text($text)), ' ');
    }

    public static function removeWhitespace(mixed $text): string
    {
        return preg_replace('/[\\p{Z}\\x{0009}-\\x{000D}\\x{0085}]+/u', '', Values::text($text));
    }

    public static function normalizeLines(mixed $text, mixed $ending = 'lf'): string
    {
        $text = Values::text($text);
        Values::string($ending, 'ending');
        $newline = match ($ending) {
            'lf' => "\n",
            'crlf' => "\r\n",
            'cr' => "\r",
            default => throw new InvalidArgumentException("parameter 'ending' must be lf, crlf or cr."),
        };

        return str_replace("\n", $newline, str_replace(["\r\n", "\r"], "\n", $text));
    }

    public static function indent(mixed $text, mixed $width = 4): string
    {
        return self::_indent($text, $width, false);
    }

    public static function outdent(mixed $text, mixed $width = 4): string
    {
        return self::_indent($text, $width, true);
    }

    public static function normalizeUnicode(mixed $text, mixed $form = 'NFC'): string
    {
        $text = Values::text($text);
        Values::string($form, 'form');
        $normalization = match ($form) {
            'NFC' => Normalizer::FORM_C,
            'NFD' => Normalizer::FORM_D,
            'NFKC' => Normalizer::FORM_KC,
            'NFKD' => Normalizer::FORM_KD,
            default => throw new InvalidArgumentException("parameter 'form' must be NFC, NFD, NFKC or NFKD."),
        };

        return Normalizer::normalize($text, $normalization);
    }

    public static function stripPunctuation(mixed $text): string
    {
        return preg_replace('/\\p{P}+/u', '', Values::text($text));
    }

    public static function removeShortWords(mixed $text, mixed $minLength = 3): string
    {
        $text = Values::text($text);
        Values::integer($minLength, 'minLength', 0);
        $result = '';
        $offset = 0;

        foreach (Values::words($text) as $word) {
            $result .= substr($text, $offset, $word['start'] - $offset);

            if (grapheme_strlen($word['text']) >= $minLength) {
                $result .= $word['text'];
            }

            $offset = $word['end'];
        }

        return self::squish($result . substr($text, $offset));
    }

    public static function initials(mixed $text, mixed $count = 2): string
    {
        $text = Values::text($text);
        Values::integer($count, 'count', 0);
        $result = '';

        foreach (array_slice(Values::words($text, null, max(1, $count)), 0, $count) as $word) {
            $result .= grapheme_substr($word['text'], 0, 1);
        }

        return $result;
    }

    public static function highlight(mixed $text, mixed $needle, mixed $tag = 'mark', mixed $attributes = []): Markup
    {
        $text = Values::text($text);
        $needle = self::_boundary($needle, 'needle');

        if (!in_array($tag, ['mark', 'span', 'strong'], true)) {
            throw new InvalidArgumentException("parameter 'tag' must be mark, span or strong.");
        }

        $attributes = Values::attributes($attributes);
        $parts = array_map(static fn($part) => Html::encode($part), explode($needle, $text));
        $highlight = Html::tag($tag, Html::encode($needle), $attributes);

        return new Markup(implode($highlight, $parts), 'UTF-8');
    }

    public static function mask(mixed $text, mixed $visibleStart = 0, mixed $visibleEnd = 4, mixed $character = '•'): string
    {
        $graphemes = Values::graphemes($text);
        $visibleStart = Values::integer($visibleStart, 'visibleStart', 0);
        $visibleEnd = Values::integer($visibleEnd, 'visibleEnd', 0);
        $mask = Values::graphemes($character, 'character');

        if (count($mask) !== 1) {
            throw new InvalidArgumentException("parameter 'character' must be exactly one grapheme.");
        }

        $count = count($graphemes);

        // A redaction helper shouldn't reveal a value because it's short.
        if ($visibleStart >= $count || $visibleEnd >= $count - $visibleStart) {
            return str_repeat($character, $count);
        }

        return implode('', array_slice($graphemes, 0, $visibleStart)) . str_repeat($character, $count - $visibleStart - $visibleEnd) . ($visibleEnd ? implode('', array_slice($graphemes, -$visibleEnd)) : '');
    }

    private static function _replace(mixed $text, mixed $search, mixed $replacement, bool $last): string
    {
        $text = Values::text($text);
        $search = self::_boundary($search, 'search');
        $replacement = Values::string($replacement, 'replacement');
        $position = $last ? strrpos($text, $search) : strpos($text, $search);

        return $position === false ? $text : substr_replace($text, $replacement, $position, strlen($search));
    }

    private static function _indent(mixed $text, mixed $width, bool $remove): string
    {
        $text = Values::text($text);
        Values::integer($width, 'width', 0);
        $parts = preg_split('/(\r\n|\r|\n)/', $text, -1, PREG_SPLIT_DELIM_CAPTURE);

        // Keep each original line terminator while changing only nonempty line content.
        foreach ($parts as $index => $line) {
            if ($index % 2 === 0 && $line !== '') {
                $parts[$index] = $remove ? substr($line, min($width, strspn($line, ' '))) : str_repeat(' ', $width) . $line;
            }
        }

        return implode('', $parts);
    }

    private static function _common(mixed $texts, bool $suffix): string
    {
        $common = null;

        foreach (Values::collection($texts, 'texts') as $text) {
            $graphemes = Values::graphemes($text, 'texts');

            if ($suffix) {
                $graphemes = array_reverse($graphemes);
            }

            if ($common === null) {
                $common = $graphemes;

                continue;
            }

            $length = min(count($common), count($graphemes));
            $index = 0;

            while ($index < $length && $common[$index] === $graphemes[$index]) {
                $index++;
            }

            $common = array_slice($common, 0, $index);
        }

        return implode('', $suffix ? array_reverse($common ?? []) : ($common ?? []));
    }

    /**
     * With a count, both operations give the word's form for that count, whichever form they're given, so
     * `pluralize` and `singularize` read the same way. A count of 1 or -1 is singular, as in English, and every
     * other count, zero and fractions included, is plural.
     */
    private static function _forCount(string $word, mixed $count): string
    {
        if ((!is_int($count) && !is_float($count)) || !is_finite((float)$count)) {
            throw new InvalidArgumentException("parameter 'count' must be a finite number or null.");
        }

        $singular = Inflector::singularize($word);

        return abs((float)$count) === 1.0 ? $singular : Inflector::pluralize($singular);
    }

    private static function _boundary(mixed $value, string $parameter): string
    {
        $value = Values::string($value, $parameter);

        if ($value === '') {
            throw new InvalidArgumentException("parameter '{$parameter}' must not be empty.");
        }

        return $value;
    }

    private static function _position(string $text, string $delimiter, mixed $occurrence): ?int
    {
        Values::integer($occurrence, 'occurrence');

        if ($occurrence === 0) {
            throw new InvalidArgumentException("parameter 'occurrence' must not be zero.");
        }

        $positions = [];
        $offset = 0;

        // Consume complete delimiter matches so repeated occurrences never overlap.
        while (($position = strpos($text, $delimiter, $offset)) !== false) {
            $positions[] = $position;

            if (count($positions) === $occurrence) {
                return $position;
            }

            $offset = $position + strlen($delimiter);
        }

        return $occurrence < 0 ? ($positions[count($positions) + $occurrence] ?? null) : null;
    }
}
