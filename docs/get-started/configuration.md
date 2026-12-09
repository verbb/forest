# Configuration

You can customise Forest’s settings using a PHP configuration file. This is optional: each setting has a default, so you only need to include the values you want to change.

To override a setting, create `forest.php` in your Craft project’s `/config` directory and return an array of setting names and values. For example, the following will make a [name clash](../feature-tour/usage.md#name-clashes) with another plugin stop the page instead of passing quietly:

```php
<?php

return [
    'collisionPolicy' => 'error',
];
```

All other settings keep their defaults. Add any further settings you want to change to the same array. The options below explain the available settings and their defaults.

## Configuration Options

Forest logs a warning that lists any key it doesn't recognise, so a misspelt setting shows up in Craft's logs rather than being ignored without a trace.

::: reference
### `functions`

**Type:** `array` · **Default:** `[]`

Your own Twig functions, keyed by the name templates will call. Each value is a PHP callable, such as a Closure, or a definition with `callable` and `options` keys. Use this to add small project-specific helpers without writing a Craft module.

```php
'functions' => [
    'project_greeting' => fn(string $name = 'guest') => 'Hello ' . $name,
],
```

With that in place, `{{ project_greeting(name: 'Ada') }}` prints “Hello Ada”. [Project Extensions](../developers/project-extensions.md) explains the callable forms and options. After you change `functions`, `filters` or `tests`, [clear Craft's compiled templates](../developers/project-extensions.md#clearing-compiled-templates) so every template picks up the change.
:::

::: reference
### `filters`

**Type:** `array` · **Default:** `[]`

Your own Twig filters, keyed by name. They take the same values as `functions`, and the value before the `|` arrives as the callable's first argument. For example, `'project_shout' => 'strtoupper'` lets templates write `{{ 'hello' | project_shout }}`.
:::

::: reference
### `tests`

**Type:** `array` · **Default:** `[]`

Your own Twig tests, keyed by name. Each callable receives the value being tested and returns `true` or `false`. For example, `'project_positive' => fn($value) => is_int($value) && $value > 0` supports `{% if count is project_positive %}`.
:::

::: reference
### `globals`

**Type:** `array` · **Default:** `[]`

Values every template can read by name, such as a brand name or a fixed list of options. Each value is used exactly as given, so a Closure stays a Closure and isn't called to produce a value. The name `forest` is reserved.

```php
'globals' => [
    'project_label' => 'My project',
],
```
:::

::: reference
### `collectionMacros`

**Type:** `array` · **Default:** `[]`

Reusable collection operations, keyed by name, that templates call with `collection_macro(values, name, arguments=[])`. Each value must be a Closure. [Collection Macros](../developers/project-extensions.md#collection-macros) shows how to write one.
:::

::: reference
### `collisionPolicy`

**Type:** `string` · **Default:** `'skip'`

What happens when another plugin already uses one of Forest's names. With `'skip'`, the other plugin keeps the name, Forest's version steps aside and the clash is logged at the `info` level. `'warn'` is accepted as another name for `'skip'`. With `'error'`, Forest stops the template with an error that names the clash, before anything is output. Choose `'error'` on a site where you'd rather find out about a clash during development than have a template quietly use another plugin's version. Neither setting takes a name away from another plugin. It's checked on every request, so a change applies without clearing compiled templates.
:::

::: reference
### `reservedNames`

**Type:** `array` · **Default:** `[]`

Names Forest should leave alone even though it can't see another plugin claiming them. Most plugins declare their names in a way Forest can detect, but some resolve unknown names on the fly, and Forest can't list those in advance. If one of those plugins uses a name Forest also has, reserve it here, grouped by `function`, `filter`, `test` or `global`. A `*` matches any characters, so `'other_*'` covers every name starting with `other_`. The `operator` group accepts only `'???'`, which leaves the [empty-coalescing operator](../template-guides/empty-coalescing.md) to another plugin.

```php
'reservedNames' => [
    'function' => ['other_*'],
    'filter' => ['other_filter'],
],
```

`php craft forest/extensions` lists reserved names with the owner shown as external. A reserved name isn't treated as a clash, so it never stops a template when `collisionPolicy` is `'error'`. A reserved function is still available through the [`forest` global](../feature-tour/usage.md#name-clashes), as in `forest.fade('red', 0.5)`. A compiled template keeps the owner each name had when it was compiled, so after you change `reservedNames`, or install or update a plugin that shares a name with Forest, [clear Craft's compiled templates](../developers/project-extensions.md#clearing-compiled-templates). This applies in dev mode too, because Craft recompiles a template only when the template file itself changes.
:::

::: reference
### `businessDays`

**Type:** `array` · **Default:** `[]`

Your site's working calendar, used by `business_add`, `business_diff` and `business_is_day` whenever a call doesn't say otherwise. It takes the options those helpers accept, which are `region`, `weekdays`, `excluded`, `included`, `observed` and `timezone`. The [Dates and Schedules](../template-guides/dates-and-schedules.md#business-days) guide explains each one.

```php
'businessDays' => [
    'region' => 'au-vic',
    'excluded' => ['2026-12-24'],
],
```

With this setting, `business_add(order.dateCreated, 2)` skips weekends, Victorian public holidays and Christmas Eve. Options passed to a call replace the matching setting, so `business_add(date, 2, {region: 'au-nsw'})` uses the NSW calendar, and `{region: null}` ignores the configured region for that call. An unknown option or an invalid value raises an error that names the setting as soon as a template loads. The `region` is checked the first time a business-day helper uses it, so an unknown region raises its error on that call rather than on every page. Run `php craft forest/extensions` after changing it, because the command checks the region straight away and reports a problem without rendering a template.
:::
