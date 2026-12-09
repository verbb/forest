# Units

Product pages, recipes and specifications often store a measurement in one unit and need to show it in another, such as a board length entered in centimetres that should also appear in inches. Forest converts those measurements in your templates, taking ordinary numbers and returning numbers, so the value can come from a Number field, an API response or a value you set in Twig. It doesn't add a measurement field to Craft. `unit_convert`, `units` and `number_fraction` work as functions and as filters, and `unit_quantities` is a function only.

Keep each value together with its unit. The number `12` alone doesn't say whether it means centimetres or inches, and converting it from the wrong unit gives a confident but wrong answer.

## Convert a Measurement

`unit_convert(value, from, to, quantity=null)` converts an integer or float from one unit to another unit of the same physical quantity, such as two lengths or two masses, and returns a float.

```twig
{{ unit_convert(100, 'cm', 'm') }} {# 1 #}
{{ 1 | unit_convert('ft', 'm') }} {# 0.3048 #}
{{ unit_convert(0, 'C', 'F') | round(2) }} {# 32 #}
```

Forest works out the quantity from the units themselves, trying each quantity in turn and using the first one that knows both unit names. A few names belong to more than one quantity, such as `m`, which is a metre and also a minute. Pass `quantity` to limit the conversion to the quantity you mean, as in `unit_convert(90, 'm', 's', 'time')`, so a pair of units from elsewhere raises an error instead of converting. Numeric strings and booleans raise an error, so convert text to a number first.

Temperature conversions include the offsets between Celsius, Fahrenheit and Kelvin. Some conversion factors are themselves rounded, so 36 km/h becomes 10.000008 m/s rather than exactly 10. Forest doesn't round results for you, so choose a display precision with `round` or `number_format`, and use a tolerance rather than exact equality when you compare converted values.

An unknown unit, a unit from a different quantity, a non-finite input and a result too large for a float all raise a template error. The conversion uses ordinary floating-point arithmetic. It isn't arbitrary-precision scientific arithmetic, and it doesn't check whether a value is physically plausible.

## Discover Quantities and Units

`unit_quantities()` returns the quantities Forest can convert: `acceleration`, `angle`, `area`, `electricCurrent`, `energy`, `length`, `luminousIntensity`, `mass`, `pressure`, `quantity`, `solidAngle`, `temperature`, `time`, `velocity` and `volume`. Here, `quantity` means an amount of substance in moles. Power, currency and digital storage aren't available.

```twig
{{ unit_quantities() | join(', ') }}
```

`units(quantity, aliases=false)` returns the units for one quantity, as a map from each unit's symbol to its first descriptive name (or the symbol itself when there's no name). Set `aliases` to `true` to get every name for each unit as a list. Symbols and names are case-sensitive, so `m` and `M` can mean different units. The exact list of names depends on the installed version of the unit library Forest uses.

This builds a menu that lets a visitor choose a display unit for lengths:

```twig
<label for="display-unit">Show lengths in</label>
<select id="display-unit" name="displayUnit">
    {% for symbol, label in units('length') %}
        <option value="{{ symbol }}">{{ label }} ({{ symbol }})</option>
    {% endfor %}
</select>
```

Each option shows a name and symbol, such as “meter (m)”. You can't add your own units or conversion rules.

## Add and Subtract Measurements

To add measurements in different units, convert each one to a common unit first, then use ordinary Twig arithmetic. Storing each measurement as a small record with `value` and `unit` keeps the unit from getting lost along the way.

```twig
{% set board = {value: 120, unit: 'cm'} %}
{% set extra = {value: 1, unit: 'ft'} %}
{% set total = board.value + unit_convert(extra.value, extra.unit, board.unit) %}

<p>Total: {{ total | number_format(2) }} {{ board.unit }}</p>

{% set boxLength = {value: 60, unit: 'in'} %}
{% set boxInCm = unit_convert(boxLength.value, boxLength.unit, board.unit) %}

{% if total <= boxInCm + 0.01 %}
    <p>The board fits in the box.</p>
{% endif %}
```

This prints “Total: 150.48 cm”, because one foot is 30.48 cm. The box check converts the 60-inch box to centimetres (152.4 cm) before comparing, so the template prints “The board fits in the box.” The small tolerance means a board that matches the box exactly still fits, even if the conversion leaves a tiny rounding error, which is the safe way to compare floating-point results. Choose a tolerance that suits the precision of your source measurements.

Subtraction works the same way. Temperature needs extra care, because a reading (it's 10 °C outside) and a difference (it got 10 degrees warmer) convert differently. `unit_convert` converts readings. To convert a difference, convert two readings and subtract them. For example, `unit_convert(10, 'C', 'F') - unit_convert(0, 'C', 'F')` gives 18, the Fahrenheit equivalent of a 10-degree Celsius change.

## Display Fractions

Imperial measurements are often written as fractions, such as `1 1/2 in`. `number_fraction(value, maxDenominator=1000000)` returns a signed mixed fraction for display.

```twig
{{ number_fraction(-2.5) }} {# -2 1/2 #}
{{ (1 / 3) | number_fraction }} {# 1/3 #}
{{ unit_convert(3.81, 'cm', 'in') | number_fraction(16) }} in {# 1 1/2 in #}
```

`maxDenominator` is an integer from 1 to 1,000,000. Forest picks the nearest fraction whose denominator is no larger than that bound, so a `maxDenominator` of 16 can return thirds or fifths as well as sixteenths. It's a display approximation rather than a fixed increment. Values must be finite numbers between −10¹² and 10¹².

Whole numbers, including zero, have no fraction part, and an approximation can round up to the next whole number, so `number_fraction(0.999, 16)` returns `1`. When a measurement must use fixed sixteenth-inch steps, round to the nearest sixteenth first:

```twig
{% set inches = 2.33 %}
{{ ((inches * 16) | round / 16) | number_fraction(16) }} {# 2 5/16 #}
```

The [Product Measurements](../user-guides/product-measurements.md) user guide puts conversions, totals and fractions together in one complete template.
