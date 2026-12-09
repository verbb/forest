<?php
namespace verbb\forest\helpers;

use DOMElement;
use OverflowException;
use UnexpectedValueException;

use Masterminds\HTML5\Elements;
use Masterminds\HTML5\Parser\DOMTreeBuilder;

/**
 * Masterminds' tree builder with a nesting limit and constant-time closing. Upstream, `autoclose()` walks
 * every ancestor on each block start tag and each end tag, so deeply nested input costs quadratic time.
 * This keeps an index of the open elements instead, synced lazily from the parser's own insertion point,
 * so each element is added and removed once.
 */
class HtmlTreeBuilder extends DOMTreeBuilder
{
    // Constants
    // =========================================================================

    // Browsers stop nesting at the same depth (Blink's parser limit), so real markup never reaches it.
    public const MAX_DEPTH = 512;


    // Properties
    // =========================================================================

    // Open elements, outermost first, with lookups by object ID and by tag name.
    private array $_stack = [];
    private array $_index = [];
    private array $_positions = [];

    // Positions of open elements whose insertion would have closed an open <p>.
    private array $_boundaries = [];


    // Public Methods
    // =========================================================================

    public function startTag($name, $attributes = [], $selfClosing = false)
    {
        $foreign = in_array($this->insertMode, [static::IM_IN_SVG, static::IM_IN_MATHML], true);
        $mask = parent::startTag($name, $attributes, $selfClosing);
        $this->_sync();

        if (count($this->_stack) > self::MAX_DEPTH) {
            throw new OverflowException('HTML nests elements more than ' . self::MAX_DEPTH . ' levels deep.');
        }

        // Masterminds picks a text mode by tag name alone, but a browser reads an SVG or MathML `title` as
        // ordinary markup. Reading it as text would let a `</title>` inside an attribute end it early.
        if ($foreign && is_int($mask) && strtolower($name) === 'title') {
            $mask &= ~Elements::TEXT_RCDATA;
        }

        return $mask;
    }

    public function text($data)
    {
        // A browser reads SVG and MathML `style` and `script` as markup, while this parser reads them as text that
        // the serialiser writes back raw. The two only agree when the text has no tags in it.
        $current = $this->current;

        if ($current instanceof DOMElement && $current->namespaceURI !== null && in_array(strtolower($current->localName), ['style', 'script'], true) && str_contains($data, '<')) {
            throw new UnexpectedValueException('Foreign raw text contains a tag.');
        }

        parent::text($data);
    }


    // Protected Methods
    // =========================================================================

    protected function autoclose($tagName)
    {
        $this->_sync();
        $position = $this->_positions[$tagName] ?? [];
        $position = $position ? end($position) : null;

        if ($position === null) {
            return false;
        }

        if ($tagName === 'p') {
            // Upstream stops at the nearest AUTOCLOSE_P ancestor other than the current element, as
            // inserting it already closed any <p> above. A <p> is one of those, so it can be the boundary.
            $boundaries = $this->_boundaries;
            $boundary = array_pop($boundaries);

            if ($boundary === count($this->_stack) - 1) {
                $boundary = array_pop($boundaries);
            }

            if ($boundary !== null && $boundary > $position) {
                return false;
            }
        }

        $this->current = $this->_stack[$position]->parentNode;

        return true;
    }


    // Private Methods
    // =========================================================================

    /**
     * Brings the index in line with the insertion point. Walking up from it stops at the first element
     * already indexed, and everything indexed above that element has been closed.
     */
    private function _sync(): void
    {
        $node = $this->current;
        $opened = [];

        while ($node instanceof DOMElement && !isset($this->_index[spl_object_id($node)])) {
            $opened[] = $node;
            $node = $node->parentNode;
        }

        $keep = $node instanceof DOMElement ? $this->_index[spl_object_id($node)] + 1 : 0;

        while (count($this->_stack) > $keep) {
            $element = array_pop($this->_stack);
            unset($this->_index[spl_object_id($element)]);
            array_pop($this->_positions[$element->tagName]);

            if (end($this->_boundaries) === count($this->_stack)) {
                array_pop($this->_boundaries);
            }
        }

        foreach (array_reverse($opened) as $element) {
            $position = count($this->_stack);
            $this->_stack[] = $element;
            $this->_index[spl_object_id($element)] = $position;
            $this->_positions[$element->tagName][] = $position;

            if (Elements::isA($element->tagName, Elements::AUTOCLOSE_P)) {
                $this->_boundaries[] = $position;
            }
        }
    }
}
