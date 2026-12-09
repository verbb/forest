<?php
namespace verbb\forest\helpers;

use verbb\forest\errors\InvalidArgumentException;

use DOMDocument;
use DOMDocumentFragment;
use DOMNode;
use DOMNodeList;
use OverflowException;
use UnexpectedValueException;

use Masterminds\HTML5\Serializer\Traverser;

/**
 * Parses and serialises HTML with Masterminds, using Forest's tree builder and output rules. Every HTML
 * transform that writes markup back out goes through here, so the size and nesting limits and the
 * attribute encoding apply to all of them.
 */
class HtmlParser
{
    // Constants
    // =========================================================================

    public const MAX_BYTES = 1048576;

    private const OPTIONS = ['encode_entities' => false, 'disable_html_ns' => false];


    // Properties
    // =========================================================================

    private static ?string $_marker = null;


    // Static Methods
    // =========================================================================

    public static function fragment(string $html, string $parameter = 'html'): DOMDocumentFragment
    {
        return self::_parse($html, true, $parameter)->fragment();
    }

    public static function document(string $html, string $parameter = 'html'): DOMDocument
    {
        return self::_parse($html, false, $parameter)->document();
    }

    /**
     * Writes nodes back out as HTML. Attribute names that a DOM can't hold, such as `@click`, are written as
     * they were parsed, unless `$restoreAttributeNames` is false, for output that another HTML parser reads next.
     */
    public static function serialize(DOMNode|DOMNodeList $node, bool $restoreAttributeNames = true): string
    {
        $stream = fopen('php://temp', 'wb');

        try {
            $rules = new HtmlOutputRules($stream, self::OPTIONS);
            (new Traverser($node, $stream, $rules, self::OPTIONS))->walk();
            // Masterminds releases this too, so the rules and traverser don't keep each other alive.
            $rules->unsetTraverser();

            $html = stream_get_contents($stream, -1, 0);

            return $restoreAttributeNames ? self::restoreAttributeNames($html) : $html;
        } finally {
            fclose($stream);
        }
    }

    /**
     * The name an attribute is stored under when a DOM can't hold its real name. A random marker for the request
     * keeps the placeholder from matching text an author wrote.
     */
    public static function attributePlaceholder(string $name): string
    {
        self::$_marker ??= 'forest' . bin2hex(random_bytes(6));

        return self::$_marker . '-' . bin2hex($name);
    }

    public static function restoreAttributeNames(string $html): string
    {
        if (self::$_marker === null || !str_contains($html, self::$_marker)) {
            return $html;
        }

        return preg_replace_callback('/(?<=\s)' . self::$_marker . '-((?:[0-9a-f]{2})+)(?=[\s=\/>])/', static fn(array $match) => hex2bin($match[1]), $html);
    }


    // Private Methods
    // =========================================================================

    private static function _parse(string $html, bool $fragment, string $parameter): HtmlTreeBuilder
    {
        if (strlen($html) > self::MAX_BYTES) {
            throw new InvalidArgumentException("parameter '{$parameter}' must not exceed 1 MiB.");
        }

        // The parser records and recovers from things like `AT&T` or a stray `</div>`. That's ordinary
        // editor content, so recoverable errors are not reported.
        $builder = new HtmlTreeBuilder($fragment, self::OPTIONS);

        try {
            (new HtmlTokenizer(new HtmlScanner($html, 'UTF-8'), $builder, HtmlTokenizer::CONFORMANT_HTML))->parse();
        } catch (OverflowException $exception) {
            // Thrown here rather than in the builder, so the error names the operation the template called.
            throw new InvalidArgumentException("parameter '{$parameter}' must not nest elements more than " . HtmlTreeBuilder::MAX_DEPTH . ' levels deep.', 0, $exception);
        } catch (UnexpectedValueException $exception) {
            // A browser would read these tags as markup while Forest reads them as text, so the two can't agree.
            throw new InvalidArgumentException("parameter '{$parameter}' must not contain “<” inside an SVG or MathML style or script element.", 0, $exception);
        }

        return $builder;
    }
}
