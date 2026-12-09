# Hyphenated Content

Long words are awkward in narrow text columns. On a phone, or in a sidebar or card, a single long word can leave a ragged gap at the end of a line or push past the edge of its container. Hyphenation lets the browser break those words at sensible points, adding a hyphen where the line wraps.

The template you'll build hyphenates both plain text and HTML, adds your own break points for a word the dictionary handles differently from your editorial style, and shows the break points visibly so you can confirm they're working.

You need Forest installed in a Craft site and access to the site's `templates` folder. The example uses fixed text, so you don't need any sections or fields to follow along. The last section shows how to use your own content.

## How Hyphenation Works in the Browser

Forest doesn't break lines itself. It inserts a soft hyphen (an invisible character, U+00AD) at each point where a word may be broken. Browsers don't display soft hyphens. When a word reaches the end of a line and needs to wrap, the browser breaks it at one of those points and shows a hyphen. At wider sizes, where the word fits, the text looks exactly as it did before.

To decide where a word may break, Forest uses a dictionary of hyphenation patterns for a language, so English and German text, for example, break differently. Unless you name a language, Forest picks the dictionary that matches your site's language.

## Hyphenate a Sample Paragraph

Create a file called `hyphenation-example.twig` in your site's `templates` folder, and paste in this complete template:

```twig
{% set options = {exceptions: ['hyphen-ation']} %}
{% set trustedCopy = '<p>Hyphenation <code>hyphenation</code></p>' %}

<p>{{ hyphenate('Hyphenation helps longer words fit narrow columns.', options: options) }}</p>
{{ html_hyphenate(trustedCopy, options: options) | raw }}
<p>Visible break points: {{ hyphenate('Hyphenation', options: options | merge({hyphen: '-'})) }}</p>
```

Craft serves a template in the `templates` folder at a URL matching its file name, so visit `/hyphenation-example` on your site. You should see three lines:

```text
Hyphenation helps longer words fit narrow columns.
Hyphenation hyphenation
Visible break points: Hyphen-ation
```

The first line looks unchanged, and the second word of the second line is in code formatting. The next sections go through the template line by line.

## How Forest Picks the Dictionary

None of the calls name a language, so Forest uses your site's language. It looks for a dictionary with exactly that code, then for the base language, so a `de-CH` site gets `de` if there's no Swiss German dictionary. When neither exists, it falls back to American English (`en-us`), so a site in a language without a dictionary still renders the page.

`options: options` is a named argument. It passes the options map without filling in the language argument that comes before it, which leaves the language to the site default.

To choose a dictionary yourself, pass its code as the second argument, such as `hyphenate(text, 'en-gb', options)` for British English, `'de-1996'` for German or `'fr'` for French. `hyphenation_languages()` returns every available code. A code you name must be one of them, or Forest raises an error. When the code comes from a setting or a field, check it first:

```twig
{% set language = 'en-gb' %}

{% if language in hyphenation_languages() %}
    <p lang="{{ language | split('-') | first }}">{{ hyphenate('Hyphenation helps longer words fit narrow columns.', language) }}</p>
{% endif %}
```

The [Hyphenation](../template-guides/hyphenation.md) guide lists the available languages and the other options.

## Add Your Own Break Points

The first line of the template sets up an options map with one exception. The dictionary would break “hyphenation” as “hy-phen-ation”, but suppose your style guide only wants it broken as “hyphen-ation”. An exception lists the word with hyphens where breaks are allowed, and Forest uses your version instead of the dictionary's. Exceptions match regardless of letter case, so the capitalised “Hyphenation” at the start of the sentence follows the same rule.

## Hyphenate Plain Text

The first paragraph uses `hyphenate`, which treats its input as plain text. The output contains soft hyphens, so it looks unchanged at normal widths. To see the effect, narrow your browser window until the word “Hyphenation” no longer fits on its line. The browser breaks it as “Hyphen-” and continues on the next line.

Browsers only use soft hyphens when a word has to break, and some layouts never make a word wrap at all. If you can't see a break, try making the paragraph narrower with a `max-width` in your CSS.

## Hyphenate HTML

The next line hyphenates a snippet of HTML with `html_hyphenate`. It changes only the text inside the HTML, so tags and attributes stay intact. It also skips content that shouldn't be broken, such as code samples. In the output, the first “Hyphenation” gets soft hyphens, while `<code>hyphenation</code>` stays exactly as it was.

The example uses `|raw` because `trustedCopy` is HTML written directly in the template, which you can trust. Hyphenation doesn't sanitise HTML, so only use `|raw` on content you trust or have already sanitised.

## Check the Break Points

Soft hyphens are invisible, which makes them hard to check. The last line merges a `hyphen` option into the options map, which inserts a visible `-` instead, so you can confirm your exception is applied without relying on the browser's line breaks. It prints “Visible break points: Hyphen-ation”. If it shows “Hy-phen-ation”, the exception isn't being applied, so check its spelling in the options.

Use a visible marker only while checking. Remove the `hyphen` option when you're done, so visitors see normal text.

## Hyphenate an Article Field

To hyphenate a real article, pass your own field. Assuming your entry has a rich-text field with the handle `body`, put this in the entry template where Craft provides the `entry` variable:

```twig
{{ entry.body | html_hyphenate(options: {exceptions: ['hyphen-ation']}) }}
```

A rich-text field from Craft is already marked as safe HTML, so the filter's result prints as markup without `|raw`. For a plain-text field, use `hyphenate` instead. If your entry template starts with `{% extends %}`, put the line inside the block your layout prints, such as `{% block content %}`, because a template that extends a layout can only output content from inside its blocks.

Open an article and narrow the browser window to check that long words now break with a hyphen. Forest skips very large content (over 64 KiB, or containing a word longer than 256 letters) and returns it unhyphenated with a warning in Craft's logs, so a very long article may show no breaks at all.
