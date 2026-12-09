<?php
namespace verbb\forest\helpers;

use Masterminds\HTML5\Parser\ParseError;
use Masterminds\HTML5\Parser\Tokenizer;

/**
 * Masterminds' tokenizer, brought closer to how a browser reads HTML in three places.
 *
 * - Attribute names such as Alpine's `@click` or Angular's `[disabled]` can't be stored in a DOM, so the parent
 *   drops them. They're kept under a placeholder name that `HtmlParser::serialize()` writes back as written.
 * - A `<` that doesn't start a tag, as in `< $5` or `<3`, stays in the text instead of disappearing.
 * - Legacy named references written without a semicolon, such as `&copy 2026`, are decoded in text.
 */
class HtmlTokenizer extends Tokenizer
{
    // Constants
    // =========================================================================

    // The references HTML lets text use without a semicolon, from the HTML 4 set.
    private const LEGACY_REFERENCES = ['AElig', 'AMP', 'Aacute', 'Acirc', 'Agrave', 'Aring', 'Atilde', 'Auml', 'COPY', 'Ccedil', 'ETH', 'Eacute', 'Ecirc', 'Egrave', 'Euml', 'GT', 'Iacute', 'Icirc', 'Igrave', 'Iuml', 'LT', 'Ntilde', 'Oacute', 'Ocirc', 'Ograve', 'Oslash', 'Otilde', 'Ouml', 'QUOT', 'REG', 'THORN', 'Uacute', 'Ucirc', 'Ugrave', 'Uuml', 'Yacute', 'aacute', 'acirc', 'acute', 'aelig', 'agrave', 'amp', 'aring', 'atilde', 'auml', 'brvbar', 'ccedil', 'cedil', 'cent', 'copy', 'curren', 'deg', 'divide', 'eacute', 'ecirc', 'egrave', 'eth', 'euml', 'frac12', 'frac14', 'frac34', 'gt', 'iacute', 'icirc', 'iexcl', 'igrave', 'iquest', 'iuml', 'laquo', 'lt', 'macr', 'micro', 'middot', 'nbsp', 'not', 'ntilde', 'oacute', 'ocirc', 'ograve', 'ordf', 'ordm', 'oslash', 'otilde', 'ouml', 'para', 'plusmn', 'pound', 'quot', 'raquo', 'reg', 'sect', 'shy', 'sup1', 'sup2', 'sup3', 'szlig', 'thorn', 'times', 'uacute', 'ucirc', 'ugrave', 'uml', 'uuml', 'yacute', 'yen', 'yuml'];


    // Protected Methods
    // =========================================================================

    protected function consumeData()
    {
        if ($this->textMode === 0 && $this->scanner->current() === '<') {
            $next = $this->scanner->peek();

            // Only a letter, `!`, `/` or `?` can follow a `<` that opens markup. Anything else is text.
            if ($next === false || !preg_match('/^[A-Za-z!\/?]$/', $next)) {
                $this->buffer('<');
                $this->scanner->consume();

                return $this->carryOn;
            }
        }

        return parent::consumeData();
    }

    protected function decodeCharacterReference($inAttribute = false)
    {
        $result = parent::decodeCharacterReference($inAttribute);

        if ($result !== '&' || $inAttribute || $this->scanner->current() === false) {
            return $result;
        }

        // The parent leaves the scanner just after the `&` when it finds no reference ending in a semicolon.
        // Take the longest legacy name at the start of the following letters, as a browser does.
        $run = $this->scanner->getAsciiAlphaNum();

        for ($length = min(strlen($run), 6); $length > 1; $length--) {
            $name = substr($run, 0, $length);

            if (in_array($name, self::LEGACY_REFERENCES, true)) {
                $this->scanner->unconsume(strlen($run) - $length);

                return html_entity_decode('&' . $name . ';', ENT_QUOTES | ENT_HTML5, 'UTF-8');
            }
        }

        $this->scanner->unconsume(strlen($run));

        return '&';
    }

    protected function attribute(&$attributes)
    {
        $tok = $this->scanner->current();

        if ('/' === $tok || '>' === $tok || false === $tok) {
            return false;
        }

        if ('<' === $tok) {
            $this->parseError("Unexpected '<' inside of attributes list.");
            $this->scanner->unconsume();

            throw new ParseError('Start tag inside of attribute.');
        }

        $name = strtolower($this->scanner->charsUntil("/>=\n\f\t "));

        if ($name === '') {
            $tok = $this->scanner->current();
            $this->parseError('Expected an attribute name, got %s.', $tok);
            $name = $tok;
            $this->scanner->consume();
        }

        // DOM refuses these characters in a name, but browsers accept them, and front-end frameworks use them.
        if (preg_match("/[\x1-\x2C\\/\x3B-\x40\x5B-\x5E\x60\x7B-\x7F]/u", $name) || preg_match('/^[0-9.-]/u', $name)) {
            $name = HtmlParser::attributePlaceholder($name);
        }

        $this->scanner->whitespace();
        $value = $this->attributeValue();

        if (!array_key_exists($name, $attributes)) {
            $attributes[$name] = $value;
        }

        return true;
    }
}
