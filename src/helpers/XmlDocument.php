<?php
namespace verbb\forest\helpers;

use verbb\forest\errors\InvalidArgumentException;

use DOMDocument;
use DOMElement;
use Throwable;

class XmlDocument
{
    // Constants
    // =========================================================================

    public const MAX_BYTES = 1048576;

    // Sections whose content is skipped while scanning, with the text that ends each.
    private const SECTIONS = ['<!--' => '-->', '<![CDATA[' => ']]>', '<?' => '?>'];


    // Static Methods
    // =========================================================================

    public static function parse(mixed $xml, string $parameter = 'xml'): DOMDocument
    {
        $xml = Values::string($xml, $parameter);

        if (strlen($xml) > self::MAX_BYTES) {
            throw new InvalidArgumentException("parameter '{$parameter}' must not exceed 1 MiB.");
        }

        self::_scan($xml, $parameter);

        // libxml can report an error for almost every byte of malformed input, and collecting them with
        // libxml_use_internal_errors() keeps them all, hundreds of MB for 1 MiB. A handler only notes
        // whether one was an error: PHP raises libxml errors as E_WARNING and its warnings as E_NOTICE.
        $previous = libxml_use_internal_errors(false);
        $malformed = false;

        set_error_handler(static function(int $severity) use (&$malformed): bool {
            $malformed = $malformed || $severity === E_WARNING;

            return true;
        }, E_WARNING | E_NOTICE);

        try {
            $document = new DOMDocument('1.0', 'UTF-8');
            $loaded = $xml !== '' && $document->loadXML($xml, LIBXML_NONET);
        } finally {
            restore_error_handler();
            libxml_use_internal_errors($previous);
        }

        if (!$loaded || !$document->documentElement || $document->doctype !== null) {
            throw new InvalidArgumentException("parameter '{$parameter}' must contain one well-formed XML root without a DOCTYPE.");
        }

        if ($malformed) {
            throw new InvalidArgumentException("parameter '{$parameter}' contains malformed XML namespaces or markup.");
        }

        return $document;
    }

    public static function attributes(DOMElement $element, mixed $attributes): void
    {
        if (!is_array($attributes)) {
            throw new InvalidArgumentException("parameter 'attributes' must be a scalar attribute map.");
        }

        foreach ($attributes as $name => $value) {
            $name = Values::string($name, 'attribute name');

            if ($name === 'xmlns' || str_starts_with($name, 'xmlns:')) {
                throw new InvalidArgumentException('namespace declarations cannot be changed through attributes.');
            }

            $parts = explode(':', $name);
            $namespace = count($parts) > 1 ? ($element->lookupNamespaceURI($parts[0]) ?? match ($parts[0]) {
                'xlink' => 'http://www.w3.org/1999/xlink',
                'xml' => 'http://www.w3.org/XML/1998/namespace',
                default => null,
            }) : null;

            // DOM validates qualified names and namespace rules even on deletion.
            try {
                $attribute = $element->ownerDocument->createAttributeNS($namespace, $name);
            } catch (Throwable $exception) {
                throw new InvalidArgumentException("parameter 'attributes' contains an invalid qualified name or namespace.", 0, $exception);
            }

            if ($value === null) {
                $element->removeAttribute($name);

                continue;
            }

            $value = Values::ariaValue($name, $value);

            if (!is_scalar($value) || (is_float($value) && !is_finite($value))) {
                throw new InvalidArgumentException('attribute values must be finite scalars or null.');
            }

            $attribute->appendChild($element->ownerDocument->createTextNode(self::text((string)$value, 'attribute value')));
            $element->setAttributeNodeNS($attribute);
        }
    }

    public static function text(mixed $value, string $parameter): string
    {
        $value = Values::string($value, $parameter);

        if (preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x{FFFE}\x{FFFF}]/u', $value)) {
            throw new InvalidArgumentException("parameter '{$parameter}' contains characters XML 1.0 cannot represent.");
        }

        return $value;
    }


    // Private Methods
    // =========================================================================

    /**
     * Rejects a DOCTYPE, any other declaration, unterminated sections and non-UTF-8 input in one pass,
     * before libxml sees it. libxml rescans to the end of the input for each unterminated comment, so
     * malformed input costs it quadratic time. A NUL byte means UTF-16 that would pass as UTF-8 here
     * while libxml read it differently.
     */
    private static function _scan(string $xml, string $parameter): void
    {
        if (str_contains($xml, "\0")) {
            throw new InvalidArgumentException("parameter '{$parameter}' must be UTF-8 XML.");
        }

        $offset = 0;

        while (($start = strpos($xml, '<', $offset)) !== false) {
            $offset = $start + 1;

            foreach (self::SECTIONS as $open => $close) {
                if (substr($xml, $start, strlen($open)) !== $open) {
                    continue;
                }

                $end = strpos($xml, $close, $start + strlen($open));

                if ($end === false) {
                    throw new InvalidArgumentException("parameter '{$parameter}' contains an unterminated comment, CDATA section or processing instruction.");
                }

                $section = substr($xml, $start, $end + strlen($close) - $start);

                if ($open === '<?' && preg_match('/^<\?xml\s.*\bencoding\s*=\s*["\']([^"\']*)/is', $section, $match) && strcasecmp($match[1], 'UTF-8') !== 0) {
                    throw new InvalidArgumentException("parameter '{$parameter}' must be UTF-8 XML.");
                }

                $offset = $end + strlen($close);

                continue 2;
            }

            // Outside a DTD, which Forest refuses, `<!` only starts a comment or a CDATA section.
            if (substr($xml, $start, 2) === '<!') {
                throw new InvalidArgumentException("parameter '{$parameter}' must not contain a DOCTYPE or external entities.");
            }
        }
    }
}
