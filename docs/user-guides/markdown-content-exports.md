# Markdown Content Exports

Markdown is a plain-text format that uses simple symbols for structure, such as `##` for a heading, `**` around bold text and `-` at the start of a list item. Many systems accept it, including documentation tools, support desks, chat apps and static-site generators, and people can read and edit it by hand. Here you'll take article content stored as HTML and turn it into Markdown with Forest's `html_to_markdown`, keeping the useful structure such as headings, links, lists and tables, then offer each article as a Markdown download.

You'll start with a preview page that shows the converted text in the browser, so you can see exactly what the conversion produces before sending it anywhere. Markdown can't describe page layout or CSS, so the result is a faithful text version of the content rather than a copy of how the page looks.

You'll need Forest installed in a Craft project and access to its `templates` folder. The sample is self-contained, so it doesn't need an entry or a rich-text field. Craft serves a template in the `templates` folder at the matching URL, so the template below will be available at `/exports/article-preview` on your local site.

## Preview a Complete Conversion

Create `templates/exports/article-preview.twig`, creating the `exports` folder if you need to, and paste in this complete template:

```twig
{% set article %}
<h2>Delivery Guide</h2>
<p>Your <strong>order</strong> is ready. Read the <a href="https://example.com/help">delivery help</a>.</p>
<ul><li>Check your address</li><li>Choose a delivery time</li></ul>
<table>
    <tr><th>Service</th><th>Days</th></tr>
    <tr><td>Standard</td><td>3</td></tr>
</table>
{% endset %}

{% set markdown = html_to_markdown(article, {headerStyle: 'atx', listItemStyle: '-'}) %}
<pre>{{ markdown }}</pre>
```

The `{% set article %}` and `{% endset %}` tags capture the HTML between them into the `article` variable, standing in for your rich-text field. It has a heading, a paragraph with bold text and a link, a list and a small table.

`html_to_markdown` converts that HTML. The options shown are the defaults, written out so you can see where to change them. `headerStyle: 'atx'` writes headings with `#` symbols, and `listItemStyle: '-'` starts each list item with a hyphen.

The result is printed inside a `pre` element, which keeps the line breaks visible in the browser. It's printed with Twig's normal escaping, so if any HTML were left in the Markdown, you'd see it as text instead of the browser rendering it.

## Check the Preview

Open `/exports/article-preview` in your browser. You should see this text:

```md
## Delivery Guide

Your **order** is ready. Read the [delivery help](https://example.com/help).

- Check your address
- Choose a delivery time

| Service | Days |
|---|---|
| Standard | 3 |
```

Each part of the HTML has a Markdown equivalent. The `h2` is now `## Delivery Guide`, the bold text is `**order**`, the link is `[delivery help](https://example.com/help)`, the list items start with `-`, and the table is a pipe table with a separator row under its header.

Tables are converted by default. Pipe tables are widely supported but not part of every Markdown dialect, so a destination that doesn't support them shows the table as lines of text with `|` characters.

## Use Your Article Content

Once the preview looks right, use your own content. Move the code into a template where your article entry is available, such as the entry template for your articles section, where Craft provides the `entry` variable. Then replace the captured sample with your rich-text field. For a field with the handle `body`, the preview becomes:

```twig
{% set markdown = html_to_markdown(entry.body) %}
<pre>{{ markdown }}</pre>
```

If your entry template starts with `{% extends %}`, put this code inside the block your layout prints, such as `{% block content %}`, because a template that extends a layout can only output content from inside its blocks. Keep the preview escaped as before, and open an article to compare its preview with the page.

By default, the conversion removes `script` and `style` elements along with their contents, and strips any other tags that Markdown can't express while keeping their text. The `removeNodes` option changes which elements are removed entirely. Supplying it replaces the default list, so include `script` and `style` when you add another element:

```twig
{% set markdown = html_to_markdown(entry.body, {removeNodes: ['script', 'style', 'aside']}) %}
```

Set `stripTags: false` only when the destination accepts raw HTML and you have a content policy for it. Converting to Markdown doesn't sanitise anything, and the system that renders the Markdown may allow unsafe links or embedded HTML, so it still needs its own safety settings. The [conversion options](../template-guides/html.md#convert-html-to-markdown) let you choose heading, emphasis, line-break and table-caption styles to suit your destination. Input larger than 256 KiB raises an error, so very long content may need to be exported in sections.

## Offer a Markdown Download

A preview is useful for checking, but the destination needs the Markdown itself. Create `templates/exports/article-download.twig` with this template, which finds an article by its slug and sends its Markdown as a file. It assumes your articles section has the handle `articles`:

```twig
{% set slug = craft.app.request.getQueryParam('article') %}
{% set entry = slug ? craft.entries.section('articles').slug(slug).one() : null %}

{%- if not entry %}
    {% exit 404 %}
{% endif %}

{%- header 'Content-Type: text/markdown; charset=utf-8' %}
{% header 'Content-Disposition: attachment; filename="' ~ entry.slug ~ '.md"' %}
{{- html_to_markdown(entry.body) | raw -}}
```

The template reads the article's slug from the `article` query parameter, so `/exports/article-download?article=delivery-guide` downloads the article with the slug `delivery-guide`. When there's no slug, or no live article matches it, `{% exit 404 %}` sends a “not found” response instead.

The two `{% header %}` tags tell the browser that the response is Markdown and should be saved as a file named after the slug. The Markdown is printed with `raw` because this response isn't a web page, and HTML escaping would put `&amp;` and `&lt;` into the file. The `-` in `{%-` and `{{-` removes the line breaks before those tags, so the file starts with the Markdown itself rather than blank lines.

To link to the download from an article page, add this to the entry template:

```twig
<a href="{{ url('exports/article-download', {article: entry.slug}) }}">Download as Markdown</a>
```

Click the link on an article. Your browser should save a `.md` file whose contents match the preview.

## Check the Destination

Open the downloaded file next to the original article, then paste or upload it to the place it's going and check how it renders there. Pay attention to nested lists, code blocks, links and tables, especially tables with merged cells, which Markdown can't represent. Markdown has fewer layout features than HTML, and dialects differ, so a few adjustments are normal.

You may also notice entities such as `&amp;` in the Markdown. Forest leaves some entities encoded so they keep their meaning when the Markdown is rendered, and most Markdown renderers display them as the matching character.
