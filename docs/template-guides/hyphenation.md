# Hyphenation

Long words cause trouble in narrow layouts such as mobile screens, sidebars and multi-column text. Justified text gets wide gaps, and a long word can overflow its container. Hyphenation fixes this by letting the browser break a word at a sensible point and show a hyphen there. Forest's hyphenation operations find those points using a language's dictionary patterns and insert invisible break opportunities into your text, so the browser can use them when it wraps a line.

Both `hyphenate` and `html_hyphenate` work as functions and as filters. `hyphenation_languages` is a function.

## Hyphenate Plain Text

`hyphenate(text, language=null, options=[])` inserts a break opportunity at each point the language's dictionary allows. By default the marker is a soft hyphen (U+00AD). A soft hyphen is invisible, and the browser shows a hyphen only when it actually breaks a line there, so the text reads normally at any width.

```twig
<p>{{ hyphenate('Hyphenation helps longer words fit narrow columns.') }}</p>
```

Without a language, Forest uses the dictionary for the current site's language, as [Choose a Language](#choose-a-language) explains. The output looks unchanged in the browser until the column is narrow enough for a word to wrap. To see where the breaks fall while you're checking content, use a visible hyphen as the marker. This example names the `en-us` dictionary, so the result is the same on any site:

```twig
{{ hyphenate('Hyphenation helps longer words fit narrow columns.', 'en-us', {hyphen: '-'}) }}
{# Hy-phen-ation helps longer words fit nar-row columns. #}
```

The result is a plain string, which Twig escapes as usual. `hyphenate` treats its input as text, so use `html_hyphenate` for rich-text fields and other HTML.

If you know a word's break points yourself and don't need a dictionary, [`soft_hyphen`](typography.md#insert-break-points-and-keep-words-together) inserts soft hyphens at the positions you give it.

## Choose a Language

Each language breaks words differently. When you don't pass a language, Forest uses the dictionary for the current site's language, so a German site hyphenates German without any setup. If there's no dictionary for the exact language, Forest tries its base language, so `de-CH` uses `de`, and otherwise falls back to `en-us`. English has no base dictionary, so an `en-AU` or `en-NZ` site uses `en-us`. Pass `'en-gb'` if you prefer British break points, which differ for words such as “hyphenation”. Pass a language yourself when the text is in a different language from the site, or to choose a specific dictionary such as `de-1996`. The argument is called `language` rather than `locale` because it names a hyphenation dictionary, and some dictionaries, such as `de-1996`, aren't locales.

`hyphenation_languages()` returns the available dictionary codes as a sorted list, such as `en-us`, `en-gb`, `de-1996` and `fr`. Codes are case-insensitive, and underscores are treated as hyphens, so `EN_GB` works as `en-gb`. There's no general English dictionary, so `en` is treated as `en-us`. Any other code you pass that isn't in the list raises an error, so check it first when the language comes from content or settings. The list holds lowercase codes with hyphens, so normalise the value before checking it. This example assumes a plain-text field with the handle `summaryLanguage`, where an editor might type `en_GB`. The `lang` attribute tells screen readers which language to read the text in. A dictionary code isn't always a valid language tag, as `de-1996` shows, so the example uses its first part:

```twig
{% set language = entry.summaryLanguage | lower | replace({'_': '-'}) %}

{% if language in hyphenation_languages() %}
    <p lang="{{ language | split('-') | first }}">{{ hyphenate(entry.summary, language) }}</p>
{% else %}
    <p>{{ entry.summary }}</p>
{% endif %}
```

The dictionaries are TeX hyphenation patterns installed with Forest and read from the server, so no text is sent to an outside service. The first time a dictionary is used, Forest keeps the prepared patterns in Craft's data cache, so later pages don't have to read the dictionary file again. Clearing Craft's caches only means the next page prepares them once more. Break points follow each dictionary's rules and may change when Forest updates its hyphenation data.

## Hyphenation Options

Pass an options map as the third argument. Options apply only to that call.

| Option | Default | Meaning |
| --- | --- | --- |
| `minWordLength` | `5` | Words shorter than this aren't hyphenated. From `0` to `256`. The dictionary's own minimum fragment lengths at the start and end of a word still apply. |
| `hyphen` | U+00AD | The marker to insert, from 1 to 16 bytes of UTF-8. Use `'-'` to make break points visible while checking content. |
| `exceptions` | `[]` | Up to 1,000 words with your own break points, such as `hyphen-ation`. A word with no hyphens isn't broken at all. |

Exceptions let you follow your editorial preferences where the dictionary disagrees. Write each word with hyphens where breaks are allowed:

```twig
{{ hyphenate('Hyphenation', 'en-us', {hyphen: '-', exceptions: ['hyphen-ation']}) }}
```

This produces `Hyphen-ation`, where the dictionary alone would give `Hy-phen-ation`. Exception words contain letters and combining marks, with optional hyphens or apostrophes between them, and can be up to 256 bytes each. They match regardless of letter case, and the output keeps the case of your text, which is why `Hyphenation` with a capital letter matched the exception above. An unknown option or an invalid value raises an error.

## Hyphenate HTML

`html_hyphenate(html, language=null, options=[])` hyphenates the text inside HTML while leaving tags and attributes alone. Use it for rich-text fields:

```twig
{% set trustedCopy = '<p>Hyphenation <code>hyphenation</code></p>' %}
{{ html_hyphenate(trustedCopy, 'en-us') | raw }}
```

The paragraph text gets soft hyphens, while the word inside `code` stays unchanged. Forest skips the content of `script`, `style`, `code`, `pre`, `textarea`, `kbd`, `samp`, `svg`, `math`, `iframe`, `noembed`, `noframes`, `noscript`, `plaintext` and `xmp` elements, and of any element marked `translate="no"`, including everything inside them. Mark a product name or code sample with `translate="no"` when it shouldn't be broken. Email addresses and URLs are never hyphenated, in plain text or HTML, and neither is the text of `mailto:` and `tel:` links, because a visible hyphen there would change the address a visitor copies or reads. The HTML is parsed and written back out, so its formatting can change slightly. For example, an empty attribute such as `alt=""` is written as `alt`.

`html_hyphenate` returns safe HTML when you pass safe HTML, such as a rich-text field, so `{{ entry.body | html_hyphenate('en-gb') }}` prints as markup. A plain string gives a plain string, which Twig escapes, so add `|raw` only for HTML you trust or have already sanitised. Hyphenation keeps the existing markup exactly as it is and doesn't sanitise it, and the marker is escaped when it's written into text.

## Limits

Input must be valid UTF-8. Hyphenation only affects presentation, so content that's too large is returned unchanged rather than stopping the page. This applies to content over 64 KiB, content with a word longer than 256 letters, and HTML nested more than 128 levels deep. Forest logs a warning when it skips content this way. HTML containing a DTD or entity declaration (`<!DOCTYPE` or `<!ENTITY`) is rejected with an error, as is an unsupported language or an invalid option.

To put the language check, editorial exceptions and a visible-hyphen check together in one template, follow the [Hyphenated Content](../user-guides/hyphenated-content.md) guide.
