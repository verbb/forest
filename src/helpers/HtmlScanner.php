<?php
namespace verbb\forest\helpers;

use Masterminds\HTML5\Parser\Scanner;

/**
 * Masterminds' scanner without error positions. The tokenizer asks for the line and column of every recoverable
 * error, and each answer walks back through the input, so text full of bare `&` or `&#` took quadratic time.
 * Forest discards the error list, so the positions are never read.
 */
class HtmlScanner extends Scanner
{
    // Public Methods
    // =========================================================================

    public function currentLine()
    {
        return 0;
    }

    public function columnOffset()
    {
        return 0;
    }
}
