# Article Navigation

Long articles are easier to use when readers can see what's coming and jump straight to the part they need. Here you'll build an article page with three pieces of navigation, all generated from the article's own headings. There's an “On this page” list that links to each section, a small `#` link beside every heading so readers can copy a link to that section, and a short preview of the opening paragraph that you could reuse on a listing page.

You'll start with a self-contained sample so you can see everything working before connecting it to real content. You'll need Forest installed in a Craft project and access to the project's `templates` folder. The sample doesn't need any sections, entries or fields.

Craft serves a template in the `templates` folder at the matching URL, so a template saved at `templates/examples/forest-article.twig` can be opened at `/examples/forest-article` on your local site. Create the `examples` folder if it doesn't exist yet.

## Add the Article Template

Create `templates/examples/forest-article.twig` and paste in this complete template:

```twig
{% macro navigation(items) %}
    <ol>
        {% for item in items %}
            <li>
                <a href="#{{ item.id | url_encode }}">{{ item.text }}</a>

                {% if item.children %}
                    {{ _self.navigation(item.children) }}
                {% endif %}
            </li>
        {% endfor %}
    </ol>
{% endmacro %}

{% set body = '<h2>Getting Started</h2><p>Welcome to Forest. These utilities help shape your content.</p><h3>Next Steps</h3><p>Try a collection utility.</p>' %}
{% set options = {prefix: 'article-'} %}
{% set contents = table_of_contents(body, options) %}
{% set article = heading_anchors(body, options) %}

<nav aria-label="On this page">{{ _self.navigation(contents) }}</nav>
<aside>{{ html_excerpt(html_keep(body, 'p'), 40) | raw }}</aside>
<article>{{ article | raw }}</article>
```

The rest of this guide walks through what each part does.

## How the Navigation Is Built

The `body` variable stands in for your article. It holds the kind of HTML a rich-text field produces, with an `h2` heading, a paragraph, an `h3` heading and another paragraph.

The `options` variable holds the settings shared by the navigation and the article. The `prefix` option puts `article-` at the start of every ID Forest generates, so the “Getting Started” heading gets the ID `article-getting-started`. A prefix keeps these IDs from clashing with other IDs on the page, such as a `#next-steps` used by your site's layout.

`table_of_contents(body, options)` reads the headings and returns a list of records, one per heading, each with the heading's `text`, its `id` and a `children` list. A heading is placed under the nearest earlier heading with a lower level, so “Next Steps” (an `h3`) becomes a child of “Getting Started” (an `h2`).

`heading_anchors(body, options)` returns the article HTML with an `id` added to each heading and a `#` link straight after it, with the class `heading-anchor` for styling. Because both calls read the same `body` with the same options, the IDs in the navigation match the IDs in the article exactly. Build the table of contents from the original content rather than from the output of `heading_anchors`, so the `#` links can never become part of a heading's text in the navigation. The [HTML](../template-guides/html.md#headings-and-navigation) guide covers the other heading options, such as choosing which heading levels to include, keeping inline markup in the labels, or changing the label read out for each `#` link.

The `navigation` macro at the top prints one list level. When an item has children, the macro calls itself to print them as a nested list, so it handles any depth of headings without you writing a loop for each level. The heading text is printed with Twig's normal escaping, and the ID is passed through `url_encode` so it's always valid in a link.

The preview uses two utilities together. `html_keep(body, 'p')` keeps only the paragraphs, so the headings don't end up in the preview, and `html_excerpt(…, 40)` shortens that HTML to about 40 visible characters. It stops at the end of a whole word, adds `…`, and closes any open tags so the markup stays valid.

## Check the Navigation

Open `/examples/forest-article` in your browser. You should see:

- A numbered list with “Getting Started” and, nested beneath it, “Next Steps”. The links point at `#article-getting-started` and `#article-next-steps`.
- A preview that reads “Welcome to Forest. These utilities help…”. In the page source it's `<p>Welcome to Forest. These utilities help…</p>`.
- The article itself, with a `#` link after each heading.

Click “Next Steps” in the list, and the browser jumps to that heading. Hovering over the `#` link after a heading shows the same anchor, so readers can copy a link straight to that section. Screen readers announce each heading by its own text, then the `#` link as “Link to Getting Started” or “Link to Next Steps” instead of a bare symbol. The [HTML](../template-guides/html.md#headings-and-navigation) guide has CSS that hides the links until a reader hovers over or tabs to them.

If the links don't move the page, view the source and compare the `href` values in the list with the `id` values on the headings. They should be identical. A mismatch usually means the table of contents and the anchors were given different options.

## Why the `raw` Filters Are Safe Here

The preview and the article are printed with `raw` so the browser renders them as HTML. That's appropriate in this sample because every bit of HTML is written in the template itself. Forest's transforms don't sanitise content, and they keep any scripts or attributes the content contains. When the HTML comes from visitors, imports or another source you don't fully control, run it through your site's sanitisation step before printing it with `raw`. The navigation labels don't need `raw`, so they keep Twig's normal escaping.

## Connect Your Article

Once the sample works, move the template code into the entry template for your articles section, where Craft provides the `entry` variable, and replace the `body` assignment with your own rich-text field. If that field's handle is `body`, the assignment becomes:

```twig
{% set body = entry.body %}
```

If your entry template starts with `{% extends %}`, keep the macro at the top of the file and put everything else inside the block your layout prints, such as `{% block content %}`. A template that extends a layout can only output content from inside its blocks.

Keep everything else the same. Rich-text fields usually return Twig `Markup`, and Forest returns `Markup` when it receives `Markup`, so your article and preview print as HTML exactly as they did with the sample. Open an article on your site and repeat the checks above.

Real content can behave differently from the sample in three ways:

- If the navigation list is empty, the content has no heading elements. Some content editors use bold paragraphs instead of headings, which Forest can't recognise as sections.
- If a link lands on the wrong heading, look for duplicate IDs in the content. Forest keeps IDs that editors have already set, even when two headings share one, and logs a message about the duplicate. Generated IDs never repeat, because Forest adds `-2`, `-3` and so on when the same heading text appears twice.
- If you skip a level, such as an `h4` directly after an `h2`, the `h4` becomes a child of the `h2`. Forest doesn't add an empty placeholder for the missing `h3`.
