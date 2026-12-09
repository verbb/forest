# Strings

Templates often need a small, exact change to a piece of text. You might want the file name at the end of a path, a slug without its trailing slash, a readable label made from a field handle, or a card number with all but the last four digits hidden. Forest's string operations handle these jobs in one call, so you don't need to chain several of Twig's general-purpose filters or write a macro.

Every operation on this page works as both a function and a filter, except `common_prefix` and `common_suffix`, which are functions only. These two lines do the same thing:

```twig
{{ after('one/two/three', '/', 2) }}
{{ 'one/two/three' | after('/', 2) }}
{# Both print "three". #}
```

The operations expect valid UTF-8 text. An empty field reads as an empty string, so a missing value prints nothing rather than stopping the page, and `Markup` values and numbers read as they'd print. Other objects raise an error, as do non-string settings such as a delimiter passed as a number. Delimiters, boundaries, search text and other markers can't be empty, and counts and widths must be zero or a positive integer. When an argument is wrong, the template error names the operation and the parameter.

Positions and lengths count characters as a reader sees them (extended grapheme clusters, in Unicode terms). An accented letter written with a combining mark, or a family emoji made from several joined code points, counts as one character. Searches and comparisons are exact and case-sensitive, and Forest doesn't apply Unicode normalisation behind the scenes, so `é` typed as one code point won't match `é` typed as `e` plus a combining accent. Use [`normalize_unicode`](#unicode-normalisation) first if your text could arrive in both forms.

Results are ordinary text, and Twig escapes them when they print. The exception is `highlight`, which builds its own markup and is described [below](#highlight-a-search-term).

## Work with Parts of a String

### Text Before, After and Between

`before(text, delimiter, occurrence=1)` returns the text before a delimiter, and `after(text, delimiter, occurrence=1)` returns the text after it. The delimiter is a literal string, not a pattern. Suppose a template has a document path and needs its folder and file name:

```twig
{% set path = 'docs/guides/strings.md' %}
{{ path | before('/') }} {# docs #}
{{ path | before('/', -1) }} {# docs/guides #}
{{ path | after('/', -1) }} {# strings.md #}
{{ before('one/two/three', '/', -1) }} {# one/two #}
{{ 'one/two/three' | after('/', 2) }} {# three #}
```

The occurrence is counted from one. A positive number counts from the left, and a negative number counts from the right, so `-1` means the last delimiter. Matches don't overlap. When the requested occurrence doesn't exist, both operations return the original text unchanged, which keeps a path without a slash intact. An occurrence of zero raises an error.

`between(text, start, end)` returns the text after the first `start` and before the next `end` that follows it. If either boundary is missing, it returns `null`, so you can test the result or supply a fallback:

```twig
{{ between('[inside]', '[', ']') }} {# inside #}
{{ between('Price: [AUD 20]', '[', ']') }} {# AUD 20 #}
{{ between('No brackets here', '[', ']') ?? 'Not found' }} {# Not found #}
```

### Single Characters

`char_at(text, index)` returns one character. Indexes start at zero, and negative indexes count from the end. An index outside the text returns `null`.

```twig
{{ 'Forest' | char_at(0) }} {# F #}
{{ 'Forest' | char_at(-1) }} {# t #}
{{ '👨‍👩‍👧‍👦!' | char_at(0) }} {# 👨‍👩‍👧‍👦 (the whole family emoji) #}
```

### Prefixes and Suffixes

`ensure_prefix(text, boundary)` and `ensure_suffix(text, boundary)` add a boundary only when the text doesn't already have it. `remove_prefix(text, boundary)` and `remove_suffix(text, boundary)` remove one matching boundary and leave the text alone otherwise. These suit URLs and paths that may or may not have been entered with a scheme or trailing slash:

```twig
{{ 'example.com' | ensure_prefix('https://') }} {# https://example.com #}
{{ 'https://example.com' | ensure_prefix('https://') }} {# https://example.com #}
{{ 'blog' | ensure_suffix('/') }} {# blog/ #}
{{ '/blog/' | remove_suffix('/') }} {# /blog #}
{{ '/path' | remove_prefix('/') }} {# path #}
```

Each removes only one copy, so `'//path' | remove_prefix('/')` returns `/path`.

### Shared Beginnings and Endings

`common_prefix(texts)` and `common_suffix(texts)` take a list of strings and return the longest run of characters they all share at the start or end. They're useful for finding a shared folder, handle prefix or file extension across several values. An empty list returns an empty string.

```twig
{{ common_prefix(['product-one', 'product-two']) }} {# product- #}
{{ common_suffix(['hero.jpg', 'thumb.jpg']) }} {# .jpg #}
```

## Replace and Normalise Text

### Replace One Occurrence

Twig's `replace` filter changes every match. When you only want to change the first or last one, use `replace_first(text, search, replacement)` or `replace_last(text, search, replacement)`. Suppose product codes are stored as `SKU-2026-001` and a label should separate the prefix from the number, or a list of names joined with commas should end with “and”:

```twig
{{ 'SKU-2026-001' | replace_first('-', ' ') }} {# SKU 2026-001 #}
{{ 'Ada, Grace, Linus' | replace_last(', ', ' and ') }} {# Ada, Grace and Linus #}
```

Both the search and the replacement are literal. `$1` in a replacement has no special meaning and prints as written. If the search text isn't found, the original text is returned. For pattern-based replacement, see [Regex](regex.md).

### Remove a Wrapper or Repeated Separators

`unwrap(text, prefix, suffix)` removes a matching prefix and suffix together. A testimonial field might hold its quote marks, while your template adds its own styled ones. `unwrap` changes nothing unless both ends are present and they don't overlap, so a lone `"` isn't treated as both the opening and closing quote:

```twig
{{ '"Fast, friendly service."' | unwrap('"', '"') }} {# Fast, friendly service. #}
{{ unwrap('[Draft]', '[', ']') }} {# Draft #}
```

`collapse_repeats(text, token)` reduces each run of a repeated literal token to a single copy. This tidies paths that were joined with too many slashes:

```twig
{{ '///path' | collapse_repeats('/') }} {# /path #}
{{ 'a//b///c' | collapse_repeats('/') }} {# a/b/c #}
```

### Whitespace and Line Endings

`squish(text)` collapses every run of Unicode whitespace (including tabs, line breaks and nonbreaking spaces) to a single ordinary space and trims both ends. `remove_whitespace(text)` removes Unicode whitespace entirely. Zero-width spaces aren't Unicode whitespace, so both leave them in place.

```twig
{{ '  two   words  ' | squish }} {# two words #}
{{ 'two words' | remove_whitespace }} {# twowords #}
```

`normalize_lines(text, ending='lf')` converts every Windows (CRLF), old Mac (CR) and Unix (LF) line ending to one style. The ending can be `lf`, `crlf` or `cr`, and blank lines are kept. This is useful before splitting text into lines or writing it to a file format that expects a particular ending.

`indent(text, width=4)` adds that many spaces to the start of each nonempty line. `outdent(text, width=4)` removes up to that many leading spaces from each nonempty line, so a line with fewer spaces loses only the ones it has. Tabs aren't counted. Both keep each line's original line ending. They help when you're placing a code sample or a block of plain text inside a template that has its own indentation:

```twig
{% set sample = "first line\n\nsecond line" %}
{{ sample | indent(2) }}
{# "  first line\n\n  second line" #}

{{ "    four spaces\n  two spaces" | outdent(4) }}
{# "four spaces\ntwo spaces" #}

{{ "one\r\ntwo\rthree" | normalize_lines | split("\n") | length }} {# 3 #}
```

### Unicode Normalisation

The same visible text can be stored in different ways. An `é` might be a single code point or an `e` followed by a combining accent, and the two forms don't compare as equal. `normalize_unicode(text, form='NFC')` converts text to one consistent form so comparisons, searches and lengths behave predictably. The form is `NFC`, `NFD`, `NFKC` or `NFKD`. `NFC` is the usual choice for web content. The compatibility forms (`NFKC` and `NFKD`) also fold characters such as ligatures and full-width letters into their plain equivalents.

```twig
{{ 'é' | normalize_unicode('NFD') | length }} {# 2 #}
```

Normalisation doesn't repair invalid UTF-8, which raises an error.

## Tidy Text for Search and Display

### Remove Punctuation and Short Words

`strip_punctuation(text)` removes Unicode punctuation and keeps symbols, so currency signs and maths symbols stay in place:

```twig
{{ 'Hello, world!' | strip_punctuation }} {# Hello world #}
```

`remove_short_words(text, minLength=3)` removes words shorter than the given number of characters, then squishes the remaining whitespace. Words are found with Unicode word-boundary rules, so a contraction such as “aren't” counts as one word. Punctuation outside words is left behind. This can help when you're building keywords or a search query from a title:

```twig
{{ 'I am a happy coder' | remove_short_words }} {# happy coder #}
```

### Initials

`initials(text, count=2)` takes the first character of each of the first `count` words. It doesn't change letter case, so pass the result through Twig's `upper` filter if you want capitals for an avatar placeholder:

```twig
{{ initials('Ada Lovelace') }} {# AL #}
{{ initials('élise van Gogh', 3) }} {# évG #}
{{ 'ada lovelace' | initials | upper }} {# AL #}
```

### Highlight a Search Term

`highlight(text, needle, tag='mark', attributes=[])` wraps every literal, case-sensitive match of the needle in an element. It suits search results, where you want to show visitors where their search term appears in a title or excerpt:

```twig
{{ 'Find this word' | highlight('word') }}
{# Find this <mark>word</mark> #}

{{ highlight('Find this word', 'word', 'strong', {class: 'match'}) }}
{# Find this <strong class="match">word</strong> #}
```

The tag can be `mark`, `span` or `strong`. Attribute names must be valid HTML attribute names, and values must be text, numbers, booleans or `null`. Event handlers (any name starting with `on`), `style` and URL attributes such as `href`, `src` and `data` are rejected, so use a class for styling.

`highlight` escapes the source text and the attribute values before adding its own element, and returns the result as safe markup, so it prints without `|raw` and any HTML in the source text displays as text. That makes it suitable for visitor-supplied search terms. The attributes are still your choice as the template author, so don't build them from request input, and remember `highlight` isn't an HTML sanitiser. Pass it plain text, not rich-text HTML.

### Make a URL Slug

`slug(text, separator='-', language=null)` turns a title into a lowercase URL slug, using the same rules Craft applies to entry slugs. Accented letters become their closest ASCII form for the language, and punctuation and spaces become the separator:

```twig
{{ 'Crème Brûlée & Co.' | slug }} {# creme-brulee-co #}
{{ slug('Crème Brûlée & Co.', '_') }} {# creme_brulee_co #}
{{ 'Ærøskøbing Straße' | slug(language: 'de') }} {# aeroskobing-strasse #}
```

The language defaults to the current site's language, which decides how letters such as `ß` and `ø` are written. The separator can be up to 10 bytes. Text with no letters or numbers gives an empty string, so check the result before you build a URL from it.

## Masking

`mask(text, visibleStart=0, visibleEnd=4, character='•')` hides part of a value while keeping the requested number of characters visible at each end. Each hidden character becomes one mask character, so the masked value keeps its original length. This is the familiar pattern for showing which card or account a customer used without printing the whole number:

```twig
{{ '12345678' | mask }} {# ••••5678 #}
{{ mask('12345678', 2, 2, '*') }} {# 12****78 #}
```

If the visible windows would cover the whole value, everything is masked, so `'1234' | mask` prints `••••`. A short value is never revealed because of its length. The mask character must be exactly one character (one grapheme), and the result is ordinary text.

Masking only changes what the template prints. The full value is still in your data and in anything else that outputs it.

## Identifier Labels and English Inflection

Field handles and other identifiers are written for code, such as `customer_name` or `customerName`. `humanize(text)` turns one into a sentence-style label, and `headline_case(text)` capitalises each word instead:

```twig
{{ 'customer_name_id' | humanize }} {# Customer name #}
{{ 'customerName' | headline_case }} {# Customer Name #}
```

Both accept snake_case and camelCase, and both follow the English inflection rules Craft uses, including dropping a trailing `_id`. Each capital letter starts a new word, so an acronym splits into separate letters, and `'pageURL' | headline_case` gives `Page U R L`. Write the handle as `pageUrl` when you need a readable label. These operations are meant for identifiers, so use your own wording for headlines written in natural language.

`pluralize(word)` and `singularize(word)` change an English word between its singular and plural forms, including common irregular words:

```twig
{{ 'child' | pluralize }} {# children #}
{{ singularize('children') }} {# child #}
{{ 'category' | pluralize }} {# categories #}
```

Pass a count as the second argument and both give the right form for that number, whichever form you start with. A count of 1 or -1 gives the singular, and any other count, including 0, gives the plural. Here `total` is the number you're labelling and the noun comes from the entry type's name:

```twig
{% set noun = entry.type.name | lower %}
{{ total }} {{ noun | pluralize(total) }}

{{ 'comment' | pluralize(1) }} {# comment #}
{{ 'comment' | pluralize(3) }} {# comments #}
{{ 'children' | singularize(2) }} {# children #}
```

The count must be a number. They don't translate, so on a site in another language, write each form yourself or use Craft's translation messages, which have plural rules for each language.
