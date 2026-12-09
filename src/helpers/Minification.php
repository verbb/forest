<?php
namespace verbb\forest\helpers;

use verbb\forest\Forest;
use verbb\forest\errors\InvalidArgumentException;

use yii\web\View as YiiView;

use DOMElement;

use JShrink\Minifier as JsMinifier;
use tubalmartin\CssMin\Minifier as CssMinifier;
use Twig\Markup;
use voku\helper\HtmlMin;

class Minification
{
    // Constants
    // =========================================================================

    public const MAX_BYTES = 262144;


    // Static Methods
    // =========================================================================

    public static function minify(mixed $text, mixed $mode = 'html', mixed $options = [], mixed $enabled = true): string|Markup
    {
        $input = $text;
        $text = Values::text($text);

        if (!in_array($mode, ['html', 'all', 'css', 'js'], true)) {
            throw new InvalidArgumentException("parameter 'mode' must be html, all, css or js.");
        }

        if (!is_bool($enabled)) {
            throw new InvalidArgumentException("parameter 'enabled' must be a boolean.");
        }

        // Minifying only saves bytes, so a long page goes out as it is rather than failing. The HTML minifier
        // parses with libxml, which keeps an error for almost every byte of malformed input, so the limit
        // also bounds that memory.
        if (strlen($text) > self::MAX_BYTES) {
            Forest::warning('Skipped minify: it accepts at most 256 KiB of text.');

            return $input instanceof Markup ? $input : $text;
        }

        if (!is_array($options)) {
            throw new InvalidArgumentException("parameter 'options' must be a map.");
        }

        foreach ($options as $name => $value) {
            if (!in_array($name, ['removeComments', 'collapseWhitespace', 'preserveLicenseComments'], true) || !is_bool($value)) {
                throw new InvalidArgumentException("parameter 'options' accepts boolean removeComments, collapseWhitespace and preserveLicenseComments.");
            }
        }

        if (!$enabled || $text === '') {
            return $input instanceof Markup ? $input : $text;
        }

        $license = $options['preserveLicenseComments'] ?? true;

        if ($mode === 'css') {
            // The upstream default raises PHP limits; a template utility must not.
            return Values::preserve($input, (new CssMinifier(false))->run($text));
        }

        if ($mode === 'js') {
            return Values::preserve($input, JsMinifier::minify($text, ['flaggedComments' => $license]));
        }

        // Craft writes its asset placeholders into layouts as CDATA, which the minifier's parser loses.
        // A special comment gets through both parsers, whatever the comment settings.
        $marker = 'FOREST' . bin2hex(random_bytes(16));
        $placeholders = [];

        foreach ([YiiView::PH_HEAD, YiiView::PH_BODY_BEGIN, YiiView::PH_BODY_END] as $index => $placeholder) {
            $comment = '<!--' . $marker . $index . '-->';
            $text = str_replace($placeholder, $comment, $text);
            $placeholders[$comment] = $placeholder;
        }

        $full = preg_match('/<!doctype\s|<html(?:\s|>)/i', $text) === 1;

        try {
            $document = $full ? HtmlParser::document($text, 'text') : HtmlParser::fragment($text, 'text');
        } catch (InvalidArgumentException $exception) {
            // Too deeply nested to parse safely. Like a long page, it goes out as it is.
            Forest::warning('Skipped minify: ' . $exception->getMessage());

            return $input instanceof Markup ? $input : $text;
        }

        $protected = [];
        $prefix = 'FOREST' . bin2hex(random_bytes(16));

        // Protect raw-text bodies before either serializer touches them. Only
        // explicitly executable JS/CSS is transformed in combined mode.
        $nodes = iterator_to_array($document->childNodes);

        while ($nodes) {
            $node = array_pop($nodes);
            array_push($nodes, ...iterator_to_array($node->childNodes));

            if (!$node instanceof DOMElement || !in_array($node->localName, ['script', 'style'], true)) {
                continue;
            }

            $body = $node->textContent;
            $type = strtolower(trim($node->getAttribute('type')));

            if ($mode === 'all' && !$node->hasAttribute('src')) {
                if ($node->localName === 'style' && in_array($type, ['', 'text/css'], true)) {
                    $body = (string)self::minify($body, 'css', $options);
                } elseif ($node->localName === 'script' && in_array($type, ['', 'module', 'text/javascript', 'application/javascript', 'text/ecmascript', 'application/ecmascript'], true)) {
                    $body = (string)self::minify($body, 'js', $options);
                }
            }

            $token = $prefix . count($protected);
            $protected[$token] = $body;
            $node->textContent = $token;
        }

        // Framework attribute names such as `@click` stay as placeholders until the minifier has finished.
        $html = HtmlParser::serialize($document, false);

        // Browsers only collapse ASCII whitespace, but the minifier collapses every Unicode space. Protect the
        // others, such as the doubled ideographic spaces common in Japanese text, so they keep their width.
        $html = preg_replace_callback('/[\p{Z}\x{85}](?<! )/u', static function(array $match) use ($prefix, &$protected): string {
            $token = $prefix . 'S' . bin2hex($match[0]) . 'S';
            $protected[$token] = $match[0];

            return $token;
        }, $html);

        $minifier = new HtmlMin();
        // Keep attribute values/order, optional tags and quotes. Removing these
        // can alter CSS selectors, framework directives or subsequent parsing.
        $minifier->doOptimizeAttributes(false)->doRemoveOmittedHtmlTags(false)->doRemoveOmittedQuotes(false)
            ->doSortCssClassNames(false)->doSortHtmlAttributes(false)->doRemoveSpacesBetweenTags(false)
            ->doRemoveWhitespaceAroundTags(false)->doRemoveComments($options['removeComments'] ?? true)
            ->doSumUpWhitespace($options['collapseWhitespace'] ?? true)->doMinifyJavaScript(false);

        $minifier->setSpecialHtmlComments($license ? ['!', $marker] : [$marker]);

        return Values::preserve($input, strtr(HtmlParser::restoreAttributeNames($minifier->minify($html)), [...$protected, ...$placeholders]));
    }
}
