# CSS Classes

Components often need a different set of classes depending on their state. A card might always have `card`, gain `is-active` when it's the current page and `is-featured` when an editor ticks a lightswitch. Building that string with Twig `if` blocks quickly becomes hard to read and leaves stray spaces behind. Forest's class helpers take the pieces and their conditions and return one tidy class string. All three helpers (`cx`, `tailwind_merge` and `tailwind_merge_v3`) are functions only, and each returns an ordinary string that Twig escapes as usual inside an attribute.

## Compose Classes

`cx(...values)` combines any number of class strings, lists and conditional maps. In a conditional map, each key is one or more classes and its value decides whether they're included. In this example, `active` is a boolean your template has already worked out, such as whether the card links to the current page.

```twig
<div class="{{ cx('card', ['p-2', 'card'], {'is-active': active}) }}"></div>
```

When `active` is true this prints `class="card p-2 is-active"`, and otherwise `class="card p-2"`. The second `card` disappears because `cx` removes exact duplicates and keeps the first occurrence of each class.

`cx` splits strings on whitespace, so repeated spaces and leading or trailing spaces never reach the output. Lists can be nested, and `true`, `false`, `null` and blank strings are skipped, which lets you write `cx('button', isLarge ? 'button--large')` without an `else`. Integers and finite decimal numbers become classes, including `0`. Objects are rejected, so convert a value to a string first.

```twig
{{ cx('a b', ['b', ['c']], {'d e': true}) }} {# a b c d e #}
```

`cx` doesn't understand Tailwind or any other framework, so `cx('p-2 p-4')` keeps both classes. Use [`tailwind_merge`](#resolve-tailwind-class-conflicts) when later utilities should replace earlier ones.

### Numeric Keys and Zero Values

Only string keys in a map act as conditions. A numeric key contributes its value instead, exactly as a list item would, so `cx({0: 'zero', on: true})` returns `zero on`, and a numeric key whose value is `true` adds nothing. If you have a map whose numeric keys are themselves the class names, select its truthy keys before passing them to `cx`. Similarly, `cx` treats `0` and `'0'` as classes, so filter them out first when they mean “no class” in your data.

```twig
{% set conditions = {0: true, 7: false, card: true, hidden: false} %}
{{ cx(conditions | filter(value => value) | keys | join(' ')) }} {# 0 card #}
{{ cx([0, '0', 2, false, null] | filter(value => value)) }} {# 2 #}
```

The first line keeps the keys whose values are true (`0` and `card`). The second removes every falsy value, which leaves only `2`.

## Resolve Tailwind Class Conflicts

With Tailwind, a component often has default utilities that a particular instance needs to override. Passing both `px-4` and `px-6` leaves the browser to decide by stylesheet order, which usually isn't what you meant. `tailwind_merge(...values)` accepts the same strings, nested lists and conditional maps as `cx`, then removes conflicting utilities so the later one wins.

```twig
{{ tailwind_merge('px-4 py-2 text-red-500', 'p-1 text-blue-500') }}
{# p-1 text-blue-500 #}

{{ tailwind_merge('p-2 p-4 p-2', {'hover:p-8': true}) }}
{# p-2 hover:p-8 #}
```

In the first example `p-1` sets padding on every side, so it replaces both `px-4` and `py-2`, and `text-blue-500` replaces `text-red-500`. In the second, the last `p-2` wins over `p-4`, while `hover:p-8` stays because a variant has its own meaning. Directional spacing works the same way, so `px-4 py-2` don't conflict with each other. Arbitrary values, responsive and state variants and Tailwind 4's trailing `!` important modifier are understood too, and classes Tailwind doesn't know about pass through unchanged.

`tailwind_merge` uses the default conflict rules for Tailwind 4.0–4.3. It doesn't compile CSS, read your theme or configuration, or know about custom utilities, prefixes or plugins, so conflicts between those aren't resolved. It doesn't need a build step, cache or network service. Use `cx` when you only need conditional composition.

## Tailwind 3 Projects

Tailwind 3 has different conflict rules, so use `tailwind_merge_v3(...values)` on sites that still build with it. It takes the same strings, lists and conditional maps as `cx` and returns a string.

```twig
{{ tailwind_merge_v3('p-2 text-red-500', 'p-4 text-blue-500') }}
{# p-4 text-blue-500 #}
```
