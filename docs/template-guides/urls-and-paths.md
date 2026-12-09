# URLs and Paths

Templates often need to take a URL apart or adjust one, such as reading the host of an external link, adding a fragment, changing one query parameter on a filter link, or turning an image path into its thumbnail path. Building these by string concatenation is easy to get wrong, especially with encoding and repeated query keys. Forest's URL helpers work with the components of a URI, its query pairs and its path, and none of them make network requests.

`uri_parts`, `uri_with`, `query_pairs`, `uri_query`, `query_parse`, `path_parts`, `path_edit`, `url_decode` and `linkify` work as functions and as filters. `uri_resolve`, `query_string` and `path_join` are functions only, and `path_join` takes its segments as separate arguments.

## Read and Change URI Components

To check where an external link points, or to change one part of a URL without rebuilding the rest, work with its components. `uri_parts(uri)` splits a URI into a map of `scheme`, `user`, `password`, `host`, `port`, `path`, `query` and `fragment`. Both absolute URLs and relative references are accepted. A component that isn't present is `null`, except `path`, which is always a string. `port` is an integer or `null`. An empty query or fragment (a URL ending in `?` or `#`) is an empty string, which is different from a missing one.

`uri_with(uri, changes)` returns a new URI string with some components replaced. The changes map accepts the same keys as `uri_parts` returns. Setting a component to `null` removes it (or empties the path), and `port` must be an integer from 0 to 65535. Forest applies the whole map at once and raises an error if the result isn't a valid URI.

`uri_resolve(base, reference)` resolves a relative reference against an absolute base URL, the way a browser resolves a link on a page. The base must be absolute.

```twig
{{ uri_parts('https://EXAMPLE.com/a%2Fb').host }} {# example.com #}
{{ '/a?old=1' | uri_with({query: null, fragment: 'part'}) }} {# /a#part #}
{{ uri_resolve('https://example.com/a/b', '../c') }}
{# https://example.com/c #}
```

These helpers keep encoded path segments such as `%2F` intact and apply standard URI normalisation. That includes internationalised domain names, which come back in their ASCII form, so the host of `https://bücher.de/` is `xn--bcher-kva.de`.

::: warning
A URI from `uri_with`, `uri_resolve` or `uri_query` keeps whatever scheme it's given, including `javascript:`, `vbscript:` and `data:`. `uri_with` raises an error when a change makes the URI invalid for its scheme, such as adding a query to a `javascript:` URI, but that's a format check rather than a safety check. If any part of a URI comes from visitors or other untrusted input, check its scheme (for example, that `uri_parts(url).scheme` is `https`) before printing it into an `href` or `src` attribute.
:::

## Work with Query Strings

Query strings can repeat keys (`tag=one&tag=two`) and their order can matter, so Forest treats a query as an ordered list of pairs. `query_pairs(query)` parses a raw query string, without the leading `?`, into `[key, value]` pairs. Repeated keys, empty keys and values, and literal brackets are all kept as written, and a key without `=` has an empty value. Percent escapes decode as UTF-8, and malformed escapes or invalid decoded UTF-8 are errors. A `+` stays a literal plus, following the URI standard rather than HTML form encoding.

`query_string(pairs)` does the reverse, encoding a list of two-item pairs with standard percent encoding and always writing `key=value`. Keys and values can be any finite scalar and are converted to strings. When you print the result, Twig escapes each `&` as `&amp;` in the page source, which is correct in an `href` and still reads as `&` in the browser.

`uri_query(uri, changes)` edits the query of a full URI or path. A changed key replaces every occurrence of that key, in the position where it first appeared. An array value writes the key once for each value, `null` or an empty list removes the key, and keys that weren't there before are added at the end. Pairs you don't change are left exactly as written, so `?q=a+b` keeps its meaning and `a[]=1` keeps its form, while changed pairs use standard percent encoding. An empty changes map returns the URI unchanged, and removing every pair removes the `?` as well.

```twig
{% for pair in query_pairs('tag=one&tag=two+words&debug') %}
    <p>{{ pair | join(' = ') }}</p>
{% endfor %}
{# tag = one, tag = two+words and debug = (with an empty value), one paragraph each #}

{{ query_string([['tag', 'one'], ['tag', 'two words']]) }}
{# tag=one&tag=two%20words #}

{{ '/p?a=1&b=2&a=3' | uri_query({a: ['x', 'y'], b: null}) }}
{# /p?a=x&a=y #}
```

### Parse Queries the Way PHP Does

When you want the same nested structure your PHP code sees in a request, `query_parse(query)` uses PHP's own query parsing. A plus becomes a space, a repeated plain key keeps its last value, bracket notation such as `filter[tag][]` produces nested arrays, and dots and spaces in names become underscores. PHP's configured input limits apply, and a parser warning becomes a template error instead of returning partial data.

```twig
{% set query = query_parse('filter[tag][]=news&filter[tag][]=events&q=hello+world') %}
{{ query.filter.tag | join(', ') }} {# news, events #}
{{ query.q }} {# hello world #}
```

Use `query_pairs` instead when you need to keep repeated keys or literal plus characters.

## Work with Paths

Forest's path helpers are lexical, which means they work on the text of a slash-separated path and never look at the filesystem. They don't understand Windows drive letters or UNC paths.

`path_parts(path)` returns the `basename`, `dirname`, `extension` and `stem` (the file name without its last extension) of a path. A path without an extension has an empty `extension`. As in PHP, a file name that starts with a dot, such as `.htaccess`, is read as an extension with an empty `stem`.

`path_join(...segments)` joins any number of segments with slashes and resolves `.` and `..`. A leading `..` in a relative path is kept, while trying to go above the root of an absolute path raises an error. The first non-empty segment decides whether the result is absolute, and leading slashes on later segments act as separators. Trailing slashes are removed except for the root `/`. Joining only empty segments returns `''`, and a relative path that collapses to the current directory returns `'.'`.

```twig
{{ path_join('/a/', './b', '../c') }} {# /a/c #}
{{ path_join('a', '../../b') }} {# ../b #}
{{ ('archive.tar.gz' | path_parts).extension }} {# gz #}
```

### Pick Out One Component

To read a single part of a path or URI, take it by name from `path_parts` or `uri_parts`. The `stem` drops whatever the last extension is. To remove only an extension you expect, and leave any other file name as it is, combine `path_parts` with `remove_suffix`. When the input is a full URL and only its path matters, read `uri_parts(uri).path` first and pass that to `path_parts`.

```twig
{% set path = '/images/photo.jpg' %}
{{ path_parts(path).stem }} {# photo #}
{{ remove_suffix(path_parts(path).basename, '.jpg') }} {# photo #}
{{ path_parts(path).dirname }} {# /images #}
{{ uri_parts('https://example.com:8443/a').port }} {# 8443 #}
```

### Change the File Name in a URL

`path_edit(uri, changes)` rewrites the file name or directory of a URL while keeping its scheme, credentials, host, port, query and fragment. This suits deriving a thumbnail or alternative-format URL from an image URL. The changes map accepts `extension`, `directory` and `suffix`. A new extension replaces the old one, and an empty extension removes it. A suffix is inserted before the extension, and a directory replaces the whole directory part of the path. A dotfile such as `.env` keeps its name, so a suffix gives `.env-old` and a new extension gives `.env.bak`. A URL whose path doesn't end in a file name, such as `https://example.com/blog/`, raises an error.

```twig
{{ path_edit('https://example.com/images/photo.jpg?size=2#image', {
    extension: 'webp', suffix: '-small', directory: '/thumbs'
}) }}
{# https://example.com/thumbs/photo-small.webp?size=2#image #}
```

Supply path values already URI-encoded. Query and fragment delimiters, whitespace and control characters are rejected, as is a slash inside an extension or suffix.

## Decode URL Text

`url_decode(text)` reverses Twig's `url_encode`, turning percent-encoded text such as a slug or search term from a URL back into readable text:

```twig
{{ 'caf%C3%A9%20menu' | url_decode }} {# café menu #}
{{ url_decode('red+shoes') }} {# red shoes #}
```

It decodes the way a query string value is read, so `+` becomes a space. Bytes that don't form valid UTF-8, such as a stray `%FF`, become the replacement character `�` instead of raising an error. The result is ordinary text, so Twig escapes it as usual when you print it.

## Link Addresses in Plain Text

`linkify(text, attributes=[], limit=100)` finds web addresses and email addresses in plain text and turns each into a link. It suits plain text fields such as a short bio or an event's contact note:

```twig
{{ entry.bio | linkify({rel: 'nofollow'}) }}

{{ 'Read more at www.verbb.io or email hello@verbb.io.' | linkify }}
{# Read more at <a href="https://www.verbb.io">www.verbb.io</a> or email <a href="mailto:hello@verbb.io">hello@verbb.io</a>. #}
```

Addresses starting with `http://`, `https://` or `www.` become links, with `https://` added in front of a `www.` address. Email addresses become `mailto:` links. Punctuation at the end of a sentence isn't treated as part of the address, and a closing bracket is only kept when the address opened one, as in `https://en.wikipedia.org/wiki/Forest_(disambiguation)`. An address that isn't a valid URL stays as text.

The whole text is escaped, so any HTML in it shows as text, and the result is safe markup that prints without `|raw`. That makes `linkify` suitable for text a visitor or editor entered, but not for rich-text HTML. Attributes follow the same rules as `highlight` in the [Strings](strings.md) guide, so event handlers, `style` and URL attributes are rejected. The text can be up to 64 KB, and `limit` sets how many links are added, from 1 to 1,000. To link phone numbers too, see `phone_linkify` in [Phone Numbers](phone-numbers.md).

