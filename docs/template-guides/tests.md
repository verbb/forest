# Tests

Before you use a value, it often helps to know what kind of value it is. A field might hold an email address that should become a `mailto:` link, an editor might paste a URL into a plain text field, or an API might return a number that could be infinite. Forest adds Twig tests for these checks, used with Twig's `is` syntax.

In this example, `entry.contact` is a Plain Text field where editors enter either an email address or other contact text:

```twig
{% if entry.contact is email %}
    <a href="mailto:{{ entry.contact }}">{{ entry.contact }}</a>
{% else %}
    {{ entry.contact }}
{% endif %}
```

When `entry.contact` is a valid email address, the template links it, and otherwise it prints the text as it is. Every Forest test returns false for input it doesn't support, including `null`, so you don't need a separate check for an empty field. These are tests only, with no function or filter forms. The `light_color` and `dark_color` tests, which choose readable text for a background colour, are covered in [Colours](colours.md#contrast-and-readability).

## Check Text Formats

These tests check that a string is written correctly. They don't look anything up, so `email` won't tell you whether a mailbox exists and `domain` won't tell you whether a domain is registered or reachable. They all require a string, and return false for numbers, arrays and objects.

| Test | Accepted syntax |
| --- | --- |
| `email` | PHP's email-address syntax. |
| `url` | An absolute `http` or `https` address with a host, including internationalised domain names. |
| `uri` | Any relative or absolute URI reference, including `''`. Raw whitespace, control characters, backslashes and malformed percent escapes are rejected. |
| `json` | Any valid JSON value, including strings, numbers, booleans and `null`. |
| `uuid` | Canonical hyphenated hexadecimal groups in either case, including the nil UUID. |
| `ulid` | 26 uppercase characters from the Crockford alphabet, with a first character from 0 to 7. |
| `utf8` | Valid UTF-8, including empty text. |
| `hexadecimal` | One or more hex digits in either case, without a `0x` prefix. Odd lengths are valid. |
| `base32` | RFC 4648 uppercase alphabet with exact padding and zero unused bits. Empty text is valid. |
| `base64` | The standard RFC 4648 alphabet with canonical padding and unused bits. Empty text is valid. |
| `ip`, `ipv4`, `ipv6` | PHP's IP-address syntax. |
| `domain` | A DNS hostname with at least two labels, such as `example.com`. |
| `hostname` | A DNS hostname, allowing a single label such as `localhost`. |

Each test answers for the text exactly as it's written:

```twig
{{ 'https://example.com/about' is url ? 'yes' : 'no' }} {# yes #}
{{ '/about' is url ? 'yes' : 'no' }} {# no #}
{{ '/about' is uri ? 'yes' : 'no' }} {# yes #}
{{ '550e8400-e29b-41d4-a716-446655440000' is uuid ? 'yes' : 'no' }} {# yes #}
{{ '01ARZ3NDEKTSV4RRFFQ69G5FAV' is ulid ? 'yes' : 'no' }} {# yes #}
{{ 'Zoë' is utf8 ? 'yes' : 'no' }} {# yes #}
{{ '0xc0ffee' is hexadecimal ? 'yes' : 'no' }} {# no #}
{{ 'JBSWY3DP' is base32 ? 'yes' : 'no' }} {# yes #}
{{ 'SGVsbG8' is base64 ? 'yes' : 'no' }} {# no #}
{{ '::1' is ip ? 'yes' : 'no' }} {# yes #}
{{ '::1' is ipv4 ? 'yes' : 'no' }} {# no #}
{{ 'localhost' is domain ? 'yes' : 'no' }} {# no #}
{{ 'localhost' is hostname ? 'yes' : 'no' }} {# yes #}
```

The `base64` line fails because the padding is missing, and `SGVsbG8=` passes.

A common use is checking text that came from outside the site before you decode or print it. Here `settings` is a string from an API response that should hold JSON, and `server` is an IP address stored in a field. An IPv6 address needs square brackets when it appears in a URL, so the test decides whether to add them.

```twig
{% if settings is json %}
    {% set options = settings | json_decode %}
{% endif %}

{% set host = server is ipv6 ? '[' ~ server ~ ']' : server %}
<a href="http://{{ host }}:8080/">Open the status page</a>
```

`url` is the stricter of the two link tests, and usually the one you want before printing a visitor-supplied website address. `uri` accepts any scheme, including `javascript:`, because it only checks syntax. Don't treat a passing `uri` test as proof that a link is safe to put in an `href`.

The `domain` and `hostname` tests convert internationalised names using the UTS 46 rules, so `bücher.de` passes. They allow a trailing root dot, enforce the DNS limits on label and name length, and reject underscores. Passing them says nothing about whether a name exists or is suitable for a security policy.

## Check a Link Points to Another Site

`external_url` checks whether a link goes to a host other than your own, such as for adding an icon or `rel` attributes to links that leave the site. It's true for an absolute `http` or `https` URL, or a protocol-relative one such as `//cdn.example.com/app.js`, whose host isn't one of your sites' hosts:

```twig
{% set external = link.url is external_url %}
<a href="{{ link.url }}"{% if external %} rel="noopener" target="_blank"{% endif %}>{{ link.text }}</a>

{{ '/about' is external_url ? 'yes' : 'no' }} {# no #}
{{ 'https://craftcms.com' is external_url('https://verbb.io') ? 'yes' : 'no' }} {# yes #}
```

Forest compares hosts only, ignoring letter case, the scheme, the port and a trailing dot. Every site's base URL counts as your own, so a link between two of your sites on different domains isn't external, and so does the host of the current request. To compare against one particular address, pass it as the argument, as the last line does. A subdomain such as `shop.verbb.io` is a different host from `verbb.io`. Relative URLs, `mailto:` and `tel:` links and anything that isn't a valid URL are never external.

## Check a Number Is Finite

A float worked out in a template can end up infinite or NaN, for example after an overflow, and printing it shows `INF` or `NAN`. `finite`, `infinite` and `nan` check integers and floats. They never accept numeric strings, so `'1.5' is finite` is false. `finite` excludes both infinity and NaN, which makes it a good guard before arithmetic or display.

Here `score` is a float calculated earlier in the template:

```twig
{% if score is finite %}
    {{ score | number_format(1) }}
{% endif %}
```

To see each test at work, this example overflows a float on purpose:

```twig
{% set overflow = 1e308 * 10 %}
{{ overflow is infinite ? 'yes' : 'no' }} {# yes #}
{{ (overflow - overflow) is nan ? 'yes' : 'no' }} {# yes #}
{{ overflow is finite ? 'yes' : 'no' }} {# no #}
```

## Check Rich Text Has Content

`meaningful_html` checks whether HTML has something a visitor would see. It's useful for rich-text fields, where an editor can leave behind an empty paragraph or a stray `&nbsp;` that would otherwise print an empty wrapper.

```twig
{% if entry.body is meaningful_html %}
    <section class="body">{{ entry.body }}</section>
{% endif %}
```

The test accepts an HTML string or Twig `Markup`. It passes when there's visible text other than whitespace, or an element that means something without text. Those elements are media and embeds (`img`, `picture`, `video`, `audio`, `iframe`, `embed`, `object` and `canvas`), form controls (`input`, `select`, `textarea`, `button`, `label`, `option`, `optgroup`, `datalist`, `output`, `meter` and `progress`), table cells (`td` and `th`), any SVG or MathML element, an `<i>` with a `class`, which is the usual way to write an icon, and any element with an `aria-label`, `aria-labelledby`, `role` or `aria-live` attribute, such as a labelled icon link, and any custom element (a name with a hyphen, such as `<lite-youtube>`). So an empty table still passes, because its cells count. Comments, the text inside `script` and `style` elements, and whitespace (including non-breaking spaces) don't count, so `<p>&nbsp;</p>` fails. Malformed fragments return false. The test only checks for content and doesn't sanitise the HTML.

## Check a Regex Pattern Compiles

When editors can enter a pattern in a settings field, check it before you use it with Forest's regex filters. `regex` checks whether a string is a valid PCRE pattern, and returns false for an invalid pattern without printing warnings. It doesn't match the pattern against any of your content, and a valid pattern that later hits a recursion or backtracking limit while matching still counts as valid.

```twig
{% if pattern is regex %}
    The pattern compiles.
{% endif %}
```
