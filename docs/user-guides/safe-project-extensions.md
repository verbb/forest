# Safe Project Extensions

Many Craft sites need a small helper that Twig doesn't provide, such as a greeting built from a visitor's name or a label in a format your designers chose. Craft usually expects a module for that, but Forest lets you add helpers like these from a configuration file.

You'll add one of each kind of Twig extension (a function, a filter, a test and a global variable), use them all in a small test page, and check that Twig still escapes anything that could contain HTML.

You'll need a Craft site with Forest installed, access to the project's files, and a way to open pages on the site in a browser, such as a local development environment. You don't need to know how Craft modules work, but you'll write a few lines of PHP, so it helps to have seen a PHP array before.

## Twig's Four Kinds of Helper

Twig has four kinds of extension, and this guide adds one of each:

- A function is called by name with parentheses, like `{{ project_greeting() }}`.
- A filter transforms the value before the `|`, like `{{ 'draft' | project_label }}`.
- A test answers yes or no after the word `is`, like `{% if 2 is project_positive %}`.
- A global is a variable every template can read, like `{{ project_name }}`.

Everything you add lives in your project's configuration, which only developers can change. Templates can call the helpers you define, but a template, editor or visitor can never pick which PHP code runs. That's what keeps this approach safe.

## Add the Configuration

Forest reads its settings from `config/forest.php` in your Craft project. Create that file with the contents below. If it already exists, add these four entries to the array it returns, merging them into any `functions`, `filters`, `tests` or `globals` entries that are already there. If the file is split by environment with keys such as `'*'` and `'production'`, add the entries inside `'*'` so every environment gets them.

```php
<?php

return [
    'functions' => [
        'project_greeting' => fn(string $name = 'guest') => 'Hello ' . $name,
    ],
    'filters' => [
        'project_label' => fn(string $value) => '[' . $value . ']',
    ],
    'tests' => [
        'project_positive' => fn($value) => is_int($value) && $value > 0,
    ],
    'globals' => [
        'project_name' => 'Forest Demo',
    ],
];
```

Each entry maps a name to what it does:

- `project_greeting` is a function that takes an optional `name` and returns “Hello” followed by the name, or “Hello guest” when no name is given.
- `project_label` is a filter that wraps whatever it receives in square brackets.
- `project_positive` is a test that's true only for whole numbers above zero.
- `project_name` is a global holding the text “Forest Demo”.

Every name starts with `project_`. Forest and other plugins add plenty of names of their own, and a prefix that's unique to your project keeps yours from colliding with them.

The `fn(...) => ...` syntax is a short PHP function. Anything that works as a PHP callable is fine here, so you can also point an entry at a method on one of your own classes once a helper grows beyond one line.

## Build a Test Page

Next, create a template that uses all four. In your project's `templates` folder, create `examples/forest-project.twig` with the following. Craft serves it at `/examples/forest-project`, the URL matching its path.

```twig
<h1>{{ project_name }}</h1>
<p>{{ project_greeting(name: 'Ada') }}</p>
<p>{{ project_greeting() }}</p>
<p>{{ '<em>draft</em>' | project_label }}</p>
<p>{{ 2 is project_positive ? 'Positive' : 'Other' }}</p>
```

The heading reads the global. The two greetings call the function, first with a name and then without one, so its default kicks in. The label line passes a piece of HTML through the filter, which you'll use in a moment to check escaping. The last line runs the test on the number 2.

## Check the Test Page

Templates remember the functions and filters they were compiled with, so before you look at the page, clear Craft's compiled templates. Go to **Utilities** → **Caches**, tick **Compiled templates** and click **Clear caches**, or run `php craft clear-caches/compiled-templates` from your project's root.

Now open `/examples/forest-project` on your site. You should see:

```text
Forest Demo
Hello Ada
Hello guest
[<em>draft</em>]
Positive
```

The label line is the important one. Your filter returned a plain string, so Twig escaped it before printing, and the `<em>` tags appear as text rather than turning the word “draft” italic. View the page's source and you'll see `[&lt;em&gt;draft&lt;/em&gt;]`. That's what you want for a helper that handles content, because any HTML or script in an editor's text is shown as text instead of being run.

If the page shows an error saying a function or filter is unknown, check that `config/forest.php` is in your project's `config` folder (not inside `templates`), that the names match exactly, and that you cleared the compiled templates. A PHP syntax error in the configuration file stops the whole site, so if every page fails, check the file for a missing comma or bracket.

## Deploy the Changes

Configuration files are deployed with your code. On each environment, clear compiled templates after the deployment and restart any long-running PHP workers, so every template picks up the new helpers.

If another plugin on a live site already uses one of your names, that plugin keeps it and your helper steps aside. Running `php craft forest/extensions` lists any clashes, and renaming your helper with a more specific prefix is usually the simplest fix.

## Return HTML or Read Template Variables

When a helper needs to return HTML, needs the current template's variables, or takes any number of arguments, it needs options such as `is_safe` or `needs_context`. [Project Extensions](../developers/project-extensions.md) explains each option, when it's safe to mark output as HTML, and how to add reusable collection macros the same way.
