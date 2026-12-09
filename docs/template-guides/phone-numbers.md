# Phone Numbers

Contact pages, store locators and staff profiles often show telephone numbers that editors type in many styles. Forest's phone helpers parse those strings, check them against international numbering rules, format them consistently and turn them into `tel:` links that phones can dial. Every phone helper works as a function, and all except `phone_regions` also work as a filter, with the number or text as the filter's input.

A number written in local form needs a country to make sense. `020 7031 3000` is a London number when read with the region `GB`, while `+44 20 7031 3000` carries its own calling code and needs no region. Regions are two-letter country codes, written in either case. When you don't pass a region, every helper falls back to the country of the site's language, so a site in `en-AU` reads local numbers as Australian. A site language with no country, such as plain `en`, has no fallback, so pass a region there. Forest never guesses a region from the visitor or the server.

## Parse and Validate a Number

`phone_parse(value, region=null)` returns a map describing the number, or `null` when the string can't be parsed as a phone number at all.

```twig
{% set phone = phone_parse('020 7031 3000 ext. 123', 'GB') %}

{% if phone and phone.valid %}
    <a href="{{ phone.uri }}">{{ phone.international }}</a>
{% endif %}
```

This prints a link to `tel:+44-20-7031-3000;ext=123` labelled `+44 20 7031 3000 x123`. The map contains these keys:

- `callingCode`, the integer calling code, such as `44`.
- `nationalNumber`, the national number as a string, keeping any leading zeros.
- `extension`, a string, or `null` when there's no extension.
- `region`, the country code, `001` for non-geographic services, or `null`.
- `type`, one of `fixed_line`, `mobile`, `fixed_line_or_mobile`, `toll_free`, `premium_rate`, `shared_cost`, `voip`, `personal_number`, `pager`, `uan`, `voicemail` or `unknown`.
- `valid` and `possible`, booleans described below.
- `e164`, `national`, `international` and `uri`, the number in each display format.

Parsing successfully doesn't mean the number is valid, which is why the example checks `phone.valid` too. `phone_valid(value, region=null, forRegion=null)` checks the number against its country's numbering-plan rules. Passing `forRegion` also requires it to be valid for that particular country, which is separate from the region used to read the number. It's called `forRegion` because it names the country the number must belong to, while `fromRegion` in other phone operations names the country someone dials from. `phone_possible(value, region=null)` makes a looser check that the number has a plausible length. Both return `false` for strings that can't be parsed.

```twig
{{ phone_valid('020 7031 3000', 'GB') ? 'Valid' : 'Not valid' }} {# Valid #}
{{ phone_valid('020 7031 3000', 'GB', 'US') ? 'Valid' : 'Not valid' }} {# Not valid #}
{{ '+44 20 7031 300' | phone_valid ? 'Valid' : 'Not valid' }} {# Not valid #}
{{ '+44 20 7031 300' | phone_possible ? 'Possible' : 'Not possible' }} {# Possible #}
```

The last two lines check a London number with a digit missing. It's still a plausible length, so it's possible without being valid.

A valid result or a type tells you the number fits the numbering plan, not that it's assigned, reachable or owned by a particular person. Short emergency and service codes aren't validated by these helpers.

## Choose a Display or Dialling Format

Showing every number in the same style makes a contact page easier to scan, whatever style editors typed. `phone_format(value, format='international', region=null, fromRegion=null, withFormatting=true)` returns the number as a string, or `null` when it can't be parsed. The formats are `international`, `national`, `e164`, and `rfc3966` (or its alias `tel`). E.164 is the compact international form used by many APIs and has no extension. RFC 3966 produces a `tel:` URI that keeps the extension.

```twig
{{ phone_format('020 7031 3000', 'international', 'GB') }} {# +44 20 7031 3000 #}
{{ '+44 20 7031 3000' | phone_format('national') }} {# 020 7031 3000 #}
{{ phone_format('+44 20 7031 3000', 'e164') }} {# +442070313000 #}
```

Two more formats show how someone in a particular country would dial the number. `out_of_country` adds the international dialling prefix for that caller, and `mobile` gives the form to dial from a mobile phone there. Both dial from the site's country unless you pass a `fromRegion`, and need one on a site whose language has no country. `withFormatting` controls spacing for the `mobile` format only, and the `mobile` format returns an empty string when the number can't be dialled that way.

```twig
{{ phone_format('+44 20 7031 3000', 'out_of_country', fromRegion: 'US') }}
{# 011 44 20 7031 3000 #}
```

Formatting doesn't validate the number, so a parsed but invalid number is still formatted. Check `phone_valid` first when only valid numbers should be shown.

## Render Telephone Links

`phone_link(value, region=null, label=null, attributes=[])` returns a complete link for a valid number, or `null` for an invalid one. The label defaults to the original input string, which is also used when the label is empty or only whitespace, such as a blank label field. The result is already safe HTML, with the label and attribute values escaped, so it doesn't need the `raw` filter.

```twig
{{ phone_link('020 7031 3000', 'GB', 'Call our office', {class: 'contact-phone'}) }}
```

This prints `<a href="tel:+44-20-7031-3000" class="contact-phone">Call our office</a>`. Attribute values must be scalars or `null`. Forest sets the `href` itself, and rejects event-handler attributes such as `onclick`, inline `style`, and URL attributes such as `href` and `src`. The label is always treated as text, never as HTML.

`phone_linkify(text, region=null, attributes=[], limit=100)` finds valid numbers in **plain text** and links each one, escaping everything else. Any HTML tags in the input are shown as text, so use individual `phone_link` calls inside authored HTML rather than passing rich-text content to `phone_linkify`. Once it reaches the limit, it stops adding links and leaves the rest of the text as it was.

```twig
{{ phone_linkify('Call +44 20 7031 3000 or email us.', attributes: {class: 'phone'}) }}
```

This prints `Call <a href="tel:+44-20-7031-3000" class="phone">+44 20 7031 3000</a> or email us.`

## Find Numbers in Text

To pull numbers out of free text, such as an address block or a short bio, search the text rather than parsing it as one number. `phone_find(text, region=null, limit=100)` returns a list of matches, each a map of `start`, `length`, `raw` (the text as written) and `phone` (a map in the same shape as `phone_parse` returns). Offsets and lengths count Unicode code points, not bytes or visible characters. Only valid numbers are returned.

```twig
{% for match in phone_find('London: +44 20 7031 3000') %}
    <p>{{ match.phone.international }}</p>
{% endfor %}
```

The limit must be an integer from 1 to 1,000. `phone_find` and `phone_linkify` accept at most 65,536 bytes of text and stop after 10,000 failed attempts to read a candidate number, which keeps work bounded on malformed content. They suit passages such as an address block or a short article, and aren't an exhaustive scanner for long documents.

## Regions and Number Details

A form that asks for a country before a phone number needs the list of countries and their calling codes. `phone_regions(locale=null)` returns every supported region, keyed by its two-letter country code and ordered by that code. Each item has a `region`, `callingCode` and `countryName`. Here `region` is the two-letter code such as `AU` and `callingCode` is the integer such as `61`, the same keys `phone_parse` uses. The locale sets the language of the country names. Use Twig's `sort` filter if you'd rather order the list by name.

```twig
<label for="phone-region">Country</label>
<select id="phone-region" name="phoneRegion">
    {% for region in phone_regions() %}
        <option value="{{ region.region }}">{{ region.countryName }} (+{{ region.callingCode }})</option>
    {% endfor %}
</select>
```

On an English-language site, the option for Australia reads “Australia (+61)” and has the value `AU`.

`phone_info(value, kind='description', region=null, locale=null, fromRegion=null)` looks up one extra detail about a valid number. The `description` kind returns a geographic label such as a city, `carrier` returns the original carrier's name, and `timezones` returns a list of timezone names. Descriptions and carriers can be an empty string when no label exists, and the timezone list can contain `Etc/Unknown`. An invalid number returns `null`. `fromRegion` describes where the reader is. When it names a different country from the number's, the description is the number's country rather than a city. It doesn't affect parsing.

```twig
{{ phone_info('+44 20 7031 3000') }} {# London #}

{% set zones = phone_info('+44 20 7031 3000', 'timezones') %}
{{ zones | join(', ') }} {# Europe/London #}
```

These details come from offline tables that load only when you call `phone_info`. They describe how numbers were allocated, not where a person is now, and a carrier label may be out of date after someone moves their number to another carrier. No lookups happen over the network while a template renders.

All numbering data comes from the libphonenumber release installed with Forest, and Composer updates bring new data. Forest works with versions 8 and 9 of that library, and version 8's older data can give different results for recently changed numbering plans.

## Inputs and Limits

Forest's phone helpers work with ordinary strings in your templates and don't add a phone number field. Keep numbers as strings so `+`, leading zeros and extensions survive. An empty field is treated as an empty string, which produces the normal `null` or `false` result. The numbering metadata behind these helpers is installed by Composer with Forest and adds about 25 MB to your project's `vendor` folder.

Each individual number can be at most 250 bytes of UTF-8 text. Malformed UTF-8, unknown formats or kinds, unsupported regions and oversized input raise template errors, while a string that isn't a phone number produces `null` or `false`. Locale arguments default to the site's language and accept forms such as `en`, `en_AU` and `fr-FR`.

The [Contact Phone Numbers](../user-guides/contact-phone-numbers.md) guide builds a complete contact list.
