<?php
namespace verbb\forest\helpers;

use verbb\forest\errors\InvalidArgumentException;

use Craft;
use craft\elements\db\ElementQueryInterface;

use IntlBreakIterator;
use Traversable;

use Twig\Markup;

class Values
{
    // Constants
    // =========================================================================

    private const UNSAFE_ATTRIBUTES = ['action', 'background', 'cite', 'data', 'formaction', 'href', 'ping', 'poster', 'src', 'srcdoc', 'srcset', 'style', 'xlink:href'];


    // Static Methods
    // =========================================================================

    public static function collection(mixed $value, string $parameter = 'values'): array
    {
        if ($value instanceof ElementQueryInterface) {
            $value = $value->all();
        }

        if (is_array($value)) {
            return $value;
        }

        if (!$value instanceof Traversable) {
            throw new InvalidArgumentException("parameter '{$parameter}' must be an array, iterable or element query.");
        }

        $result = [];

        foreach ($value as $key => $item) {
            if (!is_int($key) && !is_string($key)) {
                throw new InvalidArgumentException("parameter '{$parameter}' contains an unsupported key.");
            }

            if (array_key_exists($key, $result)) {
                throw new InvalidArgumentException("parameter '{$parameter}' contains duplicate keys.");
            }

            $result[$key] = $item;
        }

        return $result;
    }

    public static function number(mixed $value, string $parameter, float $minimum, float $maximum): float
    {
        if ((!is_int($value) && !is_float($value)) || !is_finite((float)$value) || $value < $minimum || $value > $maximum) {
            throw new InvalidArgumentException("parameter '{$parameter}' must be a finite number from {$minimum} to {$maximum}.");
        }

        return (float)$value;
    }

    public static function integer(mixed $value, string $parameter, ?int $minimum = null, ?int $maximum = null): int
    {
        if (!is_int($value) || ($minimum !== null && $value < $minimum) || ($maximum !== null && $value > $maximum)) {
            throw new InvalidArgumentException("parameter '{$parameter}' must be an integer within the supported range.");
        }

        return $value;
    }

    public static function graphemes(mixed $value, string $parameter = 'text', ?int $limit = null): array
    {
        $text = self::text($value, $parameter);
        $result = [];
        $offset = 0;
        $length = strlen($text);

        while ($offset < $length && ($limit === null || count($result) < $limit)) {
            $result[] = grapheme_extract($text, 1, GRAPHEME_EXTR_COUNT, $offset, $offset);
        }

        return $result;
    }

    /**
     * Returns the transform's result as Markup only when its input was, so `{{ entry.body|heading_anchors }}`
     * prints as HTML without `|raw`, and a plain string stays escaped.
     */
    public static function preserve(mixed $input, string $output): string|Markup
    {
        return $input instanceof Markup ? new Markup($output, 'UTF-8') : $output;
    }

    /**
     * Checks attributes for elements Forest builds. Values are always encoded, but event handlers,
     * inline styles and URLs could still act on a visitor if a template forwarded them.
     */
    public static function attributes(mixed $attributes, string $parameter = 'attributes'): array
    {
        if (!is_array($attributes)) {
            throw new InvalidArgumentException("parameter '{$parameter}' must be a map of attribute names to scalar or null values.");
        }

        foreach ($attributes as $name => $value) {
            if (!is_string($name) || !preg_match('/^[A-Za-z_:][A-Za-z0-9_:.-]*$/D', $name) || (!is_scalar($value) && $value !== null)) {
                throw new InvalidArgumentException("parameter '{$parameter}' must be a map of attribute names to scalar or null values.");
            }

            if (str_starts_with(strtolower($name), 'on') || in_array(strtolower($name), self::UNSAFE_ATTRIBUTES, true)) {
                throw new InvalidArgumentException("parameter '{$parameter}' must not set '{$name}': event handlers, inline styles and URL attributes aren't accepted.");
            }

            if (is_string($value)) {
                self::string($value, $parameter);
            }

            $attributes[$name] = self::ariaValue($name, $value);
        }

        return $attributes;
    }

    /**
     * ARIA states and SVG's `focusable` take the words `true` and `false`. A browser ignores `aria-hidden="1"` or a
     * bare `aria-hidden`, and removing `aria-expanded` for `false` loses the state, so booleans are written as words.
     */
    public static function ariaValue(string $name, mixed $value): mixed
    {
        $name = strtolower($name);

        return is_bool($value) && (str_starts_with($name, 'aria-') || $name === 'focusable') ? ($value ? 'true' : 'false') : $value;
    }

    public static function language(): string
    {
        return Craft::$app->language;
    }

    public static function words(mixed $value, ?string $locale = null, ?int $limit = null): array
    {
        $text = self::text($value);
        $iterator = IntlBreakIterator::createWordInstance($locale ?? self::language());
        $iterator->setText($text);
        $words = [];
        $start = $iterator->first();

        for ($end = $iterator->next(); $end !== IntlBreakIterator::DONE; $start = $end, $end = $iterator->next()) {
            if ($iterator->getRuleStatus() >= IntlBreakIterator::WORD_NONE_LIMIT) {
                $words[] = ['text' => substr($text, $start, $end - $start), 'start' => $start, 'end' => $end];

                if ($limit !== null && count($words) >= $limit) {
                    break;
                }
            }
        }

        return $words;
    }

    /**
     * Reads the text an operation works on. Content problems shouldn't fail a page, so an empty field
     * reads as an empty string and Markup and numbers read as they'd print. Any other object still
     * errors, because calling an arbitrary __toString() would step around sandbox rules.
     */
    public static function text(mixed $value, string $parameter = 'text'): string
    {
        if ($value === null) {
            return '';
        }

        if ($value instanceof Markup || is_scalar($value)) {
            $value = (string)$value;
        }

        return self::string($value, $parameter);
    }

    /**
     * Reads a parameter such as a path, selector or locale, where anything but a string is a template mistake.
     */
    public static function string(mixed $value, string $parameter = 'value'): string
    {
        if (!is_string($value) || preg_match('//u', $value) !== 1) {
            throw new InvalidArgumentException("parameter '{$parameter}' must be a valid UTF-8 string.");
        }

        return $value;
    }
}
