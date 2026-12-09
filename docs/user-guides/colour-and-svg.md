# Colour and SVG

Icons often arrive from a designer or an icon set with placeholder colours, no fixed size and no text for screen readers. Here you'll take a simple checkmark icon and turn it into a labelled “Ready” status icon in your brand colour. Along the way you'll use Forest's colour utilities to normalise the brand colour and check its contrast against white, and its SVG utilities to recolour, size and label the icon.

## What the Icon Template Needs

You'll need Forest installed in a Craft project and access to its `templates` folder. The sample uses fixed values and doesn't need any fields or entries. Craft serves a template in the `templates` folder at the matching URL, so the template below will be available at `/examples/forest-icon` on your local site.

Forest works on SVG markup you give it as text, and it never loads files or URLs itself. The SVG in this guide is written in the template, so it's trusted. SVG files can contain scripts, and Forest's SVG transforms keep everything in the markup, including scripts and event-handler attributes, so sanitise SVG from uploads or other untrusted sources before using it.

## Build the Status Icon

Create `templates/examples/forest-icon.twig`, creating the `examples` folder if you need to, and paste in this complete template:

```twig
{% set brand = color('#14532d') %}
{% set icon = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path fill="red" d="M4 12l5 5L20 6"/></svg>' %}

{% set icon = icon
    | svg_replace_colors({red: brand})
    | svg_dimensions({width: 24, height: 24})
    | svg_title('Ready', 'status-ready-title')
    | svg_attributes({class: 'status-icon'})
%}

<div class="status">
    {{ icon | raw }}
</div>
<p>Brand: {{ brand }}</p>
<p>White contrast: {{ contrast(brand, 'white') | round(2) }}</p>
```

## How the Icon Is Built

`color('#14532d')` reads the brand colour and returns it in a consistent hex format, so `brand` holds `#14532d`. Passing colours through `color()` means a value written as `red` or `rgb(…)` elsewhere in your project still comes out in the same format. The [Colours](../template-guides/colours.md) guide lists the formats it accepts.

The `icon` variable holds the starting SVG. It's a 24 by 24 drawing area (its `viewBox`) containing one checkmark path, filled with `red` as a placeholder.

The four filters each change one thing, and their output feeds into the next:

1. `svg_replace_colors({red: brand})` finds `fill` and `stroke` attributes whose value is exactly `red` and replaces them with the brand colour.
2. `svg_dimensions({width: 24, height: 24})` gives the icon a fixed display size. The existing `viewBox` is left as it was, because it isn't mentioned.
3. `svg_title('Ready', 'status-ready-title')` adds a `title` element with the ID `status-ready-title`, and an `aria-labelledby` attribute on the root that points to it. Screen readers use this to announce the icon as “Ready”. It also adds `role="img"`, so assistive technology treats the SVG as a single image.
4. `svg_attributes({class: 'status-icon'})` adds a class you can style.

The icon carries its own label, so it works on its own, for example in a status column of a table. If you print the word “Ready” beside it, a screen reader would hear the status twice, so leave out `svg_title` and hide the icon with `svg_attributes({'aria-hidden': 'true', focusable: 'false'})` instead.

The icon is printed with `raw` so the browser draws it. That's appropriate because the SVG was written in this template.

Finally, `contrast(brand, 'white')` calculates the contrast ratio between the brand colour and white, and `round(2)` rounds it to two decimal places. Contrast ratios range from 1 (no difference) to 21 (black on white), and a higher number means the colours are easier to tell apart.

## Check the Icon

Visit `/examples/forest-icon`. You should see a dark green checkmark, followed by these lines:

```text
Brand: #14532d
White contrast: 9.11
```

Now inspect the SVG in your browser's developer tools or the page source. It should look like this:

```html
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="24" height="24" role="img" aria-labelledby="status-ready-title" class="status-icon"><title id="status-ready-title">Ready</title><path fill="#14532d" d="M4 12l5 5L20 6"/></svg>
```

Check for each change in turn. The `width` and `height` are `24`, the `viewBox` is still `0 0 24 24`, the path's fill is `#14532d`, and the `title` with ID `status-ready-title` is referenced by `aria-labelledby` on an SVG with `role="img"`.

A contrast ratio of 9.11 comfortably exceeds the 4.5 that WCAG recommends for normal-size text. It's useful evidence that the pairing works, but it doesn't by itself make a whole interface accessible, so test the finished design as well.

## If the Colour Doesn't Change

`svg_replace_colors` matches attribute values exactly. A map entry for `red` won't change `#ff0000` or `RED`, and colours set in a `style` attribute, a stylesheet or a gradient aren't touched. Open the original SVG and copy the `fill` or `stroke` value exactly as it's written into the map.

If an icon uses many different colours and you want them all to become one, `svg_recolor` replaces every explicit `fill` and `stroke` value at once, leaving any set to `none`. Called without a colour, it uses `currentColor`, so the icon takes the surrounding text colour. The [SVG](../template-guides/svg.md) guide covers that approach and sprites.

## Reuse the Icon

When the icon appears more than once on a page, give each copy its own title ID, for example by adding `loop.index` inside a loop. IDs must be unique across the page, and a duplicate can connect an icon to the wrong label. The `title` text should describe the state the icon represents, so a different status would use a different title, such as “Pending”.

To use your own icon files, load them with Craft's `svg()` function, which also sanitises them by default, and pass the result through the same filters. Reload the page after switching to a file and repeat the source checks above, as a designer's file may use a different placeholder colour from `red`.
