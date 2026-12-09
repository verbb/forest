<?php
namespace verbb\forest\helpers;

use verbb\forest\errors\InvalidArgumentException;

use craft\helpers\Html as CraftHtml;

use DOMDocument;
use DOMElement;
use DOMXPath;

use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Exception\ExceptionInterface as BaconException;
use BaconQrCode\Renderer\Color\Alpha;
use BaconQrCode\Renderer\Color\ColorInterface;
use BaconQrCode\Renderer\Color\Rgb;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\Fill;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

use Twig\Markup;

class Svg
{
    // Static Methods
    // =========================================================================

    public static function attributes(mixed $svg, mixed $attributes): string|Markup
    {
        $document = self::_parse($svg);
        XmlDocument::attributes($document->documentElement, $attributes);

        return Values::preserve($svg, self::_serialize($document, $document->documentElement));
    }

    public static function title(mixed $svg, mixed $title, mixed $id): string|Markup
    {
        $title = XmlDocument::text($title, 'title');
        $id = self::_id($id);
        $document = self::_parse($svg);
        $root = $document->documentElement;
        $titles = [];
        $oldIds = [];

        foreach ($root->childNodes as $child) {
            if ($child instanceof DOMElement && $child->localName === 'title' && $child->namespaceURI === $root->namespaceURI) {
                $titles[] = $child;
                $oldIds[] = $child->getAttribute('id');
            }
        }

        foreach ($document->getElementsByTagName('*') as $element) {
            if ($element->getAttribute('id') === $id && !in_array($element, $titles, true)) {
                throw new InvalidArgumentException("parameter 'id' conflicts with another SVG element.");
            }
        }

        foreach ($titles as $oldTitle) {
            $root->removeChild($oldTitle);
        }

        $element = $document->createElementNS($root->namespaceURI, 'title');
        $element->setAttribute('id', $id);
        $element->appendChild($document->createTextNode($title));
        $root->insertBefore($element, $root->firstChild);
        $labels = preg_split('/\s+/', trim($root->getAttribute('aria-labelledby')), -1, PREG_SPLIT_NO_EMPTY);
        $labels = array_values(array_diff($labels, $oldIds));
        $labels[] = $id;

        // A titled icon is meant to be announced. Icon sets often ship hidden, and the image role is what makes
        // screen readers use the title consistently.
        $root->removeAttribute('aria-hidden');

        if (!$root->hasAttribute('role')) {
            $root->setAttribute('role', 'img');
        }

        $root->setAttribute('aria-labelledby', implode(' ', array_unique($labels)));

        return Values::preserve($svg, self::_serialize($document, $root));
    }

    public static function dimensions(mixed $svg, mixed $dimensions): string|Markup
    {
        if (!is_array($dimensions) || array_diff(array_keys($dimensions), ['width', 'height', 'viewBox'])) {
            throw new InvalidArgumentException("parameter 'dimensions' may contain only width, height and viewBox.");
        }

        if (isset($dimensions['viewBox'])) {
            $viewBox = $dimensions['viewBox'];
            $numbers = is_string($viewBox) ? preg_split('/[\s,]+/', trim($viewBox), -1, PREG_SPLIT_NO_EMPTY) : $viewBox;

            if (!is_array($numbers) || !array_is_list($numbers) || count($numbers) !== 4) {
                throw new InvalidArgumentException("parameter 'viewBox' must contain four finite numbers.");
            }

            foreach ($numbers as $number) {
                if ((!is_string($number) && !is_int($number) && !is_float($number)) || !preg_match('/^[+-]?(?:[0-9]+\.?[0-9]*|\.[0-9]+)(?:[eE][+-]?[0-9]+)?$/D', (string)$number) || !is_finite((float)$number)) {
                    throw new InvalidArgumentException("parameter 'viewBox' must contain four finite numbers.");
                }
            }

            if ((float)$numbers[2] < 0 || (float)$numbers[3] < 0) {
                throw new InvalidArgumentException("parameter 'viewBox' width and height must not be negative.");
            }

            $dimensions['viewBox'] = implode(' ', $numbers);
        }

        return self::attributes($svg, $dimensions);
    }

    public static function replaceColors(mixed $svg, mixed $replacements): string|Markup
    {
        if (!is_array($replacements)) {
            throw new InvalidArgumentException("parameter 'replacements' must be an exact colour-value map.");
        }

        foreach ($replacements as $from => $to) {
            Values::string($from, 'replacements key');
            XmlDocument::text($to, 'replacements value');
        }

        $document = self::_parse($svg);

        foreach ($document->getElementsByTagName('*') as $node) {
            if ($node->namespaceURI !== $document->documentElement->namespaceURI) {
                continue;
            }

            foreach (['fill', 'stroke'] as $attribute) {
                $value = $node->getAttribute($attribute);

                if ($node->hasAttribute($attribute) && array_key_exists($value, $replacements)) {
                    $node->setAttribute($attribute, $replacements[$value]);
                }
            }
        }

        return Values::preserve($svg, self::_serialize($document, $document->documentElement));
    }

    public static function symbol(mixed $svg, mixed $id): string|Markup|null
    {
        $id = self::_id($id);
        $document = self::_parse($svg);
        $matches = [];

        foreach ($document->getElementsByTagName('*') as $node) {
            if ($node->getAttribute('id') === $id) {
                $matches[] = $node;
            }
        }

        if (count($matches) > 1) {
            throw new InvalidArgumentException("parameter 'id' matches duplicate IDs in the SVG.");
        }

        if (!$matches || $matches[0]->localName !== 'symbol' || $matches[0]->namespaceURI !== $document->documentElement->namespaceURI) {
            return null;
        }

        // Import into a standalone document so namespace declarations inherited
        // from the sprite root travel with the extracted symbol.
        $result = new DOMDocument('1.0', 'UTF-8');
        $result->appendChild($result->importNode($matches[0], true));

        return Values::preserve($svg, self::_serialize($result, $result->documentElement));
    }

    public static function recolor(mixed $svg, mixed $color = 'currentColor'): string|Markup
    {
        $color = XmlDocument::text($color, 'color');
        $document = self::_parse($svg);

        foreach ($document->getElementsByTagName('*') as $node) {
            if ($node->namespaceURI !== $document->documentElement->namespaceURI) {
                continue;
            }

            foreach (['fill', 'stroke'] as $attribute) {
                if ($node->hasAttribute($attribute) && strtolower(trim($node->getAttribute($attribute))) !== 'none') {
                    $node->setAttribute($attribute, $color);
                }
            }
        }

        return Values::preserve($svg, self::_serialize($document, $document->documentElement));
    }

    public static function use(mixed $id, mixed $attributes = []): Markup
    {
        $id = self::_id($id);

        if (!is_array($attributes) || array_key_exists('href', $attributes) || array_key_exists('xlink:href', $attributes)) {
            throw new InvalidArgumentException("parameter 'attributes' must be an SVG attribute map without href overrides.");
        }

        foreach (array_keys($attributes) as $name) {
            if (str_starts_with(strtolower((string)$name), 'on')) {
                throw new InvalidArgumentException("parameter 'attributes' must not set the event handler '{$name}'.");
            }
        }

        $document = new DOMDocument('1.0', 'UTF-8');
        $root = $document->createElementNS('http://www.w3.org/2000/svg', 'svg');
        $document->appendChild($root);
        XmlDocument::attributes($root, $attributes);
        $use = $document->createElementNS($root->namespaceURI, 'use');
        $use->setAttribute('href', '#' . rawurlencode($id));
        $root->appendChild($use);

        return new Markup(self::_serialize($document, $root), 'UTF-8');
    }

    /**
     * XML output writes every empty element as `<span/>`. Inside `foreignObject`, an HTML page reads that as an
     * open tag that swallows what follows, so empty HTML elements keep an explicit end tag. SVG shapes stay
     * self-closed.
     */
    public static function qrCode(mixed $data, mixed $options = []): Markup
    {
        $data = Values::text($data, 'data');

        if (!is_array($options) || array_diff(array_keys($options), ['size', 'margin', 'errorCorrection', 'color', 'background', 'title'])) {
            throw new InvalidArgumentException('QR code options contain an unknown setting.');
        }

        $size = Values::integer($options['size'] ?? 200, 'size', 16, 4096);
        $margin = Values::integer($options['margin'] ?? 4, 'margin', 0, 20);
        $level = $options['errorCorrection'] ?? 'M';

        if (!in_array($level, ['L', 'M', 'Q', 'H'], true)) {
            throw new InvalidArgumentException('QR code errorCorrection must be L, M, Q or H.');
        }

        $title = isset($options['title']) ? Values::string($options['title'], 'title') : null;

        if ($title !== null && trim($title) === '') {
            throw new InvalidArgumentException('QR code title must not be empty.');
        }

        $fill = Fill::uniformColor(self::_qrColor($options['background'] ?? '#ffffff', 'background'), self::_qrColor($options['color'] ?? '#000000', 'color'));

        // An empty field is content rather than a template mistake, so it gives no code instead of failing the page.
        if ($data === '') {
            return new Markup('', 'UTF-8');
        }

        $writer = new Writer(new ImageRenderer(new RendererStyle($size, $margin, null, null, $fill), new SvgImageBackEnd()));

        try {
            // Plain ASCII needs no character set marker, which keeps the full capacity and suits older scanners.
            $svg = $writer->writeString($data, mb_check_encoding($data, 'ASCII') ? 'ISO-8859-1' : 'UTF-8', ErrorCorrectionLevel::valueOf($level));
        } catch (BaconException $exception) {
            throw new InvalidArgumentException("parameter 'data' is too long for a QR code at this error correction level.", 0, $exception);
        }

        // Someone who can't scan the code needs its content in nearby text, so without a title it's hidden from
        // screen readers rather than announced as an unnamed image.
        $attributes = $title === null ? ' aria-hidden="true"' : ' role="img" aria-label="' . CraftHtml::encode($title) . '"';
        $svg = preg_replace('/^\s*<\?xml[^>]*\?>\s*/', '', trim($svg));

        return new Markup(preg_replace('/^<svg\b/', '<svg' . $attributes, $svg, 1), 'UTF-8');
    }

    private static function _qrColor(mixed $value, string $parameter): ColorInterface
    {
        if (is_string($value) && strtolower(trim($value)) === 'transparent') {
            return new Alpha(0, new Rgb(255, 255, 255));
        }

        try {
            $components = Colors::colorComponents($value, 'rgba');
        } catch (InvalidArgumentException $exception) {
            throw new InvalidArgumentException("QR code {$parameter} must be a colour.", 0, $exception);
        }

        $color = new Rgb((int)round($components['red']), (int)round($components['green']), (int)round($components['blue']));
        $alpha = (int)round((float)$components['alpha'] * 100);

        return $alpha < 100 ? new Alpha($alpha, $color) : $color;
    }

    private static function _serialize(DOMDocument $document, DOMElement $node): string
    {
        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('h', 'http://www.w3.org/1999/xhtml');

        foreach ($xpath->query('descendant-or-self::h:*[not(node())]', $node) as $element) {
            if (!isset(CraftHtml::$voidElements[strtolower($element->localName)])) {
                $element->appendChild($document->createTextNode(''));
            }
        }

        return $document->saveXML($node);
    }

    private static function _id(mixed $id): string
    {
        $id = XmlDocument::text($id, 'id');

        if ($id === '' || preg_match('/[\s#]/u', $id)) {
            throw new InvalidArgumentException("parameter 'id' must be nonempty without whitespace or a fragment marker.");
        }

        return $id;
    }

    private static function _parse(mixed $svg): DOMDocument
    {
        $document = XmlDocument::parse($svg instanceof Markup ? (string)$svg : $svg, 'svg');
        $root = $document->documentElement;

        if ($root->localName !== 'svg' || !in_array($root->namespaceURI, [null, 'http://www.w3.org/2000/svg'], true)) {
            throw new InvalidArgumentException("parameter 'svg' must contain an SVG root in its SVG namespace or no namespace.");
        }

        return $document;
    }
}
