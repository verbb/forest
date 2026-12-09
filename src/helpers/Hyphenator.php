<?php
namespace verbb\forest\helpers;

use Vanderlee\Syllable\Hyphen\Text;
use Vanderlee\Syllable\Source\Source;
use Vanderlee\Syllable\Syllable;

class Hyphenator extends Syllable
{
    // Public Methods
    // =========================================================================

    // Split results for this engine, whose language, minimum length and exceptions never change after _engine() builds it.
    private array $_words = [];

    public function __construct(Source $source, string $hyphen)
    {
        // Initialise only per-instance strategies; the upstream constructor also
        // changes the shared cache path, even when caching is disabled afterwards.
        $this->setCache(null);
        $this->setSource($source);
        $this->setHyphen(new Text($hyphen));
    }

    /**
     * Upstream finds each word again with mb_stripos() and cuts with mb_substr(), which both walk the text
     * from its start, so a long text costs quadratic time. Words come back from mb_split() in order and
     * byte for byte, so the next one is always the first exact match after the previous one.
     */
    public function splitText($text)
    {
        mb_internal_encoding('UTF-8');
        mb_regex_encoding('UTF-8');

        $parts = [];
        $part = '';
        $position = 0;

        foreach (mb_split('[^\'[:alpha:]]+', $text) as $word) {
            if (empty($word)) {
                continue;
            }

            $wordPosition = strpos($text, $word, $position);

            if ($wordPosition > $position) {
                $part .= substr($text, $position, $wordPosition - $position);
            }

            $syllables = $this->_words[$word] ??= $this->splitWord($word);
            $part .= $syllables[0];

            for ($i = 1, $count = count($syllables); $i < $count; $i++) {
                $parts[] = $part;
                $part = $syllables[$i];
            }

            $position = $wordPosition + strlen($word);
        }

        $parts[] = $part . substr($text, $position);

        return $parts;
    }
}
