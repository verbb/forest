# SVG

Inline SVG icons can be styled with CSS, but the markup you start with rarely suits every place you use it. An icon might need a different size in the header, a brand colour instead of the designer's placeholder, or a title so screen readers can announce it. Forest's SVG utilities make those adjustments in Twig, working on SVG markup you already have, so one source icon can serve the whole site.

Each utility is available as a function and a filter with the same arguments. Most take the SVG as their first argument and return the changed SVG, so you can chain several together.

## Working with SVG Markup

Forest works on SVG markup you pass in as a string or Twig `Markup`, such as an icon stored in a template partial or a field. It never reads files from disk or fetches URLs. If you keep icons as files, load them with Craft's `svg()` function, which also sanitises them by default, then pass the result to Forest.

```twig
{{ svg('@webroot/icons/search.svg') | svg_attributes({class: 'icon', role: 'img', 'aria-label': 'Search'}) }}
```

This assumes the icon is saved at `web/icons/search.svg`. Craft's `svg()` returns `Markup`, so the transformed icon prints as SVG without `raw`.

The markup must be well-formed XML with an `svg` root element, either in the SVG namespace or without a namespace. Malformed XML, a DTD or external entity declaration, or input over 1 MiB raises a template error. Namespace declarations are kept as they are.

Transforms return `Markup` when their input is `Markup`, and a plain string otherwise.

::: warning
SVG transforms keep authored scripts, event-handler attributes and everything else in the SVG, because their job is to adjust attributes, not to judge what's safe. SVG uploaded by visitors or editors can contain scripts, so sanitise untrusted SVG with a suitable sanitiser before transforming it, and print with `raw` only when you trust the source.
:::

## Style and Label an Icon

Here's a minimal icon with one path, drawn with a red placeholder fill. The example gives it a title for assistive technology and swaps the placeholder for blue:

```twig
{% set icon = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path fill="red" d="M0 0"/></svg>' %}
{{ icon | svg_title('Status', 'status-title') | svg_replace_colors({red: 'blue'}) | raw }}
{# <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" role="img" aria-labelledby="status-title"><title id="status-title">Status</title><path fill="blue" d="M0 0"/></svg> #}

{{ svg_dimensions(icon, {width: 24, height: 24}) | raw }}
```

The first output now has a `title` element, `role="img"` and an `aria-labelledby` attribute pointing at the title, and the path is blue. The second keeps the original colour but gains `width="24"` and `height="24"` beside its existing `viewBox`.

### Set Attributes on the Root

`svg_attributes(svg, attributes)` sets attributes on the root `svg` element, such as a `class` for styling or `role: 'img'` so the icon is announced as an image. Setting an attribute to `null` removes it. `true` and `false` on an ARIA attribute or `focusable` are written as the words `true` and `false`, so `{'aria-hidden': true, focusable: false}` marks a decorative icon the way browsers expect. Unlike `html_attributes`, `svg_attributes` treats `class` and `style` as ordinary strings that replace any existing value. Values are escaped, and characters XML can't represent are rejected. It sets any attribute you pass, including `href` and `on*` event handlers, so build the map from your own values rather than from visitor input.

```twig
{{ svg_attributes(icon, {role: 'img', 'aria-label': 'Status', class: 'icon'}) | raw }}
{{ svg_attributes(icon, {'aria-hidden': 'true', focusable: 'false', class: 'icon'}) | raw }}
```

An icon announced as an image needs a name, so the first line pairs `role: 'img'` with an `aria-label`. An icon beside visible text is decorative, so the second hides it from assistive technology instead.

An attribute name with a prefix, such as `xlink:href`, needs that prefix to be declared in the SVG, apart from the standard `xml` and `xlink` prefixes, which Forest recognises. Namespace declarations such as `xmlns` can't be changed this way.

### Add an Accessible Title

`svg_title(svg, title, id)` gives the icon a title that screen readers announce. It replaces any `title` elements directly inside the root with a new one containing your escaped text and the ID you supply, then adds that ID to the root's `aria-labelledby` attribute. Other labels already listed there are kept, and references to the titles it replaced are removed. A titled icon is meant to be announced, so `svg_title` also removes any `aria-hidden` attribute from the root and adds `role="img"` unless the root already has a role. Every ID you pass to the SVG utilities must be nonempty, without spaces or `#`. Using an ID that another element in the SVG already has is an error.

Because IDs must be unique across the whole page, give each copy of an icon its own title ID, for example by adding the entry ID or `loop.index`. A repeated ID can connect an icon to the wrong label.

### Set the Size

`svg_dimensions(svg, dimensions)` changes only `width`, `height` and `viewBox`. Keys you leave out stay as they are, and `null` removes an attribute. A `viewBox` can be a string such as `'0 0 24 24'` or a list of four numbers such as `[0, 0, 24, 24]`. Each number must be finite, and the width and height can't be negative.

## Change Colours

Icons from a design tool often carry hard-coded fills. Forest offers two ways to replace them, and both work on the `fill` and `stroke` attributes of SVG elements.

`svg_replace_colors(svg, replacements)` swaps exact values using a map, as in the `{red: 'blue'}` example above. Use it when an icon uses specific placeholder colours you want to map to your palette. Matching is exact, so `{red: 'blue'}` won't change `#ff0000` or `RED`.

`svg_recolor(svg, color='currentColor')` replaces every explicit `fill` and `stroke` value with one colour, leaving `none` untouched. The default, `currentColor`, makes the icon follow the CSS text colour of its surroundings, which is a common way to make one icon work on light and dark backgrounds.

```twig
{{ '<svg xmlns="http://www.w3.org/2000/svg"><path fill="#000" stroke="none"/><circle stroke="red"/></svg>' | svg_recolor | raw }}
{# <svg xmlns="http://www.w3.org/2000/svg"><path fill="currentColor" stroke="none"/><circle stroke="currentColor"/></svg> #}
```

Neither utility changes colours set through `style` attributes or `style` elements, and elements that inherit their fill without an explicit attribute are left alone. Elements from other XML namespaces inside the SVG are skipped too. If a colour doesn't change, check how the original sets it. `svg_recolor` treats every other `fill` or `stroke` value as a colour, including `transparent` and references such as `url(#gradient)`, so a shape filled with a gradient is recoloured too.

## Reuse Icons from a Sprite

A sprite keeps many icons as `symbol` elements in one SVG that you include once in the page, then shows each icon with a small `use` element that points at a symbol's ID.

`svg_symbol(svg, id)` pulls one symbol out of a sprite as standalone markup, carrying any namespace declarations it inherited from the sprite. This lets a page include only the icons it uses instead of the whole sprite. It returns `null` when no symbol has that ID. If the ID appears more than once anywhere in the SVG, Forest raises an error, because the browser couldn't tell which one you meant.

`svg_use(id, attributes=[])` builds the small SVG that displays a symbol already in the page. The attributes go on its root `svg` element, and the `use` element's `href` points at the percent-encoded `#id`.

A `symbol` only works inside an `svg` element, so wrap the extracted symbol in a hidden `svg` near the start of the page body. Printed on its own, the browser reads it as an unknown HTML element and the `use` element finds nothing to show.

```twig
<svg xmlns="http://www.w3.org/2000/svg" hidden>
    {{ svg_symbol(spriteMarkup, 'search') | raw }}
</svg>

{{ svg_use('search', {class: 'icon', 'aria-label': 'Search', role: 'img'}) }}
{# <svg xmlns="http://www.w3.org/2000/svg" class="icon" aria-label="Search" role="img"><use href="#search"/></svg> #}
```

In this example `spriteMarkup` is a sprite you've already loaded into a variable. `svg_use` returns `Markup` because Forest generates and escapes all of it, so it doesn't need `raw`. Its ID follows the same rules as `svg_title`, and event-handler attributes and `href` overrides are rejected. The symbol must already be in the page, because Forest doesn't load sprite files or fetch remote assets.

## QR Codes

`qr_code(data, options=[])` draws a QR code as inline SVG, such as a link to an event page on a printed ticket or a poster:

```twig
{{ qr_code(entry.url, {size: 160, title: 'Scan to open the event page'}) }}
{{ 'https://verbb.io' | qr_code({color: '#1f4d3a', background: 'transparent', errorCorrection: 'H'}) }}
```

The data can be any text, up to what a QR code holds at the chosen error correction level, which is about 2,900 characters of plain ASCII at the lowest level and fewer for other text. Longer data raises an error. Empty data, such as an empty field, gives an empty string, so you can wrap the code in a check on the same value when you also print a caption.

| Option | Default | Behaviour |
| --- | --- | --- |
| `size` | `200` | The width and height in pixels, from 16 to 4096. |
| `margin` | `4` | The quiet zone around the code, in modules, from 0 to 20. The QR standard asks for 4, so only lower it when the area around the code is already plain. |
| `errorCorrection` | `'M'` | `L`, `M`, `Q` or `H`. Higher levels survive more damage or a logo printed over the code, and hold less data. |
| `color` | `'#000000'` | The colour of the code, as any colour Forest's [colour utilities](colours.md) accept. |
| `background` | `'#ffffff'` | The background colour. `transparent` and colours with transparency are accepted, but scanners need strong contrast between the two colours. |
| `title` | None | An accessible name. With a title, the SVG has `role="img"` and an `aria-label`. Without one, it's hidden from screen readers with `aria-hidden="true"`, so put the code's content in nearby text for people who can't scan it. |

The result is safe markup that prints without `|raw`, and you can pass it through the other utilities on this page, such as `svg_attributes` to add a class. Forest draws the code itself, so no image is stored and nothing is fetched.

To see the colour, title and size utilities working together, [Colour and SVG](../user-guides/colour-and-svg.md) turns a placeholder checkmark into a labelled “Ready” status icon in a brand colour.
