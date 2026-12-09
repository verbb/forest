# Regional Business Days

Public holidays change when a business can dispatch an order or answer a request. Forest can follow a regional holiday calendar, so its business-day functions skip those holidays without you listing them. This guide uses one to work out a dispatch date, shows a holiday's name in the language of your page, and opens the business on a day the calendar would normally close.

The example follows a Melbourne shop that dispatches orders on the next working day. Victoria's Labour Day falls on Monday 9 March 2026, so an order placed on Friday 6 March should dispatch on Tuesday 10 March. The same page also shows a French holiday name, to demonstrate that the display language is separate from the calendar.

## Requirements for Regional Calendars

You'll need Forest installed and access to your site's `templates` folder. Regional calendars also need PHP's `calendar` extension. Without the extension, the regional examples in this guide stop with an error saying that regional business-day calendars require it. If you see that message, ask your host to enable the extension, or enable it in your local development environment. Business-day calculations without a region don't need it.

The example uses fixed dates written into the template, so you don't need any sections, fields or entries. Craft serves a template in the `templates` folder at a URL matching its path, so the template below opens at `/regional-business-days`.

## Build the Holiday-Aware Template

Create a file called `templates/regional-business-days.twig` and paste in this template:

```twig
{% set working = {region: 'au-vic', timezone: 'Australia/Melbourne'} %}
{% set specialOpening = working | merge({included: ['2026-03-09']}) %}

<p>Dispatch: {{ business_add('2026-03-06T09:15', 1, working) | date('l j F', 'Australia/Melbourne') }}</p>
<p>Working days: {{ business_diff('2026-03-06', '2026-03-11', working) }}</p>
<p>Special opening: {{ business_add('2026-03-06T09:15', 1, specialOpening) | date('l j F', 'Australia/Melbourne') }}</p>

{% for holiday in business_holidays_on('2026-07-14', 'fr', 'fr') %}
    <p>{{ holiday.date }}: {{ holiday.name }}</p>
{% endfor %}
```

The `working` map describes the shop's calendar. `region: 'au-vic'` selects the Victorian holiday calendar, and `timezone` makes sure dates are read in Melbourne time rather than your site's timezone. The shop keeps Forest's default working week of Monday to Friday.

The rest of the template does four things:

- `specialOpening` copies the calendar and adds an `included` date, which opens the shop on Labour Day. Twig's `merge` filter returns a new map, so `working` itself is unchanged.
- `business_add` moves one working day forward from Friday 6 March at 9:15am, once with the normal calendar and once with the special opening. Craft's `date` filter formats each result as a weekday, day and month in Melbourne time.
- `business_diff` counts the working days from Friday 6 March up to, but not including, Wednesday 11 March.
- `business_holidays_on` lists the holidays on 14 July in the French national calendar (`fr`), with names in French (the second `fr`).

## Check the Dispatch and Holiday Name

Visit `/regional-business-days` on your site. You should see:

```text
Dispatch: Tuesday 10 March
Working days: 2
Special opening: Monday 9 March
2026-07-14: Fête nationale
```

Monday's Labour Day closes the shop, so the normal dispatch moves to Tuesday, and only Friday and Tuesday count as working days in the window. Once Labour Day is an `included` date, the special opening dispatches on that Monday. The holiday name comes from the locale argument, not from the calendar, so you could show French holiday names on any page.

If the page shows an error about an unknown region, check the code against the list from `business_regions()`. Forest raises an error for an unknown code rather than quietly choosing a different calendar.

## Choose a Calendar

`business_regions()` returns every available region code, such as `au-vic`, `au-nsw`, `fr-national` and `us-national`. A two-letter country code such as `fr` selects that country's national calendar. Codes aren't case-sensitive, and you can write underscores in place of hyphens.

To see what a calendar contains, list a year's holidays. Each record has an `id`, a `date` and a `name`:

```twig
{% for holiday in business_holidays(2026, 'fr', 'fr') %}
    <p>{{ holiday.date }}: {{ holiday.name }} ({{ holiday.id }})</p>
{% endfor %}
```

The first line reads `2026-01-01: Nouvel an (new-year)`. The IDs are useful when your business closes for only some of the holidays.

## Close for Selected Holidays Only

By default, a region closes the business on every holiday in its calendar. When you only close on some of them, list their IDs in `observed`:

```twig
{% set working = {region: 'fr', timezone: 'Europe/Paris', observed: ['new-year', 'christmas']} %}
{{ business_add('2026-12-24', 1, working) | date('l j F', 'Europe/Paris') }}
{# Monday 28 December #}
```

Christmas Day is Friday 25 December 2026, so one working day after Thursday 24 December is Monday 28 December. An empty `observed` list ignores every holiday in the calendar. Neither form changes the working week.

Exact `excluded` dates always close the business, and exact `included` dates open it even on a weekend or holiday, unless the same date is also excluded. Some regional calendars also define extra working days, which Forest honours.

## Use the Regional Calendar Across the Site

When every template should follow the Victorian calendar, put the options in Forest's `businessDays` setting instead of repeating the `working` map. Create `config/forest.php` in your Craft project, or add the `businessDays` key to the array it already returns. If the file is split by environment with keys such as `'*'`, put it inside `'*'`.

```php
<?php

return [
    'businessDays' => [
        'region' => 'au-vic',
        'timezone' => 'Australia/Melbourne',
    ],
];
```

Business-day calls then use the regional calendar without an options map, as in `business_add('2026-03-06T09:15', 1)`. Options you pass in a call are merged over the setting key by key, so the special opening becomes `business_add('2026-03-06T09:15', 1, {included: ['2026-03-09']})` and still uses the Victorian holidays. Reload the page after the change, and the dispatch dates should match the ones above. The [business days](../template-guides/dates-and-schedules.md#business-days) section of the Dates and Schedules guide lists every option, its timezone behaviour and the calculation limits.

## Keep Business Exceptions Explicit

Forest's holiday calendars come from the [Business Day](https://github.com/kylekatarnls/business-day) data installed with it, and Forest never downloads updated calendars while a page renders. Coverage, historical rules, substitute days and translations depend on that data. A calendar can miss a local or newly announced holiday, or include a day your business doesn't close. Check the returned dates for your region and year, and use `excluded`, `included` or `observed` to match your actual opening policy.

Holiday names fall back from the requested locale to its base language, then English, then the holiday ID. Several holidays on the same date stay as separate records, while a business-day calculation counts that date only once. Regional calendars cover the years 1901 to 2099.
