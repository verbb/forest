# Text Statistics

Article templates often show a little information about the text itself, such as a word count, a “4 min read” label or a short excerpt in search results. Forest's text statistics operations measure and trim text for these jobs, and its readability operation estimates how difficult English text is to read.

Every operation on this page works as a function and as a filter, and returns a plain value (a number, a map or ordinary text) that Twig escapes as usual when it prints.

## Count Words, Sentences and Characters

`text_stats(text, html=false, locale=null)` returns a map with `words`, `sentences` and `characters`:

```twig
{% set stats = text_stats('Hello world. How are you?') %}
{{ stats.words }} {# 5 #}
{{ stats.sentences }} {# 2 #}
{{ stats.characters }} {# 25 #}
```

Words and sentences are found with the Unicode segmentation rules for a language. A word must contain a letter or a number, so punctuation and spaces aren't counted. Sentences that contain only whitespace are skipped. Characters are counted as a reader sees them (grapheme clusters), so an emoji or accented letter counts as one.

Set `html` to `true` when the value is HTML, such as a rich-text field. Forest first extracts the visible text the same way as [`html_text`](html.md#plain-text-excerpts-and-paragraphs), so tags, scripts and styles aren't counted:

```twig
{{ text_stats(entry.body, true).words }}
```

The locale chooses the segmentation rules. It defaults to the current site's language. A locale you pass must be one the server knows, written as `fr-FR` or `fr_FR`. Segmentation is supplied by the server's ICU library (part of PHP's `intl` extension), so counts for some languages can change slightly between ICU versions.

## Estimate Reading Time

`read_time(text, wpm=200, html=false, locale=null)` estimates how many seconds the text takes to read, using the word count from `text_stats`. The result is a whole number of seconds, rounded up, and text without any words returns `0`. The speed must be a positive number of words per minute.

```twig
{{ read_time('one two', 60) }} {# 2 #}
```

A reading-time label usually wants minutes. This example rounds up so a short article still shows “1 min read”:

```twig
{% set seconds = read_time(entry.body, 200, true) %}
<p>{{ (seconds / 60) | round(0, 'ceil') }} min read</p>
```

`html` and `locale` work as they do for `text_stats`. For a reading time that adjusts to how difficult the text is, see the `readingTime` metric under [Readability Metrics](#readability-metrics).

## Shorten Text to a Number of Words

`limit_words(text, count, suffix='…')` keeps the first `count` words and adds the suffix when later words were removed. Word-based operations name their argument `count`, while `html_excerpt` uses `limit` because it counts characters. Everything up to the end of the last kept word is preserved exactly, including its punctuation and spacing.

```twig
{{ 'one two three' | limit_words(2) }} {# one two… #}
{{ 'The quick brown fox' | limit_words(4) }} {# The quick brown fox #}
{{ 'One two three' | limit_words(2, ' [more]') }} {# One two [more] #}
```

The suffix appears only when something was cut, so a short summary prints as written. A count of zero returns only the suffix if the text has any words, and text without words is returned unchanged. The count must be zero or a positive integer.

`limit_words` works on plain text. To shorten HTML without breaking its tags, use [`html_excerpt`](html.md#plain-text-excerpts-and-paragraphs).

## Show Text Around a Search Term

`text_around(text, needle, radius=60)` finds the first match of a search term and returns it with up to `radius` characters on either side. An ellipsis marks each side that was cut. This is useful on a search results page, where you want to show the part of a long description that contains the visitor's term:

```twig
{{ text_around('abcdef', 'cd', 1) }} {# …bcde… #}
{{ text_around('one two three', 'two', 2) }} {# …e two t… #}
```

The match is literal and case-sensitive, and the whole matching text is always kept. If the term isn't found, the result is `null`, so you can fall back to the start of the text. This example assumes the entry has a plain-text `summary` field:

```twig
{% set term = 'delivery' %}
{{ text_around(entry.summary, term, 60) ?? entry.summary | limit_words(20) }}
```

The needle must not be empty, and the radius must be zero or a positive integer.

## Readability Metrics

`readability(text, metric='readingEase')` estimates how easy English text is to read. Editors can use it to check whether an article suits its audience, and templates can show a reading-level label or a reading time beside a post.

```twig
{% set article = '<p>The cat sat on the mat.</p>' %}
{{ readability(article) }} {# 100 #}
{{ article | readability('schoolLevel') }} {# 5th grade #}
{{ readability(article, 'averageReadingTime') }} {# 1 #}
```

The default metric is the Flesch reading ease score, where higher numbers mean easier text. Request each metric you need by name:

| Metric | Result |
| --- | --- |
| `readingEase` | Flesch reading ease (default) |
| `readingEaseDescription` | English explanation of the score |
| `schoolLevel` | US school-level description |
| `cleanText` | Normalised text |
| `characterCount` | Character count |
| `letterCount` | English letter count |
| `syllableCount` | Syllable estimate |
| `averageSyllablesPerWord` | Average syllables |
| `percentageWordsWithThreeSyllables` | Percentage of polysyllabic words |
| `sentenceCount` | Sentence count |
| `averageWordsPerSentence` | Average sentence length |
| `gradeLevel` | Flesch–Kincaid grade |
| `gunningFogScore` | Gunning Fog index |
| `colemanLiauIndex` | Coleman–Liau index |
| `smogIndex` | SMOG index |
| `automatedReadabilityIndex` | Automated Readability Index |
| `daleChallReadabilityScore` | Dale–Chall score |
| `spacheReadabilityScore` | Spache score |
| `wordCount` | Space-based word count |
| `readingTime` | Difficulty-adjusted seconds |
| `humanReadingTime` | Difficulty-adjusted reading time in words, such as “1 minute, 5 seconds” |
| `averageReadingTime` | Seconds at 250 words per minute |
| `humanAverageReadingTime` | Reading time in words at 250 words per minute |

Each call calculates only the metric you ask for, so request the ones you'll display rather than all of them. The [Article Readability](../user-guides/article-readability.md) guide adds a word count, a reading-ease score, a reading-level label and a reading time to an article template, starting from a paragraph with known results.

### How the Scores Are Calculated

These metrics use English text-statistics conventions, with their own word, sentence and syllable counts. They don't use the Unicode segmentation behind `text_stats`, so `wordCount` and `text_stats(...).words` can differ for the same text. Grade scores are kept within the ranges the formulas define. Short samples and text in other languages can give misleading results, so assess a complete article and avoid presenting these labels as reliable for languages other than English.

The two reading times work differently. `averageReadingTime` assumes a steady 250 words per minute. `readingTime` picks a speed between 100 and 600 words per minute based on the reading ease band, so difficult text takes longer. Both round down to whole seconds. The `human` variants format the same number of seconds as a duration, such as “2 seconds”, using Craft's formatter for the current language. `readingEaseDescription` and `schoolLevel` are always in English.

### HTML and Empty Values

HTML is stripped before analysis, so you can pass a rich-text field directly. Text in adjacent blocks is joined without a space, so the last word of one paragraph and the first word of the next count as one word. When an accurate word count matters, use `text_stats` with `html` set to `true`. The exception is `cleanText`, which returns the text after its own normalisation. These operations don't sanitise HTML, and their results are plain values that Twig escapes as usual.

Empty input, including the string `'0'`, gives `0` for numeric metrics and an empty string for `cleanText`, the descriptions, the human-readable times, and the Dale–Chall and Spache scores. Check for an empty value before printing a label. Markup with no text, such as an empty rich-text field saved as `<p></p>`, isn't empty input. It's scored as the Readability plugin scored it, with a reading ease of `100` beside a difficult label, so check the field with the [`meaningful_html`](tests.md#check-rich-text-has-content) test first. An unknown metric name, or a value that isn't text, raises a template error.
