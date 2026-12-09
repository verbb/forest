# Event Windows

A team wants to book a venue for a workshop. The team can run it from 12 to 14 October, and the venue is free from 13 to 15 October. The page you'll build compares those two date ranges, works out that the workshop can only happen on 13 and 14 October, shows how long that window is, and lists each day in it.

You'll need Forest installed and access to your site's `templates` folder. The example uses fixed dates written into the template, so you don't need any sections, fields or entries. Craft serves a template in the `templates` folder at a URL matching its path, so the template below opens at `/event-windows`.

## How Date Ranges Work

A date range is a span of time with a start and an end. Forest's `date_range` function creates one from two dates, a bounds setting and a timezone.

The bounds setting says whether each end of the range belongs to it. A square bracket includes that end and a parenthesis excludes it, so `[)` means “from the start, up to but not including the end”. That's the natural way to describe whole days. A range from 12 October to 15 October with `[)` bounds covers all of 12, 13 and 14 October, and stops at the moment 15 October begins. Because the end is excluded, one range can finish at midnight and the next can start at that same midnight without both claiming it.

The timezone matters because midnight in Melbourne isn't midnight in London. This example uses `Australia/Melbourne` for both ranges. If you leave the timezone out, Forest uses your site's timezone, which may not be the one your venue uses, so name the one you mean. The [date ranges](../template-guides/dates-and-schedules.md#date-ranges) section of the Dates and Schedules guide covers the other bounds, merging touching ranges, finding the gap between two ranges and splitting by steps other than a day.

## Build the Booking Window Page

Create a file called `templates/event-windows.twig` and paste in this template:

```twig
{% set booking = date_range('2026-10-12', '2026-10-15', '[)', 'Australia/Melbourne') %}
{% set venue = date_range('2026-10-13', '2026-10-16', '[)', 'Australia/Melbourne') %}
{% set available = date_range_intersection(booking, venue) %}

{% if available %}
    <h2>Available booking window</h2>
    <p>{{ available.start }} to {{ available.end }}</p>
    <p>Elapsed hours: {{ date_range_duration(available) / 3600 }}</p>
    <ul>
        {% for day in date_range_split(available) %}
            <li>{{ day.start }} to {{ day.end }}</li>
        {% endfor %}
    </ul>
{% else %}
    <p>No shared availability.</p>
{% endif %}
```

Here's what each part does:

- `booking` is the team's window, covering 12, 13 and 14 October.
- `venue` is the venue's window, covering 13, 14 and 15 October.
- `date_range_intersection` returns the part of time both ranges share. When the ranges don't overlap at all, it returns `null`, and the `{% else %}` branch shows “No shared availability.” instead.
- `date_range_duration` returns the length of a range in seconds, so dividing by 3,600 gives hours.
- `date_range_split` divides a range into one-day pieces, which the loop prints as a list.

## Check the Shared Window

Visit `/event-windows` on your site. You should see:

```text
Available booking window
2026-10-13T00:00:00.000000+11:00 to 2026-10-15T00:00:00.000000+11:00
Elapsed hours: 48
2026-10-13T00:00:00.000000+11:00 to 2026-10-14T00:00:00.000000+11:00
2026-10-14T00:00:00.000000+11:00 to 2026-10-15T00:00:00.000000+11:00
```

The last two lines are the list, one item for 13 October and one for 14 October. Each date is written in full ISO form, with microseconds and the `+11:00` offset that Melbourne uses in October during daylight saving time. The shared window runs from the start of 13 October until the start of 15 October, which is exactly 48 hours.

To see the other branch, change the venue's dates to `'2026-10-20'` and `'2026-10-22'` and reload the page. The ranges no longer overlap, so the page shows “No shared availability.” Change the dates back before you continue.

## Show Friendlier Dates

The full ISO strings are precise, but visitors would rather read “Tuesday 13 October”. Each `start` and `end` is a string that Craft's `date` filter can format. Pass the timezone again so the formatted date stays in Melbourne time:

```twig
{% for day in date_range_split(available) %}
    <li>{{ day.start | date('l j F', 'Australia/Melbourne') }}</li>
{% endfor %}
```

This replaces the loop inside the `{% if available %}` block. Reload the page, and the list now reads “Tuesday 13 October” and “Wednesday 14 October”.
