# Collections

Templates regularly work with nested data, such as an API response decoded from JSON, a matrix of options, or a list of products where some have optional details. Forest's collection helpers read and update that data by path, compare and reshape lists, and sort them in ways Twig's own `sort` filter doesn't cover. None of them change the data you pass in, because each returns a new value.

`get`, `has`, `has_any`, `set`, `compact`, `sort_values` and `collection_macro` work as functions and as filters. `previous_item`, `next_item`, `difference_by`, `symmetric_difference` and `unzip` are functions only.

## Read Nested Values

Twig's `??` operator covers a fixed path written into the template. Reach for `get` when the path is held in a string or a key contains dots, or when a value that exists but is `null` should be kept rather than replaced. `get(data, path, default=null)` reads a value from nested data using a dot-separated path. If any step of the path is missing, you get the default instead of an error.

```twig
{% set data = {profile: {name: 'Ada', email: null}} %}
{{ get(data, 'profile.name', 'Guest') }} {# Ada #}
{{ data | get('profile.phone', 'Not supplied') }} {# Not supplied #}
```

The default applies only when the path doesn't exist. A value that exists but is `null`, like `profile.email` above, is returned as `null`. A default that happens to be a callable is returned as it is, and Forest never calls it.

`has(data, path)` checks whether a path exists, and counts an existing `null` as present. `has_any(data, paths)` checks whether at least one of several paths exists.

```twig
{% if has(data, 'profile.email') %}
    The profile has an email field, even if it's empty.
{% endif %}

{% if data | has_any(['profile.phone', 'profile.email']) %}
    Some contact detail exists.
{% endif %}
```

### Writing Paths

In a string path, each dot moves one level deeper, and an empty path (`''` or `[]`) means the value itself. When a key contains a dot, escape it with a backslash, remembering that Twig strings need the backslash doubled, or pass the path as a list of segments, which treats each item literally. Numeric segments follow PHP's array-key rules, so `'items.0'` and `['items', 0]` both read the first item.

```twig
{% set data = {'key.with.dots': {name: 'Dotted'}} %}
{{ get(data, ['key.with.dots', 'name']) }} {# Dotted #}
{{ get(data, 'key\\.with\\.dots.name') }} {# Dotted #}
```

### What Paths Can Read

Paths read arrays, iterables, Craft collections, element queries, and objects. On an object, a step reads a public property, a readable Craft or Yii attribute or field, or a public getter that takes no arguments (`getName()`, `isName()` or `hasName()` for `name`). Other methods aren't called. An element query is run with `.all()` without changing its criteria, so pass results you've already fetched when you're reading the same query several times. For `ArrayAccess` objects, the object's own `offsetExists()` decides whether a `null` value counts as present.

::: warning
Because a path can reach public properties and getters, don't build one from request input such as a query-string parameter. A visitor could then read values you never meant to show. Use a fixed path, or check the requested name against a list you allow.
:::

In sandboxed templates, paths follow the same property and method rules as ordinary Twig access.

## Update a Copy

To pass a slightly different version of some data to an include, such as a card whose title is overridden, change a copy and leave the original as it is. `set(data, path, value)` returns a copy of an array with one value changed. The first argument is called `data` in all four functions, so a named argument such as `data=entryData` works the same way in each. The original array, and any Craft models inside it, aren't changed or saved.

```twig
{% set data = {profile: {name: 'Ada'}} %}
{% set updated = set(data, 'profile.name', 'Grace') %}

{{ updated.profile.name }} / {{ data.profile.name }} {# Grace / Ada #}
```

Missing parents are created as arrays, so `set({}, 'a.b.c', 1)` returns `{a: {b: {c: 1}}}`. If the path passes through an existing value that isn't an array, such as a string or an object, `set` raises an error instead of overwriting it. With an empty path the whole array is replaced, and the replacement must itself be an array.

An invalid path or an unsupported input raises a template error that names the operation and parameter.

## Compare and Reshape Lists

These helpers answer common questions about lists, such as which item comes next, which products a visitor hasn't already chosen, or how to turn rows into columns.

`previous_item(values, needle)` and `next_item(values, needle)` return the item before or after the first item that matches `needle`, or `null` when there isn't one. They're useful for “previous” and “next” links through a list you already have.

```twig
{% set steps = ['Cart', 'Shipping', 'Payment'] %}
{{ previous_item(steps, 'Shipping') }} {# Cart #}
{{ next_item(steps, 'Shipping') }} {# Payment #}
```

`difference_by(left, right, selector)` returns the items from `left` whose selected value doesn't appear in `right`. It keeps the left-hand keys and order. The selector is a data path string, read the same way as `get`, or a Twig arrow function that receives the item and then its key. A string is always treated as a path, never as the name of a PHP function, and each selector runs once per item. As with `get`, don't take a selector path from request input.

```twig
{% set products = [{id: 1, name: 'Cedar'}, {id: 2, name: 'Pine'}, {id: 3, name: 'Birch'}] %}
{% set selected = [{id: 2}] %}
{% set unmatched = difference_by(products, selected, 'id') %}
{# Cedar and Birch, at keys 0 and 2 #}
```

The arrow function `item => item.id` gives the same result as the `'id'` path here. Use a function when the value to compare has to be worked out, such as a lowercased email address.

`symmetric_difference(left, right)` returns the values that appear on only one side, without duplicates, with the left-hand values first. `unzip(rows)` turns rows into columns, padding a short row's missing positions with `null`. Positions follow each row's iteration order, and an empty set of rows gives an empty result. `compact(values)` removes `null` and empty strings while keeping the original keys.

```twig
{% set uniqueToEither = symmetric_difference([1, 2, 2], [2, 3]) %}
{# [1, 3] #}

{% set columns = unzip([['a', 1], ['b']]) %}
{# [['a', 'b'], [1, null]] #}

{% set remaining = [null, '', 0, false, 'a'] | compact %}
{# {2: 0, 3: false, 4: 'a'} #}
```

`compact` deliberately keeps `false`, `0`, `'0'` and whitespace strings, since those are often meaningful values.

All of these comparisons are strict. `1` and `'1'` are different values, and objects only match the same object. If `difference_by` doesn't remove anything you expected, check that both sides use the same ID type. A missing neighbour and a neighbour whose value is `null` both return `null`.

## Sort Values

Twig's `sort` filter compares the values themselves, or uses a comparison function you write. To sort by key, by a value worked out from each item, or into an order an editor chose, use `sort_values(values, method='asort', type='regular', selector=null, order=[])`, which sorts a list or map. Named arguments are the easiest way to call it.

The `method` decides what's sorted and in which direction:

| Method | Sorts by | Keys |
| --- | --- | --- |
| `asort`, `arsort` | Value, ascending or descending | Kept |
| `ksort`, `krsort` | Key, ascending or descending | Kept |
| `natsort`, `natcasesort` | Value in natural order (`img2` before `img10`), case-sensitive or not | Kept |
| `sort`, `rsort` | Value, ascending or descending | Renumbered |
| `shuffle` | Random order | Renumbered |
| `custom` | Position of each value in `order` | Kept |
| `customKeys` | Position of each key in `order` | Kept |

The `type` decides how values are compared: `regular`, `numeric`, `string`, `locale`, `natural`, `string_ignore_case` or `natural_ignore_case`. Items that compare equal stay in their original order. The natural-order methods, `shuffle` and the custom orders don't use `type`, and `shuffle` gives a different order each time.

A `selector` sorts items by a value worked out from each one, rather than by the item itself. Like `difference_by`, it's a data path or a Twig arrow function, run once per item. For `custom` and `customKeys`, items are ranked by where their value or key appears in `order`, and anything not listed follows in its original order.

In this example, `rows` holds the lines of an order, each with a `type`, `price` and `quantity`:

```twig
{% set rows = [
    {type: 'standard', price: 20, quantity: 2},
    {type: 'featured', price: 15, quantity: 1},
    {type: 'clearance', price: 4, quantity: 3},
] %}

{% set ordered = rows | sort_values(selector: row => row.price * row.quantity, type: 'numeric') %}
{% set featured = rows | sort_values('custom', selector: 'type', order: ['featured', 'standard']) %}
```

`ordered` lists the rows by line total, from the clearance line (12) to the standard line (40). `featured` puts the featured row first, then the standard one, then everything else.

In sandboxed templates, sorting keeps Twig's property and method checks. Regular comparisons accept scalar values or arrays of scalars, so sort objects by a selected scalar property rather than by the object itself. String and natural comparisons accept objects only when the sandbox allows their `__toString` method. Key sorts and `custom` ranking don't convert values to strings, so they have no such restriction.

## Collection Macros

When a project has its own collection operation that several templates need, such as a particular way of grouping products, define it once as a collection macro and call it with `collection_macro(values, name, arguments=[])`.

Macros are PHP Closures listed under the [`collectionMacros`](../get-started/configuration.md#collectionmacros) setting in `config/forest.php`. A non-static Closure runs with `$this` bound to a fresh collection of the values. A static Closure receives that collection as its first argument, followed by the items in `arguments`. A macro can return a collection or any other value. [Collection Macros](../developers/project-extensions.md#collection-macros) walks through writing and calling one.

```twig
{% set doubled = collection_macro([1, 2], 'doubled') %}
{{ doubled.all() | join(', ') }}
```

With the `doubled` macro from that page, this prints “2, 4”. Macros aren't registered on Craft's collections globally, so a project's macros can't change collections used elsewhere on the site, and an unknown macro name raises an error.
