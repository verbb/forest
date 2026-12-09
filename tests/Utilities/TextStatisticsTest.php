<?php

use verbb\forest\helpers\ReadabilityText;
use verbb\forest\helpers\TextAnalysis;
use DaveChild\TextStatistics\TextStatistics;

it('rejects invalid readability inputs and preserves UTF-8 escaping through each Twig entry point', function() {
    foreach ([[], new stdClass()] as $input) {
        expect(fn() => TextAnalysis::readability($input))->toThrow(InvalidArgumentException::class);
    }
    expect(fn() => TextAnalysis::readability('text', 'phpinfo'))->toThrow(InvalidArgumentException::class, 'metric');
    expect(TextAnalysis::readability('Café naïve.', 'cleanText'))->toBe('Café naïve.');
    $twig = Craft::$app->getView()->createTwig();
    expect($twig->createTemplate('{{ readability("The cat sat on the mat.", "wordCount") }}|{{ "The cat sat on the mat."|readability("wordCount") }}|{{ craft.forest.readability("The cat sat on the mat.", "wordCount") }}')->render())->toBe('6|6|6');
    expect(mb_check_encoding(TextAnalysis::readability('日本語 🌲 café', 'cleanText'), 'UTF-8'))->toBeTrue();
});

it('releases readability caches after normal calls and errors without accumulating worker state', function() {
    $probe = new class extends ReadabilityText {
        public static function cacheEntries(): int { return count(self::$clean); }
    };
    TextAnalysis::readability('Warmup article.', 'daleChallReadabilityScore');
    $memory = memory_get_usage();
    $started = hrtime(true);
    for ($i = 0; $i < 300; $i++) {
        TextAnalysis::readability(str_repeat('A distinct article about forest trees. ', 20) . $i, 'readingEase');
        expect($probe::cacheEntries())->toBe(0);
    }
    expect(memory_get_usage() - $memory)->toBeLessThan(2 * 1024 * 1024);
    expect((hrtime(true) - $started) / 1e9)->toBeLessThan(15);
    try { TextAnalysis::readability('Some text', 'invalid'); } catch (InvalidArgumentException) {}
    expect($probe::cacheEntries())->toBe(0);
});

it('counts ICU words sentences and graphemes with explicit locales and visible HTML extraction', function() {
    expect(TextAnalysis::stats('Hello world. Next sentence!'))->toBe(['words' => 4, 'sentences' => 2, 'characters' => 27]);
    expect(TextAnalysis::stats(''))->toBe(['words' => 0, 'sentences' => 0, 'characters' => 0]);
    expect(TextAnalysis::stats("á 👨‍👩‍👧‍👦"))->toBe(['words' => 1, 'sentences' => 1, 'characters' => 3]);
    expect(TextAnalysis::stats('<p>One &amp; two.</p><script>hidden words</script>', true)['words'])->toBe(2);
    expect(TextAnalysis::stats('Bonjour le monde.', false, 'fr-FR')['words'])->toBe(3);
    expect(TextAnalysis::stats('ภาษาไทย', false, 'th')['words'])->toBeGreaterThan(0);
    expect(fn() => TextAnalysis::stats('a', false, 'not-a-locale'))->toThrow(InvalidArgumentException::class, 'locale');
    expect(fn() => TextAnalysis::stats('a', 'true'))->toThrow(InvalidArgumentException::class, 'html');
    expect(TextAnalysis::readTime('one two three', 120))->toBe(2);
    expect(TextAnalysis::readTime(''))->toBe(0);
    expect(fn() => TextAnalysis::readTime('a', 0))->toThrow(InvalidArgumentException::class, 'wpm');
    expect(fn() => TextAnalysis::readTime('a', NAN))->toThrow(InvalidArgumentException::class, 'wpm');
});

it('limits complete words and excerpts the first literal match with grapheme-safe context', function() {
    expect(TextAnalysis::limitWords(' Hello, big world!', 2))->toBe(' Hello, big…');
    expect(TextAnalysis::limitWords('Hello, world!', 2))->toBe('Hello, world!');
    expect(TextAnalysis::limitWords('Hello', 0))->toBe('…');
    expect(TextAnalysis::limitWords('!!!', 0))->toBe('!!!');
    expect(TextAnalysis::around('012abc345abc678', 'abc', 1))->toBe('…2abc3…');
    expect(TextAnalysis::around('á👨‍👩‍👧‍👦NEEDLE🇦🇺z', 'NEEDLE', 1))->toBe('…👨‍👩‍👧‍👦NEEDLE🇦🇺…');
    expect(TextAnalysis::around('áb', '́', 0))->toBe('á…');
    expect(TextAnalysis::around('abc', 'b', 10))->toBe('abc');
    expect(TextAnalysis::around('abc', 'missing'))->toBeNull();
    expect(fn() => TextAnalysis::around('abc', ''))->toThrow(InvalidArgumentException::class, 'needle');
    expect(fn() => TextAnalysis::limitWords('a', -1))->toThrow(InvalidArgumentException::class, 'count');
    $twig = Craft::$app->getView()->createTwig();
    expect($twig->createTemplate('{{ text_stats("one two").words }}|{{ forest.read_time("one two", 60) }}|{{ "one two"|limit_words(1) }}|{{ text_around("abcdef", "cd", 1) }}')->render())->toBe('2|2|one…|…bcde…');
});
