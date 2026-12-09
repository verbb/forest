# Dates and Schedules

Many templates need to reason about time rather than only print a date. A sale runs for a few days, a venue is booked for a window that may or may not overlap another, an order ships after a number of working days, and a collection happens at the same time every weekday. Forest gives you three groups of helpers for these jobs. Date ranges describe a span of time and let you compare, combine and split spans. Business-day helpers count and move through working days, optionally using a regional holiday calendar. Cron helpers preview when a recurring schedule next occurs. Forest also describes a date relative to now, such as “3 days ago”.

Every helper except `business_regions` works as both a function and a filter, and the [Functions, Filters and Tests](../reference/functions-filters-and-tests.md) reference lists each signature.

## Date Inputs and Timezones

Each helper accepts a `DateTimeInterface` value, such as an entry's `postDate`, or an ISO date string such as `2026-10-12`, `2026-10-12T09:30` or `2026-10-12T09:30:00.123456+11:00`. A string without an offset is read in the timezone you pass, which defaults to the site's timezone. A string with an explicit offset identifies an exact instant, and Forest converts it into the requested timezone. Date objects you pass in are never modified.

Dates in results are strings in the form `YYYY-MM-DDTHH:mm:ss.uuuuuu±HH:mm`, for example `2026-10-12T00:00:00.000000+11:00`. Years must fall within 0001–9999. Invalid dates, relative expressions such as `tomorrow`, `null` and unknown options raise a Twig runtime error rather than quietly guessing.

Daylight saving needs some care. A local time that falls in a daylight-saving gap (a clock time that never happens) is rejected, so supply an explicit offset if you mean a particular instant. During a repeated hour, an explicit offset selects which occurrence you mean, and without one, PHP's timezone rules choose. Calendar arithmetic keeps the local clock time where it exists, so adding a day to 09:00 gives 09:00 the next day even across a daylight-saving change, and a clock time that doesn't exist on the resulting day moves forward through the gap. A calendar day can therefore last 23 or 25 elapsed hours.

Because the site's timezone may not be the one your business uses, the examples on this page pass a timezone explicitly.

## Relative Dates

`date_relative(date, from=null, locale=null)` describes how long ago a date was, or how far ahead it is, in the largest whole unit. It suits post dates, comment times and “last updated” notes:

```twig
<time datetime="{{ entry.postDate | atom }}">{{ entry.postDate | date_relative }}</time>

{{ date_relative('2026-12-06T10:00:00Z', '2026-12-09T10:00:00Z') }} {# 3 days ago #}
{{ date_relative('2026-12-09T12:00:00Z', '2026-12-09T10:00:00Z') }} {# 2 hours from now #}
{{ date_relative('2026-12-06T10:00:00Z', '2026-12-09T10:00:00Z', 'fr') }} {# il y a 3 jours #}
```

`from` is the moment to measure from, and defaults to the current time. The same moment gives “just now”. Units are counted down, so 3 days and 20 hours is “3 days ago”. The wording follows the locale, which defaults to the current site's language, and falls back to English for a language Forest's date library doesn't have.

The result depends on when the page is rendered. If the page is cached, with Craft's `{% cache %}` tag or full-page caching, the text stays as it was when the cache was filled, so keep the exact date in the `datetime` attribute as the example does.

## Date Ranges

Suppose a sale runs from 12 October until the end of 14 October in Melbourne. `date_range(start, end, bounds='[)', timezone=null)` turns those dates into a range you can test and display:

```twig
{% set sale = date_range('2026-10-12', '2026-10-15', '[)', 'Australia/Melbourne') %}

{% if date_range_contains(sale, '2026-10-13T09:00') %}
    Sale is open
{% endif %}

{% for day in date_range_split(sale) %}
    <p>{{ day.start }} to {{ day.end }}</p>
{% endfor %}
```

Because 13 October at 09:00 falls inside the sale, the template prints “Sale is open”, followed by one paragraph per day. The first reads `2026-10-12T00:00:00.000000+11:00 to 2026-10-13T00:00:00.000000+11:00`, and the last ends at midnight on 15 October.

A range is a map with `start`, `end`, `bounds` and `timezone` keys. You can also build that map yourself, with required `start` and `end` and optional `bounds` and `timezone`. Any other key raises an error. The bounds say whether each endpoint belongs to the range. A square bracket includes the endpoint and a parenthesis excludes it, giving `[)`, `[]`, `(]` and `()`. The default `[)` includes the start and excludes the end, which lets the sale end at midnight on 15 October without also claiming that instant, so a following range can start there. A reversed or empty range is invalid. Equal endpoints are allowed only with `[]`, which represents a single instant.

### Compare and Combine Ranges

Two ranges can be compared in several ways. `date_range_overlaps(left, right)` tells you whether they share any included instant, and `date_range_intersection(left, right)` returns the shared range, or `null` when there isn't one. `date_range_merge(left, right)` joins ranges that overlap or touch, returning `null` if there is a gap between them, while `date_range_gap(left, right)` returns the range between two ranges, or `null` when they overlap or touch. Two touching endpoints that are both excluded leave a single-instant gap, so `merge` returns `null` and `gap` returns that instant.

```twig
{% set sale = date_range('2026-10-12', '2026-10-15', '[)', 'Australia/Melbourne') %}
{% set clearance = date_range('2026-10-15', '2026-10-18', '[)', 'Australia/Melbourne') %}
{% set preview = date_range('2026-10-08', '2026-10-10', '[)', 'Australia/Melbourne') %}
{% set flash = date_range('2026-10-14', '2026-10-16', '[)', 'Australia/Melbourne') %}

{{ date_range_overlaps(sale, clearance) ? 'Overlap' : 'No overlap' }}
{# No overlap #}

{{ date_range_intersection(sale, flash).start }}
{# 2026-10-14T00:00:00.000000+11:00 #}

{{ date_range_merge(sale, clearance).end }}
{# 2026-10-18T00:00:00.000000+11:00 #}

{{ date_range_gap(preview, sale).start }}
{# 2026-10-10T00:00:00.000000+11:00 #}

{{ date_range_clamp(sale, '2026-10-01') }}
{# 2026-10-12T00:00:00.000000+11:00 #}

{{ date_range_clamp(sale, '2026-10-20') ?? 'After the sale' }}
{# After the sale #}
```

The sale ends at the instant the clearance starts, and the sale's `[)` bounds exclude that instant, so the two don't overlap. They do touch, which is why they merge into one range.

`date_range_clamp(range, date)` returns the date unchanged when the range includes it, and otherwise the closest included endpoint. When that closest endpoint is excluded there's no nearest included instant, so the result is `null`, as it is above for a date after the sale.

`date_range_compare(left, right)` returns `{start: -1|0|1, end: -1|0|1}`, comparing the two starts and the two ends. At the same instant, an included start sorts before an excluded start, and an included end sorts after an excluded end.

`date_range_duration(range)` returns the elapsed seconds as a float, including fractional seconds. Endpoint inclusion doesn't change the elapsed duration. The float has limited precision, so don't rely on it for exact sub-microsecond arithmetic.

```twig
{{ date_range_compare(sale, clearance).start }} {# -1 #}
{{ date_range_duration(sale) }} {# 259200 #}
{{ date_range_duration(sale) / 3600 }} {# 72 #}
```

Results that combine two ranges use the left range's timezone. Comparisons and overlap checks use instants, so the same moment written with different offsets compares as equal.

### Split a Range into Chunks

`date_range_split(range, step='P1D', limit=1000)` divides a range into ordered chunks, which is useful for listing each day of an event or each half hour of a booking window. The step is a positive ISO 8601 duration made of years, months, days, hours, minutes or whole seconds, such as `P1D`, `P1M` or `PT30M`. Weeks, negative or fractional durations and steps that don't advance the date are rejected.

The chunks keep the outer bounds of the original range. Each internal cut belongs only to the chunk that follows it, and a final short chunk is included when the step doesn't divide the range evenly. Month steps follow calendar arithmetic, which can overflow (31 January 2026 plus `P1M` becomes 3 March), so use day-based steps when you need fixed calendar-day increments. The limit can be from 1 to 10,000, and a range that would need more chunks raises an error instead of silently dropping the rest.

## Business Days

A shop that dispatches orders on weekdays needs to skip weekends and the days it's closed. Business-day helpers take an options map describing that working calendar. In this example, Monday 5 October is a closure day:

```twig
{% set working = {
    timezone: 'Australia/Melbourne',
    weekdays: [1, 2, 3, 4, 5],
    excluded: ['2026-10-05']
} %}

<p>Dispatch: {{ business_add('2026-10-02T09:00', 1, working) }}</p>
<p>Working days: {{ business_diff('2026-10-02', '2026-10-07', working) }}</p>
<p>Monday 5 October: {{ business_is_day('2026-10-05', working) ? 'Open' : 'Closed' }}</p>
```

An order placed on Friday 2 October dispatches one working day later, skipping the weekend and the closed Monday, so the first line shows `2026-10-06T09:00:00.000000+11:00`. The window from Friday to Wednesday contains two working days, Friday and Tuesday. The last line shows “Closed”.

`business_add(date, days, options=[])` moves the requested number of working days and returns a date-time string that keeps the original time of day. The starting date isn't counted, a negative number moves backwards, and zero returns the same instant even when it falls on a non-working day. `business_diff(start, end, options=[])` counts working calendar dates from the start date (inclusive) to the end date (exclusive), ignoring the time of day, and reversing the dates negates the result. `business_is_day(date, options=[])` returns whether a date is a working day.

These options describe the calendar. The defaults in the table apply when neither the call nor the `businessDays` setting gives the option.

| Option | Behaviour |
| --- | --- |
| `timezone` | Timezone used to decide which calendar date a moment falls on. Defaults to the site's timezone. |
| `weekdays` | Non-empty list of ISO weekday numbers from 1 (Monday) to 7 (Sunday). Defaults to Monday–Friday. |
| `region` | Regional holiday calendar code from `business_regions()`, such as `au-vic`. Without a region, no public holidays are excluded. |
| `observed` | List of up to 366 holiday IDs from the selected region that close the business. Omitted or `null` means every holiday, and `[]` means none. Requires a region. |
| `excluded` | Up to 3,660 exact `YYYY-MM-DD` closure dates. These always win. |
| `included` | Up to 3,660 exact `YYYY-MM-DD` extra working dates, which open the business on a weekend or holiday unless the same date is also excluded. |

To use the same calendar everywhere, set it once with the [`businessDays`](../get-started/configuration.md#businessdays) setting, and leave the options out of each call. Options passed to a call replace the matching setting, so `{region: null}` ignores a configured region for that call. A configured `observed` list belongs to the configured region, so a call that passes its own `region` drops that list unless it also passes `observed`.

After your own `excluded` and `included` dates, any extra working dates defined by the regional calendar take precedence over the normal weekdays and holidays. Dates and holiday IDs are validated. `business_add` accepts from −10,000 to 10,000 working days, and searches and differences are limited to 36,600 calendar days.

### Regional Holiday Calendars

Setting `region` closes the business on that region's public holidays. A code such as `au-vic` selects a state calendar, and a two-letter country code such as `fr` selects the national calendar. Case doesn't matter and underscores are accepted in place of hyphens, while an unknown code raises an error so a typo can't silently select a different calendar. `business_regions()` returns the sorted list of available codes, so `{% if 'au-vic' in business_regions() %}` checks for a calendar before you use it.

Regional calendars need PHP's `calendar` extension. Without it, the `region` option, `business_holidays` and `business_holidays_on` raise an error. Business-day calculations without a region, and `business_regions()`, work without the extension.

Regional calculations support the years 1901–2099, and that applies to the start and end dates and every date the calculation passes through. Without a region, the normal 0001–9999 date bounds apply.

The holiday data comes from the [Business Day](https://github.com/kylekatarnls/business-day) calendars installed with Forest, and Forest never fetches calendars over the network. Coverage, historical rules and translations vary by region, and a calendar can miss a local or newly announced holiday. Review the returned dates for your region and year, and add `excluded`, `included` or `observed` values to match your actual opening policy. The [Regional Business Days](../user-guides/regional-business-days.md) guide works through a complete example.

### List Holidays

To show visitors which holidays affect your schedule, `business_holidays(year, region=null, locale=null)` returns that year's holidays in date order. Each record has an `id`, a `date` in `YYYY-MM-DD` form and a display `name`. The year is an integer from 1901 to 2099, and records on the same date sort by ID. `business_holidays_on(date, region=null, locale=null, timezone=null)` returns the holidays that fall on one date in the requested timezone, or an empty list. Both use the `region` from the [`businessDays`](../get-started/configuration.md#businessdays) setting when you leave the region out, or pass `null`, and raise an error if no region is configured.

```twig
{{ (business_holidays(2026, 'fr', 'fr') | first).name }} {# Nouvel an #}

{% for holiday in business_holidays_on('2026-07-14', 'fr', 'fr') %}
    {{ holiday.name }} {# Fête nationale #}
{% endfor %}
```

These listings show the calendar's holidays regardless of any business options. Substitute holidays keep their actual dates, including those that move across a year boundary, and several holidays on the same date remain separate records. The locale only chooses the language of the names, which defaults to the site's language. It doesn't select a region or change the calendar. Names fall back from the full locale to its base language, then English, and finally the holiday ID. An unknown but well-formed locale uses that fallback, while a malformed locale code raises an error.

## Cron Occurrences

A cron expression describes a recurring schedule in five fields (minute, hour, day of month, month and weekday). Forest can tell you when such a schedule next or last occurs, which is handy for messages like “Next collection: Monday at 9am”.

```twig
{% set schedule = '0 9 * * MON-FRI' %}
{% set reference = '2026-10-09T10:00:00' %}

{% if cron_valid(schedule) %}
    <p>Next: {{ cron_next(schedule, reference, 'Australia/Melbourne') }}</p>
    <p>Previous: {{ cron_previous(schedule, reference, 'Australia/Melbourne') }}</p>
{% endif %}
```

The reference time is Friday 9 October at 10am, so the next weekday 9am is `2026-10-12T09:00:00.000000+11:00` on Monday and the previous one is `2026-10-09T09:00:00.000000+11:00` earlier that Friday.

`cron_valid(expression)` checks the syntax and returns `false`, rather than raising an error, for invalid expressions and non-string values. Aliases such as `@daily`, `@weekly` and `@monthly` are accepted, and there is no seconds field. Valid syntax doesn't guarantee an occurrence, since `0 0 31 2 *` is valid but never matches a date.

`cron_next(expression, from, timezone=null, inclusive=false)` and `cron_previous(expression, from, timezone=null, inclusive=false)` find the next occurrence after, or the previous occurrence before, the reference time you supply. Set `inclusive` to `true` to allow the reference minute itself when it matches. `cron_due(expression, at, timezone=null)` checks whether the schedule matches a given minute, ignoring seconds, so `cron_due('0 9 * * MON-FRI', '2026-10-09T09:00:30', 'Australia/Melbourne')` is true for that Friday and the same call for Saturday 10 October is false. When both day of month and weekday are restricted, an occurrence matches either one, following standard cron behaviour. Daylight-saving transitions follow the cron engine's timezone rules.

Expressions are limited to 256 bytes. Searches stop after 1,000 iterations and raise an error if no occurrence is found. These helpers only calculate dates for your templates and don't create or run scheduled jobs. The [Event Windows](../user-guides/event-windows.md) and [Business Schedules](../user-guides/business-schedules.md) guides combine these helpers into complete examples.
