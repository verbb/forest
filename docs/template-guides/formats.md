# Formats

Templates sometimes need to produce or read data in a format other than HTML, such as a CSV export of entries for a spreadsheet, a CSV table pasted into a field, an XML feed, or an identifier encoded as hexadecimal. Forest's format helpers convert between these text formats and ordinary Twig arrays and strings. They work on the text you pass in and never read files or fetch URLs. Every format helper on this page works as a function and as a filter.

## CSV

CSV is the usual way to move rows of data in and out of a spreadsheet. Forest reads CSV text into rows you can loop over, and writes rows back out as CSV.

### Read CSV Text

`csv_decode(text, headers=false, delimiter=',', enclosure='"')` turns CSV text into rows. By default, each row is a list of the cell values in order. Pass `headers: true` to use the first row as column names, so each later row becomes a map you can read by name.

```twig
{% set rows = csv_decode('name,score\nAda,10', true) %}
{{ rows[0].name }} {# Ada #}
```

When the text has no header row, pass your own list of column names instead of `true`, and every row is mapped to them. In both header modes, each row must have exactly as many cells as there are headers, and the headers must be unique strings. Duplicate headers, a row of the wrong width and an unclosed quoted field raise an error.

The parser accepts CR, LF and CRLF line endings, keeps line breaks inside quoted cells, and strips one leading UTF-8 byte order mark. Empty input returns `[]`, and an empty line in the middle of the data is kept as an empty row, which fails the row-width check when you use headers. Cell values are always strings, so `score` above is `'10'`.

### Write CSV Text

`csv_encode(rows, headers=false, delimiter=',', enclosure='"', newline="\n")` turns rows back into CSV text. A common use is an export page that lists entries for a spreadsheet. This example assumes a section with the handle `news`. Put it in a template of its own, such as `templates/exports/news.twig`.

```twig
{% header "Content-Type: text/csv; charset=utf-8" %}

{% set rows = craft.entries.section('news').all() | map(entry => {
    title: entry.title,
    posted: entry.postDate | date('Y-m-d'),
}) %}

{{ csv_encode(rows, true) | raw }}
```

Visiting the page returns a CSV file with a `title,posted` header line and one line per entry. The output is plain text, so `raw` is right here, where the whole response is the CSV file. Inside an HTML page, let Twig escape it as usual.

With `headers: true`, the first row must be a map, and every row must have the same keys in the same order. To choose the column order yourself, pass a list of unique header names. Named rows are then written in that order, and list rows of the same width are written as they are under those labels. An empty set of rows returns `''` without a header line. Cells can be finite numbers, strings, booleans or `null`. A `null` or `false` cell is written empty and `true` is written as `1`, while objects and arrays are rejected.

```twig
{{ csv_encode([{score: 10, name: 'Ada'}], ['name', 'score']) | raw }}
{# name,score
   Ada,10 #}
```

::: warning
`csv_encode` doesn't neutralise spreadsheet formulas. A cell such as `=HYPERLINK(...)` is written exactly as given, and a spreadsheet may run it when someone opens the file. If cells come from visitors or other untrusted sources, decide how to handle values starting with `=`, `+`, `-` or `@` before you encode them.
:::

### Delimiters and Line Endings

The delimiter and enclosure must each be a single byte, must differ from each other, and can't be NUL or a line ending. Use `';'` or `'\t'` as the delimiter for semicolon- or tab-separated files. There's no escape character, so an enclosure inside a quoted cell is doubled and backslashes stay literal. The output newline must be LF (`"\n"`) or CRLF (`"\r\n"`). Both CSV operations work on UTF-8 text.

## Hexadecimal and Base32

These encodings turn bytes into text that's safe in a URL, filename or identifier, and back again. `hex_encode(bytes)` returns lowercase hexadecimal, and `hex_decode(text)` accepts an even number of hex digits in either case. `base32_encode(bytes)` returns uppercase, padded RFC 4648 Base32, and `base32_decode(text)` requires exactly that form: the uppercase alphabet, correct padding and zero unused bits.

```twig
{{ 'foobar' | base32_encode }} {# MZXW6YTBOI====== #}
{{ base32_decode('MZXW6YTBOI======') }} {# foobar #}
{{ 'Forest' | hex_encode }} {# 466f72657374 #}
{{ hex_decode('466F72657374') }} {# Forest #}
```

Decoding is strict, so whitespace isn't removed, lowercase Base32 isn't repaired, and unpadded Base32 isn't accepted. Invalid input raises an error. Use the `hexadecimal` and `base32` [tests](tests.md) to check a value first.

All four operations are binary-safe, so input and output can contain NUL bytes or invalid UTF-8, and an empty string round-trips to an empty string. Decoded data is whatever bytes were encoded, so don't treat it as safe text or HTML.

## Data URIs

`data_uri(data, mime=null, parameters=[])` embeds content directly in a URL, such as an SVG icon in a CSS background or a small image that shouldn't need its own request:

```twig
<div style="background-image: url('{{ data_uri(iconMarkup) }}')"></div>

{{ data_uri('<svg xmlns="http://www.w3.org/2000/svg"/>') }}
{# data:image/svg+xml,%3Csvg%20xmlns%3D%22http%3A%2F%2Fwww.w3.org%2F2000%2Fsvg%22%2F%3E #}
{{ data_uri('Hello', 'text/plain', {charset: 'utf-8'}) }} {# data:text/plain;charset=utf-8,Hello #}
```

Without a media type, Forest recognises SVG markup as `image/svg+xml` and otherwise uses `text/plain` for UTF-8 text and `application/octet-stream` for other bytes, so pass the type for anything else, such as `image/png`. Text, SVG, JSON and XML types are percent-encoded, which keeps SVG shorter than base64. Every other type is base64-encoded. `parameters` adds values such as a `charset` after the type. The input is bytes, so it can be the output of `hex_decode` or markup you already hold. Forest doesn't load files or assets, which is what Craft's `dataUrl()` function is for.

## XML

`xml_decode(xml)` reads an XML document into a record describing its root element, and `xml_encode(node)` writes a record of that shape back out as UTF-8 XML. The records keep the document's order, including mixed text and elements and the order of attributes, rather than collapsing repeated elements into map keys. That makes them suitable for reading a feed, changing a few values and writing it back.

```twig
{% set node = xml_decode('<root label="A &amp; B">Before<item/>After</root>') %}
{{ node.name }} {# root #}
{{ node.children | length }} {# 3 #}
{{ xml_encode(node) | raw }}
```

`node.children` holds three records: the text `Before`, an `item` element, and the text `After`. Encoding the record returns an XML declaration followed by the same element. The output is an ordinary string rather than trusted HTML.

### Record Shapes

Each record is a map with these fields:

- Element: `{type: 'element', name: qualifiedName, namespace: uriOrNull, attributes: [...], children: [...]}`.
- Attribute: `{name: qualifiedName, namespace: uriOrNull, value: string}`.
- Text, CDATA or comment: `{type: 'text'|'cdata'|'comment', value: string}`.
- Processing instruction: `{type: 'pi', target: name, value: string}`.

When you build or change records for `xml_encode`, every field is required, and unknown fields are rejected. `children` and `attributes` are lists in document order.

Namespace declarations appear as attribute records with the XMLNS namespace URI (`http://www.w3.org/2000/xmlns/`). Declarations an element introduces come before its ordinary attributes, and a declaration that repeats an inherited binding may be dropped. Prefix bindings must agree with the namespaces of the element and its attributes, a reset of the default namespace is kept, and a namespaced ordinary attribute needs a qualified name such as `xlink:href`.

### What Isn't Kept

The record describes the root element only, so an XML declaration and any comments or processing instructions outside the root aren't included. Formatting details also aren't kept, such as the quotes around attribute values, how entities were spelled, where namespace declarations were placed and how the XML declaration was written. Adjacent text nodes may be merged when the document is read.

### Limits and Errors

`xml_decode` accepts at most 1 MiB of input, and only UTF-8. It rejects DTDs and external entities, and never substitutes entities or loads anything from outside the document. The XML parser's own nesting limits apply when reading, and `xml_encode` writes at most 256 nested element levels.

Both operations raise an error for malformed XML, unsupported record types, characters or names XML can't represent, duplicate attribute names (after resolving namespaces), contradictory namespace bindings, a comment containing `--` or ending with `-`, a CDATA value containing `]]>`, and a processing instruction containing `?>`.
