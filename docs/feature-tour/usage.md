# Usage

Forest adds a library of Twig functions, filters and tests to your Craft templates. They cover the small jobs templates keep running into: trimming and reshaping text, adding anchors to rich-text headings, converting colours, building calendar links, formatting phone numbers, sorting and grouping data, and many more. Forest needs no setup and has no control panel section, so once it's installed, every template on your site can use it.

This page explains how Forest's names behave in templates, what happens with empty values and HTML, and what to do when another plugin uses the same name. The [Template Guides](#finding-the-right-tool) then cover each kind of task in detail.

## Functions, Filters and Tests

Forest's operations are ordinary Twig functions, filters and tests, so you call them the same way as Craft's own. Most operations work as both a function and a filter. The filter form reads naturally when you're transforming one value, and the function form suits operations that combine several:

```twig
{# Both print "three". #}
{{ after('one/two/three', '/', 2) }}
{{ 'one/two/three' | after('/', 2) }}

{# Products the visitor hasn't bought yet, compared by ID. #}
{% set suggestions = difference_by(products, purchased, 'id') %}
```

Tests answer a yes-or-no question about a value and work with Twig's `is` keyword:

```twig
{% if entry.contactEmail is email %}
    <a href="mailto:{{ entry.contactEmail }}">Email us</a>
{% endif %}
```

Named arguments work too, which helps when an operation has several optional settings. For example, `{{ number_compact(1200, locale: 'fr') }}` prints “1,2 k”. The [Functions, Filters and Tests](../reference/functions-filters-and-tests.md) reference lists every operation, which forms it has, its arguments and the guide that explains it.

## Empty Values and Errors

Templates often pass in fields that haven't been filled in yet, so Forest treats an empty value as content rather than a mistake. Text and HTML operations read `null` as an empty string, so `{{ entry.summary | squish }}` prints nothing for an entry without a summary instead of stopping the page. Numbers and `Markup` values are read as the text they'd print. Tests return false for an empty value, so `null is email` is false.

Operations that parse a structured value are stricter, because there's no sensible result for nothing. Passing `null` to the colour and SVG operations, `from_roman`, `xml_decode`, or the Base16 and Base32 encoders and decoders raises an error. `qr_code` is the exception among the SVG operations, and gives no code for an empty value.

When an argument is wrong, Forest raises a template error that names the operation and the parameter, so you can find the cause quickly. For example, `{{ 'x' | before('') }}` stops with “Forest before: parameter 'delimiter' must not be empty.” In `devMode`, Craft shows the template and line that made the call.

## HTML and Escaping

Twig escapes output by default, which protects your pages from markup a visitor or editor didn't mean to publish. Forest keeps that protection in place.

When you pass HTML marked as safe, such as a rich-text field, Forest's HTML and SVG transforms return safe HTML too, so the result prints as markup without `|raw`:

```twig
{{ entry.body | heading_anchors }}
```

A plain string stays a plain string, and Twig escapes it when it prints. If you build HTML yourself in a string and know it's trustworthy, add `|raw` when you print the result. Don't use `|raw` on text that came from a visitor. Forest's transforms keep the markup they're given, including any scripts, and they don't sanitise it.

Operations that build their own HTML from text work differently. `highlight`, `paragraphs`, `obfuscate`, `obfuscate_email`, `phone_link`, `phone_linkify`, `linkify`, `qr_code` and `svg_use` escape what you pass them and always return safe markup, even from a plain string. `html_content` inserts one piece of HTML into another, so it returns safe HTML only when both pieces are. Each family's guide notes anything else that affects escaping.

## Name Clashes

Forest uses descriptive names to keep out of the way of other plugins, but a site can still have two plugins offering the same name, such as a `fade` filter for colours. When that happens, the other plugin keeps the name and Forest's version steps aside, so your existing templates keep working exactly as before. Forest notes the clash in Craft's logs at the `info` level. By default, Craft records `info` messages only when `devMode` is on, so on a live site the command below is the reliable way to check.

To see which names another plugin holds on your site, run this from your Craft project's root:

```shell
php craft forest/extensions
```

Add `--all` to list every Forest name, or `--mode=cp` to check control panel templates, which can load different plugins. If an example from these docs gives a different result on your site, such as `hyphenate` returning a slug, run the command first, because another plugin probably owns that name.

Text plugins are the most common source of clashes, because names such as `humanize`, `hyphenate`, `pluralize`, `singularize` and `between` are popular. Many of these plugins have a setting that adds a prefix to their names. Turning it on frees the bare names for Forest, but any templates that already use that plugin's versions will need the new prefix.

Forest's functions stay available through the `forest` global even when their bare name belongs to someone else. Call them as methods, with the same arguments:

```twig
{{ forest.fade('red', 0.5) }}
```

This works for functions only. Filters don't have a qualified form, so call the function version through `forest` instead. Tests have no function version, so when another plugin owns a test name, templates get that plugin's test. If something else on your site already uses `forest` as a global, such as a Global Set with that handle, it keeps the name, and `craft.forest.fade('red', 0.5)` reaches the same function.

Twig converts `Markup` to a plain string when it passes it to a method, so an HTML transform called through `forest` returns a plain string, and you'll need `|raw` to print trusted HTML from it.

If you'd rather a clash stopped the page than passed quietly, set [`collisionPolicy`](../get-started/configuration.md#collisionpolicy) to `error`.

## Sandboxed Templates

Forest respects Craft's template sandbox, which restricts what templates such as email content and editor-written snippets can call. A function the sandbox policy denies stays denied however it's called, and operations that read object properties, such as `get`, apply the same property rules as Twig.

## Finding the Right Tool

The Template Guides are grouped by what you're working with.

The Text guides cover [Strings](../template-guides/strings.md) for extracting, cleaning and highlighting text, [Regex](../template-guides/regex.md) for pattern matching, [Text Statistics](../template-guides/text-statistics.md) for word counts, reading times and readability scores, [Typography](../template-guides/typography.md) for smart quotes and widow control, [Hyphenation](../template-guides/hyphenation.md) for breaking long words by language, and [Word Detection and Masking](../template-guides/word-detection-and-masking.md).

For markup, [HTML](../template-guides/html.md) selects and changes parts of rich-text content, builds tables of contents and excerpts, inlines CSS for emails and converts HTML to Markdown. [SVG](../template-guides/svg.md) adjusts icons and builds sprite references, [Minification](../template-guides/minification.md) compacts generated HTML, CSS and JavaScript, and [Obfuscation](../template-guides/obfuscation.md) hides email addresses from simple scrapers.

[Colours](../template-guides/colours.md) and [CSS Classes](../template-guides/css-classes.md) help with styling, including Tailwind class merging. [Collections](../template-guides/collections.md), [Tests](../template-guides/tests.md) and [Formats](../template-guides/formats.md) work with arrays, values and data formats such as CSV and XML. [Numbers](../template-guides/numbers.md) and [Units](../template-guides/units.md) format and convert numeric values.

[Dates and Schedules](../template-guides/dates-and-schedules.md) handles date ranges, business days and cron schedules, and [Calendar Links](../template-guides/calendar-links.md) creates “add to calendar” links. [URLs and Paths](../template-guides/urls-and-paths.md) and [Media URLs](../template-guides/media-urls.md) take apart and build links, including YouTube and Vimeo embeds. Finally, [Empty Coalescing](../template-guides/empty-coalescing.md) adds the `???` operator for fallbacks, [Phone Numbers](../template-guides/phone-numbers.md) parses and formats phone numbers, and [Device Detection](../template-guides/device-detection.md) reads the visitor's device from a user-agent string.

If you'd rather learn by building something, the User Guides walk through complete examples, such as [Transforming Article Content](../user-guides/transforming-article-content.md), which combines excerpts, widow control and protected email links in one article template.
