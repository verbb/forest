# HTML

Rich-text fields hand your templates a block of finished HTML, and you often need to adjust it before it reaches the page. You might want every table wrapped in a scrolling container, external links opened in a new tab, a table of contents built from the article's headings, a short preview for a listing page, or the same content prepared for an email or a Markdown export. Forest's HTML utilities do this work in Twig, so you can leave the stored content untouched and shape it where it's displayed.

Each utility parses the HTML the way a browser would, finds elements with ordinary CSS selectors, and gives you back the changed HTML. They're available as both functions and filters with the same arguments, so `html_text(entry.body)` and `entry.body | html_text` are equivalent.

## How Forest Handles Your HTML

Suppose your entries have a rich-text field with the handle `body`. A rich-text field usually returns Twig `Markup`, which Twig already treats as safe HTML, and Forest's transforms return `Markup` when they're given `Markup`. That means you can chain them and print the result directly:

```twig
{{ entry.body | html_wrap('table', 'div', {class: 'table-scroll', role: 'region', 'aria-label': 'Scrollable table', tabindex: '0'}) | html_classes('table', ['data-table']) }}
```

Each table in the article is now wrapped in a `table-scroll` element and carries the `data-table` class, and the rest of the content prints as it was authored. The wrapper's `tabindex` lets keyboard users focus it and scroll to hidden columns, and its role and label tell screen readers what they've reached.

A plain string, such as one you build with `{% set %}` or read from a plain-text field, stays a plain string. Twig escapes it when printed, so you'll see the tags as text unless you add `raw`. Add `raw` only when you trust the markup. The examples on this page use short literal strings so you can see the input and output side by side, which is why many of them end in `raw`.

Forest is forgiving about the HTML it receives. Content such as `AT&T` or a stray closing tag is repaired the way a browser would repair it, not treated as an error. The returned HTML is serialised again from the parsed document, so quoting, attribute spacing and tag structure are normalised rather than copied byte for byte. Text that isn't valid UTF-8 raises a template error, as does input larger than 1 MiB or nested more than 512 elements deep, which is about where browsers stop nesting too.

Each transform reads its HTML from scratch, so several transforms on a long article, or an excerpt for every card in a listing, add up on each page view. When the result only changes when the entry does, wrap that part of the template in a `{% cache %}` tag.

::: warning
These transforms rearrange HTML without cleaning it. Scripts, event-handler attributes and `javascript:` URLs in the input are kept, so sanitise content from visitors or other untrusted sources with your site's HTML purification policy before you transform it, and use `raw` only for markup you trust.
:::

## Select Elements

`html_select(html, selector)` returns a list of the matching elements as HTML strings, in document order. When one match sits inside another, you get only the outer one, so nested content isn't repeated. No match returns an empty list.

```twig
{% set matches = html_select('<p>One</p><p class="note">Two</p>', 'p.note') %}
{{ matches | first | raw }}
{# <p class="note">Two</p> #}
```

Selectors follow standard CSS syntax, including attribute selectors such as `a[href^="https://"]`. SVG and MathML elements keep their own namespaces, so match them with the `svg|` and `math|` prefixes, as in `svg|path` or `math|mi`. A selector Forest can't understand raises a template error.

`html_keep(html, selector)` is the HTML-returning counterpart. It joins the outermost matches into a single fragment and discards everything else, which is useful when you only want the paragraphs from an article.

```twig
{{ html_keep('<p>One</p><aside>Advert</aside>', 'p') | raw }}
{# <p>One</p> #}
```

## Change Attributes, Classes and Styles

`html_attributes(html, selector, values, rename=[])` sets attributes on every matching element. A common use is opening external links in a new tab without touching internal ones.

```twig
{% set body = '<p>Read the <a href="https://example.com/guide">guide</a> or <a href="/contact">contact us</a>.</p>' %}
{{ html_attributes(body, 'a[href^="https://"]', {target: '_blank', rel: 'noopener'}) | raw }}
{# <p>Read the <a href="https://example.com/guide" target="_blank" rel="noopener">guide</a> or <a href="/contact">contact us</a>.</p> #}
```

A scalar value replaces the attribute, `true` writes an empty attribute, and `null` or `false` removes it. ARIA attributes are the exception, because they need the words themselves, so `{'aria-hidden': true}` writes `aria-hidden="true"` and `{'aria-expanded': false}` writes `aria-expanded="false"`. The `class` and `style` attributes merge with what's already there, so `class` accepts a string or a list of class names and `style` accepts a map of properties. The optional `rename` map moves an attribute to a new name before the new values apply, such as `{href: 'data-href'}` for a lazy-loading script. Renaming to an attribute the element already has, or mapping two names to the same target, raises an error. HTML attribute names are matched case-insensitively and written in lowercase, while SVG and MathML attribute names keep their exact case.

`html_classes(html, selector, add=[], remove=[], toggle=[])` works on class names alone. Each argument is a class name or a list of them. Forest removes first, then toggles, then adds, and each class appears once in the result, in the order it was first seen.

```twig
{{ '<table class="old"><tr><td>1</td></tr></table>' | html_classes('table', ['data-table'], ['old']) | raw }}
{# <table class="data-table"><tr><td>1</td></tr></table> #}
```

`html_styles(html, selector, styles)` merges a map of CSS properties into each element's `style` attribute. Set a property to `null` to delete it.

```twig
{{ '<p style="color: red; margin: 0">Note</p>' | html_styles('p', {color: 'navy', margin: null}) | raw }}
{# <p style="color: navy;">Note</p> #}
```

::: warning
Forest escapes attribute values when it writes them, but it doesn't judge what they mean. `html_attributes`, `html_styles` and `html_wrap` accept any attribute, including event handlers such as `onclick` and `javascript:` URLs, and none of them check CSS or URLs. Don't take attribute names, URLs or style values from visitors or request parameters.
:::

## Change the Structure

These utilities rename, remove, wrap and fill elements. Each takes the HTML and a selector first.

`html_wrap(html, selector, tag, attributes=[])` wraps each match in a new element. Wide tables are the usual example, because a wrapper lets them scroll sideways on small screens.

```twig
{{ '<h2>Prices</h2><table><tr><td>1</td></tr></table>' | html_wrap('table', 'div', {class: 'table-scroll', role: 'region', 'aria-label': 'Prices', tabindex: '0'}) | raw }}
{# <h2>Prices</h2><div class="table-scroll" role="region" aria-label="Prices" tabindex="0"><table><tr><td>1</td></tr></table></div> #}
```

`html_unwrap(html, selector)` does the reverse, removing each matching element and leaving its children in place. `html_rename(html, selector, tag)` changes the tag name of each match while keeping its attributes and content, so `'<div class="note">Hi</div>' | html_rename('.note', 'aside')` returns `<aside class="note">Hi</aside>`.

The new tag for `html_wrap` and `html_rename` must be a valid HTML tag name. A wrapper can't be a void element such as `img` or `br`, and renaming an element that has content to a void tag is an error. Neither utility creates an element whose content a browser reads as plain text (`script`, `style`, `title`, `textarea`, `noscript`, `iframe`, `noembed`, `noframes`, `xmp` or `plaintext`), because the moved content could close that element early.

`html_remove(html, selector)` deletes each match together with everything inside it, which is handy for stripping promotional asides from an article before printing it elsewhere.

```twig
{{ '<p>Read the <span class="highlight">new</span> guide</p>' | html_unwrap('span.highlight') | raw }}
{# <p>Read the new guide</p> #}

{{ '<p>Story</p><aside class="promo">Subscribe</aside>' | html_remove('.promo') | raw }}
{# <p>Story</p> #}
```

`html_content(html, selector, content, mode='replace')` parses `content` as HTML and puts it inside each match. The mode is `replace`, `append` or `prepend`.

```twig
{{ html_content('<p>One</p>', 'p', '<strong>Two</strong>', 'append') | raw }}
{# <p>One<strong>Two</strong></p> #}
```

Void elements can't receive content. Forest finds all the matches before inserting anything, so newly inserted elements aren't matched again during the same call. Because both arguments end up in the output, the result is `Markup` only when both the HTML and the content are `Markup`, and plain-text content keeps the whole result escaped.

Editors sometimes leave empty paragraphs behind. `html_remove_empty(html, selector='*')` removes matching elements that have no element children and no visible text, working from the innermost elements outwards so a parent emptied by the cleanup is removed too. Comments on their own don't keep an element.

```twig
{{ '<p>Intro</p><p> </p><p><br></p>' | html_remove_empty('p') | raw }}
{# <p>Intro</p><p><br></p> #}
```

The `<p><br></p>` stays because `br` is an element. To check whether a whole field has anything worth printing, rather than cleaning it, use the [`meaningful_html`](tests.md#check-rich-text-has-content) test. Some elements mean something with no text inside, so `html_remove_empty` never removes them. These include images and other embedded content (`iframe`, `video`, `audio`, `canvas`, `embed`, `object`, `picture`), form controls, table cells, SVG and MathML content, an `<i>` with a class, which is the usual way to write an icon, any element with an `aria-label`, `aria-labelledby`, `role` or `aria-live` attribute, such as a labelled icon link or a live region, and custom elements such as `<lite-youtube>`. Scripts, `template` and `slot` elements stay too, so social and video embed code keeps working. Elements with an `id` or `name` also stay, because links on the page may point to them. Use `html_remove` when you do want those gone.

`html_strip_comments(html)` removes every HTML comment, such as notes an editor or import tool left in the content, so `'<p>Story</p><!-- imported -->' | html_strip_comments` returns `<p>Story</p>`.

## Headings and Navigation

Long articles are easier to read with a table of contents and headings visitors can link to. Three utilities read an article's headings, and they share the same options so the navigation and the article always agree.

`headings(html, options=[])` returns one record per heading, with its `level` (1 to 6), its visible `text`, its `id` (the authored ID, or `null` if it has none) and its zero-based `order` in the document.

```twig
{% for heading in headings('<h2 id="intro">Intro</h2><h3>Details</h3>') %}
    <p>{{ heading.level }}: {{ heading.text }}</p>
{% endfor %}
```

This prints “2: Intro” and “3: Details”. The first record's `id` is `intro`, and the second's is `null`.

`heading_anchors(html, options=[])` gives every heading an ID and adds a small `#` link with the class `heading-anchor` straight after it. Headings that already have an ID keep it, and a heading that already has its own link straight before or after it doesn't get a second one. Forest generates the others from the heading text using Craft's slug rules for the site's language, falls back to `heading` when the text produces no slug, and adds `-2`, `-3` and so on to avoid any ID already in the document. An image in a heading contributes its `alt` text, so a heading that's only a logo still gets a named link and a contents entry. A heading with no text and no alt text gets an ID but no link. Each link has an accessible label, `Link to {heading}` by default. Change it with the `anchorLabel` option, such as `{anchorLabel: 'Jump to {heading}'}`, or translate `Link to {heading}` in the `forest` translation category. If the content already contains duplicate IDs, Forest keeps them and logs a message.

The link sits after the heading rather than inside it, so screen readers announce the heading by its own text and the link separately. Set `position` to `'before'` to put the link straight before the heading, or to `'inside'` or `'inside-start'` to put it at the end or start of the heading's own content, if your styles expect that. `anchorText` changes the visible `#` to another character, such as `¶`, or to an empty string when your CSS draws an icon. `anchorClass` replaces the link's `heading-anchor` class, and `targetClass` adds a class to each heading that gets a link, which helps with styles such as `scroll-margin-top` for a fixed header. Style the link with the `heading-anchor` class. A common pattern shows it on hover and keeps it visible whenever it has keyboard focus:

```css
.heading-anchor { opacity: 0; margin-inline-start: 0.25em; }
:is(h1, h2, h3, h4, h5, h6):hover + .heading-anchor,
.heading-anchor:hover,
.heading-anchor:focus-visible { opacity: 1; }
```

`table_of_contents(html, options=[])` returns the same records with their generated IDs and a `children` list, nesting each heading under the nearest earlier heading with a lower level. Skipped levels don't create placeholder entries, so an `h4` that follows an `h2` becomes the `h2`'s child.

```twig
{% set toc = table_of_contents(entry.body) %}
<nav aria-label="On this page">
    <ul>
        {% for item in toc %}
            <li><a href="#{{ item.id | url_encode }}">{{ item.text }}</a></li>
        {% endfor %}
    </ul>
</nav>
{{ entry.body | heading_anchors }}
```

This loop prints only the top-level headings, because deeper ones sit in each item's `children`. Run `table_of_contents` and `heading_anchors` on the original content with the same options, and their IDs match. Build the table of contents from the original content rather than the output of `heading_anchors`, so the `#` links can never become part of a heading's text. [Article Navigation](../user-guides/article-navigation.md) builds the nested version that prints every level, alongside the heading links.

All three accept these options:

| Option | Default | Behaviour |
| --- | --- | --- |
| `tags` | `['h1', 'h2', 'h3', 'h4', 'h5', 'h6']` | The elements to treat as headings. Heading tags keep their own level, so an `h3` is level 3. Any other tag takes its position in the list as its level. |
| `language` | The site's language | The language used to generate slugs. |
| `prefix` | `''` | Text added to the start of each generated ID, such as `'article-'`. Authored IDs aren't changed, and `headings` reports only authored IDs. |
| `htmlLabels` | `false` | Keep inline markup such as `<em>` in each record's `text`. That text is then HTML you need to trust before printing it with `raw`. |
| `links` | `true` | Set to `false` on `heading_anchors` to add IDs without the visible `#` links. |
| `flat` | `false` | Set to `true` on `table_of_contents` to get a flat list of records without `children`. |
| `anchorLabel` | `'Link to {heading}'` | The accessible label for the links `heading_anchors` adds. It can't be empty. |
| `anchorText` | `'#'` | The visible text of the links `heading_anchors` adds. It can be empty when CSS supplies an icon, because the label still names the link. |
| `anchorClass` | `'heading-anchor'` | The class of the links `heading_anchors` adds. An empty string leaves the link without a class. |
| `targetClass` | `''` | A class `heading_anchors` adds to each heading that gets a link, alongside any classes it already has. |
| `position` | `'after'` | Where `heading_anchors` puts each link. `'after'` and `'before'` add it straight after or before the heading, and `'inside'` and `'inside-start'` add it at the end or start of the heading. |

Some navigation components expect a flat list where each item has a `hash` and the level rises by at most one step at a time. You can adapt the records in Twig without changing the article's headings. This example reads `h1` to `h3`, keeps markup in the labels and leaves the headings without visible links:

```twig
{% set body = '<h1>Start</h1><h3>Detail</h3><h3>More</h3>' %}

{% set options = {
    tags: ['h1', 'h2', 'h3'],
    htmlLabels: true,
    flat: true,
    links: false,
} %}

{% set rows = [] %}
{% set parents = [] %}

{% for row in table_of_contents(body, options) %}
    {% set parents = parents | filter(level => level < row.level) %}
    {% set rows = rows | merge([row | merge({level: parents | length + 1, hash: '#' ~ (row.id | url_encode)})]) %}
    {% set parents = parents | merge([row.level]) %}
{% endfor %}

<nav aria-label="On this page">
    <ul>
        {% for row in rows %}
            <li><a href="{{ row.hash }}" data-level="{{ row.level }}">{{ row.text | raw }}</a></li>
        {% endfor %}
    </ul>
</nav>

{{ heading_anchors(body, options) | raw }}
```

The links point at `#start`, `#detail` and `#more` with levels 1, 2 and 2. `parents` holds the levels of the headings each new one sits under, so a heading's level is one more than the number of its parents. A skipped level closes up, and both `h3` headings stay siblings at level 2 under the `h1`. The article itself still contains `<h3 id="detail">Detail</h3>`. The labels use `raw` here because the HTML is a trusted literal. Keep normal escaping for plain labels, and print markup labels with `raw` only when the content has passed your trust or purification policy. Use the nested tree from the earlier example when your component accepts `children`.

## Normalise Heading Levels

Content written for one place often arrives with headings at the wrong level. An article body might start at `h2`, but on a page where the section title is already an `h2` it should start at `h3`. `normalize_headings(html, startLevel=2)` moves the shallowest heading to the level you ask for and shifts every other heading by the same amount, keeping any gaps in the hierarchy, along with attributes and inner markup.

```twig
{% set body = '<h2>Overview</h2><h4>Detail</h4>' %}
{{ body | normalize_headings(3) | raw }}
{# <h3>Overview</h3><h5>Detail</h5> #}
```

The starting level must be a whole number from 1 to 6. If the shift would need an `h7` or deeper, Forest raises an error rather than flattening your hierarchy. HTML without headings comes back unchanged apart from normal serialisation, and only HTML headings move, so headings inside SVG or MathML are left alone. Like the other transforms, this doesn't sanitise anything, so use `raw` only for markup you already trust.

## Plain Text, Excerpts and Paragraphs

`html_text(html)` returns the readable text of some HTML, with HTML entities decoded. Block elements such as headings and paragraphs, and `br` tags, become line breaks, while comments, scripts and styles are left out. Use it for meta descriptions, search indexes or anywhere tags would get in the way. Images are left out with their `alt` text, so check the result reads well when the content relies on an image, such as a star rating. The result is an ordinary string, so Twig escapes it when printed.

```twig
{{ html_text('<h2>Delivery</h2><p>Your order<br>is ready.</p>') }}
{# Delivery, Your order and is ready. on three separate lines #}
```

`html_excerpt(html, limit=180, suffix='…', options=[])` shortens HTML to a number of visible characters for a preview, set by `limit`, keeping the markup balanced so every open tag is closed. It counts what a reader sees as characters (graphemes), so an emoji made of several code points counts as one. Script and style content is dropped. The suffix is added only when the text was actually shortened, and a limit of zero returns only the escaped suffix when there is any text.

```twig
{% set intro = '<p>Forest helps you <em>shape</em> article content for every page.</p>' %}
{{ html_excerpt(intro, 27) | raw }}
{# <p>Forest helps you <em>shape…</em></p> #}
```

By default the excerpt ends at a word boundary, so “article” is dropped completely rather than cut to “arti”. The `options` map changes that behaviour:

- `wordBoundary` (default `true`). Set it to `false` to cut at exactly the limit, which gives `<p>Forest helps you <em>shape</em> arti…</p>` in the example above. In word-boundary mode, a single word longer than the limit leaves only the suffix.
- `allowedTags` (default `null`, which keeps all markup). A list such as `['em', 'a']` keeps only those tags, with their attributes, and unwraps the rest. An empty list removes every tag but still returns HTML text with its entities encoded, so print a rich text field's excerpt as it is, and use `html_text` when you need decoded plain text. Because attributes are kept, this isn't a sanitiser. For a preview inside a card that's already a link, leave `a` out of the list, so the excerpt doesn't nest links or end with the suffix inside link text.
- `trimPunctuation` (default `false`). Set it to `true` to remove punctuation left at the end of shortened text, so “Hello, world.” becomes “Hello, world…”.

This example counts an emoji family as one character and cuts mid-word:

```twig
{{ '<p>A &amp; <strong>👨‍👩‍👧‍👦BC</strong></p>' | html_excerpt(5, options: {wordBoundary: false}) | raw }}
{# <p>A &amp; <strong>👨‍👩‍👧‍👦…</strong></p> #}
```

`paragraphs(text)` goes the other way, turning plain text into HTML. It escapes the text, starts a new paragraph at each blank line and turns single line breaks into `br` tags. The result is safe `Markup` because Forest generated and escaped all of it, which makes it a good fit for a plain multi-line text field, such as a postal address with the handle `address`:

```twig
{{ entry.address | paragraphs }}

{{ paragraphs("Level 2\n10 Smith Street\n\n<script>") }}
{# <p>Level 2<br>10 Smith Street</p><p>&lt;script&gt;</p> #}
```

Any HTML in the text is escaped, so the `<script>` above prints as text.

## Inline CSS

Many email clients ignore stylesheets and only reliably apply styles written on each element. `html_inline_css(html, css='')` copies your CSS rules into each matching element's `style` attribute, so you can write a message with ordinary classes and still have it display consistently. It accepts a full document, a fragment or a captured Twig block. Full documents keep their structure, and fragments come back without added `html` or `body` wrappers.

```twig
{% set html %}<p class="notice">Your order is ready.</p>{% endset %}
{{ html_inline_css(html, '.notice { color: navy; }') }}
{# <p class="notice" style="color: navy;">Your order is ready.</p> #}
```

Rules from `style` elements in the HTML are applied first, followed by the `css` argument. Among those rules, specificity, source order and `!important` decide which wins. Properties already written inline on an element always win, even over a stylesheet `!important`. Forest does this to protect authored styles, so the result can differ from a browser's cascade. Selectors the inliner doesn't support are skipped.

Some CSS can't be written onto an element. Media queries and dynamic states such as `:hover` stay in the document's `style` elements, which are kept in the result, so put responsive rules there. Rules you supply only through the `css` argument aren't kept as a stylesheet, so anything in that argument that can't be inlined is lost. When you capture a whole Craft page template, Craft's placeholders for registered CSS and JavaScript survive inlining, so assets registered with tags such as `{% css %}` are still output.

Forest never fetches external stylesheets, CSS imports or images. URLs in the content stay in the output, and the recipient's email client may load them later, so use absolute URLs for anything the recipient needs. Inlining doesn't send email, sanitise content or guarantee that an email client supports a property. To build a complete order email this way, with escaped dynamic values in a captured block, follow [Styled Email Content](../user-guides/styled-email-content.md).

## Convert HTML to Markdown

`html_to_markdown(html, options=[])` turns HTML into Markdown, for an export, an API that accepts Markdown, or an editable plain-text copy of an article. It converts headings, paragraphs, emphasis, links, images, lists, blockquotes, code and tables. Layout, CSS and anything else Markdown can't express is lost, and the output follows a common Markdown style rather than every dialect.

```twig
{% set body = '<h2>Forest</h2><p>A <strong>useful</strong> toolkit.</p>' %}
<pre>{{ body | html_to_markdown }}</pre>
{# ## Forest, followed by a blank line and A **useful** toolkit. #}
```

The result is always a plain string. Keep Twig's normal escaping when you preview it in a page, as the `pre` example does, so any HTML left in the Markdown displays as text. These options adjust the output:

| Option | Default | Accepted Values and Behaviour |
| --- | --- | --- |
| `headerStyle` | `'atx'` | `'atx'` uses hash headings, and `'setext'` underlines levels 1 and 2. |
| `boldStyle` | `'**'` | `'**'` or `'__'`. |
| `italicStyle` | `'_'` | `'_'` or `'*'`. |
| `listItemStyle` | `'-'` | `'-'`, `'*'` or `'+'` for unordered lists. |
| `hardBreak` | `false` | `false` converts `br` to two spaces and a newline, and `true` uses a newline alone. |
| `useAutolinks` | `true` | Use angle-bracket links when the visible text matches the URL. |
| `stripPlaceholderLinks` | `false` | `true` keeps only the label of links without a destination. |
| `tables` | `true` | Convert tables to pipe-table Markdown. Complex table structures may lose layout information. |
| `tableCaptionSide` | `'top'` | `'top'`, `'bottom'` or `null` to omit the caption. |
| `stripTags` | `true` | Strip unsupported HTML tags while retaining their text. `false` permits raw HTML. |
| `removeNodes` | `['script', 'style']` | A list of up to 100 tag names whose elements and contents are removed. An explicit list replaces the default. |
| `preserveComments` | `false` | Retain HTML comments when `true`. |

Every call starts from these defaults, and an unknown option or invalid value raises a template error. Because `removeNodes` replaces the default list, include `script` and `style` when you add another tag such as `aside`. HTML entities such as `&amp;` may stay encoded so they keep their meaning when the Markdown is rendered. Broken HTML is repaired where possible, and the output doesn't preserve the source's whitespace.

::: warning
Removing some tags isn't sanitisation. Links, embedded content and any HTML you keep with `stripTags: false` still need a suitable policy in the system that renders the Markdown.
:::

[Markdown Content Exports](../user-guides/markdown-content-exports.md) previews an article with a table as Markdown and shows the options in use.

## Conversion Input Limits

Both conversions accept valid UTF-8 strings or Twig `Markup`. `html_inline_css` returns `Markup` when given `Markup`, while `html_to_markdown` always returns a string. Empty or whitespace-only input returns an empty string.

They also have a lower size limit than the other HTML utilities. When the HTML and CSS together exceed 256 KiB, `html_inline_css` returns the HTML unchanged and logs a warning, so a long page still renders without inline styles. `html_to_markdown` raises an error for input over 256 KiB. Both reject entity declarations and any document type other than `<!DOCTYPE html>`, so convert an older email doctype to the HTML5 one before processing it.
