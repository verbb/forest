<p align="center"><img src="https://assets.verbb.io/plugins/forest/forest-icon.svg" width="100" height="100" alt="Forest icon"></p>
<h1 align="center">Forest for Craft CMS</h1>

Forest is a Craft CMS plugin that adds more than 200 Twig functions, filters and tests for the jobs templates keep running into. Instead of writing the same string handling, HTML clean-up, colour maths or date logic in macros on every project, you call an operation with a descriptive name and get a predictable result.

```twig
{{ 'spring planting day' | headline_case }}                 {# Spring Planting Day #}
{{ 'cactus' | pluralize(3) }}                               {# cacti #}
{{ 1250000 | number_compact }}                              {# 1.2M #}
{{ '0412 345 678' | phone_format('international', 'AU') }}  {# +61 412 345 678 #}
{{ '2026-12-07' | date_relative('2026-12-09') }}            {# 2 days ago #}
{{ contrast('#2f6f4f', '#ffffff') | round(2) }}             {# 5.99 #}
{{ tailwind_merge('p-2 px-4', 'p-3') }}                     {# p-3 #}
{{ path_join('/blog/', './news', '../events') }}            {# /blog/events #}
```

## Features

### Text

- Extract, clean, highlight, mask and normalise Unicode text, with grapheme-aware positions.
- Turn handles into readable labels and headline case, make URL slugs, and pluralise or singularise English words to suit a count.
- Match, split and replace text with regular expressions, with clear errors for invalid patterns.
- Count words and sentences, estimate reading time, shorten text to a word limit and score readability.
- Add smart punctuation, prevent widows, hyphenate text and HTML by language, and convert Roman numerals.
- Detect and mask words from your own list or a bundled English list.

### HTML and SVG

- Select and change parts of rich-text HTML, add heading anchors, build tables of contents and create excerpts that cut at whole words.
- Turn web and email addresses in plain text into links, and obfuscate email addresses in text and rich-text content.
- Inline CSS for HTML emails and convert HTML to Markdown.
- Adjust SVG attributes, titles, sizes and colours, build references to icon sprites and draw QR codes as inline SVG.
- Minify HTML, CSS and JavaScript, including captured blocks of a template.

### Colours and CSS

- Convert colours between formats, mix and adjust them, and check WCAG contrast.
- Compose conditional CSS classes and merge conflicting Tailwind 3 or Tailwind 4 classes.

### Numbers and Dates

- Format compact and ordinal numbers, clamp values, convert physical units and display fractions.
- Show dates relative to now, compare and split date ranges, count business days with regional holiday calendars, and preview cron schedules.
- Create "add to calendar" links for Google Calendar, Yahoo, Outlook and Office on the web, and downloadable ICS files.

### Data and Values

- Read and update nested data by path, sort lists by a computed value or a custom order, and compare lists to find what's missing or what comes next.
- Test values for emails, URLs, links to other sites, IP addresses, JSON, UUIDs and other common formats.
- Encode and decode CSV, XML, Base16 and Base32, and build data URIs.

### URLs, Media and Devices

- Take apart, rebuild and decode URLs, query strings and paths.
- Turn YouTube and Vimeo URLs into privacy-friendly embeds, and YouTube URLs into thumbnails.
- Parse, validate, format and link phone numbers, with offline region metadata.
- Detect phones, tablets, platforms and browsers from the current request or any user-agent string.

### Other

- Fall back past empty values with the `???` operator.
- Add your own Twig functions, filters, tests and globals from a configuration file, without writing a module.

## Documentation

Visit the [Forest Plugin page](https://verbb.io/craft-plugins/forest) for all documentation, guides, pricing and developer resources.

## Support

Get in touch with us via the [Forest Support page](https://verbb.io/craft-plugins/forest/support) or by [creating a GitHub issue](https://github.com/verbb/forest/issues).

## Sponsor

Forest is licensed under the MIT license, so it will always be free and open source. If you'd like to support it anyway, you can [sponsor its development](https://github.com/sponsors/verbb).

<h2></h2>

<a href="https://verbb.io" target="_blank">
    <img width="101" height="33" src="https://verbb.io/assets/img/verbb-pill.svg" alt="Verbb">
</a>
