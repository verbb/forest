# Business Schedules

A picture-framing studio in Hobart opens Wednesday to Saturday, and framing an order takes three working days. After checkout, the studio shows a short notice with the day the frame will be ready and the courier collection that takes it away. You'll build that notice with Forest's business-day and cron functions, describing the studio's own working calendar of opening days, closures and extra openings. The example uses fixed dates so you can compare your result with this guide.

This guide doesn't use public holidays. When your business also closes on a region's public holidays, the [Regional Business Days](regional-business-days.md) guide shows how to add a holiday calendar to the same options.

You'll need Forest installed and access to your site's `templates` folder. You don't need any sections, fields or entries. Craft serves a template in the `templates` folder at a URL matching its path, so the template you create below opens at `/business-schedules`.

## Describe the Studio's Working Calendar

Forest's business-day functions take an options map that describes when your business works. The studio needs three settings:

- `timezone` decides which calendar date a moment falls on. The studio is in Hobart, so it uses `Australia/Hobart`. Without it, Forest uses your site's timezone.
- `weekdays` lists the days of the week the studio opens, as ISO weekday numbers from 1 (Monday) to 7 (Sunday). The studio opens Wednesday to Saturday, so the list is `[3, 4, 5, 6]`. Without it, Forest uses Monday to Friday.
- `excluded` lists dates when the studio is closed even though they fall on one of its opening days. Here the studio closes for a stocktake on Thursday 12 November 2026. Dates are written as `YYYY-MM-DD`.

The courier keeps its own schedule and collects at 3pm every weekday, whether or not the studio is open. A cron expression describes that schedule. Cron is a compact format, used by servers to schedule tasks, made of five fields for the minute, hour, day of the month, month and day of the week. `0 15 * * MON-FRI` means “minute 0 of hour 15 (3pm), any day of the month, any month, Monday to Friday”.

## Build the Framing Notice

Create a file called `templates/business-schedules.twig` and paste in this template:

```twig
{% set working = {
    timezone: 'Australia/Hobart',
    weekdays: [3, 4, 5, 6],
    excluded: ['2026-11-12']
} %}

{% set ordered = '2026-11-11T10:30:00' %}
{% set ready = business_add(ordered, 3, working) %}
{% set collection = cron_next('0 15 * * MON-FRI', ready, working.timezone) %}

<p>Ready at the studio: {{ ready | date('l j F', working.timezone) }}</p>
<p>Courier collection: {{ collection | date('l j F, g:ia', working.timezone) }}</p>
```

The order arrives at 10:30am on Wednesday 11 November.

`business_add(ordered, 3, working)` moves forward three working days. It doesn't count the order day itself. Thursday is the stocktake, so it's skipped, and Friday and Saturday count as the first two working days. Sunday, Monday and Tuesday aren't in `weekdays`, so the third working day is Wednesday 18 November. The time of day stays at 10:30am.

`cron_next` finds the first courier collection after the frame is ready, reading the expression in the studio's timezone. The frame is ready at 10:30am on Wednesday, so the next collection is 3pm the same day.

Both functions return a date as a full ISO string, such as `2026-11-18T10:30:00.000000+11:00`. That's precise but not friendly to read, so Craft's `date` filter formats each one. `l j F` writes the weekday, day and month, and `g:ia` adds the time. The filter is given the studio's timezone too, so the dates stay in Hobart time.

## Check the Ready Date

Visit `/business-schedules` on your site. You should see:

```text
Ready at the studio: Wednesday 18 November
Courier collection: Wednesday 18 November, 3:00pm
```

If the ready date is Tuesday 17 November, check the `weekdays` list. Without it, Forest falls back to Monday to Friday, so Monday and Tuesday count as working days. If it's Saturday 14 November, check that the stocktake date in `excluded` is exactly `2026-11-12`, because Thursday has been counted as a working day.

If you see an error instead, check that each date is written as `YYYY-MM-DD` and that the timezone name is spelled correctly. Forest rejects relative dates such as `tomorrow`. If the courier's expression comes from a setting an editor can change, check it with `cron_valid()` before passing it to `cron_next`.

## Open on an Extra Day

To catch up after the stocktake, the studio decides to open on Tuesday 17 November, which isn't one of its usual opening days. The `included` option lists dates like this, which count as working days even when they fall outside `weekdays`. Add it to the `working` map, so the map becomes:

```twig
{% set working = {
    timezone: 'Australia/Hobart',
    weekdays: [3, 4, 5, 6],
    excluded: ['2026-11-12'],
    included: ['2026-11-17']
} %}
```

Leave the rest of the template as it is, and reload `/business-schedules`. You should now see:

```text
Ready at the studio: Tuesday 17 November
Courier collection: Tuesday 17 November, 3:00pm
```

Friday and Saturday still count as the first two working days, and the extra Tuesday opening becomes the third, so the frame is ready a day earlier. The courier runs on Tuesdays, so the collection moves with it. If the same date is in both `excluded` and `included`, the studio stays closed, because an excluded date always wins.

The cron expression only knows that the courier runs Monday to Friday, and it doesn't read the business options. Thursday 12 November matches `MON-FRI`, so `cron_next` would offer a collection on the stocktake day when asked from Wednesday afternoon. A frame ready on a Saturday would be offered Monday's collection, while the studio is closed. Use the business-day functions to decide which days the studio works, and the cron expression only to find the courier's next run after that.

## Set the Calendar Once for the Whole Site

Repeating the `working` map in every template that counts working days means updating each copy whenever the calendar changes. Forest's `businessDays` setting holds the same options once for the whole site. Create `config/forest.php` in your Craft project, or add the `businessDays` key to the array it already returns:

```php
<?php

return [
    'businessDays' => [
        'timezone' => 'Australia/Hobart',
        'weekdays' => [3, 4, 5, 6],
        'excluded' => ['2026-11-12'],
    ],
];
```

If the file is split by environment with keys such as `'*'`, put `businessDays` inside `'*'`. Forest checks the setting when the configuration loads, so a misspelled option or a malformed date is reported straight away.

Every business-day call now starts from these options, so the template no longer needs the `working` map. A one-off change can still be passed in the call. Options you pass are merged over the setting key by key, so `{included: ['2026-11-17']}` adds the extra Tuesday opening while keeping the site's opening days and stocktake closure. The cron function and Craft's `date` filter don't read the `businessDays` setting, so the template keeps the timezone in its own variable for them. Replace the contents of `templates/business-schedules.twig` with:

```twig
{% set timezone = 'Australia/Hobart' %}
{% set ordered = '2026-11-11T10:30:00' %}
{% set ready = business_add(ordered, 3, {included: ['2026-11-17']}) %}
{% set collection = cron_next('0 15 * * MON-FRI', ready, timezone) %}

<p>Ready at the studio: {{ ready | date('l j F', timezone) }}</p>
<p>Courier collection: {{ collection | date('l j F, g:ia', timezone) }}</p>
```

Reload `/business-schedules`, and the dates should match the ones in the previous section. Because the setting applies underneath any map you pass, a site whose `businessDays` setting already held other options would give different results, for example when the setting selects a holiday region. The [Configuration](../get-started/configuration.md#businessdays) page lists every option the setting accepts, and the [business days](../template-guides/dates-and-schedules.md#business-days) section of the Dates and Schedules guide explains how the options combine and the limits on each calculation.

## Use a Real Order Date

To use this with a real order, replace the fixed `ordered` value with the order's date, such as an entry's `postDate`. Forest accepts date objects as well as strings, and reads them in the studio's timezone.

Keep any real production policy, such as a cut-off time after which an order counts from the next day, in your own template logic, because Forest only calculates dates from the calendar you describe.
