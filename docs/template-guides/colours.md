# Colours

Sites often store a brand or theme colour once, perhaps in a Color field or a global set, and then need variations of it in templates, such as a darker hover state, a translucent overlay, a version in another CSS format, or a text colour that stays readable on top of it. Forest's colour operations take a colour as a string and return a new string (or, for components, a plain map of numbers), so you can print the result straight into a `style` attribute or a `<style>` block.

Every colour operation on this page works as a function and as a filter, except `contrast`, which is a function only. `light_color` and `dark_color` are Twig tests, used with `is`.

## Convert Between Formats

`color(value, format='hex')` reads a colour and returns it in the format you ask for. `color_components(value, format='rgba')` returns the same colour as a map of named channels, which is useful when you need a single value such as the alpha or the hue.

```twig
{{ color('red') }} {# #ff0000 #}
{{ '#ff000080' | color('rgba') }} {# rgba(255,0,0,0.5) #}
{{ color('red', 'oklch') }} {# oklch(62.8% 0.2577 29.23) #}

{% set channels = color_components('rgba(255,0,0,0.5)') %}
{{ channels.red }} / {{ channels.alpha }} {# 255 / 0.5 #}
```

The format you pass decides both the output syntax and the names in the component map:

| Format | Component names | Scale |
| --- | --- | --- |
| `hex` | red, green, blue | Two hexadecimal digits per channel. |
| `hexa` | red, green, blue, alpha | Hex channels, with alpha 0–1. |
| `rgb` | red, green, blue | Integers 0–255. |
| `rgba` | red, green, blue, alpha | RGB channels, with alpha 0–1. |
| `hsl` | hue, saturation, lightness | Hue 0–360, with saturation and lightness 0–100. |
| `hsla` | hue, saturation, lightness, alpha | HSL scales, with alpha 0–1. |
| `hsv` | hue, saturation, value | Hue 0–360, with saturation and value 0–100. |
| `cmyk` | cyan, magenta, yellow, black | Each 0–100. |
| `oklch` | lightness, chroma, hue | Lightness 0–100, chroma 0–0.5 and hue 0–360. |

Component values are rounded for display. Alpha has two decimal places, and OKLCH lightness, chroma and hue have two, four and two decimal places respectively. Hex-alpha output keeps the encoded alpha byte where the conversion allows it. The `hsv` and `cmyk` formats are handy for print or design-tool values, but browsers don't accept them as CSS colours.

### Colours Forest Can Read

Forest reads colour names such as `red`, `navy` and `rebeccapurple`, three- and six-digit hex, eight-digit hex with alpha such as `#ff000080`, the comma-separated `rgb()`, `rgba()`, `hsl()`, `hsla()`, `hsv()` and `cmyk()` forms, and the OKLCH form shown above. OKLCH lightness can be a percentage such as `60%`, or a plain number. A number from 0 to 1 is read the way CSS reads it, so `oklch(0.6 0.1 250)` has a lightness of 60%, and a larger number is read as a percentage. It doesn't read every modern CSS colour syntax, so space-separated values such as `rgb(255 0 0)` and OKLCH with an alpha channel are rejected rather than guessed at. An unsupported syntax, an out-of-range channel, a value that isn't a string (including `null`) or an unknown output format stops the template with an error that names the parameter.

When you convert a translucent colour to a format without alpha, such as `rgb` or `hex`, the colour is composited against white. For example, `color('rgba(255,0,0,0.5)', 'rgb')` returns `rgb(255,127,127)`, and so does `color('#ff000080', 'rgb')`, because eight-digit hex is treated the same way as `rgba()`. `luminance` and `contrast` reject any translucent colour. Choose an alpha-capable format (`hexa`, `rgba` or `hsla`) to keep the transparency, or use `color_flatten` (covered below) when you want to choose the background yourself. Don't rely on that white background for contrast checks.

## Adjust a Colour

A common task is deriving related colours from one base value, such as a hover state that's slightly darker than a button's normal colour. `lighten`, `darken`, `saturate`, `desaturate` and `brighten` each take an `amount` in percentage points, from −100 to 100, with a default of 10. `grayscale(value)` removes all saturation.

To blend colours, `mix(left, right, amount=50)` mixes two colours, where `amount` (0–100) is the weight given to the right-hand colour. `tint(value, amount=50)` mixes with white and `shade(value, amount=50)` mixes with black.

```twig
{% set brand = '#f97316' %}
<style>
    .button { background: {{ brand }}; }
    .button:hover { background: {{ brand | darken(10) }}; } {# #d65b05 #}
    .callout { background: {{ brand | tint(80) }}; } {# #fee3d0 #}
</style>

{{ brand | lighten(20) }} {# #fcaf79 #}
{{ brand | saturate(10) }} {# #ff7210 #}
{{ brand | desaturate(40) }} {# #c97c46 #}
{{ brand | brighten(10) }} {# #ff8d30 #}
{{ brand | grayscale }} {# #878787 #}
{{ brand | shade(30) }} {# #ae510f #}

{{ 'red' | mix('blue') }} {# #800080 #}
{{ mix('red', 'blue', 25) }} {# #bf0040 #}
```

These operations return the colour in a format related to the input, so a hex colour stays hex and an `hsl()` colour stays `hsl()`. They work on an opaque colour, though. A translucent input is composited against white first and comes back fully opaque, so `lighten('rgba(255,0,0,0.5)', 20)` returns `rgba(255,229,229,1)`. Eight-digit hex works the same way and stays eight-digit hex, with an alpha of `ff`. Apply `fade` afterwards when you need transparency.

## Make a Colour Translucent

An overlay on a hero image or a softer border often starts from an opaque brand colour. `fade(value, alpha)` sets the alpha to a value from 0 to 1. `fade_in(value, amount)` and `fade_out(value, amount)` add or subtract an amount from 0 to 1, and the result is kept between 0 and 1.

```twig
{{ fade('red', 0.5) }} {# rgba(255,0,0,0.5) #}
{{ 'rgba(255,0,0,0.5)' | fade_in(0.25) }} {# rgba(255,0,0,0.75) #}
{{ 'rgba(255,0,0,0.5)' | fade_out(0.25) }} {# rgba(255,0,0,0.25) #}
```

## Find a Complementary Colour

When a design needs an accent that stands out against the brand colour, `complement(value)` rotates the hue by 180 degrees, wrapping back to 0 after 360, and keeps fractional hues and transparency. Combined with `mix`, it gives you an accent colour from a single brand value.

```twig
{{ complement('blue') }} {# #ffff00 #}
{{ 'hsl(10.5,60%,50%)' | complement }} {# hsl(190.5,60%,50%) #}
```

## Change Individual Components

Sometimes only one part of a colour should change, such as giving a theme colour a fixed alpha for a backdrop. `color_with(value, components, format='rgba')` returns a new colour with selected components changed and leaves the others alone. Component names and ranges follow the format table above, and hex channels accept one or two hexadecimal digits. An unknown component name or an out-of-range value raises an error.

`color_flatten(value, background='#ffffff', format='rgb')` composites a translucent colour against a background you choose, then converts it. The background must be opaque. Use it when a translucent overlay sits on a known colour and you need the solid colour the visitor sees.

```twig
{{ color_with('red', {green: 255}, 'rgb') }} {# rgb(255,255,0) #}
{{ color_flatten('rgba(255,0,0,0.5)', 'black') }} {# rgb(127,0,0) #}
```

### Rotate a Hue by Any Angle

`complement` always turns the hue halfway round the colour wheel. To rotate it by another amount, read the current hue with `color_components`, add the degrees, wrap the total back into the 0–360 range and write the new hue with `color_with`. In this snippet, `value` is your colour and `degrees` is the rotation, which you set before it.

```twig
{# Assumes value and degrees are set, such as '#3366cc' and 150 #}
{% set channels = color_components(value, 'hsla') %}
{% set hue = channels.hue + degrees %}
{% set hue = hue - (hue / 360) | round(0, 'floor') * 360 %}
{% set rotated = color_with(value, {hue: hue}, 'hsla') %}

{{ rotated }}
```

Fractional degrees are kept, and because the snippet works in `hsla`, so is the alpha. With `value` set to `'#3366cc'` and `degrees` set to `150`, it prints `hsla(10,60%,50%,1)`.

## Contrast and Readability

Text needs enough contrast with its background to be readable. `luminance(value)` returns the WCAG relative luminance of a colour, from 0 (black) to 1 (white). `contrast(left, right)` returns the WCAG contrast ratio between two colours, from 1 to 21, and WCAG asks for at least 4.5 for normal body text.

The `light_color` and `dark_color` tests make the common choice of dark or light text for you. A colour is light when its luminance is above 0.179, and dark otherwise.

```twig
{{ contrast('black', 'white') }} {# 21 #}

{% set background = '#f97316' %}
{{ luminance(background) | round(2) }} {# 0.32 #}
{{ contrast(background, 'white') | round(2) }} {# 2.8 #}
<div style="background: {{ background }}; color: {{ background is light_color ? 'black' : 'white' }}">
    Sale ends Friday
</div>

{{ 'navy' is dark_color ? 'white' : 'black' }} {# white #}
```

Here the orange background is light, so the text is black, which gives a ratio of about 7.5 instead of 2.8 with white. The test picks the better of black and white, but some mid-tones don't reach 4.5 with either, so check `contrast(background, 'black')` or `contrast(background, 'white')` against 4.5 when the colour comes from a setting an editor can change.

Luminance and contrast need opaque colours, because the result depends on what shows through. A translucent input raises an error rather than assuming a background, so flatten it with `color_flatten` first. The `light_color` and `dark_color` tests return false for translucent or invalid input.

## Build a Gradient Between Colours

To build a gradient or a set of chart colours between colours you've chosen, mix them in a loop. Forest doesn't generate palettes for you, but this template spreads a requested number of colours across the stops you supply. It uses the same RGB mixing as `mix`, then converts each result to the requested format.

Supply at least two stops and an integer `steps` of 2 or more, as a smaller step count returns only the first stop. When the steps don't divide evenly between segments, the earlier segments get the extra colours.

```twig
{% set stops = ['#ff0000', '#00ff00', '#0000ff'] %}
{% set steps = 5 %}
{% set format = 'hex' %}
{% set colours = [color(stops | first, format)] %}

{% if steps >= 2 and stops | length >= 2 %}
    {% set segments = stops | length - 1 %}
    {% set perSegment = ((steps - 1) / segments) | round(0, 'floor') %}
    {% set remainder = (steps - 1) % segments %}
    {% set colours = [] %}

    {% for segment in 0..(segments - 1) %}
        {% set intervals = perSegment + (segment < remainder ? 1 : 0) %}

        {% for step in 0..intervals %}
            {% if segment == 0 or step > 0 %}
                {% set weight = intervals > 0 ? step / intervals * 100 : 0 %}
                {% set colours = colours | merge([color(mix(stops[segment], stops[segment + 1], weight), format)]) %}
            {% endif %}
        {% endfor %}
    {% endfor %}
{% endif %}

{{ colours | join(', ') }}
{# #ff0000, #808000, #00ff00, #008080, #0000ff #}
```

The result is five colours running from red through green to blue. Change `steps` for more or fewer colours, and `format` to `'rgba'` or `'hsl'` to get those formats instead.
