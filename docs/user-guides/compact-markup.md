# Compact Markup

Templates are easier to maintain when they're indented and spread over several lines, but visitors' browsers don't need any of that whitespace. You'll render a small notice with its own inline stylesheet and script, then use Forest's `minify` filter to strip the extra whitespace and shorten the CSS and JavaScript. You'll also switch minification off for development, and check that the compact version still looks and behaves the same.

You'll need Forest installed in a Craft project and access to its `templates` folder. The sample uses fixed content and doesn't need any fields or entries. Craft serves a template in the `templates` folder at the matching URL, so the template below will be available at `/compact-notice` on your local site.

## Wrap a Notice in `minify`

Create `templates/compact-notice.twig` and paste in this complete template:

```twig
{% set label = 'Hello <world>' %}
{% set compactOutput = true %}

{% apply minify('all', enabled: compactOutput) | raw %}
    <section class="notice">
        <p>{{ label }}</p>
        <style>.notice { color: navy; }</style>
        <script>const noticeReady = true;</script>
    </section>
{% endapply %}
```

The `label` variable contains angle brackets on purpose, so you can confirm that Twig's escaping still protects it after minification.

## How Minify Handles the Block

Twig's `apply` tag renders everything between `{% apply %}` and `{% endapply %}` first, then passes the finished output through the filters you name. By the time `minify` sees the content, `{{ label }}` has already been printed and escaped to `Hello &lt;world&gt;`.

The first argument, `'all'`, is the mode. It removes extra whitespace from the HTML and also minifies the CSS in the `style` element and the JavaScript in the `script` element. The `'html'` mode would tidy the markup but leave the stylesheet and script exactly as written.

`enabled: compactOutput` is a named argument. It sets the filter's `enabled` option without spelling out the options map that comes before it, so the default options apply. Those defaults remove HTML comments and collapse repeated whitespace, and the [Minification](../template-guides/minification.md) guide lists the options that keep comments or whitespace instead. When `enabled` is `false`, `minify` returns the content unchanged.

The final `raw` filter prints the result as HTML. That's appropriate because the markup is written in this template and the only variable inside it was escaped before minifying. Minifying doesn't sanitise anything, so keep any untrusted variables printed with normal escaping inside the block, as `label` is here.

## Check the Compact Output

Open `/compact-notice` in your browser. The notice should read `Hello <world>` in navy, with the angle brackets shown as text.

Now view the page source. The whole section is on one line:

```html
<section class="notice"><p>Hello &lt;world&gt;</p> <style>.notice{color:navy}</style> <script>const noticeReady=true;</script></section>
```

The label is still escaped as `Hello &lt;world&gt;`, and the stylesheet and script have lost their spaces.

If the source still shows the original indentation, check that `compactOutput` is `true` and that the mode is `'all'`. If you see `Hello <world>` unescaped in the source, the label was printed in a way that skipped escaping, so check it's inside `{{ }}` without `raw`.

## Switch It Off During Development

Readable source is useful while you're building a site. Change `compactOutput` to `false`, reload the page and view the source again. The original spacing, stylesheet and script are back exactly as written, and the page looks the same.

To have this happen automatically, set the variable from Craft's dev mode setting so you get readable output locally and compact output in production:

```twig
{% set compactOutput = not craft.app.config.general.devMode %}
```

## Check Preformatted Text, Inline Spacing and Scripts

Minification is designed to leave visible content alone, but confirm that with your own markup before you rely on it:

- Add a `pre` or `textarea` containing repeated spaces, and check they survive. Forest leaves the contents of both elements exactly as written.
- Look at inline elements such as links and `strong` text sitting next to each other. Forest keeps a space between them where removing it would join the words together.
- Load pages that use your own scripts in a real browser and check they still run, especially if they use newer JavaScript or CSS syntax. Malformed JavaScript can cause a template error rather than being passed through.

Use `minify` on HTML, CSS or JavaScript with the matching mode. Running a standalone JavaScript file through an HTML mode would treat it as markup. Content larger than 256 KiB is returned unminified with a warning in the log, so large stylesheets and script bundles belong in your asset build pipeline.
