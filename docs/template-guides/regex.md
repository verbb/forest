# Regex

Regular expressions let a template find text by its shape rather than its exact characters, such as “a number after `item-`” or “every run of digits”. Twig can test a value against a pattern with `matches`, but it can't tell you what matched. Forest's regex operations return the matched text and its groups, split text on a pattern, replace matches (including with a Twig arrow function), and filter lists of values.

For a fixed piece of text, the literal operations in [Strings](strings.md), such as `before`, `after` and `replace_first`, are simpler and don't need escaping. Reach for a pattern when the text varies.

Every operation on this page works as a function and as a filter. Patterns are ordinary PHP regular expressions (PCRE), written with delimiters and optional flags, such as `'/[0-9]+/'` or `'/café/iu'`. Input text must be valid UTF-8. Add the `u` flag when the pattern itself needs to understand multibyte characters.

## Find Matches

`regex_match(text, pattern)` returns the first match as a map of captures, or `null` when nothing matches. Key `0` holds the whole match, numbered keys hold each group, and named groups also appear under their names. Suppose a product reference is stored as `item-42` and you need the number:

```twig
{% set match = regex_match('item-42', '/item-(?<id>[0-9]+)/') %}
{{ match.id }} {# 42 #}
{{ match[0] }} {# item-42 #}
```

Because the result is `null` when there's no match, check it before reading a capture, for example with `{% if match %}`. An optional group that didn't take part in the match is `null` rather than an empty string, so you can tell “matched nothing” apart from “not present”.

`regex_matches(text, pattern)` returns a list with one capture map for every match, in order. It returns an empty list when nothing matches.

```twig
{% set matches = regex_matches('a1 b2', '/[0-9]/') %}
{% for match in matches %}{{ match[0] }} {% endfor %}
{# 1 2 #}
```

The results contain the matched text only, not byte positions.

## Split Text

`regex_split(text, pattern, limit=-1)` splits text wherever the pattern matches and returns the pieces as a list. Empty pieces are kept, so you can see where two separators sat side by side, and captured groups in the pattern aren't added to the list. A pattern that can match an empty string also matches at both ends, so `'abc' | regex_split('//')` gives `['', 'a', 'b', 'c', '']`.

```twig
{% set pieces = 'one,two,,three' | regex_split('/,/') %}
{# ['one', 'two', '', 'three'] #}

{% set firstAndRest = 'a,b,c' | regex_split('/,/', 2) %}
{# ['a', 'b,c'] #}
```

The limit is `-1` for no limit, or a positive number for the maximum number of pieces. Zero raises an error. Splitting an empty string returns a list containing one empty string.

## Escape Visitor Text in a Pattern

`regex_escape(text, delimiter='/')` escapes every character that has a special meaning in a pattern, so you can include literal text, such as a visitor's search term, inside a pattern you build yourself. Pass the delimiter you're going to use, which must be a single one-byte character such as `/` or `#`. The operation doesn't add the delimiters or flags for you.

```twig
{% set search = 'a.b (c)' %}
{% set pattern = '/' ~ regex_escape(search) ~ '/u' %}
{# /a\.b \(c\)/u #}
```

Without escaping, the `.` in the search term would match any character, and an unmatched bracket would make the pattern invalid.

## Replace Matches

`regex_replace(text, pattern, replacement='', limit=-1)` replaces matches. Unlike the literal operations in [Strings](strings.md), the replacement can refer to groups with `$1`, `$2` and so on. The limit is the maximum number of replacements, with `-1` meaning all of them:

```twig
{{ 'one one one' | regex_replace('/one/', 'two', 2) }} {# two two one #}
{{ '2026-11-11' | regex_replace('/([0-9]+)-([0-9]+)-([0-9]+)/', '$3/$2/$1') }} {# 11/11/2026 #}
```

To work out each replacement in Twig, pass an arrow function instead of a replacement string. It receives the capture map for each match and returns the text to insert:

```twig
{{ regex_replace('a1 b2', '/[0-9]/', match => match[0] * 2) }} {# a2 b4 #}
```

The text can also be a list or a keyed map of strings, which replaces in each value and keeps the keys. The pattern can be a list of patterns, which run in order, and in that case the replacement can be a matching list. A list of replacements needs a list of patterns. The limit applies separately to each pattern and each value.

`regex_replace_callbacks(text, callbacks, limit=-1)` handles several patterns that each need their own function. Pass a map from pattern to arrow function:

```twig
{{ regex_replace_callbacks('Call 555 or email a@b.co', {
    '/[0-9]+/': match => '#',
    '/@/': match => ' at ',
}) }}
{# Call # or email a at b.co #}
```

Replacement functions must be Twig arrow functions or other closures. A PHP function name passed as a string isn't accepted as a callback.

## Filter Lists of Values

`regex_filter(text, pattern, replacement='', limit=-1)` works like `regex_replace` with a replacement string, but returns only the values that matched, keeping their keys. A single string that doesn't match returns `null`. It doesn't accept arrow functions.

```twig
{% set pets = {a: 'cat', b: 'dog', c: 'catalog'} %}
{% set kittens = regex_filter(pets, '/cat/', 'kitten') %}
{# {a: 'kitten', c: 'kittenalog'} #}
```

`regex_grep(texts, pattern, invert=false)` selects the values in a list or map that match, without changing them, and keeps their keys. Set `invert` to `true` to keep the values that don't match instead.

```twig
{% set colours = ['red', 'blue', 'reed'] %}
{% set reds = regex_grep(colours, '/^re+d$/') %} {# {0: 'red', 2: 'reed'} #}
{% set others = regex_grep(colours, '/^re+d$/', true) %} {# {1: 'blue'} #}
```

## Handle Pattern Errors

The operations above stop with a template error when a pattern is malformed or PHP can't finish evaluating it, for example when it hits a backtracking limit. The error names the operation and the pattern parameter.

When a pattern comes from somewhere you don't fully control, such as a value an editor enters in a field, you may prefer to show a message instead of an error page. To check that a pattern is valid before you use it, test it with [`is regex`](tests.md#check-a-regex-pattern-compiles). When you also want to know why a call failed, `regex_result(text, pattern, replacement='', operation='replace', limit=-1)` runs one operation and returns a map with three keys. `value` holds the operation's result, `error` holds PHP's regex error code (`0` on success), and `message` describes the outcome.

```twig
{% set result = regex_result(entry.title, entry.searchPattern, '', 'match') %}

{% if result.error %}
    <p>The search pattern couldn't be used.</p>
{% elseif result.value %}
    <p>Matched {{ result.value[0] }}</p>
{% endif %}
```

This example assumes the entry has a plain-text field with the handle `searchPattern`. The `value` has the same shape the operation would normally return, so a successful `match` for `two` gives `{value: {0: 'two'}, error: 0, message: 'No error'}`. A malformed pattern returns `value: null` with a nonzero `error`, and the message names the problem, such as “parameter 'pattern' is not a valid regular expression (missing closing parenthesis at offset 4).”

The operation can be `replace`, `filter`, `callbacks`, `grep`, `match`, `matches` or `split`. For `callbacks`, pass the pattern-to-function map as the `pattern` argument. `grep` always uses `invert=false`. `match`, `matches` and `grep` ignore the replacement and limit, and `split` ignores the replacement. The diagnostic belongs to that call alone, so later regex work elsewhere in the template can't overwrite it. Arguments of the wrong shape, such as a limit of zero or an unknown operation, still raise a template error.
