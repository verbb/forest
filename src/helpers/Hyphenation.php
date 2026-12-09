<?php
namespace verbb\forest\helpers;

use verbb\forest\Forest;
use verbb\forest\errors\InvalidArgumentException;

use DOMElement;
use DOMNode;
use DOMText;

use Composer\InstalledVersions;
use Twig\Markup;
use Vanderlee\Syllable\Syllable;

class Hyphenation
{
    // Static Methods
    // =========================================================================

    public static function languages(): array
    {
        if (self::$_languages === null) {
            self::$_languages = array_map(fn($file) => substr(basename($file), 5, -4), glob(self::_directory() . '/hyph-*.tex'));
            sort(self::$_languages, SORT_STRING);
        }

        return self::$_languages;
    }

    public static function text(mixed $text, mixed $language = null, mixed $options = []): string
    {
        $text = Values::text($text);

        if (self::_isOversized($text)) {
            return $text;
        }

        $engine = self::_engine($language, $options);
        $encoding = mb_internal_encoding();
        $regexEncoding = mb_regex_encoding();

        try {
            return $text === '' ? '' : self::_hyphenate($engine, $text);
        } finally {
            // phpSyllable selects UTF-8 process-wide when it processes text.
            mb_internal_encoding($encoding);
            mb_regex_encoding($regexEncoding);
        }
    }

    public static function html(mixed $html, mixed $language = null, mixed $options = []): string|Markup
    {
        $input = $html;
        $html = Values::text($html);

        if (self::_isOversized($html)) {
            return $input instanceof Markup ? $input : $html;
        }

        if (preg_match('/<!DOCTYPE|<!ENTITY/i', $html)) {
            throw new InvalidArgumentException('html must be a fragment without DTD or entity declarations.');
        }

        $engine = self::_engine($language, $options);

        if ($html === '') {
            return '';
        }

        $fragment = new HtmlFragment($html);
        $encoding = mb_internal_encoding();
        $regexEncoding = mb_regex_encoding();

        try {
            // Transform text nodes only; never run a second parser over attributes.
            if (!self::_walk($fragment->root, $engine, 0)) {
                Forest::warning('Skipped html_hyphenate: HTML nesting exceeds 128 levels.');

                return $input instanceof Markup ? $input : $html;
            }

            return Values::preserve($input, $fragment->serialize());
        } finally {
            mb_internal_encoding($encoding);
            mb_regex_encoding($regexEncoding);
        }
    }

    /**
     * Hyphenation only changes presentation, so long content goes without it rather than failing.
     */
    private static function _isOversized(string $text): bool
    {
        if (strlen($text) > 65536 || preg_match('/[\p{L}\p{M}\x27\x{2019}]{257}/u', $text)) {
            Forest::warning('Skipped hyphenation: it accepts at most 64 KiB and words of at most 256 letters.');

            return true;
        }

        return false;
    }

    /**
     * The dictionary for the site's language, then for its base language (`de` for `de-CH`), then
     * American English. A site language never fails the page, as hyphenation only adds soft hyphens.
     */
    private static function _siteLanguage(): string
    {
        $language = self::_normalize(Values::language());
        $base = self::_normalize(explode('-', $language)[0]);

        foreach ([$language, $base] as $candidate) {
            if (in_array($candidate, self::languages(), true)) {
                return $candidate;
            }
        }

        return 'en-us';
    }

    private static function _normalize(string $language): string
    {
        $language = strtolower(str_replace('_', '-', $language));

        // There's no generic English pattern set, and `en` is what people reach for.
        return $language === 'en' ? 'en-us' : $language;
    }

    private static function _directory(): string
    {
        return InstalledVersions::getInstallPath('vanderlee/syllable') . '/languages';
    }

    private static function _engine(mixed $language, mixed $options): Syllable
    {
        $language = $language === null ? self::_siteLanguage() : self::_normalize(Values::string($language, 'language'));

        if (!in_array($language, self::languages(), true)) {
            throw new InvalidArgumentException('language must be one of hyphenation_languages(); use a specific locale such as en-us.');
        }

        if (!is_array($options) || array_diff(array_keys($options), ['minWordLength', 'exceptions', 'hyphen'])) {
            throw new InvalidArgumentException('hyphenation options accept minWordLength, exceptions and hyphen only.');
        }

        $minimum = Values::integer($options['minWordLength'] ?? 5, 'minWordLength', 0, 256);
        $hyphen = Values::string($options['hyphen'] ?? "\u{00AD}", 'hyphen');

        if ($hyphen === '' || strlen($hyphen) > 16) {
            throw new InvalidArgumentException('hyphen must contain 1–16 UTF-8 bytes.');
        }

        $exceptions = $options['exceptions'] ?? [];

        if (!is_array($exceptions) || !array_is_list($exceptions) || count($exceptions) > 1000) {
            throw new InvalidArgumentException('exceptions must be a list of at most 1000 hyphenated words.');
        }

        foreach ($exceptions as $word) {
            if (!is_string($word) || strlen($word) > 256 || !preg_match('/^[\p{L}\p{M}]+(?:[-\x{2019}\x27][\p{L}\p{M}]+)*$/uD', $word)) {
                throw new InvalidArgumentException('exceptions must contain words with optional internal hyphens or apostrophes, at most 256 bytes.');
            }
        }

        if (!isset(self::$_sources[$language])) {
            // Bound retained language data. Sources contain patterns, never user text.
            if (count(self::$_sources) >= 2) {
                array_shift(self::$_sources);
            }

            self::$_sources[$language] = new HyphenationSource($language, self::_directory());
        }

        $engine = new Hyphenator(self::$_sources[$language], $hyphen);
        $engine->setMinWordLength($minimum);
        $engine->addHyphenations(array_map(fn($word) => mb_strtolower($word, 'UTF-8'), $exceptions));

        return $engine;
    }

    private static function _hyphenate(Syllable $engine, string $text): string
    {
        // A break inside an email address or URL shows a hyphen that isn't part of it, and copying it gives a
        // wrong address, so those are left whole.
        $parts = preg_split('/(\S+@\S+|\S*:\/\/\S+|(?<!\S)www\.\S+)/u', $text, -1, PREG_SPLIT_DELIM_CAPTURE);
        $result = '';

        foreach ($parts as $index => $part) {
            $result .= $index % 2 === 1 || $part === '' ? $part : $engine->hyphenateText($part);
        }

        return $result;
    }

    private static function _walk(DOMNode $node, Syllable $engine, int $depth): bool
    {
        if ($depth > 128) {
            return false;
        }

        if ($node instanceof DOMElement && (in_array(strtolower($node->tagName), ['script', 'style', 'code', 'pre', 'textarea', 'kbd', 'samp', 'svg', 'math', ...HtmlFragment::RAW_TEXT_TAGS], true) || $node->getAttribute('translate') === 'no' || preg_match('/^\s*(?:mailto|tel):/i', $node->getAttribute('href')))) {
            return true;
        }

        if ($node instanceof DOMText) {
            if (!self::_isOversized($node->data)) {
                $node->data = self::_hyphenate($engine, $node->data);
            }

            return true;
        }

        foreach ($node->childNodes as $child) {
            if (!self::_walk($child, $engine, $depth + 1)) {
                return false;
            }
        }

        return true;
    }


    // Properties
    // =========================================================================

    private static array $_sources = [];


    // Properties
    // =========================================================================

    private static ?array $_languages = null;
}
