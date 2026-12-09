<?php
namespace verbb\forest\helpers;

use League\HTMLToMarkdown\Configuration;
use League\HTMLToMarkdown\ConfigurationAwareInterface;
use League\HTMLToMarkdown\Converter\ConverterInterface;
use League\HTMLToMarkdown\ElementInterface;
use League\HTMLToMarkdown\RawHtml;

/**
 * Converts block elements that have no Markdown form, such as `figure`, `section` and definition lists, by keeping
 * their content as its own block. Without it the content runs straight into the next block, so an image in a
 * `<figure>` would join the heading after it.
 */
class MarkdownBlockConverter implements ConverterInterface, ConfigurationAwareInterface
{
    // Properties
    // =========================================================================

    private Configuration $_config;


    // Public Methods
    // =========================================================================

    public function setConfig(Configuration $config): void
    {
        $this->_config = $config;
    }

    public function convert(ElementInterface $element): string
    {
        if (!$this->_config->getOption('strip_tags', false)) {
            return RawHtml::fromElement($element);
        }

        $value = trim($element->getValue(), "\n");

        if ($value === '') {
            return '';
        }

        // A caption follows an image inside its figure, so it starts a new block as well as ending one.
        return ($element->getTagName() === 'figcaption' ? "\n\n" : '') . $value . "\n\n";
    }

    public function getSupportedTags(): array
    {
        return ['address', 'article', 'aside', 'dd', 'details', 'dl', 'dt', 'figcaption', 'figure', 'footer', 'header', 'main', 'nav', 'section', 'summary'];
    }
}
