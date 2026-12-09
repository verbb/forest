<?php
namespace verbb\forest\helpers;

use verbb\forest\errors\InvalidArgumentException;

use craft\helpers\Html;

use DOMText;
use DOMElement;
use DOMNode;

use Twig\Markup;

class Obfuscation
{
    // Static Methods
    // =========================================================================

    public static function obfuscate(mixed $text): Markup
    {
        $escaped = Html::encode(Values::text($text));
        preg_match_all('/&(?:amp|lt|gt|quot|#0*39);|./us', $escaped, $matches);
        $result = '';

        foreach ($matches[0] as $character) {
            // Convert the escaped entity as one character reference, so the browser
            // displays the original text without interpreting it as authored markup.
            $character = html_entity_decode($character, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $result .= '&#' . mb_ord($character, 'UTF-8') . ';';
        }

        return new Markup($result, 'UTF-8');
    }

    public static function email(mixed $email, mixed $label = null, mixed $attributes = []): Markup
    {
        $email = Values::text($email, 'email');

        // An empty optional field prints nothing, but a filled-in bad address is still an error.
        if ($email === '') {
            return new Markup('', 'UTF-8');
        }

        if (!self::_isEmail($email)) {
            throw new InvalidArgumentException("parameter 'email' must have valid email syntax.");
        }

        $label = $label === null ? $email : Values::string($label, 'label');

        // A blank optional label field would otherwise give an invisible link with no name.
        if (trim($label) === '') {
            $label = $email;
        }

        $attributes = Values::attributes($attributes);

        return new Markup('<a href="' . self::obfuscate('mailto:' . $email) . '"' . Html::renderTagAttributes($attributes) . '>' . self::obfuscate($label) . '</a>', 'UTF-8');
    }

    public static function html(mixed $html, mixed $mode = 'emails', mixed $link = false): string|Markup
    {
        if (!in_array($mode, ['emails', 'mailtos', 'plaintext', 'text'], true)) {
            throw new InvalidArgumentException("parameter 'mode' must be emails, mailtos, plaintext or text.");
        }

        if (!is_bool($link)) {
            throw new InvalidArgumentException("parameter 'link' must be a boolean.");
        }

        $fragment = new HtmlFragment($html);
        $replacements = [];
        $prefix = 'FOREST' . bin2hex(random_bytes(16));
        $replace = static function(string $value) use (&$replacements, $prefix): string {
            $key = $prefix . count($replacements) . 'END';
            $replacements[$key] = $value;

            return $key;
        };
        $walk = static function(DOMNode $node, bool $insideLink = false) use (&$walk, $mode, $link, $replace): void {
            if ($node instanceof DOMElement) {
                $tag = strtolower($node->localName);

                if (in_array($tag, ['script', 'style', 'code', 'pre', 'textarea', 'noscript'], true)) {
                    return;
                }

                $insideLink = $insideLink || $tag === 'a';

                if ($tag === 'a' && in_array($mode, ['emails', 'mailtos', 'text'], true) && str_starts_with(strtolower($node->getAttribute('href')), 'mailto:')) {
                    $node->setAttribute('href', $replace((string)self::obfuscate($node->getAttribute('href'))));
                }
            }

            if ($node instanceof DOMText) {
                if ($mode === 'text') {
                    $node->data = $replace((string)self::obfuscate($node->data));
                } elseif ($mode !== 'mailtos' && !($mode === 'plaintext' && $insideLink)) {
                    // Match raw text before escaping, so an address containing '&'
                    // is not mistaken for the start of an HTML entity.
                    // Domain labels may be internationalised, as in `info@müller.de`.
                    preg_match_all('/[a-z0-9.!#$%&\x27*+\\/=?^_`{|}~-]+@[\p{L}\p{N}](?:[\p{L}\p{N}.-]*[\p{L}\p{N}])?\.[a-z]{2,}/iu', $node->data, $matches, PREG_OFFSET_CAPTURE);

                    $data = $node->data;
                    $built = '';
                    $cursor = 0;

                    // Build the new text in one pass. Rewriting the node for each address is quadratic.
                    foreach ($matches[0] as [$address, $offset]) {
                        if (self::_isEmail($address)) {
                            $output = $link && !$insideLink ? self::email($address) : self::obfuscate($address);
                            $built .= substr($data, $cursor, $offset - $cursor) . $replace((string)$output);
                            $cursor = $offset + strlen($address);
                        }
                    }

                    if ($cursor > 0) {
                        $node->data = $built . substr($data, $cursor);
                    }
                }

                return;
            }

            foreach ($node->childNodes as $child) {
                $walk($child, $insideLink);
            }
        };

        $walk($fragment->root);

        // DOM serializers normalise numeric references back to characters. Replace
        // collision-resistant placeholders only after serialisation. The result
        // stays an ordinary string because surrounding authored HTML is not safe.
        return Values::preserve($html, strtr($fragment->serialize(), $replacements));
    }


    // Private Methods
    // =========================================================================

    /**
     * Craft's Email field stores internationalised addresses in their Unicode form, such as `info@müller.de`, so
     * the domain is checked in its ASCII form, as Craft's own validator does.
     */
    private static function _isEmail(string $email): bool
    {
        if (Predicates::email($email)) {
            return true;
        }

        $at = strrpos($email, '@');

        if ($at === false || !function_exists('idn_to_ascii')) {
            return false;
        }

        $domain = idn_to_ascii(substr($email, $at + 1), IDNA_NONTRANSITIONAL_TO_ASCII, INTL_IDNA_VARIANT_UTS46);

        return $domain !== false && filter_var(substr($email, 0, $at) . '@' . $domain, FILTER_VALIDATE_EMAIL, FILTER_FLAG_EMAIL_UNICODE) !== false;
    }
}
