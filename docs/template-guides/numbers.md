# Numbers

Twig's `number_format` filter covers ordinary decimal display. Forest adds helpers for short labels such as “1.2K views”, for ordinals such as “22nd”, for keeping a value within limits, and for checking whether a value falls in a range. Mixed fractions such as `1 1/2` and unit conversions are covered in the [Units](units.md) guide. These helpers accept integers and floats only. Numeric strings, booleans, `null`, arrays, infinity and NaN raise an error, so convert text such as `'1200'` to a number before you pass it in. Each helper works as a function and as a filter.

## Compact Numbers

Large counts are easier to scan when they're abbreviated, such as view counts on a video card or follower numbers in a profile header. `number_compact(value, decimals=1, locale=null, style='short')` produces that abbreviated label for a locale. In the first line below, `video.views` stands for any number you already have, such as a Number field.

```twig
<p>{{ video.views | number_compact }} views</p>
{{ 1234 | number_compact }} {# 1.2K #}
{{ number_compact(1200000, 1, 'en', 'long') }} {# 1.2 million #}
{{ number_compact(1200, locale: 'fr') }} {# 1,2 k #}
```

`decimals` is the maximum number of decimal places, from 0 to 6, and trailing zeros are left out, so `15300 | number_compact(0)` gives `15K` and `1234567 | number_compact(2)` gives `1.23M`. Set `style` to `long` for words instead of abbreviations. The locale defaults to the current site's language and accepts language and language-region forms such as `en`, `en_AU` and `fr-FR`.

The wording, rounding and suffixes come from the locale data installed with PHP's `intl` extension. For example, 999950 at one decimal place becomes `1M` in English, French separates the number from its suffix with a non-breaking space, and some locales don't abbreviate thousands at all. A locale without its own data can fall back to a more general one. The result is a rounded label for display, so keep the original number for any calculation or storage.

## Ordinal Numbers

`number_ordinal(value, locale=null)` writes an integer as an ordinal for a locale, such as a ranking, a floor number or the day in “the 3rd of May”:

```twig
<p>Finished {{ result.position | number_ordinal }}</p>
{{ 22 | number_ordinal }} {# 22nd #}
{{ number_ordinal(3, 'fr') }} {# 3e #}
{{ 3 | number_ordinal('de') }} {# 3. #}
```

The value must be an integer. Like `number_compact`, the locale defaults to the current site's language, and the suffixes come from the locale data in PHP's `intl` extension.

## Clamp a Value

`number_clamp(value, minimum, maximum)` keeps a number within a range. A value below the minimum returns the minimum, a value above the maximum returns the maximum, and anything in between is returned unchanged. It's handy when a score or a quantity from content must stay within what a design can show, such as a rating bar from 0 to 100, where `entry.score` might be a Number field that editors can set higher.

```twig
{{ number_clamp(15, 0, 10) }} {# 10 #}
{{ 5.5 | number_clamp(0, 10) }} {# 5.5 #}
<div class="rating" style="width: {{ entry.score | number_clamp(0, 100) }}%"></div>
```

An empty Number field is `null`, which these helpers reject, so give it a fallback such as `(entry.score ?? 0) | number_clamp(0, 100)` when the field is optional. The result keeps the integer or float type of whichever value was chosen, the input or a bound. The minimum can't be larger than the maximum, but the two can be equal.

## Check a Range

A shop might offer free delivery on orders from $50 to $500, with larger orders quoted separately. `number_between(value, minimum, maximum, inclusive=true)` returns whether a number falls within a range like that. By default, the boundaries count as inside. Set `inclusive` to `false` to exclude both boundaries.

In this example, `cart.total` is the order total as a number:

```twig
{% if number_between(cart.total, 50, 500) %}
    <p>Your order qualifies for free delivery.</p>
{% endif %}

{% if 500 | number_between(50, 500, false) %}
    Inside
{% else %}
    Boundary
{% endif %}
```

A total of exactly $50 or $500 qualifies for free delivery, because the boundaries are included by default. The second check prints “Boundary”, because 500 is on the edge of the range and the boundaries are excluded. Integers are compared without first converting them to floats, so large whole numbers compare exactly. Comparisons that mix integers and floats follow PHP's normal numeric rules, including the usual float precision limits.
