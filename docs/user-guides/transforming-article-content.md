# Transforming Article Content

An article page often needs more than the raw content of its rich-text field. Starting from one block of article HTML, you'll prepare it for display in three ways at once. You'll make a plain-text summary that ends on a whole word, paragraphs whose last two words stay together so a single word isn't left alone on the final line, and email addresses that are encoded in the page source while still working as links. To add an “On this page” list and linkable headings to the same article, follow the [Article Navigation](article-navigation.md) guide.

Forest keeps each of these steps as a separate utility, so you choose the order and can inspect the result after every step. The order matters for one of them, and the guide explains why.

You'll need Forest installed in a Craft project and access to its `templates` folder. The sample uses fixed content, so it doesn't need any sections, entries or fields. Craft serves a template in the `templates` folder at the matching URL, so the template you're about to create will be available at `/examples/forest-content` on your local site.

## Build the Article Template

Save the following as `templates/examples/forest-content.twig`, creating the `examples` folder if you need to:

```twig
{% set body = '<h2>Getting started</h2><p>Forest helps you prepare article content. Contact hello@example.com for more information.</p><h2>Next steps</h2><p>Read the complete installation guide.</p>' %}
{% set summary = html_excerpt(body | html_remove('h2'), 38, options: {allowedTags: []}) %}
{% set content = html_widont(body, {minWords: 4, hyphens: true}) %}
{% set content = obfuscate_html(content, 'emails', true) %}

<p class="summary">{{ summary | raw }}</p>
<article>{{ content | raw }}</article>
```

The `body` variable stands in for your article's rich-text field. It has two sections, each with an `h2` heading and a paragraph, and the first paragraph mentions an email address.

## How the Steps Fit Together

### The Summary

The summary should read as a sentence, so the template first removes the headings with `body | html_remove('h2')`. Without that step, the heading text would run straight into the first paragraph in the summary.

`html_excerpt` then shortens what's left to about 38 visible characters. It stops at the end of the last whole word instead of cutting one in half, and it adds the `…` suffix because the text was shortened. `options: {allowedTags: []}` is a named argument that removes every tag while leaving the suffix argument at its default. The [HTML](../template-guides/html.md) guide lists the other excerpt options.

Even with every tag removed, `html_excerpt` returns HTML, so a character such as `&` in the article comes back written as `&amp;`. That's why the summary is printed with `raw`, as the preview is in the [Article Navigation](article-navigation.md) guide. Printed with Twig's normal escaping instead, an ampersand would show on the page as `&amp;`. Printing it with `raw` can't add any markup here, because the excerpt contains only text once `allowedTags: []` has removed the tags. You should get “Forest helps you prepare article…”.

### Keeping Final Words Together

`html_widont` joins the last words of a paragraph with a non-breaking space, so the paragraph never ends with a single word on its own line. It keeps the final two words together by default, and `minWords: 4` leaves short text, such as the two-word headings, alone. `hyphens: true` also swaps any hyphen inside those final words for a non-breaking hyphen, so a hyphenated word can't split across lines either. The [Typography](../template-guides/typography.md) guide explains the remaining options.

### Encoding Email Addresses

`obfuscate_html(content, 'emails', true)` finds the address in the article and writes it as numeric character references. Browsers show these as normal text, but the address no longer appears in the page source as plain text that a simple harvesting bot could pick up. The `true` argument turns the plain address into a working `mailto:` link. The [Obfuscation](../template-guides/obfuscation.md) guide covers the other modes.

Encoding must be the last transform. Any utility that runs afterwards parses the HTML again, which turns the character references back into ordinary characters and undoes the encoding.

## Check the Finished Article

Visit `/examples/forest-content`. You should see:

- The summary “Forest helps you prepare article…” at the top, ending on a whole word.
- The article, with its “Getting started” and “Next steps” headings, where `hello@example.com` is a clickable link that opens your mail app. This works with JavaScript disabled too.

Now view the page source. The email link's `href` starts with `&#109;&#97;&#105;…`, which is `mailto:` written as character references, and the address text is encoded the same way. The last two words of each paragraph are joined by `&nbsp;`, as in `more&nbsp;information.`

If the address appears as plain text in the source, check that `obfuscate_html` is the final step.

## Connect Your Articles Section

To use real articles, move this code into your articles section's entry template, where Craft provides the `entry` variable, and set `body` from your rich-text field, for example `{% set body = entry.body %}` for a field with the handle `body`. If the entry template starts with `{% extends %}`, put the code inside the block your layout prints, such as `{% block content %}`, because a template that extends a layout can only output content from inside its blocks. Open an article and repeat the checks above.

The sample prints the article with `raw` because its HTML is written in the template. Forest's transforms don't sanitise content, and obfuscation changes only how addresses are written in the source, so it gives no protection against harmful markup. If editors or visitors can supply HTML, purify it according to your site's policy before applying these transforms and printing the result with `raw`.
