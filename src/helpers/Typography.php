<?php
namespace verbb\forest\helpers;

use verbb\forest\errors\InvalidArgumentException;

use DOMNode;
use DOMElement;
use DOMText;

use Michelf\SmartyPants;
use Twig\Markup;

class Typography
{
    // Constants
    // =========================================================================

    private const ROMAN_DIGITS = ['M' => 1000, 'CM' => 900, 'D' => 500, 'CD' => 400, 'C' => 100, 'XC' => 90, 'L' => 50, 'XL' => 40, 'X' => 10, 'IX' => 9, 'V' => 5, 'IV' => 4, 'I' => 1];

    // Stands in for an untouched inline element in a widow flow, so the text on each side keeps its own spacing.
    private const FLOW_OBJECT = "\u{FFFC}";

    // Inline elements that show content without text of their own.
    private const REPLACED_TAGS = ['audio', 'canvas', 'embed', 'iframe', 'img', 'input', 'object', 'picture', 'select', 'svg', 'textarea', 'video'];


    // Static Methods
    // =========================================================================

    public static function smartPunctuation(mixed $html): string|Markup
    {
        // SmartyPants treats a backslash before punctuation as an escape and removes it, which would change a
        // Windows path or `\--` that an editor typed. Forest keeps text exactly as written apart from the punctuation.
        $engine = new class () extends SmartyPants {
            protected function processEscapes($_)
            {
                return $_;
            }
        };

        return Values::preserve($html, $engine->transform(Values::text($html, 'html')));
    }

    public static function widont(mixed $html, mixed $options = []): string|Markup
    {
        if (!is_array($options) || array_diff(array_keys($options), ['words', 'minWords', 'hyphens', 'squish', 'inlineTags', 'ignoredTags', 'beforeBreak'])) {
            throw new InvalidArgumentException('widow options contain an unknown setting.');
        }

        $count = Values::integer($options['words'] ?? 2, 'words', 2);
        $minimum = Values::integer($options['minWords'] ?? 2, 'minWords', 0);

        foreach (['hyphens', 'squish', 'beforeBreak'] as $key) {
            if (array_key_exists($key, $options) && !is_bool($options[$key])) {
                throw new InvalidArgumentException("widow {$key} must be a boolean.");
            }
        }

        foreach (['inlineTags', 'ignoredTags'] as $key) {
            if (isset($options[$key])) {
                if (!is_array($options[$key]) || !array_is_list($options[$key])) {
                    throw new InvalidArgumentException("widow {$key} must be a list of tag names.");
                }

                foreach ($options[$key] as $tag) {
                    if (!is_string($tag) || !preg_match('/^[a-z][a-z0-9-]*$/D', $tag)) {
                        throw new InvalidArgumentException("widow {$key} must contain lowercase tag names.");
                    }
                }
            }
        }

        $fragment = new HtmlFragment($html);
        $flows = [];
        $flow = [];
        self::_flows($fragment->root, $flow, $flows, $options);
        $flows[] = $flow;

        foreach ($flows as $nodes) {
            $text = self::_flowText($nodes);

            if ($options['squish'] ?? false) {
                preg_match_all('/[\p{Z}\s]+/u', $text, $spaces, PREG_OFFSET_CAPTURE);
                $squished = [];

                foreach ($spaces[0] as [$space, $offset]) {
                    $squished[] = [$offset, $offset + strlen($space), $offset === 0 || $offset + strlen($space) === strlen($text) ? '' : ' '];
                }

                self::_replaceFlow($nodes, $squished);

                $text = self::_flowText($nodes);
            }

            preg_match_all('/[^\p{Z}\s\x{FFFC}]+/u', $text, $matches, PREG_OFFSET_CAPTURE);
            $words = $matches[0];

            if (count($words) < max(2, $minimum)) {
                continue;
            }

            $first = max(0, count($words) - $count);
            $changes = [];

            for ($i = $first; $i < count($words) - 1; $i++) {
                $changes[] = [$words[$i][1] + strlen($words[$i][0]), $words[$i + 1][1], "\u{00A0}"];
            }

            if ($options['hyphens'] ?? false) {
                for ($i = $first; $i < count($words); $i++) {
                    preg_match_all('/-/u', $words[$i][0], $hyphens, PREG_OFFSET_CAPTURE);

                    foreach ($hyphens[0] as [$hyphen, $offset]) {
                        $start = $words[$i][1] + $offset;
                        $changes[] = [$start, $start + 1, "\u{2011}"];
                    }
                }
            }

            self::_replaceFlow($nodes, $changes);
        }

        return Values::preserve($html, $fragment->serialize());
    }

    /**
     * Replaces byte ranges of a flow's text in one pass, including ranges that straddle separate inline
     * text nodes. The ranges must not overlap.
     */
    private static function _replaceFlow(array $nodes, array $changes): void
    {
        usort($changes, static fn($left, $right) => $left[0] <=> $right[0]);

        $count = count($changes);
        $first = 0;
        $offset = 0;
        $inserted = [];

        foreach ($nodes as $node) {
            // A gap that passes an untouched element is replaced on each side of it, so the
            // space after the element isn't lost when the space before it takes the replacement.
            if (!$node instanceof DOMText) {
                $inserted = [];
                $offset += strlen(self::FLOW_OBJECT);

                continue;
            }

            $data = $node->data;
            $length = strlen($data);
            $built = '';
            $cursor = 0;

            for ($i = $first; $i < $count && $changes[$i][0] < $offset + $length; $i++) {
                [$start, $end, $replacement] = $changes[$i];
                $left = max(0, $start - $offset);
                $right = min($length, $end - $offset);

                if ($left >= $right) {
                    continue;
                }

                $built .= substr($data, $cursor, $left - $cursor) . (isset($inserted[$i]) ? '' : $replacement);
                $inserted[$i] = true;
                $cursor = $right;
            }

            if ($cursor > 0) {
                $node->data = $built . substr($data, $cursor);
            }

            $offset += $length;

            while ($first < $count && $changes[$first][1] <= $offset) {
                unset($inserted[$first]);
                $first++;
            }
        }
    }

    private static function _flowText(array $nodes): string
    {
        return implode('', array_map(fn($node) => $node instanceof DOMText ? $node->data : self::FLOW_OBJECT, $nodes));
    }

    public static function softHyphen(mixed $text, mixed $positions): string
    {
        $graphemes = Values::graphemes($text);

        if (!is_array($positions) || !array_is_list($positions)) {
            throw new InvalidArgumentException("parameter 'positions' must be a list of grapheme boundaries.");
        }

        $boundaries = [];

        foreach ($positions as $position) {
            $boundaries[Values::integer($position, 'positions', 0, count($graphemes))] = true;
        }

        $result = '';

        for ($index = 0; $index <= count($graphemes); $index++) {
            $result .= isset($boundaries[$index]) ? "\u{00AD}" : '';
            $result .= $graphemes[$index] ?? '';
        }

        return $result;
    }

    public static function removeSoftHyphens(mixed $text): string
    {
        return str_replace("\u{00AD}", '', Values::text($text));
    }

    public static function nonbreaking(mixed $text, mixed $pairs): string
    {
        $text = Values::text($text);

        if (!is_array($pairs) || !array_is_list($pairs)) {
            throw new InvalidArgumentException("parameter 'pairs' must be a list of literal strings.");
        }

        $replacements = [];

        foreach ($pairs as $pair) {
            $pair = Values::string($pair, 'pairs');

            if ($pair === '') {
                throw new InvalidArgumentException("parameter 'pairs' must not contain empty strings.");
            }

            $replacements[$pair] = str_replace(' ', "\u{00A0}", $pair);
        }

        return strtr($text, $replacements);
    }

    public static function roman(mixed $number): string
    {
        $number = Values::integer($number, 'number', 1, 3999);
        $result = '';

        foreach (self::ROMAN_DIGITS as $digit => $value) {
            while ($number >= $value) {
                $result .= $digit;
                $number -= $value;
            }
        }

        return $result;
    }

    public static function fromRoman(mixed $text): int
    {
        $text = Values::text($text);

        if (!preg_match('/^(?=[MDCLXVI]+$)M{0,3}(CM|CD|D?C{0,3})(XC|XL|L?X{0,3})(IX|IV|V?I{0,3})$/D', $text)) {
            throw new InvalidArgumentException("parameter 'text' must be a canonical uppercase Roman numeral from I to MMMCMXCIX.");
        }

        $number = 0;

        foreach (self::ROMAN_DIGITS as $digit => $value) {
            while (str_starts_with($text, $digit)) {
                $number += $value;
                $text = substr($text, strlen($digit));
            }
        }

        return $number;
    }

    private static function _flows(DOMNode $node, array &$flow, array &$flows, array $options): void
    {
        if ($node instanceof DOMText) {
            $flow[] = $node;

            return;
        }

        $tag = $node instanceof DOMElement ? strtolower($node->localName) : '';
        $skip = in_array($tag, $options['ignoredTags'] ?? ['pre', 'code', 'kbd', 'script', 'style', 'math'], true);

        // Explicitly inline ignored elements stay untouched without splitting
        // the surrounding text flow (for example, an inline image or widget).
        if ($skip && in_array($tag, $options['inlineTags'] ?? [], true)) {
            $flow[] = $node;

            return;
        }

        // An inline image, form control or embed has no text but still sits between words, so it keeps the
        // spaces on each side rather than letting them merge into one gap.
        if (!$skip && in_array($tag, self::REPLACED_TAGS, true) && (!isset($options['inlineTags']) || in_array($tag, $options['inlineTags'], true))) {
            $flow[] = $node;

            return;
        }

        $boundary = $skip || ($tag !== '' && $tag !== 'forest-fragment' && (isset($options['inlineTags']) ? !in_array($tag, $options['inlineTags'], true) : ($tag === 'br' || in_array($tag, HtmlFragment::BLOCK_TAGS, true) || in_array($tag, HtmlFragment::CELL_TAGS, true))));

        if ($boundary && $flow) {
            if ($tag !== 'br' || ($options['beforeBreak'] ?? true)) {
                $flows[] = $flow;
            }

            $flow = [];
        }

        if (!$skip) {
            foreach ($node->childNodes as $child) {
                self::_flows($child, $flow, $flows, $options);
            }
        }

        if ($boundary && $flow) {
            if ($tag !== 'br' || ($options['beforeBreak'] ?? true)) {
                $flows[] = $flow;
            }

            $flow = [];
        }
    }
}
