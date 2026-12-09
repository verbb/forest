<?php
namespace verbb\forest\helpers;

use Masterminds\HTML5\Serializer\OutputRules;

/**
 * Masterminds' serialiser with `<` and `>` encoded in attribute values. Leaving them raw is valid HTML,
 * but a browser ends a `<noscript>` at the first `</noscript>` it meets, even inside a quoted attribute.
 * Parsing decodes `&lt;/noscript&gt;` in an attribute, so writing it back raw would turn escaped text
 * into live markup.
 */
class HtmlOutputRules extends OutputRules
{
    // Protected Methods
    // =========================================================================

    protected function escape($text, $attribute = false): string
    {
        $text = parent::escape($text, $attribute);

        return $attribute ? str_replace(['<', '>'], ['&lt;', '&gt;'], $text) : $text;
    }
}
