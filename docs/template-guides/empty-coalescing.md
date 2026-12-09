# Empty Coalescing

Optional content fields are often empty rather than missing. An entry's summary field might hold an empty string, and a list of related entries might be empty. Twig's `??` operator only falls back when a value is undefined or `null`, so an empty string slips through and leaves a gap on the page. Forest adds the `???` operator for this case. It returns the left value when that value is defined and not empty, and otherwise evaluates the right value.

```twig
{% set title = '' %}
{{ title ??? missing.heading ??? 'Untitled' }}
{# Untitled #}
```

Here `title` is an empty string and `missing` isn't defined at all, so the expression moves on to the final fallback and prints “Untitled”. You can chain as many fallbacks as you need, and Forest stops at the first value that isn't empty.

## What Counts as Empty

`???` uses the same rules as Twig's `empty` test.

| Left value | Result |
| --- | --- |
| Undefined variable or attribute, `null`, `false`, `''`, `[]` | Right value |
| `0`, `0.0`, `'0'`, a whitespace-only string | Left value |
| A non-empty array or any other non-empty value | Left value |

Zero counts as a real value, so a field holding `0` is printed rather than replaced. As with `empty`, a countable object uses its count, other iterable objects are checked by iterating over them, and an object that can be converted to a string is checked by its string value. Checking an iterator can use it up, so convert a one-time iterator to an array or collection before you coalesce it and use it again. Sandbox permissions still apply to attribute access and string conversion.

## Evaluation and Precedence

Forest evaluates the left expression once and evaluates the fallback only when it's needed, so an expensive fallback, such as an element query, runs only when the field is empty. With `strict_variables` enabled, an undefined variable or attribute in the left-hand chain (such as `entry.summary`) falls back rather than raising an error. Undefined variables used as function arguments or dynamic keys still raise errors, as do exceptions thrown by your own code. Autoescaping stays active, and values already marked safe keep Twig's normal behaviour.

`???` is right-associative with precedence 300, the same as Twig 3's `??` operator. Filters bind more tightly, so put the expression in parentheses before applying a filter to the result:

```twig
{{ (entry.heading ??? 'Untitled') | upper }}
```

Without the parentheses, `upper` would only apply to `'Untitled'`. Concatenation, comparisons and arithmetic bind more loosely than `???`, so `entry.heading ??? 'Untitled' ~ ' | Journal'` already reads as the heading or fallback followed by the suffix. Parentheses there are optional but can make a long expression easier to read.

The final fallback is returned exactly as written, including an empty string or `false`. If you want a chain of empty values to produce `null`, end it with `??? null`, as in `first ??? second ??? null`.

Twig's `default` filter uses the same empty-value rules, but it's a filter applied to a value rather than an operator that skips evaluating its fallback. Forest adds `???` as an operator only, without an equivalent function.

## When Another Extension Defines the Operator

If another Twig extension already declares a `???` operator, including one declared through Twig's older `getOperators()` method, Forest leaves the operator with that extension. Forest's [`collisionPolicy`](../get-started/configuration.md#collisionpolicy) setting applies, so `warn` records the clash and `error` stops rendering. The other extension's operator may evaluate its operands differently from Forest's.

To leave the operator for a registration Forest can't detect, reserve it in `config/forest.php` with the [`reservedNames`](../get-started/configuration.md#reservednames) setting, as `'reservedNames' => ['operator' => ['???']]`. Only the exact `???` token can be reserved, and you can't define your own operators through Forest's configuration.

Twig compiles operators into cached templates. After installing, removing or changing an extension that provides `???`, clear Craft's compiled templates and restart any long-running PHP workers. Forest checks which extension owns the operator only when a template compiles, so a template compiled before the change keeps the operator it was compiled with until you clear the cache.
