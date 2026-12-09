# Product Measurements

A timber yard's product page lists each board's cutting measurements, but its suppliers don't all use the same units. You'll build a small cutting list that shows a board's length in centimetres and in inches, adds an allowance that was measured in feet, and prints a trim width as a fraction of an inch. Along the way you'll convert between units, add measurements that started in different units, and display the results with sensible precision.

You need Forest installed and access to your Craft site's `templates` folder. The example supplies its own sample measurements, so you don't need any fields, sections or entries. Once the page works, the last section explains how to swap in values from your own content.

## Measurements Have Two Parts

A measurement is a number plus the unit that gives the number its meaning. “120” on its own could be centimetres, inches or millimetres, and adding it to a value in feet only makes sense once both are in the same unit. Throughout this guide each measurement is kept as a small record with a `value` and a `unit`, such as `{value: 120, unit: 'cm'}`, so the unit is never lost.

Forest's `unit_convert(value, from, to)` takes a number and two unit symbols and returns the converted number. For example, `unit_convert(1, 'ft', 'cm')` returns `30.48`. The result is a plain number, so you can add, subtract and compare it with ordinary Twig arithmetic. The [Units](../template-guides/units.md) guide lists the supported quantities and unit names.

Keep the full, unrounded numbers for calculations, and only round when you print them. Rounding halfway through a calculation lets small errors add up.

## Build the Cutting List

Create a file at `templates/product-measurements.twig` and paste in this complete template:

```twig
{% set board = {value: 120, unit: 'cm'} %}
{% set extra = {value: 1, unit: 'ft'} %}
{% set extraCm = unit_convert(extra.value, extra.unit, 'cm') %}
{% set totalCm = board.value + extraCm %}
{% set inches = unit_convert(board.value, board.unit, 'in') %}
{% set trimInches = unit_convert(3.81, 'cm', 'in') %}

<article>
    <h1>Cutting List</h1>
    <p>Board: {{ board.value | number_format(2) }} cm</p>
    <p>Inches: {{ inches | number_format(2) }} in</p>
    <p>With allowance: {{ totalCm | number_format(2) }} cm</p>
    <p>Trim: {{ trimInches | number_fraction(16) }} in</p>
</article>
```

The rest of this section walks through it from top to bottom.

### The Sample Measurements

`board` is a 120 cm board and `extra` is a one-foot allowance. They're in different units on purpose, because that's the situation conversion solves.

### Converting and Adding

`extraCm` converts the allowance from feet to centimetres, which gives 30.48. Now both values are in centimetres, so `totalCm` adds them to get 150.48.

`inches` converts the board's length to inches. It reads the unit from the record (`board.unit`) rather than assuming `'cm'`, so the line keeps working if you change the board's unit later.

### A Fraction of an Inch

`trimInches` converts a 3.81 cm trim width to inches, which is exactly 1.5. Woodworkers usually read that as a fraction, so the template prints it with `number_fraction(16)`, which finds the closest fraction with a denominator of 16 or less and shows “1 1/2”.

### Printing the Results

The paragraphs print each value. `number_format(2)` is Twig's own filter, and it rounds the number to two decimal places for display only, leaving `totalCm` and the other variables at full precision.

## Check the Measurements

Craft serves a template in the `templates` folder at the URL that matches its path, so visit `/product-measurements` on your development site. You should see:

```text
Cutting List
Board: 120.00 cm
Inches: 47.24 in
With allowance: 150.48 cm
Trim: 1 1/2 in
```

If the page shows an error mentioning `unit_convert`, a unit symbol is misspelled or the two units measure different things, such as a length and a mass.

To see the conversions respond, change the board's value from 120 to 100 and reload. The inches line should become 39.37 in, and the total with the same allowance should become 130.48 cm.

## Choose Useful Precision

Two decimal places suits centimetres and inches on a cutting list, but choose whatever your readers need. Because `number_format` only affects what's printed, you can show different precision in different places without changing the calculations.

`number_fraction(16)` finds the closest fraction with a denominator of at most 16, which means it can also return thirds or fifths. When a measurement must be marked in sixteenths specifically, multiply the inches by 16, round, divide by 16, and then format it. For example, `((2.33 * 16) | round / 16) | number_fraction(16)` gives “2 5/16”.

Converted values are floating-point numbers, which can differ from a hand calculation in the last few decimal places. If you compare two converted measurements, check that their difference is smaller than a tolerance that matches how precisely the boards were measured, such as `(a - b) | abs < 0.01`, instead of testing them with `==`.

## Use Measurements From Your Entries

To use real product data, replace the two sample records with values from your content, keeping a number and a unit in each. For example, if your product entries have a Number field with the handle `boardLength` that's always in centimetres, use `{% set board = {value: entry.boardLength, unit: 'cm'} %}` in the product section's entry template, where Craft provides the `entry` variable. Change the handle to match your field. If that template starts with `{% extends %}`, put the code inside the block your layout prints, such as `{% block content %}`, because a template that extends a layout can only output content from inside its blocks.

Keep values as numbers rather than strings that include the unit. If a source gives you text such as `"120 cm"`, split it into the number and the unit, and check both, before converting. `unit_convert` rejects numeric strings and unknown units with an error, rather than guessing, so test a bad value on your development site to see how it's reported. An empty Number field is `null`, which `unit_convert` also rejects, so check that the field has a value before you convert it.

Convert every measurement to the same unit before adding or subtracting. Other quantities work the same way, such as `unit_convert(2, 'kg', 'lb')` for mass. If a unit symbol could belong to more than one quantity, pass the quantity as a fourth argument, such as `'mass'`.

Open a product entry and check that its cutting list matches the board length entered in the control panel. Forest converts values in templates and doesn't add a measurement field to Craft, so your content keeps whatever field type you already use for the numbers.
