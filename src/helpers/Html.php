<?php
namespace verbb\forest\helpers;

use verbb\forest\Forest;
use verbb\forest\errors\InvalidArgumentException;

use Craft;
use craft\helpers\Html as CraftHtml;
use craft\helpers\StringHelper;

use yii\web\View as YiiView;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;
use DOMComment;
use DOMXPath;

use League\HTMLToMarkdown\Converter\TableConverter;
use League\HTMLToMarkdown\HtmlConverter;
use TijsVerkoyen\CssToInlineStyles\CssToInlineStyles;
use Twig\Markup;

class Html
{
    // Constants
    // =========================================================================

    // The CSS inliner and Markdown converter parse with libxml, which keeps an error for almost every byte of
    // malformed input: about 100 MB for 1 MiB. This keeps the worst case to about a quarter of that.
    private const MAX_TRANSFORM_BYTES = 262144;

    // A browser reads the content of these as text, which the serialiser writes out without encoding. Moving
    // decoded text or markup into one would let it end the element early, so they can't be created.
    private const TEXT_CONTENT_TAGS = ['script', 'style', 'title', 'textarea', ...HtmlFragment::RAW_TEXT_TAGS];


    // Static Methods
    // =========================================================================

    public static function inlineCss(mixed $html, mixed $css = ''): string|Markup
    {
        $input = $html;
        $html = Values::text($html, 'html');
        $css = Values::text($css, 'css');

        // Inlining only changes presentation, so a long page keeps its markup rather than failing.
        if (strlen($html) + strlen($css) > self::MAX_TRANSFORM_BYTES) {
            Forest::warning('Skipped html_inline_css: combined HTML and CSS exceed 256 KiB.');

            return $input instanceof Markup ? $input : $html;
        }

        self::_checkDoctype($html);

        if (trim($html) === '') {
            return '';
        }

        $document = preg_match('/<!doctype\s|<(?:html|head|body)(?:\s|>)/i', $html) === 1;
        self::_checkForeign($html, $document);

        // Craft inserts Yii asset placeholders into captured page templates.
        // Comments survive both HTML parsers without exposing those markers.
        $placeholders = [];
        $prefix = bin2hex(random_bytes(16));

        foreach ([YiiView::PH_HEAD, YiiView::PH_BODY_BEGIN, YiiView::PH_BODY_END] as $index => $placeholder) {
            $marker = '<!--forest-inline-' . $prefix . '-' . $index . '-->';
            $html = str_replace($placeholder, $marker, $html);
            $placeholders[$marker] = $placeholder;
        }

        $html = self::_forLibxml($html, $document);
        $errors = libxml_use_internal_errors(true);

        try {
            // An explicit body keeps leading style tags and text in the fragment.
            $page = $document ? $html : '<!DOCTYPE html><html><head></head><body>' . $html . '</body></html>';
            $result = (new CssToInlineStyles())->convert($page, $css);

            if ($document) {
                return Values::preserve($input, HtmlParser::restoreAttributeNames(strtr($result, $placeholders)));
            }

            $dom = new DOMDocument('1.0', 'UTF-8');
            $dom->loadHTML(mb_encode_numericentity($result, [0x80, 0x10FFFF, 0, 0x1FFFFF], 'UTF-8'), LIBXML_NONET);
            $body = $dom->getElementsByTagName('body')->item(0);
            $fragment = '';

            foreach ($body?->childNodes ?? [] as $child) {
                $fragment .= $dom->saveHTML($child);
            }

            return Values::preserve($input, HtmlParser::restoreAttributeNames(strtr($fragment, $placeholders)));
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($errors);
        }
    }

    public static function toMarkdown(mixed $html, mixed $options = []): string
    {
        $html = Values::text($html, 'html');

        if (strlen($html) > self::MAX_TRANSFORM_BYTES) {
            throw new InvalidArgumentException("parameter 'html' must not exceed 256 KiB.");
        }

        self::_checkDoctype($html);

        if (!is_array($options)) {
            throw new InvalidArgumentException('Markdown options must be a map.');
        }

        $booleans = ['stripTags', 'stripPlaceholderLinks', 'hardBreak', 'preserveComments', 'useAutolinks', 'tables'];
        $choices = ['headerStyle' => ['atx', 'setext'], 'boldStyle' => ['**', '__'], 'italicStyle' => ['*', '_'], 'listItemStyle' => ['-', '*', '+'], 'tableCaptionSide' => ['top', 'bottom', null]];

        foreach ($options as $name => $value) {
            if (in_array($name, $booleans, true) && is_bool($value)) {
                continue;
            }

            if (isset($choices[$name]) && in_array($value, $choices[$name], true)) {
                continue;
            }

            if ($name === 'removeNodes' && is_array($value) && array_is_list($value) && count($value) <= 100) {
                foreach ($value as $tag) {
                    self::_tag($tag);
                }

                continue;
            }

            throw new InvalidArgumentException('Unknown Markdown option or unsupported option value: ' . $name);
        }

        $config = ['header_style' => 'atx', 'bold_style' => '**', 'italic_style' => '_', 'strip_tags' => true, 'remove_nodes' => 'script style', 'suppress_errors' => true];

        foreach ($options as $name => $value) {
            if ($name === 'tables') {
                continue;
            }

            $key = strtolower(preg_replace('/[A-Z]/', '_$0', $name));
            $config[$key] = $name === 'removeNodes' ? implode(' ', array_map('strtolower', $value)) : $value;
        }

        $converter = new HtmlConverter($config);
        $converter->getEnvironment()->addConverter(new MarkdownBlockConverter());

        if ($options['tables'] ?? true) {
            $converter->getEnvironment()->addConverter(new TableConverter());
        }

        $html = self::_forLibxml($html, preg_match('/<!doctype\s|<(?:html|head|body)(?:\s|>)/i', $html) === 1);

        // The upstream parser changes libxml's process-wide error mode.
        // Restore it even after malformed input or a conversion failure.
        $errors = libxml_use_internal_errors(true);

        try {
            return HtmlParser::restoreAttributeNames($converter->convert($html));
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($errors);
        }
    }

    public static function select(mixed $html, mixed $selector): array
    {
        $fragment = new HtmlFragment($html);

        return array_map(fn($node) => $fragment->serialize($node), $fragment->select($selector, true));
    }

    public static function attributes(mixed $html, mixed $selector, mixed $values, mixed $rename = []): string|Markup
    {
        $values = self::_attributes($values);

        if (!is_array($rename)) {
            throw new InvalidArgumentException("parameter 'rename' must be an attribute-name map.");
        }

        $names = [];

        foreach ($rename as $from => $to) {
            $from = self::_name($from);
            $to = self::_name($to);

            if (in_array($to, $names, true)) {
                throw new InvalidArgumentException("parameter 'rename' contains conflicting targets.");
            }

            $names[$from] = $to;
        }

        $fragment = new HtmlFragment($html);

        foreach ($fragment->select($selector) as $node) {
            $renamed = [];
            $nodeNames = [];

            foreach ($names as $from => $to) {
                if ($node->namespaceURI === null) {
                    $from = strtolower($from);
                    $to = strtolower($to);
                }

                if (in_array($to, $nodeNames, true)) {
                    throw new InvalidArgumentException("parameter 'rename' contains conflicting targets.");
                }

                $nodeNames[$from] = $to;
            }

            foreach ($nodeNames as $from => $to) {
                if ($from !== $to && $node->hasAttribute($from)) {
                    if ($node->hasAttribute($to)) {
                        throw new InvalidArgumentException("parameter 'rename' conflicts with an existing attribute '{$to}'.");
                    }

                    $renamed[$to] = $node->getAttribute($from);
                }
            }

            foreach ($nodeNames as $from => $to) {
                if ($from !== $to) {
                    $node->removeAttribute($from);
                }
            }

            self::_setAttributes($node, $renamed);
            self::_setAttributes($node, $values);
        }

        return Values::preserve($html, $fragment->serialize());
    }

    public static function classes(mixed $html, mixed $selector, mixed $add = [], mixed $remove = [], mixed $toggle = []): string|Markup
    {
        $add = self::_tokens($add);
        $remove = self::_tokens($remove);
        $toggle = self::_tokens($toggle);
        $fragment = new HtmlFragment($html);

        foreach ($fragment->select($selector) as $node) {
            $tokens = array_values(array_diff(self::_tokens($node->getAttribute('class')), $remove));

            foreach ($toggle as $token) {
                $index = array_search($token, $tokens, true);

                if ($index === false) {
                    $tokens[] = $token;
                } else {
                    unset($tokens[$index]);
                }
            }

            $attributes = ['class' => implode(' ', $tokens)];
            CraftHtml::addCssClass($attributes, $add);
            $value = implode(' ', self::_tokens($attributes['class']));
            self::_setAttributes($node, ['class' => $value === '' ? null : $value], false);
        }

        return Values::preserve($html, $fragment->serialize());
    }

    public static function styles(mixed $html, mixed $selector, mixed $styles): string|Markup
    {
        $styles = self::_styles($styles);

        return self::attributes($html, $selector, ['style' => $styles]);
    }

    public static function rename(mixed $html, mixed $selector, mixed $tag): string|Markup
    {
        $tag = self::_targetTag($tag);
        $fragment = new HtmlFragment($html);

        foreach ($fragment->select($selector) as $node) {
            if (isset(CraftHtml::$voidElements[$tag]) && $node->hasChildNodes()) {
                throw new InvalidArgumentException("parameter 'tag' cannot replace a populated element with a void element.");
            }

            $replacement = $node->namespaceURI ? $node->ownerDocument->createElementNS($node->namespaceURI, $tag) : $node->ownerDocument->createElement($tag);

            foreach ($node->attributes as $attribute) {
                $replacement->setAttributeNodeNS($attribute->cloneNode());
            }

            while ($node->firstChild) {
                $replacement->appendChild($node->firstChild);
            }

            $node->parentNode->replaceChild($replacement, $node);
        }

        return Values::preserve($html, $fragment->serialize());
    }

    public static function remove(mixed $html, mixed $selector): string|Markup
    {
        $fragment = new HtmlFragment($html);

        foreach ($fragment->select($selector, true) as $node) {
            $node->parentNode->removeChild($node);
        }

        return Values::preserve($html, $fragment->serialize());
    }

    public static function keep(mixed $html, mixed $selector): string|Markup
    {
        return Values::preserve($html, implode('', self::select($html, $selector)));
    }

    public static function wrap(mixed $html, mixed $selector, mixed $tag, mixed $attributes = []): string|Markup
    {
        $tag = self::_targetTag($tag);
        $attributes = self::_attributes($attributes);

        if (isset(CraftHtml::$voidElements[$tag])) {
            throw new InvalidArgumentException("parameter 'tag' must not be a void wrapper.");
        }

        $fragment = new HtmlFragment($html);

        foreach ($fragment->select($selector) as $node) {
            $wrapper = $node->ownerDocument->createElement($tag);
            self::_setAttributes($wrapper, $attributes);
            $node->parentNode->replaceChild($wrapper, $node);
            $wrapper->appendChild($node);
        }

        return Values::preserve($html, $fragment->serialize());
    }

    public static function unwrap(mixed $html, mixed $selector): string|Markup
    {
        $fragment = new HtmlFragment($html);

        foreach (array_reverse($fragment->select($selector)) as $node) {
            while ($node->firstChild) {
                $node->parentNode->insertBefore($node->firstChild, $node);
            }

            $node->parentNode->removeChild($node);
        }

        return Values::preserve($html, $fragment->serialize());
    }

    public static function content(mixed $html, mixed $selector, mixed $content, mixed $mode = 'replace'): string|Markup
    {
        if (!in_array($mode, ['replace', 'append', 'prepend'], true)) {
            throw new InvalidArgumentException("parameter 'mode' must be replace, append or prepend.");
        }

        $fragment = new HtmlFragment($html);
        $inserted = new HtmlFragment($content);

        foreach ($fragment->select($selector) as $node) {
            if (isset(CraftHtml::$voidElements[strtolower($node->localName)])) {
                throw new InvalidArgumentException('void elements cannot receive content.');
            }

            // The serialiser writes text in these unencoded, so escaped content would become live markup.
            if (in_array(strtolower($node->localName), self::TEXT_CONTENT_TAGS, true)) {
                throw new InvalidArgumentException("parameter 'selector' must not match an element whose content is read as text, such as script or style.");
            }

            if ($mode === 'replace') {
                while ($node->firstChild) {
                    $node->removeChild($node->firstChild);
                }
            }

            $before = $mode === 'prepend' ? $node->firstChild : null;

            foreach ($inserted->root->childNodes as $child) {
                $node->insertBefore($node->ownerDocument->importNode($child, true), $before);
            }
        }

        // Both sides put HTML in the result, so plain text in either one keeps it escaped.
        return $content instanceof Markup ? Values::preserve($html, $fragment->serialize()) : $fragment->serialize();
    }

    public static function removeEmpty(mixed $html, mixed $selector = '*'): string|Markup
    {
        $fragment = new HtmlFragment($html);

        foreach (array_reverse($fragment->select($selector)) as $node) {
            // An element with an id or name is a link target, such as a skip link's destination, so it stays too.
            // Scripts, templates and slots run or supply content without text of their own, as embed code does.
            if (isset(CraftHtml::$voidElements[strtolower($node->localName)]) || in_array(strtolower($node->localName), ['script', 'template', 'slot'], true) || $fragment->isMeaningful($node) || $node->hasAttribute('id') || $node->hasAttribute('name') || Strings::squish($node->textContent) !== '') {
                continue;
            }

            $elements = array_filter(iterator_to_array($node->childNodes), fn($child) => $child instanceof DOMElement);

            if (!$elements) {
                $node->parentNode->removeChild($node);
            }
        }

        return Values::preserve($html, $fragment->serialize());
    }

    public static function stripComments(mixed $html): string|Markup
    {
        $fragment = new HtmlFragment($html);
        $xpath = new DOMXPath($fragment->root->ownerDocument);

        foreach (iterator_to_array($xpath->query('.//comment()', $fragment->root)) as $node) {
            $node->parentNode->removeChild($node);
        }

        return Values::preserve($html, $fragment->serialize());
    }

    public static function normalizeHeadings(mixed $html, mixed $startLevel = 2): string|Markup
    {
        $startLevel = Values::integer($startLevel, 'startLevel', 1, 6);
        $fragment = new HtmlFragment($html);
        $headings = array_filter($fragment->select('h1,h2,h3,h4,h5,h6'), static fn($node) => $node->namespaceURI === null);

        if (!$headings) {
            return Values::preserve($html, $fragment->serialize());
        }

        $levels = array_map(static fn($node) => (int)substr($node->localName, 1), $headings);
        $shift = $startLevel - min($levels);

        if (max($levels) + $shift > 6) {
            throw new InvalidArgumentException("parameter 'startLevel' would shift a heading beyond h6.");
        }

        foreach ($headings as $node) {
            $replacement = $node->ownerDocument->createElement('h' . ((int)substr($node->localName, 1) + $shift));

            foreach ($node->attributes as $attribute) {
                $replacement->setAttributeNodeNS($attribute->cloneNode());
            }

            while ($node->firstChild) {
                $replacement->appendChild($node->firstChild);
            }

            $node->parentNode->replaceChild($replacement, $node);
        }

        return Values::preserve($html, $fragment->serialize());
    }

    public static function headings(mixed $html, mixed $options = []): array
    {
        return self::_headings(new HtmlFragment($html), false, '', self::_headingOptions($options));
    }

    public static function headingAnchors(mixed $html, mixed $options = []): string|Markup
    {
        $options = self::_headingOptions($options);
        $fragment = new HtmlFragment($html);
        $records = self::_headings($fragment, true, $options['prefix'], $options);

        if (!($options['links'] ?? true)) {
            return Values::preserve($html, $fragment->serialize());
        }

        foreach ($fragment->select(implode(',', $options['tags'])) as $index => $node) {
            $record = $records[$index];
            $href = '#' . rawurlencode($record['id']);

            // Content anchored once already, such as in a partial and again in its layout, keeps its one link.
            foreach ($node->getElementsByTagName('a') as $existing) {
                if ($existing->getAttribute('href') === $href) {
                    continue 2;
                }
            }

            // A link beside the heading counts too, on either side, since `position` can put it before.
            foreach (['nextSibling', 'previousSibling'] as $direction) {
                $sibling = $node->$direction;

                while ($sibling instanceof DOMText && trim($sibling->data) === '') {
                    $sibling = $sibling->$direction;
                }

                if ($sibling instanceof DOMElement && strtolower($sibling->localName) === 'a' && $sibling->getAttribute('href') === $href) {
                    continue 2;
                }
            }

            $heading = self::_plainText($node, true);

            // A heading with no text or image description would give a link with no name.
            if ($heading === '') {
                continue;
            }

            $anchor = $node->ownerDocument->createElement('a');
            $anchor->setAttribute('href', $href);

            if ($options['anchorClass'] !== '') {
                $anchor->setAttribute('class', $options['anchorClass']);
            }

            $anchor->setAttribute('aria-label', isset($options['anchorLabel']) ? str_replace('{heading}', $heading, $options['anchorLabel']) : Craft::t('forest', 'Link to {heading}', ['heading' => $heading]));
            $anchor->appendChild($node->ownerDocument->createTextNode($options['anchorText']));

            if ($options['targetClass'] !== '') {
                $classes = preg_split('/\s+/', trim($node->getAttribute('class')), -1, PREG_SPLIT_NO_EMPTY);
                $node->setAttribute('class', implode(' ', array_unique([...$classes, ...preg_split('/\s+/', $options['targetClass'], -1, PREG_SPLIT_NO_EMPTY)])));
            }

            // Inside the heading, the link's label becomes part of the heading's own accessible name, so screen
            // readers would hear the heading twice. Beside it, the heading keeps its name.
            match ($options['position']) {
                'inside' => $node->appendChild($anchor),
                'inside-start' => $node->insertBefore($anchor, $node->firstChild),
                'before' => $node->parentNode->insertBefore($anchor, $node),
                default => $node->parentNode->insertBefore($anchor, $node->nextSibling),
            };
        }

        return Values::preserve($html, $fragment->serialize());
    }

    public static function tableOfContents(mixed $html, mixed $options = []): array
    {
        $options = self::_headingOptions($options);
        $records = self::_headings(new HtmlFragment($html), true, $options['prefix'] ?? '', $options);

        if ($options['flat'] ?? false) {
            return $records;
        }

        $offset = 0;

        return self::_toc($records, $offset, 0);
    }

    public static function text(mixed $html): string
    {
        return self::_plainText((new HtmlFragment($html))->root);
    }

    public static function excerpt(mixed $html, mixed $limit = 180, mixed $suffix = '…', mixed $options = []): string|Markup
    {
        $limit = Values::integer($limit, 'limit', 0);
        $suffix = Values::string($suffix, 'suffix');

        if (!is_array($options) || array_diff(array_keys($options), ['wordBoundary', 'allowedTags', 'trimPunctuation'])) {
            throw new InvalidArgumentException('excerpt options must contain only wordBoundary, allowedTags and trimPunctuation.');
        }

        foreach (['wordBoundary', 'trimPunctuation'] as $key) {
            if (array_key_exists($key, $options) && !is_bool($options[$key])) {
                throw new InvalidArgumentException("excerpt {$key} must be a boolean.");
            }
        }

        $fragment = new HtmlFragment($html);

        foreach ($fragment->select('script,style', true) as $node) {
            $node->parentNode->removeChild($node);
        }

        // Their text isn't displayed, and the suffix mustn't land in it, because it wouldn't be encoded there.
        foreach ($fragment->select(implode(',', [...HtmlFragment::RAW_TEXT_TAGS, 'template']), true) as $node) {
            while ($node->firstChild) {
                $node->removeChild($node->firstChild);
            }
        }

        if (isset($options['allowedTags'])) {
            $tags = $options['allowedTags'];

            if (!is_array($tags) || !array_is_list($tags)) {
                throw new InvalidArgumentException('excerpt allowedTags must be a list of tag names or null.');
            }

            $tags = array_map(self::_tag(...), $tags);

            foreach (array_reverse($fragment->select('*')) as $node) {
                if (!in_array(strtolower($node->localName), $tags, true)) {
                    if (self::_isBreak($node)) {
                        self::_separate($node);
                    }

                    while ($node->firstChild) {
                        $node->parentNode->insertBefore($node->firstChild, $node);
                    }

                    $node->parentNode->removeChild($node);
                }
            }
        }

        // The limit counts what a reader sees. Whitespace at the start and end of the markup doesn't count, and a
        // run of spaces or line breaks counts once, as a browser collapses it. Only the first limit + 1 graphemes
        // decide whether to cut.
        $source = $fragment->root->textContent;
        $visible = trim(preg_replace('/[ \t\n\r\f]+/', ' ', $source), ' ');
        $graphemes = Values::graphemes($visible, 'text', $limit < PHP_INT_MAX ? $limit + 1 : null);

        if (count($graphemes) <= $limit) {
            return Values::preserve($html, $fragment->serialize());
        }

        $prefix = self::_visiblePrefix($source, $limit);

        if ($options['wordBoundary'] ?? true) {
            $text = $fragment->root->textContent;
            $cut = strlen($prefix);
            $offset = 0;
            $breaks = [];
            self::_breaks($fragment->root, $offset, $breaks);

            // A word that continues beyond the limit is removed in full, including when its text spans inline
            // elements. A block, cell or line break ends a word even with no space beside it. Never split a grapheme.
            if ($cut > 0 && !isset($breaks[$cut]) && !preg_match('/^[\p{Z}\s]/u', substr($text, $cut))) {
                $keep = preg_match('/[^\p{Z}\s]+$/u', $prefix, $word) ? $cut - strlen($word[0]) : $cut;

                foreach (array_keys($breaks) as $position) {
                    if ($position > $keep && $position < $cut) {
                        $keep = $position;
                    }
                }

                $prefix = substr($prefix, 0, $keep);
            }

            $prefix = preg_replace('/[\p{Z}\s]+$/u', '', $prefix);
        }

        if ($options['trimPunctuation'] ?? false) {
            $prefix = preg_replace('/[^\p{L}\p{N}\p{M}]+$/u', '', $prefix);
        }

        $remaining = strlen($prefix);

        if ($remaining === 0) {
            return Values::preserve($html, CraftHtml::encode($suffix));
        }

        self::_truncate($fragment->root, $remaining, $suffix);

        return Values::preserve($html, $fragment->serialize());
    }

    public static function paragraphs(mixed $text): Markup
    {
        $text = Strings::normalizeLines(Values::text($text));
        $blocks = preg_split('/\n(?:[\t ]*\n)+/', trim($text));
        $result = '';

        foreach ($blocks as $block) {
            $block = trim($block);

            if ($block !== '') {
                $result .= '<p>' . str_replace("\n", '<br>', CraftHtml::encode($block)) . '</p>';
            }
        }

        return new Markup($result, 'UTF-8');
    }

    private static function _checkForeign(string $html, bool $document): void
    {
        if (!preg_match('/<(?:svg|math)[\s>\/]/i', $html)) {
            return;
        }

        // The inliner's parser reads SVG and MathML `title`, `style` and `script` content as text, where a browser
        // reads markup. Parsing with Forest's own parser refuses tags in `style` and `script`, and a tag in a
        // `title` is refused here, so what's inlined is what the browser would have seen.
        $root = $document ? HtmlParser::document($html, 'html') : HtmlParser::fragment($html, 'html');
        $xpath = new DOMXPath($root instanceof DOMDocument ? $root : $root->ownerDocument);

        foreach ($xpath->query('.//*[local-name() = "title"]', $root) as $title) {
            if ($title->namespaceURI !== null && $xpath->query('*', $title)->length > 0) {
                throw new InvalidArgumentException("parameter 'html' must not contain elements inside an SVG or MathML title.");
            }
        }
    }

    private static function _checkDoctype(string $html): void
    {
        // These transforms never resolve entity declarations or DTDs.
        if (preg_match('/<!ENTITY\b|<!DOCTYPE(?!\s+html\s*>)/i', $html)) {
            throw new InvalidArgumentException("parameter 'html' allows only the HTML5 doctype and no entity declarations.");
        }
    }

    private static function _headingOptions(mixed $options): array
    {
        if (!is_array($options) || array_diff(array_keys($options), ['tags', 'language', 'htmlLabels', 'flat', 'links', 'prefix', 'anchorLabel', 'anchorText', 'anchorClass', 'targetClass', 'position'])) {
            throw new InvalidArgumentException('heading options contain an unknown setting.');
        }

        $options['tags'] ??= ['h1', 'h2', 'h3', 'h4', 'h5', 'h6'];

        if (!is_array($options['tags']) || !array_is_list($options['tags']) || !$options['tags']) {
            throw new InvalidArgumentException('heading tags must be a nonempty list.');
        }

        $options['tags'] = array_values(array_unique(array_map(self::_tag(...), $options['tags'])));
        $options['language'] = Values::string($options['language'] ?? Values::language(), 'language');
        $options['prefix'] = Values::string($options['prefix'] ?? '', 'prefix');

        if (isset($options['anchorLabel'])) {
            $options['anchorLabel'] = Values::string($options['anchorLabel'], 'anchorLabel');

            // An empty label would leave the link named only by its visible `#`.
            if (trim($options['anchorLabel']) === '') {
                throw new InvalidArgumentException('heading anchorLabel must not be empty.');
            }
        }

        $options['anchorText'] = Values::string($options['anchorText'] ?? '#', 'anchorText');

        foreach (['anchorClass' => 'heading-anchor', 'targetClass' => ''] as $key => $default) {
            $options[$key] = trim(Values::string($options[$key] ?? $default, $key));
        }

        $options['position'] ??= 'after';

        if (!in_array($options['position'], ['after', 'before', 'inside', 'inside-start'], true)) {
            throw new InvalidArgumentException('heading position must be after, before, inside or inside-start.');
        }

        foreach (['htmlLabels', 'flat', 'links'] as $key) {
            if (array_key_exists($key, $options) && !is_bool($options[$key])) {
                throw new InvalidArgumentException("heading {$key} must be a boolean.");
            }
        }

        return $options;
    }

    private static function _headings(HtmlFragment $fragment, bool $assign = false, string $prefix = '', array $options = []): array
    {
        $ids = [];

        foreach ($fragment->select('[id]') as $node) {
            $id = $node->getAttribute('id');

            if (isset($ids[$id])) {
                // The ID comes from content, so keep it on one log line.
                Forest::info('Kept a duplicate heading ID: ' . str_replace(["\r", "\n"], ' ', $id) . '.');
            }

            $ids[$id] = true;
        }

        $result = [];
        $next = [];

        $tags = $options['tags'] ?? ['h1', 'h2', 'h3', 'h4', 'h5', 'h6'];

        foreach ($fragment->select(implode(',', $tags)) as $order => $node) {
            $text = self::_plainText($node, true);
            $id = $node->hasAttribute('id') ? $node->getAttribute('id') : null;

            if ($assign && ($id === null || $id === '')) {
                $base = $prefix . (StringHelper::slugify($text, '-', $options['language'] ?? Values::language()) ?: 'heading');
                $id = $base;
                // Start from the last number used for this slug, so many identical headings stay linear.
                $number = $next[$base] ?? 2;

                while (isset($ids[$id])) {
                    $id = $base . '-' . $number++;
                }

                $next[$base] = $number;
                $ids[$id] = true;
                $node->setAttribute('id', $id);
            }

            if ($options['htmlLabels'] ?? false) {
                $text = '';

                foreach ($node->childNodes as $child) {
                    $text .= $fragment->serialize($child);
                }
            }

            // Tags can name more than headings; those take their place in the list as a level.
            $level = preg_match('/^h([1-6])$/D', $node->localName, $match) ? (int)$match[1] : array_search($node->localName, $tags, true) + 1;
            $result[] = ['level' => $level, 'text' => $text, 'id' => $id, 'order' => $order];
        }

        return $result;
    }

    private static function _toc(array $records, int &$offset, int $level): array
    {
        $result = [];

        while (isset($records[$offset]) && $records[$offset]['level'] > $level) {
            $record = $records[$offset++];
            $record['children'] = self::_toc($records, $offset, $record['level']);
            $result[] = $record;
        }

        return $result;
    }

    /**
     * Visible text, with lines for blocks and breaks. A heading's text also takes each image's alt text, so a
     * heading that's only a logo still has a name for its link and contents entry.
     */
    private static function _plainText(DOMNode $node, bool $altText = false): string
    {
        $text = self::_textFlow($node, $altText);
        $text = preg_replace('/[\p{Z}\x09\x0B\x0C\r]+/u', ' ', $text);
        $text = preg_replace('/ *\n[ \n]*/', "\n", $text);

        return trim($text);
    }

    private static function _textFlow(DOMNode $node, bool $altText = false): string
    {
        if ($node instanceof DOMText) {
            return $node->data;
        }

        if ($node instanceof DOMComment || ($node instanceof DOMElement && in_array(strtolower($node->localName), ['script', 'style'], true))) {
            return '';
        }

        $tag = $node instanceof DOMElement ? strtolower($node->localName) : '';

        if ($tag === 'br') {
            return "\n";
        }

        if ($altText && $tag === 'img') {
            return $node->getAttribute('alt');
        }

        $text = '';

        foreach ($node->childNodes as $child) {
            $text .= self::_textFlow($child, $altText);
        }

        if (in_array($tag, HtmlFragment::CELL_TAGS, true)) {
            return ' ' . $text . ' ';
        }

        return in_array($tag, HtmlFragment::BLOCK_TAGS, true) ? "\n" . $text . "\n" : $text;
    }

    /**
     * The start of the text that holds `$limit` visible characters, skipping leading whitespace and counting each
     * run of whitespace once.
     */
    /**
     * Reads markup the way the rest of Forest does before handing it to libxml, whose HTML parser differs from
     * browsers. A stray `<` comes back as `&lt;`, and attribute names libxml rejects, such as `@click`, stay as
     * placeholders. libxml would otherwise read part of such an attribute's value as new attributes. Callers restore
     * the names with `HtmlParser::restoreAttributeNames()`.
     */
    private static function _forLibxml(string $html, bool $document): string
    {
        return HtmlParser::serialize($document ? HtmlParser::document($html) : HtmlParser::fragment($html), false);
    }

    private static function _visiblePrefix(string $text, int $limit): string
    {
        $offset = preg_match('/^[ \t\n\r\f]+/', $text, $match) ? strlen($match[0]) : 0;
        $length = strlen($text);

        for ($count = 0; $count < $limit && $offset < $length && preg_match('/\G(?:[ \t\n\r\f]+|\X)/u', $text, $match, 0, $offset); $count++) {
            $offset += strlen($match[0]);
        }

        return substr($text, 0, $offset);
    }

    private static function _isBreak(DOMNode $node): bool
    {
        if (!$node instanceof DOMElement) {
            return false;
        }

        $tag = strtolower($node->localName);

        return $tag === 'br' || in_array($tag, HtmlFragment::BLOCK_TAGS, true) || in_array($tag, HtmlFragment::CELL_TAGS, true);
    }

    // Byte offsets in the text content where a block, cell or line break starts or ends. A reader sees a break there
    // even though the text content runs straight on.
    private static function _breaks(DOMNode $node, int &$offset, array &$breaks): void
    {
        foreach ($node->childNodes as $child) {
            if ($child instanceof DOMText) {
                $offset += strlen($child->data);
            } elseif ($child instanceof DOMElement) {
                $break = self::_isBreak($child);

                if ($break) {
                    $breaks[$offset] = true;
                }

                self::_breaks($child, $offset, $breaks);

                if ($break) {
                    $breaks[$offset] = true;
                }
            }
        }
    }

    // Unwrapping a block, cell or line break would join the words either side of it, so keep a space there.
    private static function _separate(DOMElement $node): void
    {
        $document = $node->ownerDocument;
        $before = $node->previousSibling !== null && !preg_match('/[\p{Z}\s]$/u', $node->previousSibling->textContent);
        $after = $node->nextSibling !== null && !preg_match('/^[\p{Z}\s]/u', $node->nextSibling->textContent);

        if (trim($node->textContent) === '') {
            if ($before && $after) {
                $node->parentNode->insertBefore($document->createTextNode(' '), $node);
            }

            return;
        }

        if ($before) {
            $node->parentNode->insertBefore($document->createTextNode(' '), $node);
        }

        if ($after) {
            $node->parentNode->insertBefore($document->createTextNode(' '), $node->nextSibling);
        }
    }

    private static function _truncate(DOMNode $parent, int &$remaining, string $suffix): void
    {
        foreach (iterator_to_array($parent->childNodes) as $node) {
            if ($remaining === 0) {
                $parent->removeChild($node);
            } elseif ($node instanceof DOMText) {
                $length = strlen($node->data);

                if ($length >= $remaining) {
                    $node->data = substr($node->data, 0, $remaining) . $suffix;
                    $remaining = 0;
                } else {
                    $remaining -= $length;
                }
            } else {
                self::_truncate($node, $remaining, $suffix);
            }
        }
    }

    private static function _tag(mixed $tag): string
    {
        if (!is_string($tag) || !preg_match('/^[a-zA-Z][a-zA-Z0-9-]*$/D', $tag)) {
            throw new InvalidArgumentException("parameter 'tag' must be a valid HTML tag name.");
        }

        return strtolower($tag);
    }

    private static function _targetTag(mixed $tag): string
    {
        $tag = self::_tag($tag);

        if (in_array($tag, self::TEXT_CONTENT_TAGS, true)) {
            throw new InvalidArgumentException("parameter 'tag' must not be an element whose content is read as text, such as script, style or textarea.");
        }

        return $tag;
    }

    private static function _name(mixed $name): string
    {
        if (!is_string($name) || !preg_match('/^[a-zA-Z_][a-zA-Z0-9_.:-]*$/D', $name)) {
            throw new InvalidArgumentException('attribute names must be valid HTML names.');
        }

        return $name;
    }

    private static function _attributes(mixed $attributes): array
    {
        if (!is_array($attributes)) {
            throw new InvalidArgumentException("parameter 'values' must be an attribute map.");
        }

        $result = [];

        foreach ($attributes as $name => $value) {
            $name = self::_name($name);

            if (strtolower($name) === 'class' && $value !== null) {
                $value = implode(' ', self::_tokens($value));
            } elseif (strtolower($name) === 'style' && is_array($value)) {
                $value = self::_styles($value);
            } elseif ($value !== null && !is_scalar($value)) {
                throw new InvalidArgumentException('attribute values must be scalars or null (class/style also accept arrays).');
            }

            $result[$name] = $value;
        }

        return $result;
    }

    private static function _setAttributes(DOMElement $node, array $values, bool $merge = true): void
    {
        foreach ($values as $name => $value) {
            // HTML names are case-insensitive; SVG/MathML names are not.
            if ($node->namespaceURI === null) {
                $name = strtolower($name);
            }

            $value = Values::ariaValue($name, $value);

            if ($value === null || $value === false) {
                $node->removeAttribute($name);

                continue;
            }

            if ($merge && $name === 'class') {
                $options = ['class' => implode(' ', self::_tokens($node->getAttribute('class')))];
                CraftHtml::addCssClass($options, $value);
                $value = implode(' ', self::_tokens($options['class']));
            } elseif ($merge && $name === 'style') {
                $existing = CraftHtml::explodeStyle($node->getAttribute('style'));
                $incoming = is_array($value) ? $value : CraftHtml::explodeStyle((string)$value);

                foreach ($incoming as $property => $styleValue) {
                    if ($styleValue === null) {
                        unset($existing[$property]);
                    }
                }

                $options = ['style' => $existing];
                CraftHtml::addCssStyle($options, array_filter($incoming, fn($value) => $value !== null));
                $value = $options['style'] ?? '';
            }

            if ($value === '') {
                if (in_array($name, ['class', 'style'], true)) {
                    $node->removeAttribute($name);

                    continue;
                }
            }

            $node->setAttribute($name, $value === true ? '' : (string)$value);
        }
    }

    private static function _tokens(mixed $tokens): array
    {
        if (is_string($tokens)) {
            $tokens = [$tokens];
        }

        if (!is_array($tokens) || !array_is_list($tokens)) {
            throw new InvalidArgumentException('class tokens must be a string or a list of strings.');
        }

        $result = [];

        foreach ($tokens as $value) {
            foreach (preg_split('/[\x09-\x0D ]+/', Values::string($value, 'classes'), -1, PREG_SPLIT_NO_EMPTY) as $token) {
                $result[] = $token;
            }
        }

        return array_values(array_unique($result));
    }

    private static function _styles(mixed $styles): array
    {
        if (!is_array($styles)) {
            throw new InvalidArgumentException("parameter 'styles' must be a property map.");
        }

        foreach ($styles as $name => $value) {
            if (!is_string($name) || !preg_match('/^(?:--)?[a-zA-Z_-][a-zA-Z0-9_-]*$/D', $name) || ($value !== null && !is_scalar($value))) {
                throw new InvalidArgumentException("parameter 'styles' must contain property names and scalar or null values.");
            }
        }

        return $styles;
    }
}
