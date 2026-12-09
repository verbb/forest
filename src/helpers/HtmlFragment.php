<?php
namespace verbb\forest\helpers;

use verbb\forest\errors\InvalidArgumentException;

use DOMElement;
use DOMNode;
use DOMXPath;
use Throwable;

use Symfony\Component\CssSelector\CssSelectorConverter;
use Twig\Markup;

class HtmlFragment
{
    // Constants
    // =========================================================================

    // Elements that mean something with no text inside: replaced and embedded content, form controls and table cells.
    public const MEANINGFUL_TAGS = ['audio', 'button', 'canvas', 'datalist', 'embed', 'iframe', 'img', 'input', 'label', 'meter', 'object', 'optgroup', 'option', 'output', 'picture', 'progress', 'select', 'td', 'textarea', 'th', 'video'];

    // The serialiser writes the text in these without encoding it, so Forest must not add to it.
    public const RAW_TEXT_TAGS = ['iframe', 'noembed', 'noframes', 'noscript', 'plaintext', 'xmp'];
    public const BLOCK_TAGS = ['address', 'article', 'aside', 'blockquote', 'caption', 'dd', 'details', 'div', 'dl', 'dt', 'fieldset', 'figcaption', 'figure', 'footer', 'form', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'header', 'hr', 'legend', 'li', 'main', 'menu', 'nav', 'ol', 'p', 'pre', 'search', 'section', 'summary', 'table', 'tbody', 'tfoot', 'thead', 'tr', 'ul'];

    // Table cells sit side by side, so their text is separated by a space rather than a line.
    public const CELL_TAGS = ['td', 'th'];


    // Properties
    // =========================================================================

    public readonly DOMElement $root;


    // Public Methods
    // =========================================================================

    public function __construct(mixed $html)
    {
        $fragment = HtmlParser::fragment(Values::text($html, 'html'));

        // Keep SVG/MathML namespaces. The parser's disable_html_ns option removes
        // those too, so normalize only HTML elements for unprefixed CSS matching.
        $this->_normalizeHtmlNamespace($fragment);
        $document = $fragment->ownerDocument;
        $this->root = $document->createElement('forest-fragment');
        $document->appendChild($this->root);

        if ($fragment->hasChildNodes()) {
            $this->root->appendChild($fragment);
        }
    }

    public function select(mixed $selector, bool $outermost = false): array
    {
        $selector = Values::string($selector, 'selector');

        if (trim($selector) === '') {
            throw new InvalidArgumentException("parameter 'selector' must not be empty.");
        }

        try {
            // Starting from the wrapper itself lets position selectors such as `p:first-child` reach top-level
            // elements, whose parent is the wrapper. The wrapper is removed from the matches below.
            $expression = (new CssSelectorConverter())->toXPath($selector, 'descendant-or-self::');
            $xpath = new DOMXPath($this->root->ownerDocument);
            $xpath->registerNamespace('svg', 'http://www.w3.org/2000/svg');
            $xpath->registerNamespace('math', 'http://www.w3.org/1998/Math/MathML');
            set_error_handler(static function(int $severity, string $message): never {
                throw new InvalidArgumentException($message);
            }, E_WARNING);

            try {
                $matches = $xpath->query($expression, $this->root);
            } finally {
                restore_error_handler();
            }

            if ($matches === false) {
                throw new InvalidArgumentException('Invalid selector expression.');
            }
        } catch (Throwable $exception) {
            throw new InvalidArgumentException("parameter 'selector' must be a supported CSS selector.", 0, $exception);
        }

        $nodes = array_values(array_filter(iterator_to_array($matches), fn(DOMNode $node) => $node !== $this->root));

        if (!$outermost) {
            return $nodes;
        }

        $matched = [];

        foreach ($nodes as $node) {
            $matched[spl_object_id($node)] = true;
        }

        return array_values(array_filter($nodes, function(DOMNode $node) use ($matched) {
            for ($parent = $node->parentNode; $parent && $parent !== $this->root; $parent = $parent->parentNode) {
                if (isset($matched[spl_object_id($parent)])) {
                    return false;
                }
            }

            return true;
        }));
    }

    public function serialize(?DOMNode $node = null): string
    {
        if ($node !== null) {
            return HtmlParser::serialize($node);
        }

        // One stream and traverser for every top-level node, which is
        // noticeably faster than serialising each one on its own.
        return HtmlParser::serialize($this->root->childNodes);
    }


    /**
     * Whether an element means something on its own, even with no text. SVG and MathML content always does,
     * and so does an `<i>` with a class, which is the usual way to write an icon. An accessible name, a role or a
     * live region does too, as with a labelled icon link or a region a script announces updates in. A custom
     * element, whose name always contains a hyphen, is a web component that renders its own content.
     */
    public function isMeaningful(DOMElement $node): bool
    {
        return $node->namespaceURI !== null
            || in_array(strtolower($node->localName), self::MEANINGFUL_TAGS, true)
            || str_contains($node->localName, '-')
            || (strtolower($node->localName) === 'i' && $node->hasAttribute('class'))
            || $node->hasAttribute('aria-label')
            || $node->hasAttribute('aria-labelledby')
            || $node->hasAttribute('role')
            || $node->hasAttribute('aria-live');
    }

    public function hasMeaningfulElement(): bool
    {
        foreach ($this->select('*') as $node) {
            if ($this->isMeaningful($node)) {
                return true;
            }
        }

        return false;
    }


    // Private Methods
    // =========================================================================

    private function _normalizeHtmlNamespace(DOMNode $parent): void
    {
        // Walking siblings one at a time keeps a single PHP wrapper alive per level. Collecting the children
        // first holds one for every node, which costs over 100 MB on a wide 1 MiB fragment.
        for ($node = $parent->firstChild; $node; $node = $next) {
            $next = $node->nextSibling;
            $this->_normalizeHtmlNamespace($node);

            if ($node instanceof DOMElement && $node->namespaceURI === 'http://www.w3.org/1999/xhtml') {
                $replacement = $node->ownerDocument->createElement($node->localName);

                foreach ($node->attributes as $attribute) {
                    $replacement->setAttributeNodeNS($attribute->cloneNode());
                }

                while ($node->firstChild) {
                    $replacement->appendChild($node->firstChild);
                }

                $parent->replaceChild($replacement, $node);
            }
        }
    }
}
