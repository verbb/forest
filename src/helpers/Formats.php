<?php
namespace verbb\forest\helpers;

use verbb\forest\errors\InvalidArgumentException;

use DOMDocument;
use DOMElement;
use DOMException;
use DOMNode;
use DOMXPath;

use League\Csv\Reader;
use League\Csv\Writer;

use Twig\Markup;

class Formats
{
    // Static Methods
    // =========================================================================

    public static function csvDecode(mixed $text, mixed $headers = false, mixed $delimiter = ',', mixed $enclosure = '"'): array
    {
        $text = Values::text($text);
        [$delimiter, $enclosure] = self::_dialect($delimiter, $enclosure);
        self::_headers($headers);
        $text = str_starts_with($text, "\xEF\xBB\xBF") ? substr($text, 3) : $text;

        if ($text === '') {
            return [];
        }

        $reader = Reader::fromString(self::_csvLines($text, $delimiter, $enclosure));
        $reader->setDelimiter($delimiter)->setEnclosure($enclosure)->setEscape('')->includeInputBOM();
        $reader->includeEmptyRecords();
        $rows = iterator_to_array($reader->getRecords(), false);

        if ($headers === false) {
            return $rows;
        }

        $header = $headers === true ? (array_shift($rows) ?? []) : $headers;
        self::_headers($header);
        $result = [];

        foreach ($rows as $row) {
            if (count($row) !== count($header)) {
                throw new InvalidArgumentException("parameter 'text' has a row width different from the headers.");
            }

            $result[] = array_combine($header, $row);
        }

        return $result;
    }

    public static function csvEncode(mixed $rows, mixed $headers = false, mixed $delimiter = ',', mixed $enclosure = '"', mixed $newline = "\n"): string
    {
        [$delimiter, $enclosure] = self::_dialect($delimiter, $enclosure);
        self::_headers($headers);

        if (!in_array($newline, ["\n", "\r\n"], true)) {
            throw new InvalidArgumentException("parameter 'newline' must be LF or CRLF.");
        }

        $rows = Values::collection($rows, 'rows');

        if (!$rows) {
            return '';
        }

        $first = reset($rows);
        $header = is_array($headers) ? $headers : null;

        if ($headers === true) {
            if (!is_array($first) || array_is_list($first)) {
                throw new InvalidArgumentException("parameter 'rows' must begin with an associative row when headers=true.");
            }

            // PHP stores numeric-string keys such as `2025` as integers, so read them back as the names they were.
            $header = array_map('strval', array_keys($first));
            self::_headers($header);
        }

        $writer = Writer::fromString();
        $writer->setDelimiter($delimiter)->setEnclosure($enclosure)->setEscape('');
        $writer->setEndOfLine($newline);

        if ($header !== null) {
            $writer->insertOne($header);
        }

        foreach ($rows as $row) {
            if (!is_array($row)) {
                throw new InvalidArgumentException("parameter 'rows' must contain arrays.");
            }

            if ($header !== null) {
                if (count($row) !== count($header)) {
                    throw new InvalidArgumentException("parameter 'rows' has a row width different from the headers.");
                }

                if ($headers === true && array_map('strval', array_keys($row)) !== $header) {
                    throw new InvalidArgumentException("parameter 'rows' must have identical ordered keys when headers=true.");
                }

                if (!array_is_list($row)) {
                    foreach ($header as $key) {
                        if (!array_key_exists($key, $row)) {
                            throw new InvalidArgumentException("parameter 'rows' is missing a named header key.");
                        }
                    }

                    $row = array_map(fn($key) => $row[$key], $header);
                }
            }

            $writer->insertOne(array_map(self::_csvValue(...), array_values($row)));
        }

        return $writer->toString();
    }

    public static function hexEncode(mixed $bytes): string
    {
        return bin2hex(self::_bytes($bytes, 'bytes'));
    }

    public static function hexDecode(mixed $text): string
    {
        $text = self::_bytes($text, 'text');

        if (strlen($text) % 2 !== 0 || preg_match('/^[a-fA-F0-9]*$/D', $text) !== 1) {
            throw new InvalidArgumentException("parameter 'text' must contain an even number of hexadecimal digits.");
        }

        return hex2bin($text);
    }

    public static function base32Encode(mixed $bytes): string
    {
        $bytes = self::_bytes($bytes, 'bytes');
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $buffer = 0;
        $bits = 0;
        $result = '';

        for ($index = 0, $length = strlen($bytes); $index < $length; $index++) {
            $buffer = ($buffer << 8) | ord($bytes[$index]);
            $bits += 8;

            while ($bits >= 5) {
                $bits -= 5;
                $result .= $alphabet[($buffer >> $bits) & 31];
            }

            $buffer &= (1 << $bits) - 1;
        }

        if ($bits > 0) {
            $result .= $alphabet[($buffer << (5 - $bits)) & 31];
        }

        return $result . str_repeat('=', (8 - strlen($result) % 8) % 8);
    }

    public static function base32Decode(mixed $text): string
    {
        if (!Encodings::isBase32($text)) {
            throw new InvalidArgumentException("parameter 'text' must be canonical uppercase RFC4648 Base32 with padding.");
        }

        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $buffer = 0;
        $bits = 0;
        $result = '';
        $text = rtrim($text, '=');

        for ($index = 0, $length = strlen($text); $index < $length; $index++) {
            $buffer = ($buffer << 5) | strpos($alphabet, $text[$index]);
            $bits += 5;

            if ($bits >= 8) {
                $bits -= 8;
                $result .= chr(($buffer >> $bits) & 255);
            }

            $buffer &= (1 << $bits) - 1;
        }

        return $result;
    }

    public static function dataUri(mixed $data, mixed $mime = null, mixed $parameters = []): string
    {
        $data = $data === null || $data instanceof Markup ? (string)$data : self::_bytes($data, 'data');

        if ($mime === null) {
            // SVG is recognised because it's the common case for CSS. Other binary types need a stated type.
            $mime = preg_match('/^\s*(?:<\?xml[^>]*>\s*)?(?:<!--.*?-->\s*)*(?:<!DOCTYPE\s+svg[^>]*>\s*)?<svg[\s>\/]/is', $data)
                ? 'image/svg+xml'
                : (preg_match('//u', $data) ? 'text/plain' : 'application/octet-stream');
        }

        $mime = strtolower(Values::string($mime, 'mime'));

        if (!preg_match('~^[a-z0-9!#$&^_.+-]+/[a-z0-9!#$&^_.+-]+$~D', $mime)) {
            throw new InvalidArgumentException("parameter 'mime' must be a media type such as image/png.");
        }

        if (!is_array($parameters)) {
            throw new InvalidArgumentException("parameter 'parameters' must be a map of names to strings.");
        }

        $uri = 'data:' . $mime;

        foreach ($parameters as $name => $value) {
            if (!is_string($name) || !preg_match('/^[A-Za-z0-9!#$&^_.+-]+$/D', $name) || (!is_string($value) && !is_int($value))) {
                throw new InvalidArgumentException("parameter 'parameters' must be a map of names to strings.");
            }

            $uri .= ';' . $name . '=' . rawurlencode(Values::string((string)$value, 'parameters'));
        }

        // Text stays readable and, for SVG, shorter when percent-encoded. Everything else is base64.
        if (str_starts_with($mime, 'text/') || preg_match('~^(?:image/svg\+xml|application/(?:json|xml)|[^/]+/[^/]+\+(?:json|xml))$~D', $mime)) {
            return $uri . ',' . rawurlencode($data);
        }

        return $uri . ';base64,' . base64_encode($data);
    }

    public static function xmlDecode(mixed $xml): array
    {
        $document = XmlDocument::parse($xml);

        return self::_xmlRecord($document->documentElement, new DOMXPath($document));
    }

    public static function xmlEncode(mixed $node): string
    {
        if (!is_array($node) || ($node['type'] ?? null) !== 'element') {
            throw new InvalidArgumentException("parameter 'node' must be one root element record.");
        }

        $document = new DOMDocument('1.0', 'UTF-8');

        try {
            self::_xmlNode($document, $document, $node, null, 0);
        } catch (DOMException $exception) {
            throw new InvalidArgumentException("parameter 'node' contains an invalid XML name or namespace.", 0, $exception);
        }

        return $document->saveXML();
    }

    private static function _xmlRecord(DOMNode $node, DOMXPath $xpath): array
    {
        if ($node instanceof DOMElement) {
            $attributes = [];

            // DOM keeps namespace declarations separately from ordinary attributes.
            // Capture bindings introduced here, including an explicit default reset.
            foreach ($xpath->query('namespace::*', $node) as $binding) {
                if ($binding->nodeName === 'xmlns:xml') {
                    continue;
                }

                $prefix = $binding->nodeName === 'xmlns' ? null : substr($binding->nodeName, 6);

                if ($node->parentNode instanceof DOMElement && $node->parentNode->lookupNamespaceURI($prefix) === $binding->nodeValue) {
                    continue;
                }

                $attributes[] = ['name' => $binding->nodeName, 'namespace' => 'http://www.w3.org/2000/xmlns/', 'value' => $binding->nodeValue ?? ''];
            }

            foreach ($node->attributes as $attribute) {
                $attributes[] = ['name' => $attribute->nodeName, 'namespace' => $attribute->namespaceURI, 'value' => $attribute->value];
            }

            $children = [];

            foreach ($node->childNodes as $child) {
                $children[] = self::_xmlRecord($child, $xpath);
            }

            return ['type' => 'element', 'name' => $node->nodeName, 'namespace' => $node->namespaceURI, 'attributes' => $attributes, 'children' => $children];
        }

        return match ($node->nodeType) {
            XML_TEXT_NODE => ['type' => 'text', 'value' => $node->nodeValue],
            XML_CDATA_SECTION_NODE => ['type' => 'cdata', 'value' => $node->nodeValue],
            XML_COMMENT_NODE => ['type' => 'comment', 'value' => $node->nodeValue],
            XML_PI_NODE => ['type' => 'pi', 'target' => $node->nodeName, 'value' => $node->nodeValue],
            default => throw new InvalidArgumentException("parameter 'xml' contains an unsupported node type."),
        };
    }

    // Builds top-down. Each element joins its parent before its own attributes and children are added, because
    // libxml invents prefixes such as `default:` when it attaches a finished subtree under a different binding.
    private static function _xmlNode(DOMDocument $document, DOMNode $parent, mixed $record, ?string $defaultNamespace, int $depth): void
    {
        if (!is_array($record) || !isset($record['type']) || !is_string($record['type']) || $depth > 255) {
            throw new InvalidArgumentException("parameter 'node' must contain finite typed XML records within the XML parser depth limit.");
        }

        $keys = match ($record['type']) {
            'element' => ['type', 'name', 'namespace', 'attributes', 'children'],
            'text', 'cdata', 'comment' => ['type', 'value'],
            'pi' => ['type', 'target', 'value'],
            default => throw new InvalidArgumentException("parameter 'node.type' is unsupported."),
        };
        self::_recordKeys($record, $keys);

        if ($record['type'] === 'element') {
            $name = XmlDocument::text($record['name'], 'node.name');
            $namespace = self::_xmlNamespace($record['namespace']);
            $element = $document->createElementNS($namespace, $name);
            $parent->appendChild($element);
            $prefix = $element->prefix;
            $childDefault = $prefix === '' ? $namespace : $defaultNamespace;

            if ($prefix === '' && $namespace === null && $defaultNamespace !== null) {
                $element->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns', '');
            }

            if (!is_array($record['attributes']) || !array_is_list($record['attributes']) || !is_array($record['children']) || !array_is_list($record['children'])) {
                throw new InvalidArgumentException("parameter 'node' attributes and children must be ordered lists.");
            }

            $seen = [];
            $bindings = [$prefix => $namespace ?? ''];

            foreach ($record['attributes'] as $attribute) {
                if (!is_array($attribute)) {
                    throw new InvalidArgumentException("parameter 'node.attributes' must contain attribute records.");
                }

                self::_recordKeys($attribute, ['name', 'namespace', 'value']);
                $attributeName = XmlDocument::text($attribute['name'], 'attribute.name');
                $attributeNamespace = self::_xmlNamespace($attribute['namespace']);
                $value = XmlDocument::text($attribute['value'], 'attribute.value');
                $nameParts = explode(':', $attributeName);
                $key = ($attributeNamespace ?? '') . "\0" . end($nameParts);

                if (isset($seen[$key])) {
                    throw new InvalidArgumentException("parameter 'node.attributes' contains duplicate expanded attribute names.");
                }

                $seen[$key] = true;

                if ($attributeNamespace === 'http://www.w3.org/2000/xmlns/') {
                    $bindingPrefix = $attributeName === 'xmlns' ? '' : substr($attributeName, 6);

                    if (array_key_exists($bindingPrefix, $bindings) && $bindings[$bindingPrefix] !== $value) {
                        throw new InvalidArgumentException('namespace declaration conflicts with its element namespace.');
                    }

                    $bindings[$bindingPrefix] = $value;

                    if ($bindingPrefix === '') {
                        $childDefault = $value === '' ? null : $value;
                    }

                    $element->setAttributeNS($attributeNamespace, $attributeName, $value);
                } else {
                    if (($attributeNamespace !== null && !str_contains($attributeName, ':')) || $attributeName === 'xmlns' || str_starts_with($attributeName, 'xmlns:')) {
                        throw new InvalidArgumentException('attribute namespace requires a consistent qualified name.');
                    }

                    if ($attributeNamespace !== null) {
                        $attributePrefix = $nameParts[0];

                        if (array_key_exists($attributePrefix, $bindings) && $bindings[$attributePrefix] !== $attributeNamespace) {
                            throw new InvalidArgumentException('attribute namespace conflicts with its prefix binding.');
                        }

                        $bindings[$attributePrefix] = $attributeNamespace;
                    }

                    $element->setAttributeNS($attributeNamespace, $attributeName, $value);
                }
            }

            foreach ($record['children'] as $child) {
                self::_xmlNode($document, $element, $child, $childDefault, $depth + 1);
            }

            return;
        }

        $value = XmlDocument::text($record['value'], 'node.value');

        if ($record['type'] === 'comment' && (str_contains($value, '--') || str_ends_with($value, '-'))) {
            throw new InvalidArgumentException('comment value must not contain -- or end with a hyphen.');
        }

        if ($record['type'] === 'cdata' && str_contains($value, ']]>')) {
            throw new InvalidArgumentException('CDATA value must not contain its closing delimiter.');
        }

        if ($record['type'] === 'pi') {
            $target = XmlDocument::text($record['target'], 'node.target');

            if (strtolower($target) === 'xml' || str_contains($target, ':') || str_contains($value, '?>')) {
                throw new InvalidArgumentException('processing instruction target or value is invalid.');
            }

            $parent->appendChild($document->createProcessingInstruction($target, $value));

            return;
        }

        $parent->appendChild(match ($record['type']) {
            'text' => $document->createTextNode($value),
            'cdata' => $document->createCDATASection($value),
            'comment' => $document->createComment($value),
        });
    }

    private static function _xmlNamespace(mixed $namespace): ?string
    {
        if ($namespace === null) {
            return null;
        }

        $namespace = XmlDocument::text($namespace, 'namespace');

        if ($namespace === '') {
            throw new InvalidArgumentException('namespace must be a nonempty URI or null.');
        }

        return $namespace;
    }

    private static function _recordKeys(array $record, array $keys): void
    {
        if (array_diff($keys, array_keys($record)) || array_diff(array_keys($record), $keys)) {
            throw new InvalidArgumentException('XML record has missing or unknown fields.');
        }
    }

    private static function _bytes(mixed $value, string $parameter): string
    {
        if (!is_string($value)) {
            throw new InvalidArgumentException("parameter '{$parameter}' must be a byte string.");
        }

        return $value;
    }

    private static function _headers(mixed $headers): void
    {
        if (is_bool($headers)) {
            return;
        }

        if (!is_array($headers) || !array_is_list($headers)) {
            throw new InvalidArgumentException("parameter 'headers' must be a boolean or a unique string list.");
        }

        foreach ($headers as $header) {
            Values::string($header, 'headers');
        }

        if (count(array_unique($headers, SORT_STRING)) !== count($headers)) {
            throw new InvalidArgumentException("parameter 'headers' contains duplicates.");
        }
    }

    private static function _dialect(mixed $delimiter, mixed $enclosure): array
    {
        foreach (['delimiter' => $delimiter, 'enclosure' => $enclosure] as $name => $value) {
            if (!is_string($value) || strlen($value) !== 1 || in_array($value, ["\r", "\n", "\0"], true)) {
                throw new InvalidArgumentException("parameter '{$name}' must be one non-line-ending byte.");
            }
        }

        if ($delimiter === $enclosure) {
            throw new InvalidArgumentException('delimiter and enclosure must differ.');
        }

        return [$delimiter, $enclosure];
    }

    private static function _csvValue(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        if (!is_scalar($value) || (is_float($value) && !is_finite($value))) {
            throw new InvalidArgumentException("parameter 'rows' must contain finite scalar or null cells.");
        }

        return Values::string((string)$value, 'cell');
    }

    private static function _csvLines(string $text, string $delimiter, string $enclosure): string
    {
        // PHP's CSV reader does not recognize bare CR record endings by default.
        // Normalize only record separators; retain quoted multiline bytes exactly.
        $result = '';
        $quoted = false;
        $fieldStart = true;
        $length = strlen($text);

        for ($index = 0; $index < $length; $index++) {
            $character = $text[$index];

            if ($quoted) {
                if ($character === $enclosure) {
                    if (($text[$index + 1] ?? null) === $enclosure) {
                        $result .= $character . $character;
                        $index++;

                        continue;
                    }

                    $quoted = false;
                }
            } elseif ($character === $delimiter) {
                $fieldStart = true;
            } elseif ($character === "\r" || $character === "\n") {
                if ($character === "\r" && ($text[$index + 1] ?? null) === "\n") {
                    $index++;
                }

                $result .= "\n";
                $fieldStart = true;

                continue;
            } elseif ($fieldStart && $character === $enclosure) {
                $quoted = true;
                $fieldStart = false;
            } elseif ($character !== ' ' && $character !== "\t") {
                $fieldStart = false;
            }

            $result .= $character;
        }

        if ($quoted) {
            throw new InvalidArgumentException("parameter 'text' contains an unclosed CSV enclosure.");
        }

        return $result;
    }
}
