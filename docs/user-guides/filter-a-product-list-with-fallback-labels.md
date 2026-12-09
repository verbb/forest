# Filter a Product List with Fallback Labels

A product page often suggests other products, and it shouldn't suggest the ones a visitor has already chosen. This guide builds that list. It leaves out chosen products, shows a label for each product with a fallback for products that don't have one, and makes a changed copy of the data for display without touching the original. Along the way you'll use three of Forest's collection helpers: `difference_by`, `get` and `set`.

You need Forest installed on a Craft site where you can add templates. The example starts with fixed sample data written directly in the template, so you don't need any sections, fields or entries to follow along. Once it works, the last section shows how to swap in your own entries.

## The Sample Data

The sample data is a list of three products, Cedar, Pine and Birch. Each product is a small map with an `id`, a `name` and, for Cedar and Birch, a `details` map containing a `label`. Pine has no `details` at all. A second list, `selected`, holds the products the visitor has already chosen. In a real site these might come from a cart, a wishlist or a relation field.

## Build the Product List

Create a file at `templates/examples/forest-collections.twig` and paste in this complete template:

```twig
{% set products = [
    {id: 1, name: 'Cedar', details: {label: 'Native'}},
    {id: 2, name: 'Pine'},
    {id: 3, name: 'Birch', details: {label: 'Seasonal'}}
] %}

{% set selected = [{id: 2}] %}
{% set available = difference_by(products, selected, 'id') %}
{% set display = set(products, [0, 'details', 'label'], 'Featured') %}

<ul>
    {% for product in available %}
        <li>{{ product.name }} ({{ get(product, 'details.label', 'Standard') }})</li>
    {% endfor %}
</ul>

<p>Original: {{ products[0].details.label }}</p>
<p>Display copy: {{ display[0].details.label }}</p>
<p>Missing label: {{ get(products[1], 'details.label', 'Standard') }}</p>
```

The first two `set` tags create the sample `products` and `selected` lists.

`difference_by(products, selected, 'id')` returns the items in `products` whose `id` doesn't appear among the IDs in `selected`. The third argument, `'id'`, is the selector that says which value to compare. Pine has ID 2, which is selected, so `available` contains only Cedar and Birch.

`set(products, [0, 'details', 'label'], 'Featured')` returns a copy of the list in which the first product's label is “Featured”. The path is written as a list of segments: item `0`, then its `details`, then `label`. The original list stays as it was, which you'll confirm on the page.

The loop prints each available product with its label. `get(product, 'details.label', 'Standard')` reads the nested label and returns the default, “Standard”, when that path doesn't exist. The last three paragraphs compare the original data with the copy, and show the fallback for Pine.

## Check the List and the Copy

Craft serves a template in the `templates` folder at the matching URL, so visit `/examples/forest-collections` on your site. You should see:

```text
Cedar (Native)
Birch (Seasonal)

Original: Native
Display copy: Featured
Missing label: Standard
```

Pine isn't in the list, because its ID was in `selected`. The original and the display copy are the important check. If `set` had changed the original, both lines would say “Featured”. Because they differ, you know `set` returned a separate copy and your original data is safe to reuse elsewhere on the page. The last line shows that Pine has no `details.label`, so `get` returned the default.

If the page shows an error instead, check that the file is saved under `templates/examples/` with the `.twig` extension, and that Forest is installed and enabled.

## If Products Aren't Removed or Labels Are Empty

`difference_by` compares values strictly, so the ID `2` and the string `'2'` are different. If nothing is removed from your list, check that both sides use the same type of ID, and that the selector path (`'id'` here) matches the data on both sides. For example, IDs taken from a URL query string are strings, while entry IDs are integers.

`get` only uses its default when the path is missing. If a product has a `details.label` key whose value is `null`, `get` returns `null`, not “Standard”. When a value might be present but empty, add Twig's `??` operator as well: `get(product, 'details.label') ?? 'Standard'`.

To read a key that itself contains a dot, pass the path as a list of segments, such as `['details.label']`, so the dot isn't treated as a step into nested data. The [Collections](../template-guides/collections.md) guide explains how paths read entries and other objects, and covers arrow-function selectors.

## Load Products From Entries

To use real products, replace the two sample lists with data from Craft. This example assumes a section with the handle `products`, a Plain Text field with the handle `productLabel`, and an Entries field with the handle `selectedProducts` on the current entry. Change those handles to match your site, and put the code in the entry template where Craft provides that `entry` variable.

```twig
{% set products = craft.entries.section('products').all() | map(product => {
    id: product.id,
    name: product.title,
    details: {label: product.productLabel},
}) %}

{% set selected = entry.selectedProducts.all() %}
{% set available = difference_by(products, selected, 'id') %}

<ul>
    {% for product in available %}
        <li>{{ product.name }} ({{ get(product, 'details.label') ?? 'Standard' }})</li>
    {% endfor %}
</ul>
```

Fetch each query once with `.all()` and reuse the result, because every query is a trip to the database. `difference_by` can read `id` from the entries in `selected` directly. The products are turned into plain maps with `map` because `set` only changes arrays, so `set(products, [0, 'details', 'label'], 'Featured')` works on this list exactly as it did on the sample. It can't change an entry, and it never saves anything. Since every mapped product has a `details.label` key, even when the field is empty, the loop uses `??` for the fallback.

If your entry template starts with `{% extends %}`, put this code inside the block your layout prints, such as `{% block content %}`, because a template that extends a layout can only output content from inside its blocks.

Open a product entry that has some products chosen in its `selectedProducts` field. Those products should be missing from the list, and any product with an empty `productLabel` should show “Standard”.
