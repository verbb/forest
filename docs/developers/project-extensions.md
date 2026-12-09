# Project Extensions

Most sites gather a few template helpers of their own over time: a function that formats an internal reference number, a filter that wraps text in your house style, a test for a status your project cares about. Craft usually needs a module to register those. Forest lets you add them from `config/forest.php` instead, alongside Forest's own functions, with the same handling of name clashes and sandboxing.

These definitions are trusted PHP written by a developer. Templates can call the functions you register, but they can't choose which PHP code runs, so nothing a visitor or editor enters can reach an arbitrary callback.

The [Safe Project Extensions](../user-guides/safe-project-extensions.md) User Guide builds a complete example step by step. This page explains each part in more detail.

## Registering Functions, Filters and Tests

Add your definitions to the `functions`, `filters`, `tests` and `globals` [settings](../get-started/configuration.md#configuration-options). Each is keyed by the name templates will use. Prefix names with your project's name, such as `project_greeting`, so they're unlikely to clash with Forest or another plugin.

```php
<?php

return [
    '*' => [
        'functions' => [
            'project_greeting' => fn(string $name = 'guest') => 'Hello ' . $name,
        ],
        'filters' => [
            'project_shout' => 'strtoupper',
        ],
        'tests' => [
            'project_positive' => fn($value) => is_int($value) && $value > 0,
        ],
        'globals' => [
            'project_label' => 'My project',
        ],
    ],
    'production' => [
        'globals' => ['project_label' => 'Published project'],
    ],
];
```

Templates can then use them like any other Twig function, filter, test or variable:

```twig
{{ project_greeting(name: 'Ada') }}
{{ 'hello' | project_shout }}

{% if 2 is project_positive %}
    Positive
{% endif %}

{{ project_label }}
```

On production this prints “Hello Ada”, “HELLO”, “Positive” and “Published project”. In other environments, the last line prints “My project”.

A callable can be a Closure, an invokable object, the name of a PHP function, or a public static method in `[ClassName::class, 'method']` form. Parameter names and defaults carry through to Twig, so templates can use named arguments such as `name: 'Ada'`, and a snake_case name in Twig reaches a camelCase PHP parameter. Missing, duplicated and unknown arguments raise template errors.

Globals are used exactly as given, including objects. A Closure supplied as a global stays a Closure, so if you need a value worked out at runtime, calculate it in the configuration file itself.

A project definition can't reuse the name of a Forest function, filter or test of the same kind, and `forest` can't be used as a global name. Function names also can't be `plugin` or `getPlugin`, which the `forest` global already uses. Different kinds can share a name, so a project test called `draft` doesn't conflict with a function called `draft`.

## Callable Options

When a definition needs more than a bare callable, give it `callable` and `options` keys:

```php
'functions' => [
    'project_title' => [
        'callable' => fn(array $context) => $context['title'] ?? 'Untitled',
        'options' => ['needs_context' => true],
    ],
],
```

This function receives the current template's variables, so `{{ project_title() }}` prints the `title` variable from wherever it's called, or “Untitled” when there isn't one.

| Option | Applies to | Meaning |
| --- | --- | --- |
| `needs_environment` (bool) | Functions, filters | Pass the current `Twig\Environment` as the first argument. |
| `needs_context` (bool) | Functions, filters | Pass the template's variables as an array, after the environment if both are set. |
| `is_variadic` (bool) | Functions, filters, tests | Collect any remaining arguments, through a PHP variadic parameter or a final `array $arguments = []`. |
| `is_safe` (list of strings) | Functions, filters | The escaping strategies, such as `['html']`, for which the result is already safe to print. |
| `pre_escape` (string or null) | Filters | Escape the input with that strategy before the filter runs. |

Each option is off by default, meaning `false`, no safe strategies and no pre-escaping. Other Twig options, such as `needs_charset`, custom node classes and safety callbacks, aren't supported and raise a configuration error.

Be careful with `is_safe`. It tells Twig not to escape the result, so only use it when your callable builds the HTML itself and escapes anything that came from content. Don't mark a function safe because its input passed through another utility.

## Qualified Calls

Like Forest's own functions, your functions can also be called through the `forest` global, as `forest.project_greeting()`, which helps when another plugin uses the same name. [Name Clashes](../feature-tour/usage.md#name-clashes) explains when you'd need this.

Functions that use `needs_context` can only be called by their bare name, because a method call through `forest` doesn't know which template it came from. Calling one through `forest` raises an error. Functions that use `needs_environment` work either way.

`is_safe` applies only to ordinary calls, because Twig reads it when it compiles the template. A call through `forest` prints the result with normal escaping. If you need the same HTML output both ways, return a `Twig\Markup` object from your callable instead of relying on `is_safe`.

## Arguments Passed by Reference

A callable can declare parameters passed by reference, such as `function(array &$items)`. Templates can't pass a variable by reference, so Forest passes a copy, and changes inside your callable don't affect the template's variable. Return the changed value instead. Callables with reference parameters don't support named arguments.

## Collection Macros

A collection macro adds a reusable operation for lists of values. Define it under `collectionMacros` as a Closure. A non-static Closure runs as if it were a method on the collection, so `$this` is a Craft collection of the values passed in:

```php
'collectionMacros' => [
    'doubled' => function() {
        return $this->map(fn($value) => $value * 2);
    },
],
```

Call it from a template with `collection_macro`, passing the values, the macro's name and, optionally, a list of extra arguments:

```twig
{% set doubled = collection_macro([1, 2], 'doubled') %}
{{ doubled.all() | join(', ') }}
```

This prints “2, 4”. A `static` Closure receives the collection as its first argument instead, followed by the extra arguments. Each call gets a fresh collection, so a macro can't change Craft's collections elsewhere on the site, and an unknown macro name raises an error.

## Clashes With Other Plugins

If another plugin already registers a name you've used, the other plugin keeps it, as it would for Forest's own names. `php craft forest/extensions` lists every clash, and the [`collisionPolicy`](../get-started/configuration.md#collisionpolicy) setting decides whether a clash is logged or stops the page.

## Clearing Compiled Templates

Craft compiles templates once and reuses the compiled versions, so a template keeps the functions, filters and tests it was compiled with. After you add, rename or change any of these definitions or their options, clear Craft's compiled templates (**Utilities** → **Caches** → **Compiled templates**, or `php craft clear-caches/compiled-templates`) and restart any long-running PHP workers. Include the same steps in your deployment for each environment.

## Twig Created Before Forest Loads

Forest adds its functions, filters and tests when Craft creates a Twig environment. If a module or an earlier plugin creates one first, for example by calling `Craft::$app->getView()->getTwig()` or rendering a template during its own `init()`, that environment never gets Forest. Templates rendered with it then report an unknown Forest filter or function, and `craft.forest` calls fail with “The Forest Twig environment is unavailable.” Craft also logs “Twig instantiated before Craft is fully initialized” when this happens. Move the module's Twig work into a `Plugins::EVENT_AFTER_LOAD_PLUGINS` handler, or later, so Forest is loaded first.

## Catching Forest Errors

Every exception Forest throws implements `verbb\forest\errors\ForestExceptionInterface`, so a module that renders templates can catch all of them with one `catch`. Twig wraps an error raised while a template renders in its own `Twig\Error\RuntimeError`, so check that exception's `getPrevious()` for the Forest exception.

## PHP Classes

Forest doesn't provide PHP events for registering extensions. Its PHP classes are internal, so templates and modules should use the Twig names documented here rather than calling Forest's classes directly. The one supported object is `craft.forest`, whose `getPlugin()` method (or `plugin` property) returns the installed plugin.
