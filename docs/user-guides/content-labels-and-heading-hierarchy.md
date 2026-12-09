# Content Labels and Heading Hierarchy

Product data rarely arrives ready to show to visitors. A supplier feed labels its specifications with keys such as `wood_type`, a unit name needs its plural form beside a stock count, an imported score can fall outside the scale your design shows, and a rich-text description brings its own headings that clash with the page around it.

This guide builds the details section of a product page for a cedar garden bench that has all of those problems. By the end, the page shows readable specification labels, a correctly pluralised stock line, a satisfaction bar kept within its scale with a note for editors when the score is out of range, and a description whose headings sit correctly below the page's own. Along the way you'll see that Forest only changes what's displayed, while the product data stays as it was.

You need Forest installed in a Craft site and access to the site's `templates` folder. You don't need any sections or fields for the first part, because the example writes the product's data into the template. The last section shows how to swap in your own fields.

## Build the Product Details

Create a file called `product-details.twig` in your site's `templates` folder, and paste in this complete template:

```twig
{% set product = {
    title: 'Cedar Garden Bench',
    specs: {wood_type: 'Western red cedar', seat_height: '450 mm', finish_id: 'Natural oil'},
    stock: 3,
    unit: 'bench',
    satisfaction: 120,
    description: '<h2>Built to Last</h2><p>Each bench is made from untreated cedar.</p><h4>Care</h4><p>Oil it once a year.</p>'
} %}

<h1>{{ product.title }}</h1>

<h2>Specifications</h2>
<dl>
    {% for key, value in product.specs %}
        <dt>{{ key | humanize }}</dt>
        <dd>{{ value }}</dd>
    {% endfor %}
</dl>

<p>In stock: {{ product.stock }} {{ product.stock == 1 ? product.unit : product.unit | pluralize }}</p>

<h2>Customer Satisfaction</h2>
<p>Satisfaction: {{ product.satisfaction | number_clamp(0, 100) }}%</p>
<div class="score-bar" style="width: {{ product.satisfaction | number_clamp(0, 100) }}%"></div>

{% if not number_between(product.satisfaction, 0, 100) %}
    <p class="editor-note">Check this product's satisfaction score. It's outside 0 to 100.</p>
{% endif %}

<h2>About This Product</h2>
{{ product.description | normalize_headings(3) | raw }}
```

The `product` map stands in for an entry. Its `specs` use the supplier's keys, its stock is counted in benches, its satisfaction score of 120 has come through an import with a mistake in it, and its description is rich text that starts with its own `h2`.

Craft serves a template in the `templates` folder at a URL matching its file name, so visit `/product-details` on your site. You should see:

```text
Cedar Garden Bench

Specifications
Wood type     Western red cedar
Seat height   450 mm
Finish        Natural oil

In stock: 3 benches

Customer Satisfaction
Satisfaction: 100%
Check this product's satisfaction score. It's outside 0 to 100.

About This Product
Built to Last
Each bench is made from untreated cedar.
Care
Oil it once a year.
```

In the page source, the description's headings are now `<h3>Built to Last</h3>` and `<h5>Care</h5>`. The next sections explain each part.

## Turn Supplier Keys into Labels

The loop prints each specification with its key passed through `humanize`. `humanize` splits the words at underscores (or at capital letters in a camelCase key such as `woodType`), drops a trailing `_id`, and capitalises the first word. So `wood_type` becomes “Wood type” and `finish_id` becomes “Finish”. If you'd prefer every word capitalised, use `headline_case` instead, which gives “Wood Type”.

These rules suit identifiers rather than natural-language titles. Capitals in a key are treated as the start of new words, so `userID` becomes “User i d” and `api_key_id` becomes “Api key”. Check the result for your own keys, and write the label out in full where a key contains an acronym.

## Pluralise the Stock Unit

The stock line chooses between the unit as written and its plural. `'bench' | pluralize` returns “benches”, following English rules that also cover irregular words such as “child”. `pluralize` doesn't look at a number, so the template compares `product.stock` with 1 and uses the singular for one bench. Because the unit comes from the data, the same template works for a product sold by the box or the set.

## Keep the Score Within Its Scale

`number_clamp(0, 100)` keeps the displayed score within 0 to 100. The score is 120, so the page shows 100% and the bar is drawn at full width instead of overflowing its container.

Clamping only changes what you print. `product.satisfaction` is still 120, which is why `number_between(product.satisfaction, 0, 100)` is false and the editor note appears. Test the original value whenever you need to know whether the content really was outside the range. If the note doesn't appear, check that you're testing `product.satisfaction` and not a clamped copy. On a live site you'd show the note only to people who can fix the data, for example inside `{% if currentUser %}`.

## Shift the Description's Headings

The page already has its own `h2` for “About This Product”, but the description starts with an `h2` of its own. `normalize_headings(3)` moves the description's shallowest heading to `h3` and shifts every other heading by the same amount. “Built to Last” becomes `h3` and “Care” moves from `h4` to `h5`, keeping the gap the author left between them. View the page source to confirm the new levels.

If a shift would need a heading deeper than `h6`, Forest stops with an error rather than flattening the hierarchy. If that happens, choose a lower starting level or review the source content's headings.

The example uses `|raw` because the description is a fixed string written in the template, which you can trust. `normalize_headings` doesn't sanitise markup, so apply your site's sanitisation policy to rich text that editors or visitors write before printing the result. A rich-text field from Craft is already marked as safe HTML, so `entry.description | normalize_headings(3)` prints as markup without `|raw`.

## Use a Product Entry

Once the example works, replace the fixed values with fields from your product entries. This example assumes a Number field with the handle `satisfaction` and a rich-text field with the handle `description`, and goes in the product section's entry template, where Craft provides the `entry` variable:

```twig
{% set satisfaction = entry.satisfaction ?? 0 %}

<p>Satisfaction: {{ satisfaction | number_clamp(0, 100) }}%</p>

{% if not number_between(satisfaction, 0, 100) %}
    <p class="editor-note">Check this product's satisfaction score. It's outside 0 to 100.</p>
{% endif %}

<h2>About This Product</h2>
{{ entry.description | normalize_headings(3) }}
```

An empty Number field is `null`, which `number_clamp` and `number_between` don't accept, so `?? 0` supplies a fallback. If your entry template starts with `{% extends %}`, put this code inside the block your layout prints, such as `{% block content %}`, because a template that extends a layout can only output content from inside its blocks.

Open a product entry and check the score, the editor note and the heading levels in the page source again. Try a product whose score is within range, and the editor note should disappear.
