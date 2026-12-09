<?php
namespace verbb\forest\helpers;

use Craft;

use Composer\InstalledVersions;
use Throwable;
use Vanderlee\Syllable\Source\File;
use Vanderlee\Syllable\Source\Source;

/**
 * Reads a language's hyphenation patterns once and keeps the parsed result in Craft's data cache, keyed by the
 * dictionary package version. Parsing a large dictionary such as German takes far longer than reading it back.
 * The cache holds packaged patterns only, never template text.
 */
class HyphenationSource implements Source
{
    // Properties
    // =========================================================================

    private string $_language;
    private File $_file;
    private ?array $_data = null;


    // Public Methods
    // =========================================================================

    public function __construct(string $language, string $directory)
    {
        $this->_language = $language;
        $this->_file = new File($language, $directory);
    }

    public function getMinHyphens()
    {
        return $this->_file->getMinHyphens();
    }

    public function getPatterns()
    {
        return $this->_load()['patterns'];
    }

    public function getMaxPattern()
    {
        return $this->_load()['maxPattern'];
    }

    public function getHyphentations()
    {
        return $this->_load()['hyphenations'];
    }


    // Private Methods
    // =========================================================================

    private function _load(): array
    {
        if ($this->_data !== null) {
            return $this->_data;
        }

        $cache = Craft::$app?->getCache();
        $key = ['forest-hyphenation', $this->_language, InstalledVersions::getVersion('vanderlee/syllable')];

        try {
            $data = $cache?->get($key);
        } catch (Throwable) {
            $data = false;
        }

        if (!is_array($data) || !isset($data['patterns'], $data['maxPattern'], $data['hyphenations'])) {
            $data = ['patterns' => $this->_file->getPatterns(), 'maxPattern' => $this->_file->getMaxPattern(), 'hyphenations' => $this->_file->getHyphentations()];

            try {
                $cache?->set($key, $data);
            } catch (Throwable) {
                // A cache that can't store the patterns only costs the parse on the next request.
            }
        }

        return $this->_data = $data;
    }
}
