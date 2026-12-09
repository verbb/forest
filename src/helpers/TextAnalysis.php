<?php
namespace verbb\forest\helpers;

use verbb\forest\errors\InvalidArgumentException;

use Craft;
use craft\helpers\StringHelper;

use IntlBreakIterator;
use Locale;
use ResourceBundle;

use DaveChild\TextStatistics\Text;
use DaveChild\TextStatistics\TextStatistics;

class TextAnalysis
{
    // Static Methods
    // =========================================================================

    public static function readability(mixed $text, mixed $metric = 'readingEase'): float|int|string|null
    {
        try {
            return self::_readability(Values::text($text), Values::string($metric, 'metric'));
        } finally {
            ReadabilityText::clearCache();
        }
    }

    public static function stats(mixed $text, mixed $html = false, mixed $locale = null): array
    {
        if (!is_bool($html)) {
            throw new InvalidArgumentException("parameter 'html' must be a boolean.");
        }

        $locale = self::_locale($locale);
        $text = $html ? Html::text($text) : Values::text($text);
        $iterator = IntlBreakIterator::createSentenceInstance($locale);
        $iterator->setText($text);
        $sentences = 0;
        $start = $iterator->first();

        for ($end = $iterator->next(); $end !== IntlBreakIterator::DONE; $start = $end, $end = $iterator->next()) {
            if (Strings::squish(substr($text, $start, $end - $start)) !== '') {
                $sentences++;
            }
        }

        return ['words' => count(Values::words($text, $locale)), 'sentences' => $sentences, 'characters' => count(Values::graphemes($text))];
    }

    public static function readTime(mixed $text, mixed $wpm = 200, mixed $html = false, mixed $locale = null): int
    {
        $wpm = Values::number($wpm, 'wpm', 0, PHP_FLOAT_MAX);

        if ($wpm === 0.0) {
            throw new InvalidArgumentException("parameter 'wpm' must be positive.");
        }

        if (!is_bool($html)) {
            throw new InvalidArgumentException("parameter 'html' must be a boolean.");
        }

        // Only the word count matters here, so skip the sentence and character
        // passes that stats() also makes.
        $locale = self::_locale($locale);
        $text = $html ? Html::text($text) : Values::text($text);
        $seconds = ceil(count(Values::words($text, $locale)) * 60 / $wpm);

        if (!is_finite($seconds) || $seconds >= PHP_INT_MAX) {
            throw new InvalidArgumentException("parameter 'wpm' produces a duration outside the integer range.");
        }

        return (int)$seconds;
    }

    public static function limitWords(mixed $text, mixed $count, mixed $suffix = '…'): string
    {
        $text = Values::text($text);
        $count = Values::integer($count, 'count', 0);
        $suffix = Values::string($suffix, 'suffix');
        // One word past the limit is enough to know the text is longer.
        $words = Values::words($text, null, $count + 1);

        if (count($words) <= $count) {
            return $text;
        }

        return ($count === 0 ? '' : substr($text, 0, $words[$count - 1]['end'])) . $suffix;
    }

    public static function around(mixed $text, mixed $needle, mixed $radius = 60): ?string
    {
        $text = Values::text($text);
        $needle = Values::string($needle, 'needle');
        $radius = Values::integer($radius, 'radius', 0);

        if ($needle === '') {
            throw new InvalidArgumentException("parameter 'needle' must not be empty.");
        }

        $position = strpos($text, $needle);

        if ($position === false) {
            return null;
        }

        $graphemes = Values::graphemes($text);
        $offset = 0;
        $first = 0;
        $last = count($graphemes);
        $end = $position + strlen($needle);

        foreach ($graphemes as $index => $grapheme) {
            if ($offset <= $position) {
                $first = $index;
            }

            $offset += strlen($grapheme);

            if ($offset >= $end) {
                $last = $index + 1;

                break;
            }
        }

        $start = max(0, $first - $radius);
        $end = min(count($graphemes), $last + $radius);

        return ($start > 0 ? '…' : '') . implode('', array_slice($graphemes, $start, $end - $start)) . ($end < count($graphemes) ? '…' : '');
    }

    private static function _readability(string $text, string $metric): float|int|string|null
    {
        $statistics = [
            'readingEase' => 'fleschKincaidReadingEase',
            'syllableCount' => 'syllableCount',
            'averageSyllablesPerWord' => 'averageSyllablesPerWord',
            'percentageWordsWithThreeSyllables' => 'percentageWordsWithThreeSyllables',
            'sentenceCount' => 'sentenceCount',
            'averageWordsPerSentence' => 'averageWordsPerSentence',
            'gradeLevel' => 'flesch_kincaid_grade_level',
            'gunningFogScore' => 'gunning_fog_score',
            'colemanLiauIndex' => 'coleman_liau_index',
            'smogIndex' => 'smog_index',
            'automatedReadabilityIndex' => 'automated_readability_index',
            'daleChallReadabilityScore' => 'daleChallReadabilityScore',
            'spacheReadabilityScore' => 'spacheReadabilityScore',
        ];
        $textMethods = ['cleanText', 'characterCount', 'letterCount', 'wordCount'];
        $derived = ['readingEaseDescription', 'schoolLevel', 'readingTime', 'humanReadingTime', 'averageReadingTime', 'humanAverageReadingTime'];

        if (!isset($statistics[$metric]) && !in_array($metric, [...$textMethods, ...$derived], true)) {
            throw new InvalidArgumentException("parameter 'metric' must name a supported Readability metric.");
        }

        // Preserve Readability's empty-value contract, including the string '0'.
        // Its English counters deliberately differ from the ICU text_stats API.
        if (empty($text)) {
            return match ($metric) {
                'cleanText', 'readingEaseDescription', 'schoolLevel', 'humanReadingTime', 'humanAverageReadingTime', 'daleChallReadabilityScore', 'spacheReadabilityScore' => '',
                'characterCount', 'letterCount', 'wordCount', 'syllableCount', 'sentenceCount', 'readingTime', 'averageReadingTime' => 0,
                default => 0.0,
            };
        }

        if ($metric !== 'cleanText') {
            $text = StringHelper::stripHtml($text);
        }

        if (in_array($metric, $textMethods, true)) {
            $result = Text::$metric($text);

            // The legacy cleaner returns ISO-8859-1 bytes. Twig requires UTF-8.
            return $metric === 'cleanText' ? mb_convert_encoding($result, 'UTF-8', 'ISO-8859-1') : $result;
        }

        // Engines are request-local and constructed only for requested formulas.
        if (isset($statistics[$metric])) {
            $engine = new TextStatistics();

            try {
                $result = $engine->{$statistics[$metric]}($text);
            } finally {
                // The upstream engine stores input statically, even on fresh instances.
                // Clear it so persistent workers do not retain article content.
                $engine->setText('');
            }

            return match ($metric) {
                'syllableCount', 'sentenceCount' => (int)$result,
                'daleChallReadabilityScore', 'spacheReadabilityScore' => $result,
                default => (float)$result,
            };
        }

        $ease = self::_readability($text, 'readingEase');
        $band = match (true) {
            $ease < 20 => 0, $ease < 50 => 1, $ease < 60 => 2,
            $ease < 70 => 3, $ease < 80 => 4, $ease <= 90 => 5, default => 6,
        };

        if ($metric === 'readingEaseDescription') {
            return [
                'Very difficult to read. Best understood by university graduates',
                'Difficult to read.', 'Fairly difficult to read.',
                'Plain English. Easily understood by 13- to 15-year-old students.',
                'Fairly easy to read.', 'Easy to read. Conversational English for consumers.',
                'Very easy to read. Easily understood by an average 11-year-old student.',
            ][$band];
        }

        if ($metric === 'schoolLevel') {
            return ['College graduate', 'College', '10th to 12th grade', '8th & 9th grade', '7th grade', '6th grade', '5th grade'][$band];
        }

        $average = in_array($metric, ['averageReadingTime', 'humanAverageReadingTime'], true);
        $rate = $average ? 250 : [100, 200, 300, 350, 400, 500, 600][$band];
        $seconds = (int)floor(self::_readability($text, 'wordCount') / $rate * 60);

        return str_starts_with($metric, 'human') ? Craft::$app->getFormatter()->asDuration($seconds) : $seconds;
    }

    private static function _locale(mixed $locale): string
    {
        self::$_locales ??= array_flip(ResourceBundle::getLocales(''));

        // The site's language needn't have its own ICU locale; its base language will do.
        if ($locale === null) {
            $canonical = Locale::canonicalize(Values::language());

            return isset(self::$_locales[$canonical]) ? $canonical : Locale::getPrimaryLanguage($canonical);
        }

        $canonical = Locale::canonicalize(Values::string($locale, 'locale'));

        if (!$canonical || !isset(self::$_locales[$canonical])) {
            throw new InvalidArgumentException("parameter 'locale' must be a known locale, such as en or fr-CA.");
        }

        return $canonical;
    }


    // Properties
    // =========================================================================

    private static ?array $_locales = null;
}
