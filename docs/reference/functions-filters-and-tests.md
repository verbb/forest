# Functions, Filters and Tests

This table lists every Forest function, filter and test, with the guide that covers it. Filters pass their input as the first parameter, so signatures show the full function argument order. Test signatures show how a template writes the test, as `value is name`. Follow the linked guide for input types, empty values, errors and escaping. The `???` operator is covered in [Empty Coalescing](../template-guides/empty-coalescing.md).

| Name | Forms | Returns | Signature | Guide |
| --- | --- | --- | --- | --- |
| `after` | Function, Filter | `string` | `after(text, delimiter, occurrence=1)` | [Strings](../template-guides/strings.md) |
| `base32` | Test | `bool` | `value is base32` | [Tests](../template-guides/tests.md) |
| `base32_decode` | Function, Filter | `string` | `base32_decode(text)` | [Formats](../template-guides/formats.md) |
| `base32_encode` | Function, Filter | `string` | `base32_encode(bytes)` | [Formats](../template-guides/formats.md) |
| `base64` | Test | `bool` | `value is base64` | [Tests](../template-guides/tests.md) |
| `before` | Function, Filter | `string` | `before(text, delimiter, occurrence=1)` | [Strings](../template-guides/strings.md) |
| `between` | Function, Filter | `?string` | `between(text, start, end)` | [Strings](../template-guides/strings.md) |
| `brighten` | Function, Filter | `string` | `brighten(value, amount=10)` | [Colours](../template-guides/colours.md) |
| `business_add` | Function, Filter | `string` | `business_add(date, days, options=[])` | [Dates and Schedules](../template-guides/dates-and-schedules.md) |
| `business_diff` | Function, Filter | `int` | `business_diff(start, end, options=[])` | [Dates and Schedules](../template-guides/dates-and-schedules.md) |
| `business_holidays` | Function, Filter | `array` | `business_holidays(year, region=null, locale=null)` | [Dates and Schedules](../template-guides/dates-and-schedules.md) |
| `business_holidays_on` | Function, Filter | `array` | `business_holidays_on(date, region=null, locale=null, timezone=null)` | [Dates and Schedules](../template-guides/dates-and-schedules.md) |
| `business_is_day` | Function, Filter | `bool` | `business_is_day(date, options=[])` | [Dates and Schedules](../template-guides/dates-and-schedules.md) |
| `business_regions` | Function | `array` | `business_regions()` | [Dates and Schedules](../template-guides/dates-and-schedules.md) |
| `calendar_link` | Function | `string` | `calendar_link(event, provider='google', options=[])` | [Calendar Links](../template-guides/calendar-links.md) |
| `char_at` | Function, Filter | `?string` | `char_at(text, index)` | [Strings](../template-guides/strings.md) |
| `collapse_repeats` | Function, Filter | `string` | `collapse_repeats(text, token)` | [Strings](../template-guides/strings.md) |
| `collection_macro` | Function, Filter | `mixed` | `collection_macro(values, name, arguments=[])` | [Collections](../template-guides/collections.md) |
| `color` | Function, Filter | `string` | `color(value, format='hex')` | [Colours](../template-guides/colours.md) |
| `color_components` | Function, Filter | `array` | `color_components(value, format='rgba')` | [Colours](../template-guides/colours.md) |
| `color_flatten` | Function, Filter | `string` | `color_flatten(value, background='#ffffff', format='rgb')` | [Colours](../template-guides/colours.md) |
| `color_with` | Function, Filter | `string` | `color_with(value, components, format='rgba')` | [Colours](../template-guides/colours.md) |
| `common_prefix` | Function | `string` | `common_prefix(texts)` | [Strings](../template-guides/strings.md) |
| `common_suffix` | Function | `string` | `common_suffix(texts)` | [Strings](../template-guides/strings.md) |
| `compact` | Function, Filter | `array` | `compact(values)` | [Collections](../template-guides/collections.md) |
| `complement` | Function, Filter | `string` | `complement(value)` | [Colours](../template-guides/colours.md) |
| `contrast` | Function | `float` | `contrast(left, right)` | [Colours](../template-guides/colours.md) |
| `cron_due` | Function, Filter | `bool` | `cron_due(expression, at, timezone=null)` | [Dates and Schedules](../template-guides/dates-and-schedules.md) |
| `cron_next` | Function, Filter | `string` | `cron_next(expression, from, timezone=null, inclusive=false)` | [Dates and Schedules](../template-guides/dates-and-schedules.md) |
| `cron_previous` | Function, Filter | `string` | `cron_previous(expression, from, timezone=null, inclusive=false)` | [Dates and Schedules](../template-guides/dates-and-schedules.md) |
| `cron_valid` | Function, Filter | `bool` | `cron_valid(expression)` | [Dates and Schedules](../template-guides/dates-and-schedules.md) |
| `csv_decode` | Function, Filter | `array` | `csv_decode(text, headers=false, delimiter=',', enclosure='"')` | [Formats](../template-guides/formats.md) |
| `csv_encode` | Function, Filter | `string` | `csv_encode(rows, headers=false, delimiter=',', enclosure='"', newline="\n")` | [Formats](../template-guides/formats.md) |
| `cx` | Function | `string` | `cx(...values)` | [CSS Classes](../template-guides/css-classes.md) |
| `dark_color` | Test | `bool` | `value is dark_color` | [Colours](../template-guides/colours.md) |
| `darken` | Function, Filter | `string` | `darken(value, amount=10)` | [Colours](../template-guides/colours.md) |
| `data_uri` | Function, Filter | `string` | `data_uri(data, mime=null, parameters=[])` | [Formats](../template-guides/formats.md) |
| `date_range` | Function, Filter | `array` | `date_range(start, end, bounds='[)', timezone=null)` | [Dates and Schedules](../template-guides/dates-and-schedules.md) |
| `date_range_clamp` | Function, Filter | `?string` | `date_range_clamp(range, date)` | [Dates and Schedules](../template-guides/dates-and-schedules.md) |
| `date_range_compare` | Function, Filter | `array` | `date_range_compare(left, right)` | [Dates and Schedules](../template-guides/dates-and-schedules.md) |
| `date_range_contains` | Function, Filter | `bool` | `date_range_contains(range, date)` | [Dates and Schedules](../template-guides/dates-and-schedules.md) |
| `date_range_duration` | Function, Filter | `float` | `date_range_duration(range)` | [Dates and Schedules](../template-guides/dates-and-schedules.md) |
| `date_range_gap` | Function, Filter | `?array` | `date_range_gap(left, right)` | [Dates and Schedules](../template-guides/dates-and-schedules.md) |
| `date_range_intersection` | Function, Filter | `?array` | `date_range_intersection(left, right)` | [Dates and Schedules](../template-guides/dates-and-schedules.md) |
| `date_range_merge` | Function, Filter | `?array` | `date_range_merge(left, right)` | [Dates and Schedules](../template-guides/dates-and-schedules.md) |
| `date_range_overlaps` | Function, Filter | `bool` | `date_range_overlaps(left, right)` | [Dates and Schedules](../template-guides/dates-and-schedules.md) |
| `date_range_split` | Function, Filter | `array` | `date_range_split(range, step='P1D', limit=1000)` | [Dates and Schedules](../template-guides/dates-and-schedules.md) |
| `date_relative` | Function, Filter | `string` | `date_relative(date, from=null, locale=null)` | [Dates and Schedules](../template-guides/dates-and-schedules.md) |
| `desaturate` | Function, Filter | `string` | `desaturate(value, amount=10)` | [Colours](../template-guides/colours.md) |
| `device_data` | Function | `array\|string` | `device_data(kind='rules')` | [Device Detection](../template-guides/device-detection.md) |
| `device_info` | Function, Filter | `array` | `device_info(userAgent=null, headers=null)` | [Device Detection](../template-guides/device-detection.md) |
| `device_is` | Function | `bool` | `device_is(rule, userAgent=null, headers=null)` | [Device Detection](../template-guides/device-detection.md) |
| `device_version` | Function | `string\|float\|null` | `device_version(component, userAgent=null, type='string', headers=null)` | [Device Detection](../template-guides/device-detection.md) |
| `difference_by` | Function | `array` | `difference_by(left, right, selector)` | [Collections](../template-guides/collections.md) |
| `domain` | Test | `bool` | `value is domain` | [Tests](../template-guides/tests.md) |
| `email` | Test | `bool` | `value is email` | [Tests](../template-guides/tests.md) |
| `ensure_prefix` | Function, Filter | `string` | `ensure_prefix(text, boundary)` | [Strings](../template-guides/strings.md) |
| `ensure_suffix` | Function, Filter | `string` | `ensure_suffix(text, boundary)` | [Strings](../template-guides/strings.md) |
| `external_url` | Test | `bool` | `value is external_url(base=null)` | [Tests](../template-guides/tests.md) |
| `fade` | Function, Filter | `string` | `fade(value, alpha)` | [Colours](../template-guides/colours.md) |
| `fade_in` | Function, Filter | `string` | `fade_in(value, amount)` | [Colours](../template-guides/colours.md) |
| `fade_out` | Function, Filter | `string` | `fade_out(value, amount)` | [Colours](../template-guides/colours.md) |
| `finite` | Test | `bool` | `value is finite` | [Tests](../template-guides/tests.md) |
| `from_roman` | Function, Filter | `int` | `from_roman(text)` | [Typography](../template-guides/typography.md) |
| `get` | Function, Filter | `mixed` | `get(data, path, default=null)` | [Collections](../template-guides/collections.md) |
| `grayscale` | Function, Filter | `string` | `grayscale(value)` | [Colours](../template-guides/colours.md) |
| `has` | Function, Filter | `bool` | `has(data, path)` | [Collections](../template-guides/collections.md) |
| `has_any` | Function, Filter | `bool` | `has_any(data, paths)` | [Collections](../template-guides/collections.md) |
| `heading_anchors` | Function, Filter | `Markup\|string` | `heading_anchors(html, options=[])` | [HTML](../template-guides/html.md) |
| `headings` | Function, Filter | `array` | `headings(html, options=[])` | [HTML](../template-guides/html.md) |
| `headline_case` | Function, Filter | `string` | `headline_case(text)` | [Strings](../template-guides/strings.md) |
| `hex_decode` | Function, Filter | `string` | `hex_decode(text)` | [Formats](../template-guides/formats.md) |
| `hex_encode` | Function, Filter | `string` | `hex_encode(bytes)` | [Formats](../template-guides/formats.md) |
| `hexadecimal` | Test | `bool` | `value is hexadecimal` | [Tests](../template-guides/tests.md) |
| `highlight` | Function, Filter | `Markup` | `highlight(text, needle, tag='mark', attributes=[])` | [Strings](../template-guides/strings.md) |
| `hostname` | Test | `bool` | `value is hostname` | [Tests](../template-guides/tests.md) |
| `html_attributes` | Function, Filter | `Markup\|string` | `html_attributes(html, selector, values, rename=[])` | [HTML](../template-guides/html.md) |
| `html_classes` | Function, Filter | `Markup\|string` | `html_classes(html, selector, add=[], remove=[], toggle=[])` | [HTML](../template-guides/html.md) |
| `html_content` | Function, Filter | `Markup\|string` | `html_content(html, selector, content, mode='replace')` | [HTML](../template-guides/html.md) |
| `html_excerpt` | Function, Filter | `Markup\|string` | `html_excerpt(html, limit=180, suffix='…', options=[])` | [HTML](../template-guides/html.md) |
| `html_hyphenate` | Function, Filter | `Markup\|string` | `html_hyphenate(html, language=null, options=[])` | [Hyphenation](../template-guides/hyphenation.md) |
| `html_inline_css` | Function, Filter | `Markup\|string` | `html_inline_css(html, css='')` | [HTML](../template-guides/html.md) |
| `html_keep` | Function, Filter | `Markup\|string` | `html_keep(html, selector)` | [HTML](../template-guides/html.md) |
| `html_remove` | Function, Filter | `Markup\|string` | `html_remove(html, selector)` | [HTML](../template-guides/html.md) |
| `html_remove_empty` | Function, Filter | `Markup\|string` | `html_remove_empty(html, selector='*')` | [HTML](../template-guides/html.md) |
| `html_rename` | Function, Filter | `Markup\|string` | `html_rename(html, selector, tag)` | [HTML](../template-guides/html.md) |
| `html_select` | Function, Filter | `array` | `html_select(html, selector)` | [HTML](../template-guides/html.md) |
| `html_strip_comments` | Function, Filter | `Markup\|string` | `html_strip_comments(html)` | [HTML](../template-guides/html.md) |
| `html_styles` | Function, Filter | `Markup\|string` | `html_styles(html, selector, styles)` | [HTML](../template-guides/html.md) |
| `html_text` | Function, Filter | `string` | `html_text(html)` | [HTML](../template-guides/html.md) |
| `html_to_markdown` | Function, Filter | `string` | `html_to_markdown(html, options=[])` | [HTML](../template-guides/html.md) |
| `html_unwrap` | Function, Filter | `Markup\|string` | `html_unwrap(html, selector)` | [HTML](../template-guides/html.md) |
| `html_widont` | Function, Filter | `Markup\|string` | `html_widont(html, options=[])` | [Typography](../template-guides/typography.md) |
| `html_wrap` | Function, Filter | `Markup\|string` | `html_wrap(html, selector, tag, attributes=[])` | [HTML](../template-guides/html.md) |
| `humanize` | Function, Filter | `string` | `humanize(text)` | [Strings](../template-guides/strings.md) |
| `hyphenate` | Function, Filter | `string` | `hyphenate(text, language=null, options=[])` | [Hyphenation](../template-guides/hyphenation.md) |
| `hyphenation_languages` | Function | `array` | `hyphenation_languages()` | [Hyphenation](../template-guides/hyphenation.md) |
| `indent` | Function, Filter | `string` | `indent(text, width=4)` | [Strings](../template-guides/strings.md) |
| `infinite` | Test | `bool` | `value is infinite` | [Tests](../template-guides/tests.md) |
| `initials` | Function, Filter | `string` | `initials(text, count=2)` | [Strings](../template-guides/strings.md) |
| `ip` | Test | `bool` | `value is ip` | [Tests](../template-guides/tests.md) |
| `ipv4` | Test | `bool` | `value is ipv4` | [Tests](../template-guides/tests.md) |
| `ipv6` | Test | `bool` | `value is ipv6` | [Tests](../template-guides/tests.md) |
| `json` | Test | `bool` | `value is json` | [Tests](../template-guides/tests.md) |
| `light_color` | Test | `bool` | `value is light_color` | [Colours](../template-guides/colours.md) |
| `lighten` | Function, Filter | `string` | `lighten(value, amount=10)` | [Colours](../template-guides/colours.md) |
| `limit_words` | Function, Filter | `string` | `limit_words(text, count, suffix='…')` | [Text Statistics](../template-guides/text-statistics.md) |
| `linkify` | Function, Filter | `Markup` | `linkify(text, attributes=[], limit=100)` | [URLs and Paths](../template-guides/urls-and-paths.md) |
| `luminance` | Function, Filter | `float` | `luminance(value)` | [Colours](../template-guides/colours.md) |
| `mask` | Function, Filter | `string` | `mask(text, visibleStart=0, visibleEnd=4, character='•')` | [Strings](../template-guides/strings.md) |
| `meaningful_html` | Test | `bool` | `value is meaningful_html` | [Tests](../template-guides/tests.md) |
| `media_embed` | Function, Filter | `?string` | `media_embed(url, privacy=true)` | [Media URLs](../template-guides/media-urls.md) |
| `media_thumbnail` | Function, Filter | `?string` | `media_thumbnail(url, size='hqdefault')` | [Media URLs](../template-guides/media-urls.md) |
| `media_url` | Function, Filter | `?array` | `media_url(url)` | [Media URLs](../template-guides/media-urls.md) |
| `minify` | Function, Filter | `Markup\|string` | `minify(text, mode='html', options=[], enabled=true)` | [Minification](../template-guides/minification.md) |
| `mix` | Function, Filter | `string` | `mix(left, right, amount=50)` | [Colours](../template-guides/colours.md) |
| `nan` | Test | `bool` | `value is nan` | [Tests](../template-guides/tests.md) |
| `next_item` | Function | `mixed` | `next_item(values, needle)` | [Collections](../template-guides/collections.md) |
| `nonbreaking` | Function, Filter | `string` | `nonbreaking(text, pairs)` | [Typography](../template-guides/typography.md) |
| `normalize_headings` | Function, Filter | `Markup\|string` | `normalize_headings(html, startLevel=2)` | [HTML](../template-guides/html.md) |
| `normalize_lines` | Function, Filter | `string` | `normalize_lines(text, ending='lf')` | [Strings](../template-guides/strings.md) |
| `normalize_unicode` | Function, Filter | `string` | `normalize_unicode(text, form='NFC')` | [Strings](../template-guides/strings.md) |
| `number_between` | Function, Filter | `bool` | `number_between(value, minimum, maximum, inclusive=true)` | [Numbers](../template-guides/numbers.md) |
| `number_clamp` | Function, Filter | `int\|float` | `number_clamp(value, minimum, maximum)` | [Numbers](../template-guides/numbers.md) |
| `number_compact` | Function, Filter | `string` | `number_compact(value, decimals=1, locale=null, style='short')` | [Numbers](../template-guides/numbers.md) |
| `number_fraction` | Function, Filter | `string` | `number_fraction(value, maxDenominator=1000000)` | [Units](../template-guides/units.md) |
| `number_ordinal` | Function, Filter | `string` | `number_ordinal(value, locale=null)` | [Numbers](../template-guides/numbers.md) |
| `obfuscate` | Function, Filter | `Markup` | `obfuscate(text)` | [Obfuscation](../template-guides/obfuscation.md) |
| `obfuscate_email` | Function, Filter | `Markup` | `obfuscate_email(email, label=null, attributes=[])` | [Obfuscation](../template-guides/obfuscation.md) |
| `obfuscate_html` | Function, Filter | `Markup\|string` | `obfuscate_html(html, mode='emails', link=false)` | [Obfuscation](../template-guides/obfuscation.md) |
| `outdent` | Function, Filter | `string` | `outdent(text, width=4)` | [Strings](../template-guides/strings.md) |
| `paragraphs` | Function, Filter | `Markup` | `paragraphs(text)` | [HTML](../template-guides/html.md) |
| `path_edit` | Function, Filter | `string` | `path_edit(uri, changes)` | [URLs and Paths](../template-guides/urls-and-paths.md) |
| `path_join` | Function | `string` | `path_join(...segments)` | [URLs and Paths](../template-guides/urls-and-paths.md) |
| `path_parts` | Function, Filter | `array` | `path_parts(path)` | [URLs and Paths](../template-guides/urls-and-paths.md) |
| `phone_find` | Function, Filter | `array` | `phone_find(text, region=null, limit=100)` | [Phone Numbers](../template-guides/phone-numbers.md) |
| `phone_format` | Function, Filter | `?string` | `phone_format(value, format='international', region=null, fromRegion=null, withFormatting=true)` | [Phone Numbers](../template-guides/phone-numbers.md) |
| `phone_info` | Function, Filter | `array\|string\|null` | `phone_info(value, kind='description', region=null, locale=null, fromRegion=null)` | [Phone Numbers](../template-guides/phone-numbers.md) |
| `phone_link` | Function, Filter | `?Markup` | `phone_link(value, region=null, label=null, attributes=[])` | [Phone Numbers](../template-guides/phone-numbers.md) |
| `phone_linkify` | Function, Filter | `Markup` | `phone_linkify(text, region=null, attributes=[], limit=100)` | [Phone Numbers](../template-guides/phone-numbers.md) |
| `phone_parse` | Function, Filter | `?array` | `phone_parse(value, region=null)` | [Phone Numbers](../template-guides/phone-numbers.md) |
| `phone_possible` | Function, Filter | `bool` | `phone_possible(value, region=null)` | [Phone Numbers](../template-guides/phone-numbers.md) |
| `phone_regions` | Function | `array` | `phone_regions(locale=null)` | [Phone Numbers](../template-guides/phone-numbers.md) |
| `phone_valid` | Function, Filter | `bool` | `phone_valid(value, region=null, forRegion=null)` | [Phone Numbers](../template-guides/phone-numbers.md) |
| `pluralize` | Function, Filter | `string` | `pluralize(word, count=null)` | [Strings](../template-guides/strings.md) |
| `previous_item` | Function | `mixed` | `previous_item(values, needle)` | [Collections](../template-guides/collections.md) |
| `profanity_has` | Function, Filter | `bool` | `profanity_has(text, words=null, obfuscated=true)` | [Word Detection and Masking](../template-guides/word-detection-and-masking.md) |
| `profanity_mask` | Function, Filter | `string` | `profanity_mask(text, mask='*', words=null, obfuscated=true)` | [Word Detection and Masking](../template-guides/word-detection-and-masking.md) |
| `profanity_words` | Function | `array` | `profanity_words()` | [Word Detection and Masking](../template-guides/word-detection-and-masking.md) |
| `qr_code` | Function, Filter | `Markup` | `qr_code(data, options=[])` | [SVG](../template-guides/svg.md) |
| `query_pairs` | Function, Filter | `array` | `query_pairs(query)` | [URLs and Paths](../template-guides/urls-and-paths.md) |
| `query_parse` | Function, Filter | `array` | `query_parse(query)` | [URLs and Paths](../template-guides/urls-and-paths.md) |
| `query_string` | Function | `string` | `query_string(pairs)` | [URLs and Paths](../template-guides/urls-and-paths.md) |
| `read_time` | Function, Filter | `int` | `read_time(text, wpm=200, html=false, locale=null)` | [Text Statistics](../template-guides/text-statistics.md) |
| `readability` | Function, Filter | `string\|int\|float\|null` | `readability(text, metric='readingEase')` | [Text Statistics](../template-guides/text-statistics.md#readability-metrics) |
| `regex` | Test | `bool` | `value is regex` | [Tests](../template-guides/tests.md) |
| `regex_escape` | Function, Filter | `string` | `regex_escape(text, delimiter='/')` | [Regex](../template-guides/regex.md) |
| `regex_filter` | Function, Filter | `array\|string\|null` | `regex_filter(text, pattern, replacement='', limit=-1)` | [Regex](../template-guides/regex.md) |
| `regex_grep` | Function, Filter | `array` | `regex_grep(texts, pattern, invert=false)` | [Regex](../template-guides/regex.md) |
| `regex_match` | Function, Filter | `?array` | `regex_match(text, pattern)` | [Regex](../template-guides/regex.md) |
| `regex_matches` | Function, Filter | `array` | `regex_matches(text, pattern)` | [Regex](../template-guides/regex.md) |
| `regex_replace` | Function, Filter | `array\|string` | `regex_replace(text, pattern, replacement='', limit=-1)` | [Regex](../template-guides/regex.md) |
| `regex_replace_callbacks` | Function, Filter | `array\|string` | `regex_replace_callbacks(text, callbacks, limit=-1)` | [Regex](../template-guides/regex.md) |
| `regex_result` | Function, Filter | `array` | `regex_result(text, pattern, replacement='', operation='replace', limit=-1)` | [Regex](../template-guides/regex.md) |
| `regex_split` | Function, Filter | `array` | `regex_split(text, pattern, limit=-1)` | [Regex](../template-guides/regex.md) |
| `remove_prefix` | Function, Filter | `string` | `remove_prefix(text, boundary)` | [Strings](../template-guides/strings.md) |
| `remove_short_words` | Function, Filter | `string` | `remove_short_words(text, minLength=3)` | [Strings](../template-guides/strings.md) |
| `remove_soft_hyphens` | Function, Filter | `string` | `remove_soft_hyphens(text)` | [Typography](../template-guides/typography.md) |
| `remove_suffix` | Function, Filter | `string` | `remove_suffix(text, boundary)` | [Strings](../template-guides/strings.md) |
| `remove_whitespace` | Function, Filter | `string` | `remove_whitespace(text)` | [Strings](../template-guides/strings.md) |
| `replace_first` | Function, Filter | `string` | `replace_first(text, search, replacement)` | [Strings](../template-guides/strings.md) |
| `replace_last` | Function, Filter | `string` | `replace_last(text, search, replacement)` | [Strings](../template-guides/strings.md) |
| `roman` | Function, Filter | `string` | `roman(number)` | [Typography](../template-guides/typography.md) |
| `saturate` | Function, Filter | `string` | `saturate(value, amount=10)` | [Colours](../template-guides/colours.md) |
| `set` | Function, Filter | `array` | `set(data, path, value)` | [Collections](../template-guides/collections.md) |
| `shade` | Function, Filter | `string` | `shade(value, amount=50)` | [Colours](../template-guides/colours.md) |
| `singularize` | Function, Filter | `string` | `singularize(word, count=null)` | [Strings](../template-guides/strings.md) |
| `slug` | Function, Filter | `string` | `slug(text, separator='-', language=null)` | [Strings](../template-guides/strings.md) |
| `smart_punctuation` | Function, Filter | `Markup\|string` | `smart_punctuation(html)` | [Typography](../template-guides/typography.md) |
| `soft_hyphen` | Function, Filter | `string` | `soft_hyphen(text, positions)` | [Typography](../template-guides/typography.md) |
| `sort_values` | Function, Filter | `array` | `sort_values(values, method='asort', type='regular', selector=null, order=[])` | [Collections](../template-guides/collections.md) |
| `squish` | Function, Filter | `string` | `squish(text)` | [Strings](../template-guides/strings.md) |
| `strip_punctuation` | Function, Filter | `string` | `strip_punctuation(text)` | [Strings](../template-guides/strings.md) |
| `svg_attributes` | Function, Filter | `Markup\|string` | `svg_attributes(svg, attributes)` | [SVG](../template-guides/svg.md) |
| `svg_dimensions` | Function, Filter | `Markup\|string` | `svg_dimensions(svg, dimensions)` | [SVG](../template-guides/svg.md) |
| `svg_recolor` | Function, Filter | `Markup\|string` | `svg_recolor(svg, color='currentColor')` | [SVG](../template-guides/svg.md) |
| `svg_replace_colors` | Function, Filter | `Markup\|string` | `svg_replace_colors(svg, replacements)` | [SVG](../template-guides/svg.md) |
| `svg_symbol` | Function, Filter | `Markup\|string\|null` | `svg_symbol(svg, id)` | [SVG](../template-guides/svg.md) |
| `svg_title` | Function, Filter | `Markup\|string` | `svg_title(svg, title, id)` | [SVG](../template-guides/svg.md) |
| `svg_use` | Function, Filter | `Markup` | `svg_use(id, attributes=[])` | [SVG](../template-guides/svg.md) |
| `symmetric_difference` | Function | `array` | `symmetric_difference(left, right)` | [Collections](../template-guides/collections.md) |
| `table_of_contents` | Function, Filter | `array` | `table_of_contents(html, options=[])` | [HTML](../template-guides/html.md) |
| `tailwind_merge` | Function | `string` | `tailwind_merge(...values)` | [CSS Classes](../template-guides/css-classes.md) |
| `tailwind_merge_v3` | Function | `string` | `tailwind_merge_v3(...values)` | [CSS Classes](../template-guides/css-classes.md) |
| `text_around` | Function, Filter | `?string` | `text_around(text, needle, radius=60)` | [Text Statistics](../template-guides/text-statistics.md) |
| `text_stats` | Function, Filter | `array` | `text_stats(text, html=false, locale=null)` | [Text Statistics](../template-guides/text-statistics.md) |
| `tint` | Function, Filter | `string` | `tint(value, amount=50)` | [Colours](../template-guides/colours.md) |
| `ulid` | Test | `bool` | `value is ulid` | [Tests](../template-guides/tests.md) |
| `unit_convert` | Function, Filter | `float` | `unit_convert(value, from, to, quantity=null)` | [Units](../template-guides/units.md) |
| `unit_quantities` | Function | `array` | `unit_quantities()` | [Units](../template-guides/units.md) |
| `units` | Function, Filter | `array` | `units(quantity, aliases=false)` | [Units](../template-guides/units.md) |
| `unwrap` | Function, Filter | `string` | `unwrap(text, prefix, suffix)` | [Strings](../template-guides/strings.md) |
| `unzip` | Function | `array` | `unzip(rows)` | [Collections](../template-guides/collections.md) |
| `uri` | Test | `bool` | `value is uri` | [Tests](../template-guides/tests.md) |
| `uri_parts` | Function, Filter | `array` | `uri_parts(uri)` | [URLs and Paths](../template-guides/urls-and-paths.md) |
| `uri_query` | Function, Filter | `string` | `uri_query(uri, changes)` | [URLs and Paths](../template-guides/urls-and-paths.md) |
| `uri_resolve` | Function | `string` | `uri_resolve(base, reference)` | [URLs and Paths](../template-guides/urls-and-paths.md) |
| `uri_with` | Function, Filter | `string` | `uri_with(uri, changes)` | [URLs and Paths](../template-guides/urls-and-paths.md) |
| `url` | Test | `bool` | `value is url` | [Tests](../template-guides/tests.md) |
| `url_decode` | Function, Filter | `string` | `url_decode(text)` | [URLs and Paths](../template-guides/urls-and-paths.md) |
| `utf8` | Test | `bool` | `value is utf8` | [Tests](../template-guides/tests.md) |
| `uuid` | Test | `bool` | `value is uuid` | [Tests](../template-guides/tests.md) |
| `xml_decode` | Function, Filter | `array` | `xml_decode(xml)` | [Formats](../template-guides/formats.md) |
| `xml_encode` | Function, Filter | `string` | `xml_encode(node)` | [Formats](../template-guides/formats.md) |
| `youtube_chat` | Function, Filter | `?string` | `youtube_chat(url, domain)` | [Media URLs](../template-guides/media-urls.md) |
